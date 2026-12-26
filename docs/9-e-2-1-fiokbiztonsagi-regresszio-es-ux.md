# 9/E.2.1 – Fiókbiztonsági regresszió és UX-finomítás

Dátum: 2026.12.16. Ág: `feature/adatvedelmi-es-biztonsagi-velegesites`. Kiinduló HEAD: `a005f43820ff3556c0cd788ce1db8ccfb4e5532f`.

## Bizonyított hibaok és reprodukció

A korábbi `RequireRecentAccountPassword` friss hitelesítés hiányában még a `UserController::forcePassword()` előtt megszakította a POST-ot. Az intended URL az adatlap GET-címe volt. A `ConfirmablePasswordController` sikeres jelszóellenőrzés után erre tért vissza; nem folytatta az eredeti POST-ot. Ez szándékosan kerülte az érzékeny kérés automatikus újrajátszását, de a felület nem tette egyértelművé, hogy a biztonsági művelet még nem történt meg.

A javítás előtti valódi böngészős regresszió sikeresen reprodukálta: az első indítás → jelszómegerősítés → adatlap után még nem volt force-reset; csak a művelet második, külön indítása módosította a célfiókot. Ez a felhasználó által leírt lépéssorra az 1. hibakategória: **a force-reset nem hajtódott végre**, ezért nem készült forced_password token, és nem indult automatikus levélküldés. Nem SMTP-hibát bizonyít. A helyi üzleti adatbázis történeti rekordjait nem módosítottuk; az adott kézi próbálkozás adatbázisrekordjairól külön forenzikus állítást nem teszünk.

## Javítás utáni folyamat

Az adatlapon a veszélyes művelet egyetlen, a meglévő natív dialog- és gombmintákat követő megerősítő ablakot nyit. Megjelenik a cél neve, e-mail-címe, a következmény, a strukturált indok és – ha nincs érvényes, tíz percen belüli megerősítés – a saját adminisztrátori jelszó mezője.

A szerver a friss hitelesítést ugyanabban a kérésben ellenőrzi. Hibás megadott jelszót érvényes korábbi megerősítés mellett is elutasít. A jelszó nem kerül old inputba, auditba vagy levélbe. Hiányzó vagy lejárt megerősítéskor az adatlap az ablakot mezőhibával újranyitja; nincs háttérben tárolt vagy automatikusan megismételt eredeti POST. A külön jelszómegerősítő oldal más meglévő folyamatai változatlanok. Mindkét ellenőrzés még a hashvizsgálat előtt elutasítja a hibás típusú és túl hosszú jelszómezőt; így tömb alakú bemenet sem okoz szerverhibát. A mezőhibák magyar nyelvűek.

A force-reset útvonal limiterje a jelszóellenőrzés előtt fut, így a hibás jelszópróbák is beleszámítanak. A CSRF, adminjog, friss aktor/access_version, optimista lock_version, tranzakciós zárolási sorrend és utolsó használható admin védelme megmarad. Dupla kattintás ellen felületi beküldési védelem van; az azonos verzióval párhuzamos beküldések szerveroldalon sem eredményeznek dupla műveletet.

Siker esetén a meglévő UserAccess szolgáltatás visszavonja a korábbi hozzáférést és remember-me hozzáférést, emeli az access_versiont, kötelező biztonsági jelszóbeállítást ír elő és `forced_password` tokent készít. A tranzakció commitja után automatikusan indul a hozzá tartozó levél. Sikertelen átadás nem állítja vissza a fiókot; a külön Jelszóbeállító link küldése helyreállítási lehetőség marad, és ilyen fióknál forced_password linket küld.

Aktiválásra váró célfiók is kaphat force-resetet. Ez nem igazolja automatikusan az e-mail-címét; a biztonsági jelszó beállítása után a fennmaradó hitelesítési feltételeket is teljesítenie kell.

## Állapotok és profil

Az `AccountState::label()` a meglévő AccountState használhatósági számítására épít. A jelzések: Inaktív, Biztonsági jelszóbeállítás szükséges, Aktiválásra vár, Kötelező jelszóváltoztatás, E-mail-igazolás szükséges, Használható. A lista kártyás és táblázatos nézete és az adatlap a közös állapotsablont használja.

Az adminisztratív Aktív/Inaktív státusz külön megmarad; az Aktív fiókok összesítő és szűrő jelentése nem változott. A policy alapján még használható régi, nem igazolt fiók Használható jelzést kap, külön átmeneti hozzáférési magyarázattal. Saját profilban sikeres igazolás után pozitív „E-mail-cím hitelesítve.” jelzés látszik.

## Közös biztonsági levelek és hitelesítési oldalak

A `SecurityMessage` közös szövegkatalógust és HTML/plain-text sablont használ. A hat művelet külön tárgyat, magyarázatot és gombot kap: új fiók aktiválása, címigazolás, elfelejtett jelszó, adminisztrátori segítségként küldött link, kényszerített jelszócsere, új cím megerősítése. A normál reset továbbra is a Laravel password broker tokenjét és eredeti végpontját használja. Az adminisztrátori segítség más levelet kap, de nem vonja vissza előre a fiók hozzáférését.

A megjelenített lejárat a tényleges beállításból származik: a célhoz kötött műveleteknél `account_security.action_expire_minutes`, a broker esetén a kiválasztott broker expire értéke. Az alkalmazás szöveges márkajelzése `account_security.mail_brand` (Készletkezelő). A sablon lila, magyar nyelvű, helyben megadott stílusokkal és táblázatos elrendezéssel készül. Nincs képfüggő logó, követőpixel, külső betűkészlet vagy külső erőforrás. A tartalék link útmutatója és lábléce is magyar; használható plain-text változat is készül.

A helyi Mailpit meglévő legutóbbi levelének HTML Check jelentését csak olvastuk: 181 vizsgálat, 51 csomópont, 48,088234% Supported, 33,088234% Partial, 18,82353% Unsupported, 25 figyelmeztetési kategória. Többek között position, box-sizing, !important, vw, float, box-shadow, rgba, overflow és max-height szerepelt. Az új sablon ezek közül több szerkezetet elhagy; a padding, margin, max-width, border-radius és hosszú linkek tördelésének támogatása továbbra is kliensfüggő, ezért a szögletes gomb vagy eltérő térköz elfogadható fokozatos visszaesés. **Az új sablonhoz nem állítunk új Mailpit-százalékot vagy minden kliensre szóló garanciát.** Új levelet a felhasználó Mailpit-postafiókjába nem küldtünk; a tényleges SMTP-integrációt külön tesztfogadó ellenőrizte.

A hitelesítési oldalak elsődleges gombjai lila arculatot használnak. A tokenoldal címét és gombját az érvényes műveleti cél adja. Inaktív, elavult hozzáférési verziójú vagy régi címhez tartozó token már GET-kor általános érvénytelen állapotot mutat; a véglegesítés zárolt ellenőrzése megmarad. A GET továbbra sem fogyaszt tokent. A jelszópolicy és hashlogika nem változott.

## Jogosultsági előzmények

A levélátadás rendszeresemény: megjelenítése „Végrehajtotta: Rendszer”, korábbi ilyen rekordnál is. A valóban beváltott célhoz kötött fiókművelet a célfiók birtokosának megerősítéseként jelenik meg; a force-reset és linkküldés kezdeményező adminisztrátorát a saját eseményük mutatja. A levél accepted/failed állapota is látszik; accepted nem bizonyít postaládába kézbesítést.

A történeti rekordokat és sémát nem írtuk át. A meglévő kötelező actor_id kapcsolat a kézbesítési rekordnál technikai fiókkontextusként megmarad; nem a küldést végző személyt jelenti. Új kézbesítési eseményeknél `changes.source=system` és a műveleti cél is rögzül. A közös megjelenítési metódus ezt következetesen értelmezi. Nincs új párhuzamos auditinfrastruktúra; az E.6 ezt a különbséget megtartva építhet tovább.

## Tesztelés

A javítás előtti reprodukció: 1 sikeres böngészőteszt a régi, két külön indítást igénylő folyamatról. Ez nem a javított végállapot elfogadási tesztje.

Az új böngészős SMTP-fogadó kizárólag loopback-címen, véletlen porton fut, a levelet csak memóriában tartja, és a teszt végén leáll. A runner saját ideiglenes SQLite-adatbázisa és konfigurációja különül el a Laragontól. A kész és a pending célfióknál is valós UI-beküldést, hibás jelszót, megszakítást, pontosan egy levél átadását, a forced_password tokent, a régi token és session/remember-me érvénytelenítését, továbbá az új levélből indított jelszóbeállítást ellenőrzi. A hitelesítő értékeket nem írja ki.

| Ellenőrzés | Eredmény |
|---|---|
| Teljes Laravel / SQLite | **1634 teszt, 21 822 assertion; siker**, 4:39.413. |
| Érintett Playwright, 14 spec egybefüggően | **101/101 sikeres, 5,7 perc; retry 0, trace off** |
| Izolált MySQL-regresszió | **570 teszt, 9606 assertion; siker**, 4:17.171; saját adatbázis törölve |
| Token/force-reset MySQL-konkurencia | **6 sikeres versenypróba**, beleértve a dupla force-resetet |
| A/B/C jogosultsági konkurencia | **13 / 6 / 9 sikeres** |
| Külön PDF-regresszió (`--filter Pdf`) | **176 teszt, 4315 assertion; siker**, 2:08.427 |
| Célzott végső auth/UX | **13 teszt, 160 assertion; siker** |
| Production build | **Sikeres**, Vite 7.3.8, 117 modul; nem futott böngészőteszttel párhuzamos build |
| PHP-szintaxis és `git diff --check` | Sikeres |

A csomagok átfednek, eredményeik nem összegezhetők független lefedettségként. A teljes alkalmazásszintű Playwright-csomag nem futott; a kért, érintett csomag egybefüggő futása történt meg. A közös tranzakciós üzleti aktorellenőrzés ebben a részfeladatban nem változott, ezért a 244 esetű általános üzleti konkurenciacsomagot nem futtattuk újra; az érintett force-reset és A/B/C konkurenciacsomagok futottak.

## Érintett fájlok ebben a részfeladatban

- `app/Http/Middleware/RequireRecentAccountPassword.php`, `app/Http/Controllers/Auth/ConfirmablePasswordController.php`, `routes/web.php`: egy kérésen belüli friss hitelesítés és helyes limiter-sorrend.
- `app/Support/AccountState.php`, `resources/views/users/status.blade.php`: tényleges használhatósági jelzések.
- `resources/views/users/show.blade.php`, `app/Models/UserAccessEvent.php`: közös megerősítő ablak és pontos eseményszereplők.
- `resources/views/profile/partials/update-profile-information-form.blade.php`: pozitív e-mail-hitelesítési állapot.
- `app/Support/SecurityMessage.php`, `app/Notifications/AccountActionLink.php`, `resources/views/emails/security.blade.php`, `resources/views/emails/security-text.blade.php`: saját közös levelek és műveleti szövegek.
- `app/Services/AccountActions.php`, `app/Services/PasswordLinks.php`, `app/Services/UserAccess.php`, `app/Providers/AppServiceProvider.php`, `config/account_security.php`: műveletspecifikus levél, tényleges lejárat, rendszereredetű átadási kontextus.
- `app/Http/Controllers/Auth/AccountActionController.php`, `resources/views/auth/account-action.blade.php`: célhoz illő és állapotot ellenőrző megjelenítés.
- `resources/views/auth/login.blade.php`, `confirm-password.blade.php`, `forgot-password.blade.php`, `reset-password.blade.php`, `verify-email.blade.php`, `first-password.blade.php`: magyar címek és lila elsődleges gombok.
- `tests/Feature/Auth/AccountSecurityUxTest.php`: tartós szerveroldali regressziók.
- `tests/Browser/account-security.spec.js`, `account-security-fixture.php`, `router.php`, `user-access.spec.js`: tényleges adminisztrátori/SMTP folyamat és mobilos ellenőrzés.
- `tests/Concurrency/account-actions.php`: dupla force-reset MySQL-versenypróba.
- Ez a dokumentum és a 9/E.2 dokumentum dátumozott kapcsolódó hivatkozása.

A 9/E.1 és 9/E.2 korábbi módosításai megmaradtak. Az itt nem felsorolt, korábban már módosított fájlok nem új 9/E.2.1-fejlesztések.

## Helyi teendők és korlátok

Nincs új migráció; a felhasználó által már alkalmazott három migrációhoz nem nyúltunk. A helyi üzleti adatbázis, .env és Mailpit-konfiguráció nem változott. A már működő SMTP-t nem kell újrakonfigurálni. Cache-elt telepítésnél a szokásos konfiguráció- és nézetcache-frissítés szükséges; egyszerű Laragon-fejlesztői használatnál frissítsd az adatlapot, és tesztfiókon próbáld ki az egyablakos folyamatot. A friss hitelesítés legfeljebb tíz percig használható, utána a modal újra jelszót kér.

A force-reset levél after-commit átadása továbbra sem tartós outbox. Folyamatleálláskor a korábban dokumentált pending állapot megmaradhat; ehhez kézi újraküldés szükséges. A postaládába kézbesítés és minden levelezőprogram vizuális működése külön ellenőrzés. A 9/D.5.2.1 régi átirányítási incidens eredeti okát ez a javítás nem bizonyítja.

Nem készült MFA vagy eszközkezelési helykitöltő. A 9/E.3 a jelen fejlesztés áttekintése és kézi smoke tesztje után kezdhető; ebben a részfeladatban nem kezdtük el. Nem történt commit, push, merge vagy ágváltás.


## 2026.12.16. – Kapcsolódó 9/E.2.2 fejlesztés

A gyökérútvonal, a kijelentkezés és az önálló hozzáférés-helyreállítás továbbfejlesztése: [9/E.2.2 dokumentáció](9-e-2-2-hozzaferes-helyreallitasa-es-auth-navigacio.md). A fenti teszteredmények az eredeti szakasz történeti eredményei.


## 2026.12.16. – Kapcsolódó 9/E.2.3 fejlesztés

A közös jelszópolicy, helyi tiltólista, jelszómezők és e-mailes kezdeményezési kontextusok: [9/E.2.3 dokumentáció](9-e-2-3-jelszopolicy-es-fiokbiztonsagi-ux.md). A fenti tesztadatok az eredeti szakasz történeti eredményei.
