# 9/E.2.2 – Hozzáférés helyreállítása és hitelesítési navigáció

Dátum: 2026.12.16. Ág: `feature/adatvedelmi-es-biztonsagi-velegesites`. HEAD a kezdéskor: `a005f43820ff3556c0cd788ce1db8ccfb4e5532f`.

## Kiinduló működés és igazolt hiányosságok

A gyökérútvonal a `welcome` nézetet renderelte. A kijelentkezési controller a session érvénytelenítése és CSRF-regenerálás után ide irányított; a régi AuthenticationTest is ezt várta. A welcome sablonnak a gyökérútvonalon kívül nem maradt futó forráskódhivatkozása, ezért a stock sablont eltávolítottuk.

A PasswordLinks már a korábbi fázisban is tudott forced_password linket kiadni. A lejárt link képernyőjéről viszont nem volt közvetlen újraigénylési lehetőség. Az eredeti nyilvános kiadás minden password_change_required fiókot meghívásosként kezelt, és az ilyen linkeket minden kéréskor lecserélhette. A normál brokerreset a rövid broker-cooldown után ugyancsak lecserélhette a még használható linket. Ezek nem igényeltek új hitelesítési vagy tokenrendszert, hanem a meglévő közös szolgáltatás célzott bővítését.

## Navigáció

A `/` nevű `home` útvonal az AuthRedirect közös belépési műveletét használja. Az AccountState::entryRoute adja a belépési sorrendet: biztonsági jelszóbeállítás → első jelszóbeállítás → e-mail-igazolás → vezérlőpult. A friss munkamenet érvényességét előtte változatlanul az EnsureActiveSession ellenőrzi; az inaktív, hiányzó vagy visszavont fiók kijelentkeztetést kap. A belépési segéd nem helyettesíti a hozzáférés-ellenőrzést.

Vendég a login oldalra, használható munkamenet a dashboardra kerül. Kijelentkezés után közvetlenül a login jelenik meg „Sikeresen kijelentkeztél.” visszajelzéssel. A logout, session-invalidation, CSRF-regenerálás és remember-me kezelés megmaradt. Az eredeti oldalra visszatérés továbbra is a meglévő, belső URL-t ellenőrző AuthRedirect::intended útján történik. A home nem üzleti olvasási felület, ezért nem képez üzleti projekciós kontextust.

A régi ERR_TOO_MANY_REDIRECTS incidens eredeti okát ez a részfeladat sem bizonyítja.

## Bejelentkezési segítség

A sikertelen login egységes szövege: „A bejelentkezés nem sikerült. Ellenőrizd az e-mail-címedet és a jelszavadat.” Az általános helyreállítási segítség mindig látszik, nem a célfiók állapotától függ. A hivatkozás neve „Elfelejtett jelszó / Hozzáférés helyreállítása”. A lila gombok és mobilon tördelhető műveleti sor megmaradnak; a guest oldal böngészőcíme a saját Készletkezelő márkanevet használja.

A force-reset állapotú fiók a régi jelszóval sem kap új hitelesített hozzáférést. Az aktív és nem forced feltétel az Auth::attempt friss, zárolt adatlekérdezésében szerepel. Fontos Laravel-részlet: a password szót tartalmazó egyszerű credential-kulcsokat a provider eltávolítja a keresési feltételek közül, ezért a password_reset_required feltétel kifejezetten a lekérdezési closure-ben van. Ezt helyes régi jelszóval is teszteljük.

## Egységes nyilvános helyreállítás

A meglévő `/forgot-password` oldal és végpont maradt a belépési pont. Minden megfelelő alakú cím ugyanazt a 302-es választ, ugyanazt a célt és ugyanazt a visszajelzést kapja:

„Ha a megadott e-mail-címhez tartozó fiók jogosult a hozzáférés helyreállítására, elküldjük a szükséges hivatkozást.”

A válasz nem nevezi meg a fiók létezését, szerepkörét, állapotát, tokenrendeltetését vagy levélátadási eredményét. A hibás alakú vagy túl hosszú e-mail mezőhiba, a túl sok kérés 429-es válasz; ezek az inputtól/kerettől, nem a célfiók létezésétől függenek. Nincs végleges automatikus fióktiltás.

A válasz elkészítése előtt nincs célfiók-keresés vagy SMTP. A Laravel `defer` a válasz utáni feldolgozásban indítja a friss fióksor zárolását és a PasswordLinks::requestPublic műveletét. A tokeneket a meglévő PasswordLinks/AccountActions hozza létre, változatlanul commit utáni levélátadással. Nincs tartós job, nyers tokenpayload vagy új outbox. A callback nem írja ki a kivételek potenciálisan titkos tartalmát.

### Rendeltetés választása

| Friss fiókállapot | Kiadás |
|---|---|
| Inaktív vagy nem létező | Nincs hozzáférést adó levél |
| password_reset_required | forced_password; ez elsőbbséget élvez |
| Első jelszó szükséges, igazoltan meghívásos kiadás | invite |
| Használható vagy egyéb, nem forced fiók | Normál Laravel brokerreset |

Új fióknál a meglévő `created` hozzáférési esemény minimális `password_delivery` metaadata őrzi az eredeti link/temporary kiadási módot; nem kellett új adatmező vagy migráció. Régi rekordnál csak korábban ténylegesen kiadott invite műveletből következtetünk meghívásos előzményre, nem a password_change_required flagből önmagában. Explicit temporary metaadat esetén az állapot nem sorolódik automatikusan invite alá. Ismeretlen előzményű fióknál a normál broker az óvatos alapértelmezés, amely nem igazolja az e-mailt.

Az ideiglenes jelszóval kiadott fiók normál resetet kap, amely a saját jelszó beállítását lehetővé teszi, de az e-mailt nem igazolja. A még nem igazolt, egyébként jelszóval rendelkező fiók ugyancsak normál resetet kap; utána a saját e-mail-igazolási folyamata szükséges. A függő új e-mail-címre a nyilvános végpont nem küld linket, a lookup kizárólag a fiók aktuális címe alapján történik. A nyilvános igénylés önmagában nem módosít címet, szerepkört, aktív állapotot, jelszót, hozzáférési verziót vagy sessiont.

A normál reset továbbra sem igazol címet és nem old fel force-resetet. A forced állapot a megfelelő forced_password művelet sikeres beváltásával oldható fel. A 9/E.2.1 adminisztrátori modalja, friss hitelesítése, verzióvédelme, automatikus forced levele és utolsó-admin védelme megmaradt.

## Használható linkek védelme és cooldown

A PasswordLinks a friss user sorzár alatt vizsgálja a megfelelő purpose/current e-mail/access_version/lejárat/consumed állapotot. Ha érvényes és accepted átadási állapotú link van, a nyilvános kérés lejáratig nem cseréli le, és nem küld ugyanabból újabb levelet. A hashből nem próbálunk nyers tokent visszanyerni. A UI általánosan felhívja a figyelmet a korábban kapott levél ellenőrzésére.

Lejárt link után új token készül; a régi token expires_at értéke nem változik. A már beváltott, visszavont, másik címhez vagy elavult verzióhoz kötött token nem éled újra. Failed átadás után alapértelmezetten 60 másodperc, elakadt pending állapot után 300 másodperc várakozás szükséges. Az értékek az account_security.recovery_retry_seconds és recovery_pending_seconds beállításban vannak; a minimum 60 másodperc. Ismeretlen SMTP-kimenetnél a pending helyreállítás szükségszerűen bizonytalan: a már ténylegesen kézbesített, de elakadt állapotrögzítésű régi linket is kiválthatja. A tartós outbox hiánya miatt ezt nem állítjuk tökéletesen kizártnak.

A normál broker kötéseit és a létrehozási időhöz tartozó utolsó átadási eseményt ugyanehhez használjuk. Az explicit adminisztrátori linkküldés megőrzi a korábbi felülírási működését és broker-cooldownját; nem a nyilvános igénylés új TTL-védelmét használja.

## Kéréskorlátozás

A közös named-limiter infrastruktúrában:

- normalizált e-mail HMAC-kulcsa: alapértelmezetten 6 helyreállítási kérés/perc;
- forrás IP HMAC-kulcsa: 60 kérés/perc, így a korábbi 6/IP keret nem szűkíti indokolatlanul a közös vállalati IP-t;
- összesített helyreállítási keret: 300 kérés/perc;
- a normál reset GET és POST a meglévő reset-redeem limiterrel védett; a célhoz kötött token POST-ján a korábbi account-action limiter marad;
- a login korábbi forrás-, pár- és összesített kerete változatlan.

A küszöbök az account_security.limits beállításból állíthatók. Nyers e-mail/IP nem kerül limiterkulcsba. A célcím keretének külső kimerítése rövid ideig korlátozhat új igénylést; nem tiltja a fiókot és nem érvényteleníti a már használható linket. Teljes túlterhelés-védelem és a közös NAT mögötti valós terhelés szerinti hangolás a 9/E.5 része marad.

## Lejárt és érvénytelen hivatkozások

Közös magyar tartalom: „A hivatkozás lejárt vagy érvénytelen”. Lila elsődleges művelet visz az Új hivatkozás igénylése oldalra, külön link a loginra. Nem jelenik meg a régi fiók e-mailje, azonosítója vagy állapota. A GET nem generál, nem fogyaszt és nem hosszabbít tokent.

A normál broker-link GET-kor a meglévő broker tokenExists ellenőrzésére, fiók- és hozzáférésiverzió-kötésre épül. A nem használható link is általános képernyőt kap. A broker GET-ellenőrzés Laravel Timebox minimuma 200 ms; a nagyobb tényleges hash-/adatbázisidőt ez nem rejti el teljesen. A mentéskori zárolt ellenőrzés változatlanul irányadó.

A régi, aláírt verification.verify útvonal érvénytelen vagy lejárt hivatkozásakor is közös magyar tartalom jelenik meg, a meglévő 403-as tiltással; JSON-kérés generikus magyar 403-at kap. A külön e-mail-csere vagy e-mail-igazolás újraindítása megfelelő hitelesített fiókkontextust igényel. A nyilvános helyreállítás ezek helyett nem állít elő e-mail_change vagy verify tokent. A közös hibaoldal ezt röviden jelzi. Meglévő érvényes tokennél a műveleti célhoz illő cím/gomb és a tényleges konfigurációból származó levélbeli lejárat megmarad; alapértelmezésük továbbra is 60 perc.

## Nyilvános válasz és időzítés – tényleges mérés

Az izolált PHP-kiszolgálóval és helyi SMTP-fogadóval végzett kontrollpróba 1000 ms mesterséges SMTP-késleltetést használt. A pusztán defer-re áthelyezett első változatnál: ismert cím 225 ms fejléc / 1511 ms teljes válasz, ismeretlen cím 191 / 210 ms. Tehát az EOF-ra váró kliens továbbra is megkülönböztethette a lassú levelezést.

A generikus redirect ezért pontos Content-Length fejlécet kap. Ugyanezen kontrollpróba a javítás után: ismert cím 214 / 215 ms, ismeretlen cím 183 / 183 ms. A teszt ellenőrzi az azonos státuszt, célt, törzset és helyes, azonos tartalomhosszt. A titkos URL-ek, cookie-k és levélpayload nem kerülnek a kimenetbe.

Ez néhány helyi minta, nem statisztikai bizonyíték állandó időre. Az ismeretlen minta előtt a teszt megvárja az egy munkafolyamatos kiszolgáló korábbi callbackjének befejezését, hogy a két független mintát mérje. A callback továbbra is foglal munkafolyamatot; közös kiszolgálósor, terhelés vagy proxy/compression viselkedése közvetett csatorna maradhat. Éles reverse proxy mögött a válasz kiürítését és tartalomhossz kezelését külön ellenőrizni kell. Azonos szövegből nem következtetünk teljes fiókfelderítés-mentességre. Tartós háttérkézbesítési infrastruktúrát ebben a részfeladatban nem vezettünk be.

## Audit és későbbi kapcsolódások

Új recovery_requested esemény csak tényleges új token kiadásához kötött nyilvános igényléskor készül, source=public_unverified és minimális purpose adattal. Nem hitelesített kérelmezőként jelenik meg, nem a célfiók bizonyított tulajdonosaként. A meglévő kötelező actor_id itt is technikai fiókkontextus; a source és az esemény jelentése különbözteti meg a hitelesített adminisztrátori kezdeményezéstől. A rendszer account_delivery és a sikeres tokenbeváltás saját eseménye külön marad. Történeti auditrekordot nem írtunk át; nyers ismeretlen e-mailt, tokent, jelszót vagy SMTP-payloadot nem naplózunk.

A későbbi incidens- vagy biztonsági zárolásnál a requestPublic friss, zárolt alkalmassági ellenőrzése és a beváltási szolgáltatás lesz a kapcsolódási pont. Az ilyen zárolás nem kezelhető automatikusan forced_password újralinkigénylésként; explicit policy szükséges. MFA, eszközkezelés és incidenskezelés most nem készült.

## Tesztek

A tartós RecoveryNavigationTest a gyökérútvonalat, logoutot, korlátozott/visszavont sessiont, állapotfüggetlen loginhibát, a külön kiadási módokat, jelenlegi és függő e-mailt, érvényes/lejárt linket, sikertelen és elakadt átadást, inputhibákat és többrétegű limitereket ellenőrzi. Az eredeti AccountLifecycle/SecurityUx tesztek megmaradtak, beleértve a 21 PDF-végpont védelmét és az utolsó-admin ellenőrzést.

A tényleges Playwright-folyamat: admin force-reset → SMTP-levél → külön böngészőkontextus kontrollált +61 perces órája → lejárt link → önálló újraigénylés → új forced levél → jelszóbeállítás → sikeres login. A régi token, session és remember-me elutasítása is ellenőrzött. Az alapértelmezett lejáratot nem írtuk át, tényleges 60 perces várakozás nincs.

A MySQL-runner három új versenyt kapott: lejárt forced, invite és normál brokerlink párhuzamos újraigénylése. A két, sorzárral versenyző worker közül pontosan egy hoz létre új linket, és pontosan egy nyilvános igénylési esemény készül. A korábbi hat beváltási/force-reset verseny megmaradt.

| Ellenőrzés | Tényleges eredmény |
|---|---|
| Teljes Laravel / SQLite | **1653 teszt, 22 035 assertion; siker**, 4:05.112. |
| Érintett Playwright, 14 spec egybefüggően | **104/104 sikeres, 6,2 perc**, retry nélkül, trace off |
| Izolált MySQL-regresszió | **570 teszt, 9606 assertion; siker**, 4:22.377; saját adatbázis törölve |
| Token/force-reset/újralink-konkurencia | **9 sikeres valódi MySQL-versenypróba** |
| A/B/C jogosultsági konkurencia | **13 / 6 / 9 sikeres** |
| Külön PDF-szűrés (`--filter Pdf`) | **176 teszt, 4315 assertion; siker**, 2:01.617 |
| Utolsó célzott recovery/adatvédelem/e-mail-igazolás | **28 teszt, 511 assertion; siker** |
| Production build | **Vite 7.3.8, 117 modul; sikeres**, 2,10 másodperc |
| PHP-szintaxis, migrációhash és diffellenőrzés | Sikeres; a meglévő migrációk változatlanok |

A csomagok részben átfednek, eredményeik nem összegezhetők független lefedettségként. A teljes alkalmazásszintű Playwright-csomag nem futott; a kért, érintett csomag futott egybefüggően.

Az első teljes Laravel-futás egyetlen elavult adatvédelmi tesztelvárást talált: az a logmailer beállítására még publikus mezőhibát várt. Az új követelmény szerinti azonos generikus státuszra/célra/visszajelzésre módosult az elvárás. A valódi biztonsági ellenőrzés – nincs levél, nincs reset-token, nincs naplózott hitelesítő URL – megmaradt. Ezt nem tekintjük elsőre hibamentes teljes futásnak; a végleges teljes csomagot újrafuttattuk.

## Érintett fájlok ebben a részfeladatban

- routes/web.php; app/Support/AuthRedirect.php; app/Support/AccountState.php; app/Http/Middleware/BusinessReadContext.php: gyökérútvonal és közös belépési cél.
- app/Http/Controllers/Auth/AuthenticatedSessionController.php; app/Http/Requests/Auth/LoginRequest.php: közvetlen logout-cél, állapotfüggetlen loginhiba és forced login kizárása.
- app/Http/Controllers/Auth/PasswordResetLinkController.php; app/Services/PasswordLinks.php: egységes, válasz utáni friss helyreállítás és a már átadott linkek védelme.
- app/Services/UserAccess.php; app/Models/UserAccessEvent.php: eredeti kiadási mód metaadata és nem hitelesített igénylési esemény.
- app/Providers/AppServiceProvider.php; config/account_security.php; routes/auth.php: védett limiterkulcsok, forrás/összesített keret és cooldown.
- app/Http/Controllers/Auth/NewPasswordController.php; bootstrap/app.php: normál brokerlink olvasási ellenőrzése és a régi aláírt igazolási link általános magyar hibaoldala.
- resources/views/auth/login.blade.php, forgot-password.blade.php, account-action.blade.php, invalid-link.blade.php, invalid-link-content.blade.php; resources/views/layouts/guest.blade.php: magyar navigáció, segítség és közös hibaoldal.
- resources/views/welcome.blade.php: a használaton kívülivé tett alapértelmezett sablon törölve.
- tests/Feature/Auth/RecoveryNavigationTest.php: 19 új tartós regresszió.
- tests/Feature/Auth/AuthenticationTest.php, PasswordResetTest.php, AccountSecurityUxTest.php; tests/Feature/PrivacyAuditTest.php; tests/Feature/ExampleTest.php: az új, ténylegesen elvárt feliratok és navigáció.
- tests/Browser/account-security.spec.js: teljes önálló helyreállítás, mobilos navigáció és SMTP-időzítési kontroll.
- tests/Concurrency/account-actions.php: párhuzamos újralinkigénylések.
- Ez a dokumentum és a kapcsolódó 9/E.2 / 9/E.2.1 dátumozott hivatkozásai.

## Bevezetés és fennmaradó korlátok

Nincs új migráció vagy függőség, a már alkalmazott migrációk változatlanok. Nem történt helyi üzleti adatbázis-módosítás, reset vagy seeding. A .env és Mailpit-konfiguráció változatlan; valódi külső levél nem ment ki. A meglévő helyi SMTP-beállítás használható. Cache-elt telepítésnél a szokásos konfiguráció-/nézetcache-frissítés és friss build szükséges; egyszerű Laragon-fejlesztésnél a friss oldalról teszteld a kijelentkezést és tesztfiókon a helyreállítást.

A defer nem tartós queue: folyamatleálláskor a kérelmet el lehet veszíteni; a generikus visszajelzés nem kézbesítési igazolás. Az accepted SMTP-átadást jelent, nem postaládába érkezést. Pending/failed helyreállításnál a fenti szabályok és az explicit adminisztrátori segítség használhatók. Éles időzítési/terhelési és levélkézbesítési mérés továbbra is szükséges.

A korábbi munkamenet- és üzleti jogosultsági garanciák megmaradtak. A közös tranzakciós üzleti aktorellenőrzés vagy annak állapotszemantikája ebben a részfeladatban nem változott, ezért az általános 244 esetű üzleti konkurenciacsomag ismétlése nem szükséges; az érintett token/újraigénylés és A/B/C csomagok sikeresen lefutottak. A teljes alkalmazásszintű Playwright-zárófuttatás a 9/E.9 része marad.

A 9/E.3 MFA a sikeres záróellenőrzések és kézi smoke próba után elkezdhető; most nem kezdtük el. Nem történt commit, push, merge vagy ágváltás. A korábbi 9/E.1, 9/E.2 és 9/E.2.1 módosítások megmaradtak.


## 2026.12.16. – Kapcsolódó 9/E.2.3 fejlesztés

A közös jelszópolicy, helyi tiltólista, jelszómezők és e-mailes kezdeményezési kontextusok: [9/E.2.3 dokumentáció](9-e-2-3-jelszopolicy-es-fiokbiztonsagi-ux.md). A fenti tesztadatok az eredeti szakasz történeti eredményei.
