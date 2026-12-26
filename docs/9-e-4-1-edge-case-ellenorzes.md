# 9/E.4.1 – Visszavonási és konkurencia-határesetek

> Következő MFA-utóellenőrzés: [beállítás megszakítása, késői mentések és hibás állapotok](9-e-4-1-mfa-utolagos-ellenorzes.md). Az alábbi eredmények az előző utóellenőrzés történeti futásai; az új eredmények a külön jelentésben szerepelnek.

A munkamenet-nyilvántartás célzott utóellenőrzése a 9/E.4.2 előtt. Ág: `feature/adatvedelmi-es-biztonsagi-velegesites`. A korábbi módosítások megmaradtak. Nem készült új kezelőfelület, adatbázis-migráció, időkorlát-policy vagy függőség. A helyi üzleti adatbázis, felhasználói fiókok, jelszavak, MFA-beállítások, `.env` és alkalmazáskulcs nem változott. Nem történt commit, push, merge vagy ágváltás.

## Igazolt és javított hibák

### 1. Megszakított MFA-előhitelesítés régi payloadjának visszaírása

Az új jelszavas belépés MFA-ra váró állapota korábban nem kapott központi rekordot. A megszakítás csak a Laravel sessiont törölte; korábban elindult kérés mentése visszaírhatta a régi `mfa.pending` adatot. A `pending()` ezt még elfogadhatta. Ez önmagában nem kerülte meg a második faktort, de a már megszakított jelszavas előhitelesítést visszaállíthatta.

Javítás: a sikeres jelszóellenőrzés után `mfa_pending` rekord készül, a meglévő MFA-kihívás határidejével. A `pending()` minden esetben ellenőrzi a nyilvántartást. A megszakítás központilag lezárja a kötést. A sikeres faktor ugyanazt az UUID-t véglegesíti; a normál sessionlejárat visszaáll. Új mező vagy független hitelesítési verzió nem kellett.

Bizonyítás: klónozott sessionállapot és tényleges `sessions.payload` visszaírása után sem fogadható el a megszakított állapot, érvényes TOTP-val sem. Külön MySQL-folyamatokkal a késői mentést és a visszavonás utáni MFA-befejezést is ellenőrizzük.

### 2. A logout útvonal nem zárta le az MFA-ra váró állapotot

A `/logout` korábban `auth` middleware mögött volt. Az MFA-ra váró kliens még vendég a guard szempontjából, ezért a controller nem futott le: a loginra irányítás önmagában nem vonta vissza az előhitelesítést.

Javítás: a meglévő POST logout az általános web/CSRF-védelem alatt marad, de nem követel teljes guard-hitelesítést. Kizárólag a saját, szerveroldalon ellenőrzött sessionkötést zárja le; nem fogad célfelhasználó-azonosítót, és más munkamenetet nem von vissza. A normál üzleti végpontok jogosultsága nem bővült.

### 3. Lejárt rekord újraéledhetett késői aktivitásírással

A `touch()` ellenőrizte a tulajdonost, kötést, hozzáférési verziót és visszavonást, de az UPDATE feltételei között nem szerepelt az aktuális lejárat. Egy korábban elfogadott kérésből később indított frissítés új határidőt írhatott a már lejárt rekordra.

Javítás: a lejárat a feltételes UPDATE része is (`expires_at > now()`). A lejárt rekord módosítása nulla sort érint. A Laravel lifetime és a későbbi szerepkörös idle-policy nem változott.

Bizonyítás: a normál időkorlát után futó frissítés, illetve külön MySQL-kapcsolaton véglegesült lejáratás után érkező frissítés sem teszi újra érvényessé a rekordot.

### 4. A belépési válasz előtti visszavonás 500-as hibát okozhatott

Ha a jelszóellenőrzés után, de a login controller válasza előtt a függő állapot érvénytelenné vált, a `pending()` nullt adott vissza. Teljes guard-user sem volt, így a controller `admit(null)` hívása TypeErrorhoz vezetett.

Javítás: ez az állapot új belépést igénylő `AuthenticationException`; a maradék saját sessionadat érvénytelenítésre kerül. HTML-ben a megszokott login-átirányítás, JSON-ban a hitelesítési hibakonvenció érvényesül. Nincs új admission vagy automatikus üzleti újrabeküldés.

### 5. A forgatás hiányzó hivatkozásból új rekordot hozott létre

A belső `rotate()` korábban hiányzó registry-hivatkozás esetén implicit `admit()`-ot hívott. Ez ellentmondott a forgatás életciklus-szerződésének: egy elfelejtett hivatkozás nem egy ellenőrzött régi kötés.

Javítás: a forgatás csak létező, érvényes régi kötésre engedélyezett. Az új jelszavas MFA-folyamat indítása explicit admission; hiányzó vagy visszavont kötésből a forgatás nem készít új munkamenetet. Ezt külön, először hibázó regressziós teszt igazolta.

## További integrációs határok

- Egy új belépési kísérlet lezárja a korábbi függő folyamat saját kötését, és törli annak sessionhivatkozását/MFA-adatait. Ez a másik fiók zárolása előtt történik, külön tranzakcióban; fiókváltáskor nincs fordított sorrendben egyszerre tartott két user-zár. Hibás új jelszó nem hoz létre új hitelesített rekordot.
- Lejárt vagy visszavont kihívás után friss jelszóval továbbra is lehet új belépést kezdeni. Az új folyamat új UUID-t kap; a megszűnt korábbi állapotot nem aktiváljuk újra.
- A forgatás normál technikai határidőt állít be; a rövidebb MFA-kihívás lejárata nem rövidíti le a már sikeresen befejezett belépést.
- Új valódi MySQL-eset ellenőrzi két felhasználó ellenkező irányú, párhuzamos fiókváltását. Mindkét régi függő állapot megszűnik, mindkét új állapot a megfelelő felhasználóhoz kötődik.
- Determinisztikus barrieres esetek külön ellenőrzik a visszavonás előtti szabályos készletírás megmaradását és a visszavonás utáni készletírás tiltását. A korábbi versenytesztek véletlenszerű sorrendje mellett ez mindkét előírt sorrend konkrét bizonyítéka.

## Érintett fájlok ebben az utóellenőrzésben

1. `app/Services/SessionRegistry.php`
2. `app/Services/Mfa.php`
3. `app/Http/Controllers/Auth/MfaController.php`
4. `app/Http/Controllers/Auth/AuthenticatedSessionController.php`
5. `app/Http/Requests/Auth/LoginRequest.php`
6. `routes/auth.php`
7. `tests/Feature/SessionRegistryTest.php`
8. `tests/Concurrency/sessions.php`
9. `tests/Browser/session-registry.spec.js`
10. `docs/9-e-4-1-munkamenet-architektura-es-visszavonas.md`
11. Ez a jelentés: `docs/9-e-4-1-edge-case-ellenorzes.md`.

## Ellenőrzések

Az új Laravel-esetek először hibázva reprodukálták a megszakított MFA régi állapotát, a lejárat utáni aktivitásfrissítést, a hiányzó forgatási hivatkozásból létrejövő új admissiont és a belépési controller null-user hibáját. A kijelentkezési útvonal hibáját a tényleges session-payloadot visszaíró HTTP-teszt jelezte. Az integráció közbeni lejárt kihívás utáni újrabelépési 403-at és a két tesztsegéd hibáját is rendeztem. Éles adatot egyik próbához sem használtam.

| Ellenőrzés | Eredmény |
|---|---|
| Célzott Laravel session/MFA | 65 teszt, 486 assertion sikeres |
| Teljes Laravel-csomag a végső backenddel | 1784 teszt, 23 238 assertion sikeres; 5:44,982 |
| Célzott Playwright: session-registry, MFA, account-security, auth-session, session-restoration | 46/46 sikeres; 4,2 perc; 0 újrapróbálkozás |
| Ebből munkamenet-böngészőtesztek | 8/8 sikeres, köztük 3 új MFA-határeset |
| Bővített MySQL munkamenet-konkurencia | 19/19 sikeres, külön folyamatokkal/kapcsolatokkal |
| Meglévő MySQL MFA-konkurencia | 9/9 sikeres |
| MySQL token/jelszó/aktiválás konkurencia | 9/9 sikeres |
| Teljes üzleti MySQL-konkurenciacsomag | 244 sikeres ellenőrzés |
| Nyolc módosított PHP-fájl szintaxisa | 8/8 sikeres |
| Böngészőteszt JavaScript-szintaxisa | sikeres |
| Production build | sikeres, 5,23 s |
| `git diff --check` | sikeres |

A táblázat a végső kódon lefuttatott ellenőrzéseket mutatja. Az integráció közbeni 1783-as Laravel- és első 46-os böngészőfutás is sikeres volt, de az utolsó forgatási szigorítás miatt a végső 1784-es és 46-os csomagot külön újrafuttattam. A MySQL-próbák kizárólag saját, véletlen nevű adatbázisokat használtak és eltávolították őket. Az ideiglenes diagnosztikai fájlok eltávolítva. Képernyőkép, trace vagy ZIP nem készült. A 9/E.4.2 kezelőfelülete nem indult el.

## Korlátok és átadás

Új migráció nem szükséges: az új `mfa_pending` állapot az elkészített `auth_sessions.state` mezőben elfér. Ha az eredeti `2026_12_18_000001_create_auth_sessions.php` migráció helyileg még nem futott, azt továbbra is a fejlesztőnek kell alkalmaznia. A mostani ellenőrzés sem futtatott helyi üzleti migrációt vagy seedert.

A teljes alkalmazás összes Playwright-specifikációja és a 570 tesztes MySQL-listanézetcsomag ebben a célzott utóellenőrzésben nem futott újra. A korábbi 205/205 és 570-es eredmények történeti futások, nem a mostani teljes futás helyettesítői. Az előző jelentésben rögzített egyszeri modulnavigációs inicializálási hiba okát ez az audit nem bizonyította és nem módosította annak éles komponensét.

Továbbra sincs új szerepkörös időkorlát, végleges retention-policy vagy adminisztrátori munkamenet-végpont. A 100 soros saját adatprojekció lapozása és a kezelőfelület a 9/E.4.2 feladata. A visszavonás nem vonja vissza a korábban már elküldött választ vagy letöltött dokumentumot; az új PDF-védelem továbbra is a pufferelt válaszokra vonatkozik.

A vizsgált esetekben nem maradt ismert kritikus visszavonási vagy konkurenciahiba. Az új regressziókkal a 9/E.4.2 alapjai megerősítve; annak megvalósítása külön feladat marad.
