# 9/D.5.2.1 – Munkamenet és átirányítás: regressziós vizsgálat

> Újabb architekturális állapot: [9/E.4.1 – Munkamenet-nyilvántartás és visszavonás](9-e-4-1-munkamenet-architektura-es-visszavonas.md). A tartós automatikus visszajelentkezés már tiltott; a normál session-cookie és a lejáratkori biztonságos navigáció továbbra is működik. Az alábbi vizsgálat a korábbi fázis történeti leírása.

## Eredeti eset és következtetés

A felhasználó a `http://inventory-app.test/stock/statistics` oldalt hagyta nyitva, leállította a Laragont, majd másnap az újraindítás és böngésző-visszaállítás után ERR_TOO_MANY_REDIRECTS hibát kapott. Az eredeti kéréslánc, akkori cookie/server-session állapot és böngészős hálózati napló nem áll rendelkezésre a feladat mellékletében.

**A hibát az ellenőrzött izolált állapotokkal nem sikerült reprodukálni. Nem azonosítottunk bizonyítottan hurkot okozó komponenst. Nincs találgatáson alapuló éles kód- vagy konfigurációváltoztatás.** Nem állítjuk, hogy az eredeti hibát kijavítottuk vagy hogy minden környezeti okot kizártunk. A konkrét eredeti esemény nyitott diagnosztikai kérdés marad.

A feltételezett session-lejárat életszerű: a helyi élettartam 120 perc. Önmagában azonban ez nem okozott hurkot. Az izolált webszerver tényleges leállítása/újraindítása és a megőrzött cookie-k új böngészőkörnyezetbe visszatöltése mellett az érvényes sessionnel a statisztika közvetlenül 200-at adott, átirányítás nélkül. Ez PHP tesztwebszerver- és böngészőkörnyezet-reprodukció, nem a felhasználó eredeti Apache-/Laragon-/Windows-/Chrome-folyamatállapotának azonossága.

## Megfigyelt HTTP-láncok

A teszt naplója csak státuszt, útvonalat és titokmentes Location értéket rögzít; nincs nyers cookie, sessionazonosító, jelszó vagy token.

| Állapot | Megfigyelt lánc |
| --- | --- |
| Lejárt session, megmaradt süti | GET `/stock/statistics?metric=physical` → 302 `/login` → 200 |
| Hiányzó sessionfájl, megmaradt süti | Ugyanez, véges lánc |
| Újrabejelentkezés az előző kettő után | POST `/login` → 302 `/stock/statistics?metric=physical` → 200 |
| Lejárt session, érvényes remember-me | GET statisztika → 200, a Login esemény helyreállítja a session-verziót |
| Visszavont remember-token és lejárt session | 302 `/login` → 200; jelszóval ismét bejelentkezhető |
| Elavult access_version | 302 `/login` → 200; ismételt hitelesítés után az eredeti oldal |
| Inaktivált fiók | 302 `/login` → 200, a remember-me nem enged vissza |
| Első jelszóra váró fiók | 302 `/elso-bejelentkezes` → 200, nem saját magára irányító kör |
| Érvénytelen titkosított session cookie | 302 `/login` → 200 |
| Újraindított tesztszerver, érvényes állapot visszatöltve | GET statisztika → 200, nincs redirectedFrom |
| Lejárt AJAX `/read-access` | 401 JSON, nem 200-as login HTML |
| Nyitott PDF, közben lejárt session | A közös előnézet felismeri a login HTML-t, hibaállapotot mutat; nincs automatikus végtelen újratöltés |
| Két párhuzamos böngészőlap session-lejárat után | Mindkettő végesen `/login` oldalra jut |

A hálózati hibát a közös read-access kérés kapcsolatának megszakításával is előállítottuk: a profiloldal régi tartalma elrejtve marad, magyar újrapróbálás jelenik meg, majd a szerver elérése után a jogosult nézet visszaáll. A korábbi késői-válaszvédelmet a meglévő business-read tesztek is ellenőrzik. Az első kísérletben az iframe még folyamatban lévő kérése megújította a tesztsessiont az időbélyeg-visszaállítás után; a végső próba a két lap és a PDF-kérés befejezése után járatja le az állapotot. Nem módosítottunk alkalmazásbeli session-élettartamot vagy tesztelvárást ennek elfedésére.

**JavaScript ≠ HTTP-átirányítás:** a statisztikai oldal `pageshow.persisted` esetén szándékosan egyszer újratölt. Egy mesterséges bfcache-eseménynél ez megelőzte a közös guard hibapaneljét; ezért a hálózati guard retry-állapotát a profilon, a statisztika újranyitását és szerverrestartját külön ellenőrizzük. Nem nevezzük ezt a megfigyelt egyszeri újratöltést az eredeti HTTP-hurok okának.

## Kód- és middleware-felmérés

- A StartSession előtt EncryptCookies/AddQueuedCookies, utána ShareErrors/CSRF, majd EnsureActiveSession fut. Védett oldalon ezt Authenticate, binding, BusinessReadContext és a meglévő role/write kapuk követik.
- `/login` esetén az EnsureActiveSession és BusinessReadContext a guest RedirectIfAuthenticated előtt fut. A nyers HTTP-kernel által feloldott middleware-sorrend külön, titokmentes helyi naplóba került. Nem igazolódott olyan sorrendhiba, amely miatt a guest kapu megkerülné az aktívsession-ellenőrzést.
- Az EnsureActiveSession friss tárolt fiókot olvas, ellenőrzi az aktív állapotot és a session access_version értékét. Visszavonáskor logoutCurrentDevice, session invalidálás és CSRF-regenerálás történik. A Laravel guard a recaller sütit is felejti; nincs új token-visszaállító kivétel.
- A Login esemény a sikeres hitelesítéskor a friss access_version értéket írja a sessionbe; érvényes remember-me visszaállításnál is. A LoginRequest inaktív fiókot nem enged hitelesíteni, a remember-token kiadás a meglévő zárolt tranzakcióban marad.
- A jelszóbeállító/jelszófrissítő és logout útvonalak meglévő kivételei megmaradtak. A BusinessReadContext kihagyja a password.* útvonalakat, ezért a pending fiók eléri a saját jelszóbeállítását.
- A jelszó-visszaállítás meglévő UserAccess::revoke művelete és token-/verzióvédelme nem változott. A teljes auth/UserManagement regresszió ezeket továbbra is futtatja.
- A RoleMiddleware, StockAnalysisScope, BusinessReadAccess és requestenként friss jogosultságellenőrzés változatlan. Az új regresszió sem kap jogosultsági kivételt.
- Az intended visszatérés szerveroldali sessionállapotból, a meglévő autentikációs redirectből származik, nem új, kliens által megadható redirect paraméterből. Az eredeti alkalmazáson belüli szűrt URL a reprodukcióban megmaradt. Nem adtunk hozzá új átirányítási célpont-bemenetet. A jogosultságaiban megváltozott felhasználó továbbra is 403/404-et kaphat, nem új login-kört.
- A read-access guard kérésazonosítóval és megszakítással kezeli a háttérlapot, visibilitychange/bfcache eseményeket és késői választ. Nem kapcsoltuk ki. A PDF-előnézet same-origin HTML-válaszát hibaállapotként kezeli és csak explicit műveletre próbálja újra.
- A régi CSRF-s login 303 helyreállítása megmarad: friss űrlap, jelszó nélkül, nem automatikus credential-replay.

## Helyi konfiguráció és kizárások

Csak a felsorolt, nem titkos konfigurációs kulcsokat olvastuk ki. APP_KEY, adatbázisjelszó, sessionazonosító vagy cookie-tartalom nem került naplóba.

| Kulcs | Megfigyelt érték |
| --- | --- |
| SESSION_DRIVER | database |
| SESSION_LIFETIME | 120 perc |
| SESSION_EXPIRE_ON_CLOSE | false |
| SESSION_DOMAIN | null, hosthoz kötött |
| SESSION_PATH | / |
| SESSION_SECURE_COOKIE | null / nincs kikényszerített secure flag |
| SESSION_SAME_SITE | lax |
| SESSION_COOKIE | laravel-session (csak név, nem tartalom) |
| APP_URL | http://localhost |
| Konfigurációs cache | Nincs |

Az Apache `auto.inventory-app.test.conf` :80 VirtualHostot, helyes public DocumentRootot és AllowOverride-ot tartalmaz. A vizsgált vhostban nincs HTTPS-kényszerítés. A public/.htaccess standard trailing-slash/front-controller szabályokat használ. A vizsgált alkalmazáskódban nem találtunk forceScheme/forceRootUrl vagy egyedi proxy-redirect konfigurációt. Nem vizsgáltuk át a felhasználó teljes operációs rendszerét, bővítményeit, régi sütik különböző domain/path változatait vagy minden globális webszerverbeállítást; ezeket nem állítjuk kizártnak.

Az APP_URL nem egyezik a használt hosttal. Ugyanakkor a URL-generátor kontrollált inventory-app.test Request mellett ténylegesen inventory-app.test/login célt képez, ezért ez a különbség önmagában nem bizonyít hurkot. Konfigurációt nem módosítottunk. Telepítéskor az APP_URL, tényleges HTTP/HTTPS, trusted proxy és cookie secure/domain/path beállítások összhangja szükséges; nem javasolunk vak domain-/secure-cookie váltást a mostani eset elfedésére.

A Laragon üzleti adatbázisát, sessiontábláját nem írtuk, reseteltük vagy seedeltük. Az élő alkalmazást nem navigáltuk olyan diagnosztikai HTTP-kéréssel sem, amely új helyi sessionrekordot hozhatna létre. A konfiguráció/middleware olvasása nem használt üzleti adatmódosítást. A böngészős teszt izolált file-sessiont, a külön Laravel-adatbázisdriver-próba izolált SQLite sessions táblát használ. A MySQL-regresszió külön véletlen nevű sémát hoz létre és eltávolít; nem a Laragon inventory adatbázist.

## Mi változott és mi nem

Új fájlok:

- `tests/Feature/Auth/SessionRestorationTest.php`: remember-me aktív/inaktív, intended visszatérés, reprezentatív vendég HTML/JSON végpontok, külön valid/expired/missing database-session próba. Az adatbázisdriver-próba külön tesztalkalmazásban előállított sessionpayloadot használ; nem folyamaton belül keveri a korábbi array és database store-okat.
- `tests/Browser/session-restoration-fixture.php`: kizárólag a runner guardolt SQLite/file-session környezetében hoz létre tesztállapotot, nyers hitelesítési adatot nem ír ki.
- `tests/Browser/session-restoration.spec.js`: kilenc tényleges böngészős próba, véges HTTP-lánc, sikeres újrabelépés, iframe, párhuzamos lapok, sérült süti, szerverrestart, új browser context és hálózati retry.
- Ez a dokumentum.

Nincs éles middleware-, controller-, frontend- vagy konfigurációváltozás, új függőség, migráció, cookie-törlő kerülőút vagy érvényes helyi sessionek takarítása. A korábbi PDF-fejlesztések mind megmaradtak. Nincs commit/push/merge/ágváltás; a 9/D.5.3 nem indult el.

## Végső ellenőrzések

| Ellenőrzés | Végső eredmény |
| --- | --- |
| Teljes Laravel, az új database-session esetekkel | 1598 sikeres teszt, 21 187 assertion, 0 hiba/skip |
| Érintett Playwright, 25 teljes spec egybefüggően | 191/191 sikeres, 11,9 perc, 0 retry |
| Izolált MySQL-listázási/integrációs regresszió | 563 teszt, 9347 assertion, sikeres |
| Kapcsolódó teljes PDF-csomag | 143 teszt, 3608 assertion, sikeres |
| A/B/C jogosultsági konkurencia | 10 / 6 / 9 sikeres |
| Production build | Sikeres, 3,42 s |
| git diff --check | Sikeres |

A teljes Laravel-futás az új hét SessionRestorationTest esetet is tartalmazza; a korábbi 1595-ös futás csak köztes eredmény. A kilenc új browser-eset a teljes 191-es csomag részeként is sikeres. A szerverrestart és hálózati retry külön célzottan is sikeres volt. Az első diagnosztikai tesztkísérletek hibás tesztidőzítése és az array/database store folyamaton belüli keverése nem bizonyított alkalmazáshiba; a végső tesztek új tesztalkalmazásból és a folyamatban lévő PDF-válasz befejezése után indulnak. A valódi biztonsági elvárásokat nem változtattuk meg.


Parancsok: teljes `php vendor/phpunit/phpunit/phpunit`, a `9d521-specs.json` teljes érintett Playwright-listája egyetlen `npm run test:browser -- --trace off --retries 0` futásban, `php tests/Concurrency/listings.php`, `business-writes.php`, `business-reads.php`, `leadership-catalog.php`, a teljes kapcsolódó PDF-filter, `npm run build`, `git diff --check`. Minden PHP-futás külön `VIEW_COMPILED_PATH` könyvtárat használ. A PDF-csomag és a teljes Laravel átfed, számaikat nem adjuk össze. A teljes alkalmazásszintű Playwright továbbra is 9/D.5.5 feladat; üzleti/tranzakciós réteghez nem nyúltunk, ezért az A/B/C-n túl további új üzleti konkurenciapróba nem volt indokolt.

## Ha az eredeti hiba újra jelentkezik

A sütik törlése előtt a böngésző Fejlesztői eszközök / Network lapján Preserve log mellett kell rögzíteni a dokumentumkérések HTTP-státuszát és Location célját. Elég az ismétlődő útvonalak és státuszok listája, hozzávetőleges időpont, HTTP vagy HTTPS, az érintett host és hogy volt-e remember-me. Ne küldj nyers Cookie/Set-Cookie/Authorization fejlécet, tokent, jelszót vagy szűretlen HAR-t. Meg kell különböztetni a 302-es láncot a JavaScript újratöltéseitől. Ezek alapján dönthető el, melyik konkrét réteg fordít vissza a korábbi célra; az eredeti esetre ezt most nem lehet bizonyítottan megnevezni.

A 9/D.5.3 technikailag folytatható az aktuális sikeres regressziók mellett, de az eredeti egyszeri Too many redirects esemény okát nem tekintjük lezárt, javított hibának.

Nincs új, pusztán a megmaradt süti jelenlétére alapozott lejárati figyelmeztetés: az érvénytelen vagy hiányzó session nem minden esetben különböztethető meg a normál vendég belépésétől. A meglévő lejárt CSRF-űrlap magyar helyreállító üzenete változatlan.

Végső Git-ellenőrzés: az eredeti 49 módosított/nem követett fájl mind megmaradt, tartalmuk e fázisban nem változott. Kizárólag a fenti négy új fájl került hozzá. Ág és HEAD változatlan, nincs staged fájl vagy új konfiguráció/.env/migráció. A saját ideiglenes tesztcache-ek, hibakimeneti könyvtárak és automatikus tesztképek eltávolítva. Nincs átadandó képcsomag vagy ZIP.

## 9/E.2 – Új hitelesítési állapotok regressziója

Az aktiválás, kötelező e-mail-igazolás és force-reset a közös middleware-ben, determinisztikus sorrendben érvényesül. A friss adminjelszót kérő force-reset megerősítés után az adatlapra tér vissza: nem játssza újra a POST-ot, és nem irányít POST-only URL-re. Az intended URL biztonságos belső útvonalra korlátozott. A korábbi ERR_TOO_MANY_REDIRECTS eredeti okát továbbra sem tekintjük bizonyítottnak vagy javítottnak. Az új futások tényleges eredményei: [9/E.2 ellenőrzés](9-e-2-fiokaktivalas-es-jelszobiztonsag.md).
