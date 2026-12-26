# 9/E.4.1 – Munkamenet-architektúra és szerveroldali visszavonás

## Kapcsolódó későbbi szabályozás: 9/E.4.3

A [9/E.4.3 dokumentáció](9-e-4-3-munkamenet-idokorlatok-es-lejarati-figyelmeztetesek.md) bevezeti a globális szerepkör szerinti inaktivitási és abszolút korlátot, a külön aktivitás-/állapotvégpontot és a figyelmeztetéseket. Az eredeti kötés-, epoch-, MFA- és tranzakciós védelem megmarad. Az alábbi korábbi élettartam- és tesztadatok a 4.1 történeti állapotát rögzítik; az aktuális határidőszabályok és átállítás a 4.3 dokumentumban szerepelnek.

> A 9/E.4.2 felhasználói POST-végpontjai kizárólag a `revokeOtherConfirmed()` / `revokeOthersConfirmed()` metódust használják, friss jelszó- és szükség esetén faktor-ellenőrzéssel. Az alábbi belső, megbízható szerverműveleti segédek nem alternatív HTTP-végpontok; az automatikus visszavonás és normál kijelentkezés nem kér felhasználói jelszót. Lásd a [végleges biztonsági szabályokat](9-e-4-2-sajat-munkamenetek-es-eszkozok.md).

> Újabb szakasz: [9/E.4.2 – Saját munkamenetek és eszközök](9-e-4-2-sajat-munkamenetek-es-eszkozok.md). A negyedik profilfül már elkészült; a teljes SQL-számlálók és a 12 rekordos lapozás függetlenek a korábbi belső `ownSessions()` 100 rekordos korlátjától. Az alábbi hatókör és futások a 9/E.4.1 történeti állapotát rögzítik.

> Utóellenőrzés: [9/E.4.1 – Visszavonási és konkurencia-határesetek](9-e-4-1-edge-case-ellenorzes.md). Az MFA-előhitelesítés is központi, `mfa_pending` rekordot kap; a megszakítás/kijelentkezés lezárja. A forgatás nem hoz létre hiányzó rekordot, és a késői aktivitásírás nem újít meg lejárt munkamenetet. Az alábbi eredeti zárófutások történeti eredmények; az utóellenőrzés új futásait a külön jelentés rögzíti.

## Hatókör és eredeti architektúra

Ág: `feature/adatvedelmi-es-biztonsagi-velegesites`. A 9/E.3.2 végleges profilfelülete változatlan. A munka nem hoz létre negyedik profilfület, eszközkezelő vagy adminisztrátori felületet, heartbeatet, új időkorlátot vagy visszavonási HTTP-végpontot. Az induló worktree 245 bejegyzése megmaradt; nem történt commit/push/merge/ágváltás.

A lockfájl szerint Laravel 12.53.0 fut. A `web` guard korábban a Laravel `SessionGuard` és az `InventoryUserProvider` kombinációját használta. A tényleges helyi session driver `database`, a lifetime 120 perc, a payload külön session-encryption kapcsolója kikapcsolt. A Laravel cookie-titkosítása ettől függetlenül megmarad. A cookie útvonala `/`, domainje nincs külön beállítva, HttpOnly alapértelmezésben igaz, SameSite `lax`, `expire_on_close` hamis; a Secure beállítás környezetfüggő. Ezeken a paramétereken nem változtattunk. HTTPS és a megfelelő Secure-konfiguráció élesítéskor továbbra is szükséges.

Az eredeti `sessions` tábla tárolási réteg, nem biztonsági munkamenet-nyilvántartás: nincs benne hitelesítési életciklus, ellenőrzött visszavonási állapot vagy biztonságos nyilvános azonosító. Egy törölt sessiont egy korábban elindult kérés mentése ismét létrehozhat. Az eredeti védelem fiókszintű `access_version` ellenőrzést végzett az `EnsureActiveSession` middleware-ben, valamint friss, zárolt actor-ellenőrzést a `TransferWorkflowOperations::currentActor()` segítségével. Ezt használták a készletírások, törzsadat-módosítások és az olvasási jogosultsági pillanatképek.

Már korábban rendelkezésre állt az `AccountState`, az MFA pending/proof/enrollment állapota és saját meglévő `mfa_version`/policy ellenőrzése, az egyszer használható kódok tranzakciós fogyasztása, a jelszó- és e-mailes tokenek hozzáférési verzióhoz kötése, valamint a `user_access_events` audit. Ezeket megtartjuk. A korábbi remember-me jelölő és recaller-hitelesítés viszont kivezetésre kerül.

## Választott architektúra

A Laravel sessiontároló továbbra is változatlanul dolgozik. Mellé az alkalmazás közös SQL-adatbázisában egy **mérvadó biztonsági nyilvántartás** kerül. Nem második hitelesítési rendszer: a belépést és a cookie-t továbbra is a Laravel guard kezeli; az új rekord a már ellenőrzött belépés visszavonhatóságát biztosítja.

Új migráció: `database/migrations/2026_12_18_000001_create_auth_sessions.php`.

Az `auth_sessions` rekordjai:

- UUID elsődleges/nyilvános azonosító, felhasználókapcsolat és egyedi `binding_digest`.
- A meglévő fiókszintű `access_version` pillanatképe. Nincs új, ettől független jogosultsági számláló.
- `mfa_pending`/`restricted`/`authenticated` életciklus, tényleges hitelesítési mód és ismert időpontok.
- A meglévő MFA-proof verziójának és policyjének pillanatképe, tényleges MFA-időpont. Ezek a meglévő MFA-bizonyíték adatai, nem új hitelesítési algoritmus vagy policy.
- Külön utolsó szerveroldali és utolsó érdemi aktivitás, technikai lejárati felső korlát.
- Becsült böngésző/platform/eszköztípus és kizárólag maszkolt IP.
- Visszavonási időpont és ellenőrzött strukturált ok.

A session payload csak a nyilvános rekordhivatkozást tárolja. A registry a tényleges Laravel session ID alkalmazáskulccsal képzett HMAC-lenyomatát tartalmazza; a nyers token nem kerül még egy táblába, projekcióba vagy naplóba. A publikus UUID önmagában nem hozzáférési titok. A modellből is rejtettek a kötés és a technikai biztonsági pillanatképek; a későbbi UI-nak külön, fehérlistás projekció készül.

Indexek: UUID primary key, egyedi binding-lenyomat, `(user_id, revoked_at, last_seen_at)`, valamint `expires_at`. A kritikus ellenőrzés célzott primary-key keresés; nincs táblaszkennelés, process-local hitelesítési cache vagy pozitív érvényességi cache. Minden példánynak ugyanazt a user/registry adatbázist és a Laravel által amúgy is megkövetelt közös alkalmazáskulcsot kell használnia.

## Életciklus és regenerálás

1. Vendég vagy hibás jelszó: nincs regisztrált, teljesen hitelesített munkamenet.
2. Jelszó után MFA-ra váró új belépés: a meglévő `mfa.pending` folyamat mellett korlátozott `mfa_pending` rekord keletkezik. Ez nem teljes hitelesítés: nincs `authenticated_at` vagy új MFA-időpont. A nyilvántartás lejárata legfeljebb a meglévő MFA-kihívás határideje. Megszakításkor/kijelentkezéskor visszavonás történik; sikeres MFA ugyanazt a nyilvános UUID-t véglegesíti, új kötést és normál technikai lejáratot állítva be.
3. Jelszóval már belépett, de jelszó-/e-mail-lépésre váró fiók: `restricted` rekord; csak a korábban is engedélyezett biztonsági folyamatok érhetők el.
4. Teljes belépés: `authenticated`, tényleges `password`, `password_totp` vagy `password_recovery` mód. Ha egy megbízható belső hívásnál nincs ismert mód vagy történeti belépési idő, az `unknown` és null marad.
5. Regenerálás: a nyilvános rekordazonosító megmarad, a kötés a régi ID ellenőrzése után az új ID-ra vált. A régi payload későbbi mentése nem frissítheti a registryt.
6. Kijelentkezés: `logged_out`; visszavonás: `revoked`. A lejárt vagy hiányzó rekord sem alapja automatikus új regisztrációnak.

A megújítás nem hozhat vissza visszavont vagy törölt rekordot. Az aktuális kivételt a szerver meglévő sessionadata és az ellenőrzött régi kötés azonosítja, nem kliens által megadott „current” jelző. MFA-újrahitelesítéskor a korábbi teljes session korlátozott állapotba kerül; a teljes hozzáférést továbbra is a régi MFA-kapuk engedik vissza.

## Ellenőrzési és tranzakciós határok

Az `EnsureActiveSession` a meglévő közös web middleware-láncban, az üzleti olvasási kontextus és az érzékeny controller-munka előtt ellenőrzi a fiókot, az access-verziót és a sessionkötést. A HTML/JSON/PDF/export/gyorskereső/profil/admin végpontok ugyanazt az ellenőrzést használják. A nem regisztrált régi cookie nem kap automatikus megbízható felminősítést.

A middleware a pufferelt válasz elkészülte után is ellenőriz. Így a PDF előállítása közben véglegesült visszavonás megakadályozza annak kiküldését. Ez nem ígéret már elküldött válasz vagy letöltött fájl eltávolítására, és nem az összes futó számítás megszakítása. A végső ellenőrzés után bekövetkező visszavonás nem vonja vissza visszamenőleg a korábban szabályosan ellenőrzött olvasást. A jelenlegi PDF-ek pufferelt Laravel-válaszok; egy jövőbeli valódi streamhez külön küldésidejű integráció szükséges.

Üzleti íráskor a meglévő `currentActor()` a user sorának zárolása után ugyanabban a tranzakcióban friss, megosztott registry-zárolással is ellenőrzi a hozzá tartozó HTTP-munkamenetet. A sorrend: **user/actor → sessionrekord → meglévő üzleti zárolások**. A visszavonás a user kizárólagos zárolásával, utána a sessionrekordokkal dolgozik. Ha előbb véglegesült a visszavonás, az írás tiltott; ha előbb véglegesült a szabályos írás, azt nem könyveljük vissza automatikusan.

A meglévő admin/MFA szolgáltatások ugyanígy frissen ellenőrzik a hozzájuk tartozó kérés munkamenetét. A megbízható belső szolgáltatáshívások és CLI-folyamatok továbbra is saját, szerver által biztosított actort adhatnak át; ez nem kliensoldali actorválasztó. HTTP-controllereknek továbbra is a tényleges `$request->user()` a forrás, nem beküldött felhasználóazonosító. Más actorra hívott belső művelet nem kölcsönözheti az előző, másik felhasználó HTTP-sessionjét.

A registry aktuális metaadat-frissítése nem állíthatja vissza a visszavonást: az UPDATE feltétele a változatlan kötés, access-verzió és a null `revoked_at`. A törölt rekord hiánya tiltás. Nem alkalmazunk automatikus üzleti újrabeküldést. Ha egy üzleti commit után, de a válasz előtti ellenőrzésig történik visszavonás, a válasz elutasítható; az eredményt a meglévő idempotencia és napló alapján kell tisztázni, nem automatikusan ismételni.

## Szolgáltatási interfész és jogosultsági határok

`SessionRegistry`:

- `admit()` – kizárólag már elvégzett hitelesítés után, friss user-zárolással.
- `find()` / `assertCurrent()` – kötés, tulajdonos, meglévő access-verzió, visszavonás és technikai lejárat ellenőrzése.
- `rotate()` – ellenőrzött régi kötés megújítása; újraaktiválás és hiányzó hivatkozásból történő regisztráció nélkül. A friss, ellenőrzött jelszó utáni MFA-előhitelesítés külön, explicit `admit()` hívással indul.
- `endCurrent()` – a jelenlegi session megszüntetése, korlátozott beállítási állapotból is. A meglévő logout controller a Laravel guardot és cookie-sessiont is szabályosan lezárja.
- `revokeOwn()` / `revokeOthers()` / `revokeAllOwn()` – friss, használható saját fiók és a meglévő MFA-követelmények; más felhasználó UUID-je nem jogosultság. A minden-session művelet a meglévő user-epochot is emeli, hogy a még be nem fejezett korábbi hitelesítés se maradjon érvényes.
- `revokeRecordLocked()` / `revokeAccountLocked()` – kizárólag megbízható szerverfolyamatnak; a hívó ugyanabban a tranzakcióban a user kizárólagos zárolását birtokolja. Nem adminisztrátori HTTP-API.
- `ownSessions()` – saját adatok fehérlistás projekciója, megosztott user-zárolással, legfeljebb 100 sorral. A későbbi nagy listás UI lapozását a 9/E.4.2-ben kell kialakítani; a tömeges visszavonást ez a megjelenítési korlát nem korlátozza.

Az ismételt egyedi/egyéb-session visszavonás nulla módosított sort ad vissza és nem ír ismételt eseményt. Egy már érvénytelen aktuális cookie természetesen nem kezdeményezhet új hitelesített műveletet. A 9/E.4.4 adminisztrátori wrapperének saját friss jogosultság- és újrahitelesítési ellenőrzése kell majd; most nincs ilyen publikus végpont.

## Eseményhatás-mátrix

| Esemény | Aktuális session | Egyéb sessionök | Megvalósítás |
|---|---|---|---|
| Normál logout | lezárva, cookie-session invalidálva | megmaradnak | registry + meglévő logout |
| Saját jelszócsere | ugyanaz a publikus rekord, új ID-kötés | visszavonva | `password_changed`; aktív MFA-nál a korábbi access-proof nem kerül megkerülésre |
| Elfelejtett jelszó visszaállítása | új belépés kell | visszavonva | `password_reset` + korábbi token- és jelszószabályok |
| Admin kötelező jelszócsere | új belépés/helyreállítás kell | visszavonva | `forced_password` |
| MFA bekapcsolás/csere | megújul | visszavonva | `mfa_enabled` / `mfa_replaced`, meglévő commit utáni friss account-ellenőrzéssel |
| Új helyreállítási kódkészlet | megújul | visszavonva | `mfa_codes_regenerated` |
| MFA kikapcsolása | megújul | visszavonva | `mfa_disabled`, meglévő kötelező-policy tiltás megmarad |
| Admin MFA-helyreállítás | megszűnik | visszavonva | `mfa_recovery`; a régi, ellenőrzött eljárásból |
| Fiókinaktiválás | megszűnik | visszavonva | `account_deactivated` |
| Globális szerepkörváltozás | új belépés kell | visszavonva | `permissions_changed` |
| Raktári szerepkör/tagság változása | új belépés kell | visszavonva | a korábbi szigorúbb fiókszintű visszavonás megmaradt; nem gyengítettük puszta újraszűrésre |
| E-mail-csere kezdeményezése | megmarad | megmaradnak | a régi cím és hitelesítés marad; csak a függő művelet készül el |
| E-mail-csere véglegesítése | új belépés kell | visszavonva | `email_changed`, meglévő tokenbeváltásból |
| Független e-mail-igazoló account action | új belépés kell | visszavonva | `email_verified`, korábbi viselkedés |
| Bejelentkezett, aláírt e-mail-igazolási URL | meglévő korlátozott session továbbhaladhat | korábbi szabály szerint | a `VerifyEmailController` régi eljárása és új sessionellenőrzése; nem azonos a független account actionnel |
| Név vagy más nem biztonsági profiladat | megmarad | megmaradnak | korábbi profilmentés |

A jelszó-/MFA-/szerepkör-események korábban is emelték az access-verziót. Most ezek a központi registryt is frissítik. Új védelem az egyedi kötésellenőrzés, tartós revocation állapot, a cookie-visszajátszás tiltása és a válasz előtti új ellenőrzés. Új adminintézkedési katalógus nem készült.

## Remember-me megszüntetése

Az `InventorySessionGuard` a Laravel guard minimális kiterjesztése: nem olvas recaller cookie-t, és `login(..., true)` esetén is a normál, nem tartós Laravel-belépést hívja. A LoginRequest és az MFA finish is explicit nem tartós belépést használ. A jelölőnégyzet megszűnt. Manipulált `remember=1` nem ad tartós cookie-t. A nyilvántartás nélküli vagy visszavont session így nem jöhet létre automatikusan újra.

A migráció nullázza a régi `users.remember_token` értékeket. A meglévő revocation útvonalak is nullázzák őket. Ez nem normál session-cookie tiltás: a megszokott Laravel session-cookie tovább működik. Nincs új megbízható-eszköz vagy MFA-megjegyzés funkció. A régi kliensoldali remember cookie megmaradhat a böngészőben, de a guard és a szerveroldali tokenállapot miatt nem hitelesít.

## Adatminimalizálás

A user-agentből legfeljebb 512 bájt kerül feldolgozásra, vezérlőkarakterek nélkül; csak becsült, fehérlistás böngésző/platform/eszközmegnevezés tárolódik. A nyers UA-t nem másoljuk adatbázisba. Ismeretlen bemenet „Ismeretlen”/`unknown`, nem kitalált eszköz. Egy session nem egy bizonyított fizikai eszköz.

Az IP a Laravel `$request->ip()` eredménye. Az alkalmazásban nincs korlátlan, minden proxyt megbízhatónak nyilvánító új beállítás. Az ellenőrizetlen X-Forwarded-For nem írhatja felül a tényleges küldőt; ezt teszt ellenőrzi. Csak IPv4 `/24` vagy IPv6 `/48` maszkolt adat kerül a registrybe. A Laravel régi sessiontárolójának saját meglévő mezőit nem duplikáljuk és ebben a fázisban nem tervezzük át. Nincs geolokáció, ujjlenyomat, külső elemző API vagy harmadik félnek adatküldés.

Az új audit a meglévő `user_access_events` táblát használja: ok, darabszám, szükség esetén nyilvános UUID és account/system forrás. A tábla meglévő nem-null actor-FK-ja miatt rendszereseménynél a célfiók a technikai kapcsolat, de a `source=system` és a közös címke egyértelműen rendszerfolyamatot jelöl. Jelszó, hash, MFA-kulcs/kód, cookie, CSRF-token, payload és binding-lenyomat nem kerül az eseményadatokba. A tranzakció rollbackje az eseményt is visszagörgeti.

## Aktivitás, teljesítmény és későbbi takarítás

A `last_seen_at` és a `last_activity_at` legfeljebb percenként frissül, egymástól független frissítési feltétellel. Egy friss háttérkérés nem akadályozhatja a régebbi érdemi aktivitás frissítését. Az írási kísérlet primary-key feltételes UPDATE; a metaadat nem módosul minden kéréskor. Egyelőre a normál HTML-navigáció és a nem GET művelet érdemi, a JSON GET és a `reports.*`/`export.*` nevű GET nem az. A más néven futó PDF-ek, illetve a POST-előnézetek végleges besorolása is a 9/E.4.3 feladata; a mostani heurisztikára még nincs inaktivitási kijelentkeztetés kötve. Ez konzervatív előkészítés, nem végleges felhasználói-aktivitási policy.

Az új szerepkörfüggő 30/60 perces és 12 órás korlátok, illetve az 5 perces figyelmeztetés **nincsenek aktiválva**. A normál tároló régi 120 perces TTL-je továbbra is mérvadó. A registry technikai felső korlátja ehhez egy perc mintavételezési ráhagyást használ, hogy ne rövidítse meg a tároló sessionjét. A nyilvántartás aktivitási pontossága tehát legfeljebb körülbelül egy perc; az eszközlista nem bizonyítja, hogy egy kliens most is nyitva van, vagy hogy a külső tároló időközben nem törölte a sessionjét. A következő tényleges kéréshez minden réteg ellenőrzése szükséges. A későbbi UI-nak ezt legutóbbi szerveroldali állapotként kell közölnie.

Helyi, azonos izolált SQLite-fixture és adminprofil, első sikeres GET-ek, SQL-bindings naplózása nélkül:

| Végpont | Előtte | Utána |
|---|---:|---:|
| `/profile` | 6 | 11 |
| `/products` | 9 | 14 |
| `/dashboard` | 24 | 29 |

A +5 a registry két ellenőrzéséből, a válasz előtti friss userből, a feltételes metaadat-UPDATE-ből és a meglévő friss actor-réteg registry-ellenőrzéséből adódik. Nem termék-/raktárszámmal arányos N+1. A mérés queryszám, nem reprezentatív éles késleltetési vagy terheléses benchmark. A felhasználók között nincs globális session-zár; kritikus műveleteknél az adott user meglévő zárolási rendje érvényes.

Az `expires_at` index később lehetővé teszi a lejárt/visszavont rekordok célzott törlését. Nincs most időzített takarítás vagy végleges retention-policy; az a 9/E.7 feladata. A törlés nem újraaktiválás: a hiányzó UUID mindig tiltott, és régi payloadból nem történik automatikus új regisztráció.

## Átállás és helyi telepítés

**A helyi üzleti adatbázison nem futott migráció, seed vagy visszavonási művelet. A saját jelszó, MFA, helyreállítási kódok, APP_KEY és .env érintetlen.**

Az új séma nélkül az új belépés nem használható; előbb a fejlesztőnek alkalmaznia kell a migrációt. Telepítési sorrend karbantartási ablakban, mentés után:

```powershell
php artisan down
php artisan migrate
php artisan optimize:clear
php artisan up
```

Ezek javasolt, **itt nem végrehajtott** helyi parancsok. Több példánynál azonos kód/guard-konfiguráció és közös registry szükséges; a konfigurációs cache-t a szokásos telepítési rend szerint újra kell építeni. Új környezeti változó vagy függőség nem szükséges. A session lifetime és cookie-konfiguráció nem változott.

Egyszeri újbóli bejelentkezés szükséges. Nem találunk ki adatokat a régi sessionökhöz, és nem migráljuk őket megbízhatóként a registrybe. A guard osztályának váltása és az új kötelező registry-hivatkozás is kizárja a régi payload automatikus használatát. A remember tokenek migrációs törlése szándékosan nem visszaállítható. A felhasználói fiókok, jelszavak és MFA-beállítások ettől megmaradnak.

Visszaállításkor tilos ellenőrizetlenül olyan régi kódra váltani, amely nem ellenőrzi a registryt: az még tárolt régi payloadokat ismét értelmezheti. Ilyen rollbackhez karbantartási ablakban külön, ellenőrzött globális hozzáférés- és session-invalidálási terv kell. A migration `down()` csak a táblát törli; nem állít vissza cookie-kat/tokeneket és nem biztonságos session-visszaállítás. Előnyben részesítendő az előrefelé javítás. Automatikus helyi átállás vagy rollback nem történt.

## Tesztelés és az induló hibák rendezése

A célzott új Laravel-tesztek a tényleges HTML/JSON/PDF tiltást, a régi payload visszaírását, a régi ID-t, az egyszeri auditot, rollbacket, own/others/all határokat, epochot, megújítást, MFA-proof-projekciót, ismeretlen adatokat, IPv4/IPv6 maszkot, hamis proxyfejlécet, UA-t és független aktivitási mintavételt ellenőrzik.

A 12 új MySQL-eset két külön folyamatot/PDO-kapcsolatot és barrieres sorrendezést használ: single–stale save, single–rotate, all–login, logout–másik fül kiadása, password–login, MFA–login, inactive–write, role–write, single–write, single–PDF, rollback–write és ismételt revoke. Valódi `InventoryService` kiadás és a közös response-ellenőrzés is szerepel. Ez nem szekvenciális konkurenciaállítás.

A böngészős új esetek két külön környezetben, több füllel vizsgálják a szelektív visszavonást, tiltott készletírást, JSON/PDF-hozzáférést, régi storage state-et, jelszó- és MFA-változást, logoutot és all-revoke-ot. Külön régi, érvényes formátumú recaller cookie is szerepel. A tesztcsatorna saját ideiglenes SQLite- és sessionkörnyezetet használ, képek és trace nélkül. A CLI-fixture nem publikus alkalmazásvégpont.

Az integráció elején javított hibák és tesztátállítások:

- A Laravel tesztkliens korábban nem minden JSON-kéréshez továbbított cookie-t, és nem követte automatikusan az ID-váltást. A tesztsegéd most böngészőszerű cookie-életciklust követ, de nem frissíti fel a szándékosan elavult access-version fixturet. Az inaktív fiókok negatív tesztje korábbi, már érvénytelen admissiont modellez, nem gyengíti a production admissiont.
- Admin MFA-helyreállításnál az admin és a célfiók sessionjét külön kell vizsgálni. A megbízható belső, más actorra végzett hívás nem használhatja az előző HTTP-kérés másik sessionjét.
- Saját szerepkörváltoztatás utáni valódi logoutnál a business read kontextus régi user-resolvere még létezhet. Az utóellenőrzés a guard tényleges felhasználóját nézi, ezért a helyes logout-visszajelzést nem írja felül.
- A session-visszavonási audit új, indokolt esemény; a régi, egyetlen összes auditot váró teszt most a konkrét üzleti és session-eseményeket külön ellenőrzi.
- Többnapos üzleti replaytesztek friss hitelesített sessionnel ellenőrzik ugyanazt az eredeti idempotenciát, nem egy lejárt cookie jogosultságát feltételezik.
- A régi remember checkboxot és tartós cookie-t elváró próbák most manipulált `remember=1` beküldését, a tartós cookie hiányát és a régi session/cookie tényleges elutasítását ellenőrzik.
- Az account-action MySQL-runnerhez explicit `APP_ENV=testing` kell az array mailer/Notification fake miatt; ezt a futtatás folyamatkörnyezetében adtuk meg, nem a helyi `.env` módosításával.
- A korábban elindított, régi tesztdefiníciókat betöltő böngészőfutás 200/204 eredménnyel végzett: két eltávolított remember-checkbox-elvárás, egy menet közben átnevezett teszt miatti worker-eltérés, valamint egy `ERR_NO_BUFFER_SPACE` böngésző-hálózati hiba szerepelt. Emiatt külön, frissen betöltött 205 tesztes csomag futott, kikapcsolt újrapróbálkozással. A hálózati hibánál nem módosítottunk alkalmazáselvárást; a kérdéses űrlapteszt az új teljes futásban sikeres volt.

A teljes alkalmazás összes Playwright-specifikációja nem része ennek a futásnak; az a 9/E.4.5 és 9/E.9 feladata. Az első frissen betöltött 205 tesztes futás 204/205 eredménnyel végzett: a navigáció egyik új oldalán hiányzott a modulmenü inicializálását jelző `data-ready`. Ez nem munkamenet-visszavonási hiba bizonyítéka, de nem tekintjük sikeres teljes futásnak. Változatlan navigációs elvárással három külön, majd tíz diagnosztikai ismétlés sikeres volt; a diagnosztikai komponenshívások nem fogtak újabb kivételt. Bizonyított kiváltó ok hiányában nem módosítottuk a menü éles működését. A külön, frissen indított végső teljes érintett csomag **205/205 sikeres, 12,7 perc, újrapróbálkozás nélkül** eredménnyel zárult. A korábbi egyszeri inicializálási hiba kiváltó oka továbbra sem bizonyított; a későbbi záróregresszió során figyelendő. A régi navigációs specifikáció három automatikus képkészítését külön, alapból kikapcsolt opt-in kapcsoló mögé tettük; az ideiglenes képek és mérési állományok az átadás előtt eltávolítva.

| Ellenőrzés | Eredmény |
|---|---|
| Teljes Laravel-csomag | 1775 teszt, 23 186 assertion sikeres; 5:43,422 |
| Teljes érintett Playwright-csomag, 27 specifikáció | 205/205 sikeres; 12,7 perc; 0 újrapróbálkozás |
| Aktivitás/MFA célzott Laravel-regresszió | 56 teszt, 434 assertion sikeres |
| Új MySQL-session konkurencia | 12/12 sikeres |
| Meglévő MySQL-MFA konkurencia | 9/9 sikeres |
| MySQL-token/jelszó/aktiválás/kötelező jelszócsere | 9/9 sikeres |
| MySQL üzleti írási jogosultság | 13/13 sikeres |
| MySQL olvasási jogosultság | 6/6 sikeres |
| MySQL vezető/jármű/katalógus jogosultság | 9/9 sikeres |
| Célzott MySQL-készlet/PDF snapshot | 9/9 sikeres |
| Teljes meglévő üzleti MySQL-konkurenciacsomag | 244 ellenőrzés sikeres |
| Izolált MySQL-listanézet/PDF-regresszió | 570 teszt, 9612 assertion sikeres |
| Új többkörnyezetes munkamenet-böngészőtesztek | 5/5 sikeres a végső teljes érintett csomagban |
| Remember/account-access/session célzott böngészős újrafutás | 16/16 sikeres, 1,7 perc |
| Navigáció célzott ismétlések | 3/3 és 10/10 sikeres; változatlan elvárások |
| JavaScript-unit | 13/13 sikeres |
| Production build | sikeres, 3,63 s |
| Érintett PHP-fájlok szintaxisa | 26/26 sikeres |
| `git diff --check` | sikeres |

## Érintett fájlok ebben a fázisban

Alkalmazás és migráció (18):

- Új: `app/Auth/InventorySessionGuard.php`, `app/Models/AuthSession.php`, `app/Services/SessionRegistry.php`, `app/Support/SessionMetadata.php`, `database/migrations/2026_12_18_000001_create_auth_sessions.php`.
- `config/auth.php`, `app/Providers/AppServiceProvider.php`, `app/Http/Requests/Auth/LoginRequest.php`.
- `app/Http/Controllers/Auth/AuthenticatedSessionController.php`, `app/Http/Controllers/Auth/PasswordController.php`, `app/Http/Controllers/Auth/NewPasswordController.php`.
- `app/Http/Middleware/EnsureActiveSession.php`.
- `app/Services/UserAccess.php`, `app/Services/AccountActions.php`, `app/Services/Mfa.php`, `app/Services/TransferWorkflowOperations.php`.
- `app/Models/UserAccessEvent.php`, `resources/views/auth/login.blade.php`.

Tesztek (15):

- Új: `tests/Feature/SessionRegistryTest.php`, `tests/Feature/SessionQueryCountTest.php`, `tests/Concurrency/sessions.php`, `tests/Browser/session-registry-fixture.php`, `tests/Browser/session-registry.spec.js`.
- `tests/TestCase.php`, `tests/Feature/Auth/SessionRestorationTest.php`, `tests/Feature/UserManagementTest.php`, `tests/Feature/ShipmentDispatchTest.php`, `tests/Feature/TransferIntentWorkflowTest.php`.
- `tests/Browser/mfa.spec.js`, `tests/Browser/session-restoration.spec.js`, `tests/Browser/account-security.spec.js`, `tests/Browser/user-access.spec.js`.
- `tests/Browser/navigation.spec.js`: a képkészítés kizárólag kifejezett opt-in esetén fut, a funkcionális elvárások változatlanok.

Dokumentáció (5): ez a fájl, `docs/9-e-3-tobbtenyezos-hitelesites.md`, `docs/9-e-2-fiokaktivalas-es-jelszobiztonsag.md`, `docs/felhasznaloi-hozzaferes.md`, `docs/munkamenet-es-atiranyitasi-regresszio.md`. Ez összesen 38 fájl, nem a korábbi fázisok miatt is módosított teljes worktree száma. Új csomag nem települt.

## Átadás a következő szakasznak és korlátok

A 9/E.4.2 felhasználhatja a nyilvános UUID-t, az ownerhez kötött listaprojekciót, own/others/all szolgáltatásokat, az időpontokat és a semleges eszköz/IP adatokat. A UI-nak friss hitelesítéssel, érthető megerősítéssel, érvénytelen sessionnél újrabelépéssel és automatikus újrabeküldés nélkül kell dolgoznia. Nem bizonyított fizikai eszközazonosításról van szó.

Későbbre marad: saját listanézet és lapozás (4.2), szerepkörös idle/max policy és figyelmeztetés (4.3), admin sessionkezelés/újrahitelesítés és teljes eseménykatalógus (4.4), teljes záróregresszió (4.5), végleges retention/takarítás (9/E.7). A korábbi függőségi auditok és éles üzemeltetési követelmények nem tekinthetők megoldottnak pusztán ettől a fázistól.

A végső kötelező futások sikeresek; a vizsgált esetekben nem maradt kritikus munkamenet-visszavonási vagy konkurenciahiba. A 9/E.4.1 technikailag lezárható, a fenti egyszeri navigációs bizonytalanság dokumentált követésével. A helyi migrációt és az azt követő saját jelszó + MFA belépés ellenőrzését még a fejlesztő végzi; a 9/E.4.2 nem indul automatikusan. Új függőség, helyi adatbázismódosítás, .env- vagy MFA-módosítás, commit, push, merge és ágváltás nem történt.
