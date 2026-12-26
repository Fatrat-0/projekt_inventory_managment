# 9/E.2 – Fiókaktiválás és jelszóbiztonság

> A jelszó- és fiókbiztonsági események központi session-invalidálását a [9/E.4.1](9-e-4-1-munkamenet-architektura-es-visszavonas.md) egészíti ki. A remember-me funkció megszűnt; a régi tokenek érvénytelenítéséhez külön, dokumentált migráció szükséges. Az itt szereplő korábbi eredmények történeti adatok.

Fejlesztési ág: `feature/adatvedelmi-es-biztonsagi-velegesites`. Kiindulás: `a005f43820ff3556c0cd788ce1db8ccfb4e5532f`, 2026-12-15. A 9/E.1 eredeti auditját változatlanul megőriztük. Ez a dokumentum a megvalósítás és az ellenőrzés naplója; a sikeres tesztek mellett is külön, ellenőrzött élesítési eljárás szükséges.

## Hatókör és auditkapcsolat

- E01: közös fiókállapot-ellenőrzés, igazolatlan e-mail üzleti hozzáférésének tiltása, szabályozott átmenet.
- E02: Vite 7.3.7 → **7.3.8**, pontos verzióra rögzítve. Csak a Vite csomag változott, nincs főverzióváltás vagy általános npm-frissítés. A `vite.config.js` nem köt külső interfészre, a dev parancs továbbra is egyszerű `vite`. A hálózati futási kitettség ettől még üzemeltetési ellenőrzés. [Kiadói advisory](https://github.com/vitejs/vite/security/advisories/GHSA-p4f5-76q4-ffq7).
- E12: közös, legalább 15 karakteres új jelszó; hosszú Unicode-jelmondat csonkolásmentes hash-elése.
- E05: célonként külön authlimitek és login forráskeret. A teljes költséges-végponti/Redis/PDF-szemafor és hálózati védelem továbbra is E.5.

Készletkönyvelési szabály, raktári szerepkör, foglalás, fuvarozás és UUID-idempotencia nem kap új jelentést. A közös friss aktorellenőrzés további authfeltételeket vizsgál. MFA, eszközkezelő vagy Biztonsági központ nem készült.

## Adatmodell és fiókéletciklus

Három új migráció, helyi üzleti adatbázison **nem alkalmazva**:

1. `2026_12_15_000001_add_account_lifecycle_state`: `email_verification_required`, `password_reset_required`. Új rekordnál az e-mail igazolása szükséges. A már meglévő, nem jelszóbeállításra váró rekordok átmeneti besorolást kapnak; a régi pending fiókok sem kapnak kivételt, de az `email_verified_at` nem változik meg.
2. `2026_12_15_000002_create_account_actions`: fiókhoz, célhoz, e-mailhez és hozzáférési verzióhoz kötött, egyszer használatos műveletek, lejárat, beváltás és átadási állapot. SHA-256 tokenhash, nincs nyers token oszlop vagy teljes levélpayload.
3. `2026_12_15_000003_bind_password_tokens_to_accounts`: a meglévő brokerrekordok fiókazonosító- és hozzáférésiverzió-kötése. Régi, kötés nélküli resetlinkhez új linket kell kérni; az endpoint működik tovább. Az e-mail-cím későbbi újrakiosztása nem adhat hozzáférést régi tokennel az új tulajdonosnak.

Az adminisztratív inaktiválás, első jelszóbeállítás, biztonsági force-reset, e-mail-igazolás és sessionverzió külön állapot. A feloldás sorrendje: érvénytelen/inaktív session kizárása → force-reset → első jelszó → e-mail → üzleti hozzáférés. A függő e-mail-csere nem veszi el önmagában a régi, igazolt címet.

Az `AccountState` közös számítását a session middleware, a `verified` alias, az adminhasználhatóság és a friss tranzakciós aktor ellenőrzése használja. Az authhoz szükséges szűk végpontok nem készítenek üzleti olvasási projekciót. Nem megfelelő állapotban a HTML biztonságos autholdalra jut, JSON 403-at kap, a PDF sem szolgáltat üzleti adatot. A kötelező e-mailállapotot nem pusztán a gombok rejtése biztosítja.

## Aktiválás és tokenek

Új fiókot továbbra is admin hoz létre. E-mailes kiadáskor `invite` célú hivatkozás készül. A jelszóbeállítás és az aktuális célzott postafiók igazolása egyetlen beváltásban történik; nincs második redundáns levél. Ideiglenes jelszónál az első jelszócsere kötelező, de az nem igazolja az e-mail-címet.

Az `AccountActions` céljai: `invite`, `forced_password`, `verify`, `email_change`. A normál reset a Laravel broker szolgáltatása marad. A normál brokerreset **nem** jelöli hitelesítettnek az e-mailt, és nem oldja fel a biztonsági force-resetet.

A műveleti token 64 véletlen karakter, csak hash-e tárolódik; 60 percig él. A GET csak megjelenít, így levélszűrő nem fogyasztja el a jelszóbeállító tokent. A POST zárolt, friss fiókot és műveleti rekordot vizsgál. Beváltáskor a hozzáférési verzió módosul, a korábbi remember-me és resettokenek, illetve a régi műveleti linkek használhatatlanná válnak. Újraküldés ugyanazon cél korábbi nyitott linkjét érvényteleníti.

A fiók-, cél- és aktuális e-mail-kötés nem helyettesíthető kizárólag e-mail-címes kereséssel. A lejárat, inaktiválás, hozzáférésváltozás és egyszeri felhasználás szerveroldali feltétel. Az állvány-, készlet- vagy mozgástáblákhoz nem készül párhuzamos nyilvántartás.

## Jelszósegítség és force-reset

A segítségnyújtási linkküldés megmaradt: használható fiókot önmagában nem tilt le. Aktiválásra váró fióknál aktiváló, force-resetnél célhoz kötött biztonsági, normál esetben brokerreset linket ad. A sikeres jelszóbeállítás vonja vissza a korábbi hozzáféréseket.

A külön `users.force-password` adminművelet friss jelszómegerősítést, verziót és strukturált indokot kér. A korábbi hozzáférés azonnal visszavonódik, és a régi jelszó nem oldja fel a kötelező állapotot. A levél átadási hibája nem görgeti vissza a biztonsági intézkedést. A felületen a következmények a véglegesítés előtt olvashatók.

Használható admin: aktív, nincs kötelező jelszó-/force-reset állapot, és megfelel az aktuális e-mail-policynek. A normál adminműveletek továbbra is az adminrekordokon közös sorrendben zárolnak, így nem inaktiválhatják, fokozhatják le vagy force-resetelhetik az utolsó használható admint. A kompromittált utolsó admin sürgős lezárása külön infrastruktúra-üzemeltetői eljárás: hálózati hozzáférés korlátozása, hitelesítők és hozzáférési verzió/remember kontrollált visszavonása, ellenőrzött új admin és valódi mailbox-igazolás. Nincs webes bypass. A CLI-bootstrap nem állítja automatikusan igazoltnak az e-mailt.

## Függő e-mail-csere

A régi cím a véglegesítésig megmarad bejelentkezési címnek. Profilból az aktuális jelszó, adminfelületről a meglévő adminellenőrzés szükséges. Az új cím célhoz kötött, lejáró hivatkozást kap; a profilban a függő cím látható és visszavonható. Újabb kérés felváltja a korábbi függő kérést.

A beváltás friss zárolás mellett ellenőrzi az egyediséget, új címet és friss igazolási időpontot ment, majd visszavonja a korábbi sessionöket és tokeneket. A régi igazolás nem másolódik át automatikusan. Minden érték escape-elve jelenik meg. A régi címre külön biztonsági értesítés jelenleg nem része a megoldásnak; ez dokumentált további hardening, nem a címbirtoklás helyettesítője.

## Jelszópolicy és hash-kompatibilitás

Az új jelszó 15–1024 karakter; szóköz és Unicode használható. Nincs kötelező mesterséges karakterosztály vagy időszakos csere. A policy a létrehozás, első jelszó, saját csere, reset, force-reset/aktiválás és CLI számára közös. A korábbi rövidebb jelszóval továbbra is be lehet lépni; a hosszfeltétel az új jelszóra vonatkozik. Külső kompromittáltjelszó-szolgáltatás nem került be. Gyakori jelszavak helyi tiltólistája későbbi döntés.

Bcrypt 72 bájtnál csonkolhat, ezért az új alap **Argon2id**. A helyi PHP támogatását ellenőriztük. A régi bcrypt-hashek ellenőrizhetők, sikeres login után a framework újrahash-elheti őket. Nem történt tömeges jelszóhash-migráció. A `config/hashing.php` tudatosan Argon2id-t választ az új jelszavakhoz; a korábbi `HASH_DRIVER` önmagában nem kapcsolja vissza az új jelszavakat bcryptre.

A telepítési PHP-n a `password_algos()` eredményében szerepeljen az `argon2id`; enélkül ez a verzió nem telepíthető.

Alap Argon-költség: 65536 KiB, 3 kör, 1 szál, környezettel hangolható. Ez párhuzamos loginoknál jelentős memória/CPU; staging mérése és worker-/authlimit szükséges. A tesztkonfiguráció gyorsabb paraméterei kizárólag tesztelésre valók, nem éles ajánlások. Algoritmus-rollback előtt a már létrejött Argon-hashek kompatibilitását meg kell őrizni; vak bcrypt-visszaállítás kizáródást okozhat.

## Authlimitek, URL-ek és naplózás

Névvel elkülönített keretek: resetkérés 6/perc, resetbeváltás 12, verification küldés/beváltás 6/6, jelszómegerősítés és csere 12/12, adminlink és force-reset 6/6, műveleti token 12, profilváltozás 20. A login forráskeret 120/perc, az összesített authkeret 1000/perc; a név szerinti keretek az `account_security.limits`, a globális keret az `account_security.login_global` konfigurációval hangolhatók. a meglévő 5 hibás email+IP kísérlet/perc megmarad, kulcsa HMAC-elt. A külön célnevek megakadályozzák a független authkeretek véletlen összevonását. Nincs tartós, támadó által fenntartható fiókletiltás.

A tokenes oldalak private/no-store és no-referrer védelmet kapnak. `AuthOrigin` csak konfigurált origint használ; productionban HTTPS szükséges. `AuthRedirect` az intended címet biztonságos belső útvonallá szűkíti; Host/proxy input nem lehet levélcél. A korábbi APP_URL-eltérés nem bizonyítja az eredeti ERR_TOO_MANY_REDIRECTS okát, és az eredeti incidenst nem minősítjük javítottnak.

Az új események a meglévő `UserAccessEvent` mechanizmusban jelennek meg: aktiválás, célzott igazolás, e-mail-csere, force-reset és átadási állapot. A későbbi E.6 szerződés alapja: típus, szerveridő, aktor/cél és minimális kimenet; nincs jelszó, hash, bearer token, session ID, teljes auth-URL vagy levéltartalom.

## Levélküldés és hiba

A token és állapot a tranzakcióban készül, a hálózati levélküldés `afterCommit` után történik. Rollbackhez nem küldünk levelet; a SMTP nem tartja a fiókzárat. A titkos URL nem kerül queue-/failed-job payloadba, mert a küldés szinkron, commit utáni. A hibát minimális `failed` átadási állapot jelzi; a transport kivételének teljes szövegét nem naplózzuk. Az `accepted` csak azt jelenti, hogy a levelező átvette, nem felhasználói kézbesítési igazolás.

Nincs tartós outbox vagy automatikus háttér-retry. Commit és küldés közötti folyamatleálláskor `pending` maradhat; az adminnak ellenőriznie és újra kell küldenie. A későbbi üzemeltetési megoldás kezelheti az elakadt állapotot. A log transport authlevélre továbbra sem használható. A publikus forgot-password válasz fióklétezést és kézbesítési részletet nem árul el.

## Kézi Laragon-átállás – nem futtatva automatikusan

1. Készíts mentést, ellenőrizd a helyreállítás módját, és őrizd meg az alkalmazáskulcsot biztonságosan. A mentés nem helyettesíti a kipróbált restore-t.
2. Ellenőrizd az ágat és a változásokat, majd `php artisan migrate:status`. A három új migráció előtt az új kódot még ne használd üzleti munkára.
3. Jóváhagyott helyi karbantartási ablakban (szükség esetén `php artisan down`, a végén `php artisan up`) futtasd: `php artisan migrate`. Ez a felhasználó külön lépése, nem történt meg a fejlesztés során.
4. A titokmentes runtime-ellenőrzésben a helyi APP_URL originje `http://localhost`, miközben a használt vhost `http://inventory-app.test/`. A levél jó céljához a saját `.env` fájlodban állítsd az `APP_URL=http://inventory-app.test` értéket; productionban a tényleges HTTPS-origint használd. Ezt nem írtuk át, és nem állítjuk, hogy ez volt a régi átirányítási incidens oka. Állíts be helyi teszt-SMTP-t a saját levelezőprogramod által megadott hosttal/porttal. Példa mezők: `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=<teszt-SMTP-port>`, valamint a tesztszervernek megfelelő hitelesítés és feladó. A `.env` fájlt a fejlesztés nem írta át, levelezőszervert nem telepítettünk.
5. A konfigurációt ellenőrizd; ha korábban cache-elted, a saját környezeteden futtasd a `php artisan config:clear` parancsot. Tényleges tesztpostafiókban nyisd meg az egyszer használatos linket, és bizonyítsd a működő beállítást. Ne logmailerben keresd a bearer URL-t.
6. Átmeneti módban jelentkezz be meglévő adminnal, igazold annak saját címét valódi tesztkézbesítéssel, és biztosíts külön helyreállítási hozzáférést. Ne jelöld tömegesen igazoltnak a rekordokat.
7. Vizsgáld felül a meglévő fiókokat. A `ACCOUNT_EMAIL_POLICY=transition` csak a migrációnál már létező, nem pending, explicit grandfathered fiókoknak átmeneti kompatibilitás; új, igazolatlan fióknak nem kivétel. Productionban a közös ellenőrzés mindig kötelező, az átmenet nem production bypass.
8. Futtasd a csak olvasó `php artisan inventory:auth-readiness` ellenőrzést; éles előkészítéshez `--production` is szükséges. A parancs nem küld levelet, a kézbesítést és a helyreállítási tervet külön kell igazolni. Csak ezek után válts `ACCOUNT_EMAIL_POLICY=required` módra.
9. Smoke: meglévő és új fiók, első jelszó, igazolatlan e-mail, saját profil, adminadatlap, üzleti JSON és PDF, kijelentkezés és újrabelépés. Friss, hibamentes build és a dokumentált teszteredmények szükségesek.
10. Rollbackkor az új sémát őrizd meg, és csak ellenőrzött kompatibilis alkalmazáskódra térj vissza. A force-reset flaget, hozzáférési verziót vagy beváltott tokeneket ne állítsd vissza régi mentésből. A migrációk éles `down()` útja szándékosan megállítja a vak authállapot-törlést. Az átmeneti policy nem adhat vissza hozzáférést kompromittált fióknak.

A demó-seeder kizárólag az újonnan létrejövő, fiktív bemutatófiókokhoz ad igazolt demóállapotot. Meglévő fiók igazolását, jelszavát vagy készletét nem írja felül. A seeder a helyi Laragon-adatbázison nem futott.

## Ellenőrzési napló

- Vite production build: sikeres, 7.3.8; 117 feldolgozott modul. Közben ugyanazon buildet használó Playwright nem futott.
- Első authkör után a jelszópolicyhez tartozó tesztadatok hosszát javítottuk; az elvárt működést nem lazítottuk.
- Célzott auth: 40 teszt, 183 assertion sikeres; kibővített auth/profil/felhasználó/jogosultság/demó/render csomag: 87 teszt, 1116 assertion sikeres.
- Tényleges MySQL-párhuzamosság: invite, verify és email_change esetén a két kérésből pontosan egy beváltás sikeres, a másik elutasított. A saját ideiglenes adatbázis és tokenes segédfájlok törlődnek.
- Az első teljes Laravel-futás regressziókat talált; nem tekintjük sikeres végellenőrzésnek. A szélesebb futások aktuális eredményeit a záráskor külön rögzítjük.

## Nyitott korlátok

Az E01 és E12 fejlesztői megvalósítása és regressziós ellenőrzése elkészült. A tényleges helyi/éles policyátállás külön kézi lépés, nem történt meg automatikusan. A célzott siker nem teljes alkalmazásszintű minősítés. Az E05 csak auth-részfeladat, MFA/eszközkezelés/E.6 nem része ennek a szakasznak. Teljes éles levélkézbesítés, proxylog-redakció, helyi retention, backup/restore és valós terhelési mérések nem bizonyítottak a fejlesztői automatizált tesztekkel.


## Végleges záróeredmények

| Ellenőrzés | Tényleges eredmény |
|---|---|
| Teljes Laravel / SQLite | **1624 teszt, 21 666 assertion; siker**, 3:50.854 |
| Teljes meglévő izolált MySQL-regresszió | **570 teszt, 9606 assertion; siker**, 4:11.414; saját adatbázis törölve |
| Érintett Playwright | **217/217, 27 spec, 11,7 perc**, retry nélkül |
| Utolsó űrlap/profil/fiók ellenőrzés | **13/13, 3 spec, 1 perc**; ezek részben átfednek a 217 esettel |
| Külön PDF-szűrés (`--filter Pdf`) | **176 teszt, 4315 assertion; siker**, 1:43.458 |
| Meglévő üzleti konkurencia | **244 MySQL-ellenőrzés sikeres** |
| A/B/C jogosultsági konkurencia | **13 / 6 / 9 sikeres**; A a korábbi 10 mellé 3 valódi force-reset/könyvelési versenyt kapott |
| Készlet/PDF/partner-pillanatképek | **9 sikeres MySQL-ellenőrzés** |
| Új token/force-reset konkurencia | **5 sikeres valódi MySQL-verseny**: invite, verify, email_change, force-reset kontra tokenbeváltás, normál Laravel reset-token párhuzamos beváltása |
| Production build | **Vite 7.3.8, sikeres**; nem futott böngészőteszttel párhuzamos build |
| PHP-szintaxis és diff | A módosított PHP-fájlok lintje és `git diff --check` sikeres |

A PDF 176-os értéke a most használt, tágabb `Pdf` szűrés eredménye; nem azt jelenti, hogy 26 új PDF-tesztet adtunk a korábbi 150-hez. A teljes Laravel és a MySQL-szűrés PDF-esetei részben átfednek a külön futással. A számokat nem adjuk össze független lefedettségként.

A teljes, történetileg 531 esetet tartalmazó alkalmazásszintű Playwright-csomag **nem futott most teljes egészében**. A közös hitelesítési, fiók-, hozzáférési, profil-, navigációs, közös lista-, diagram-, tervrajz- és PDF-folyamatok széles csomagja futott; a teljes végső alkalmazásellenőrzés E.9-ben marad.

A korai hibák és javításuk:

- A kötelező jelszóhossz miatt az új jelszót beállító régi tesztadatokat frissítettük; a régi jelszóval történő belépés továbbra is tesztelt és megmaradt.
- A demó- és böngészőfixture-ök újonnan létrejövő, fiktív felhasználóinak authállapotát explicit rögzítettük. Meglévő valós rekord nem kapott automatikus igazolást.
- Az adatlapon egy rövidített Blade `@php(...)` új sorát blokkos alakra javítottuk; külön renderelési regresszió védi.
- A jogosultsági katalógus új force-reset sora 68 összes és 204 globális részletsort jelent. Az elvárás változását az új művelet tényleges jelenléte is ellenőrzi.
- Egy korai MySQL-futás 600 másodpercnél megállt az átmenetileg használt teljes sémát újraépítő tesztéletciklussal. A Laravel saját `RefreshDatabase` teszttranzakció-kezelését állítottuk vissza, amely támogatja a belső tranzakciók after-commit callbackjeit. Az eredeti timeout nem nőtt; a végső 570 eset sikerült.
- A hibás alakú, az e-mail-igazoláshoz nem szükséges password mező nem okozhat TypeErrort; figyelmen kívül marad, és a régi jelszóhash nem változik.
- Az átmeneti migráció nem ad kivételt a már korábban is jelszóbeállításra váró rekordoknak; külön adatmegőrzési regresszió ellenőrzi.

A Windows-folyamatok/figyelő portok olvasási ellenőrzésekor nem volt a projekthez azonosítható futó Vite-folyamat, és `public/hot` sem létezett. Ez a vizsgálati pillanat eredménye, nem más projektek vagy jövőbeli indítások hálózati tanúsítása. Exploit nem történt.

## Nyitott üzemeltetési korlátok és következő szakasz

E02 lezárható a rögzített függőségre. E01 és E12 kód- és tesztoldalon kezelve; a kötelező policy éles bekapcsolásához a kézi bevezetési kapuk még szükségesek. E05 csak auth-része készült el, nem teljes DDoS- vagy költséges-végponti védelem. A globális log/proxy-redakció, adatmegőrzés és lejárt műveleti rekordok takarítása továbbra is E.6–E.8 feladat. A token lejárata önmagában nem törli a cél-e-mailt hordozó rekordot.

A régi címre külön biztonsági értesítés, tartós kézbesítési outbox/automatikus retry és éles Argon-terhelésmérés nem készült. SMTP-átvétel nem kézbesítési bizonyíték. Az utolsó admin vészhelyzeti lezárása infrastruktúra-üzemeltetői feladat, nem általános webes kivétel. Algoritmus-/kódrollback nem hagyhatja figyelmen kívül a force-reset flaget és a már létrejött Argon-hasheket.

A következő fejlesztés **9/E.3 MFA**, a közös fiókállapothoz és a meglévő hozzáférési verziózáshoz kapcsolva. E.3-at ebben a feladatban nem kezdtük el. Előbb a jelenlegi változások áttekintése és a dokumentált helyi bevezetési eljárás szükséges; nem történt commit, push, merge vagy ágváltás.

## Eseményszerződés az E.6 számára

A meglévő tárolás marad: `action` az eseménytípus, `user_id` a célfiók, `actor_id` az aktor/igazolt fiókművelet kapcsolata, `occurred_at` a szerveridő, `changes` kizárólag engedélyezett minimális kontextus. A kézbesítési esemény kimenete `changes.status = accepted/failed`; a küldésre váró állapot az `account_actions.delivery = pending` mezőben szerepel, a biztonsági művelet oka strukturált kód. A kézbesítési esemény rendszereredetű, nem munkavállalói teljesítményadat. A későbbi adapternek a rendszer- és névtelen aktor szemantikáját külön is rendeznie kell; nem készítettünk második auditinfrastruktúrát.

## Érintett fájlok

A sok böngészőspec-változás fő oka a közös bejelentkezési feliratok magyarítása és a hozzájuk tartozó szelektorok pontos frissítése; nem új üzleti elvárások vagy lazított timeout/retry. A korábban már meglévő, még nem commitolt E.1 auditfájl megmaradt, nem ennek a fázisnak új változtatása.

- `app/Http/Controllers/Auth/AccountActionController.php`
- `app/Http/Controllers/Auth/AuthenticatedSessionController.php`
- `app/Http/Controllers/Auth/CancelEmailChangeController.php`
- `app/Http/Controllers/Auth/ConfirmablePasswordController.php`
- `app/Http/Controllers/Auth/EmailVerificationNotificationController.php`
- `app/Http/Controllers/Auth/EmailVerificationPromptController.php`
- `app/Http/Controllers/Auth/NewPasswordController.php`
- `app/Http/Controllers/Auth/PasswordController.php`
- `app/Http/Controllers/Auth/PasswordResetLinkController.php`
- `app/Http/Controllers/Auth/VerifyEmailController.php`
- `app/Http/Controllers/ProfileController.php`
- `app/Http/Controllers/UserController.php`
- `app/Http/Middleware/BusinessReadContext.php`
- `app/Http/Middleware/EnsureAccountVerified.php`
- `app/Http/Middleware/EnsureActiveSession.php`
- `app/Http/Middleware/RequireRecentAccountPassword.php`
- `app/Http/Requests/Auth/LoginRequest.php`
- `app/Models/User.php`
- `app/Models/UserAccessEvent.php`
- `app/Notifications/AccountActionLink.php`
- `app/Providers/AppServiceProvider.php`
- `app/Services/AccountActions.php`
- `app/Services/PasswordLinks.php`
- `app/Services/TransferWorkflowOperations.php`
- `app/Services/UserAccess.php`
- `app/Support/AccountState.php`
- `app/Support/AuthOrigin.php`
- `app/Support/AuthRedirect.php`
- `app/Support/RoleReference.php`
- `bootstrap/app.php`
- `config/account_security.php`
- `config/auth.php`
- `config/hashing.php`
- `database/migrations/2026_12_15_000001_add_account_lifecycle_state.php`
- `database/migrations/2026_12_15_000002_create_account_actions.php`
- `database/migrations/2026_12_15_000003_bind_password_tokens_to_accounts.php`
- `database/seeders/DatabaseSeeder.php`
- `docs/9-e-2-fiokaktivalas-es-jelszobiztonsag.md`
- `docs/felhasznaloi-hozzaferes.md`
- `docs/munkamenet-es-atiranyitasi-regresszio.md`
- `docs/szerepkorok-es-jogosultsagi-matrix.md`
- `package-lock.json`
- `package.json`
- `phpunit.xml`
- `resources/views/auth/account-action.blade.php`
- `resources/views/auth/confirm-password.blade.php`
- `resources/views/auth/login.blade.php`
- `resources/views/auth/verify-email.blade.php`
- `resources/views/profile/edit.blade.php`
- `resources/views/users/show.blade.php`
- `resources/views/users/status.blade.php`
- `routes/auth.php`
- `routes/console.php`
- `routes/web.php`
- `tests/Browser/access-overview-fixture.php`
- `tests/Browser/access-overview.spec.js`
- `tests/Browser/account-lifecycle-fixture.php`
- `tests/Browser/auth-session.spec.js`
- `tests/Browser/business-read-authorization.spec.js`
- `tests/Browser/business-write-authorization.spec.js`
- `tests/Browser/categories.spec.js`
- `tests/Browser/category-statistics.spec.js`
- `tests/Browser/column-first-paint.spec.js`
- `tests/Browser/column-help-lifecycle.spec.js`
- `tests/Browser/compact-layout.spec.js`
- `tests/Browser/context-help.spec.js`
- `tests/Browser/dashboard-drag.spec.js`
- `tests/Browser/dashboard-layout.spec.js`
- `tests/Browser/dashboard-replenishment.spec.js`
- `tests/Browser/dashboard.spec.js`
- `tests/Browser/form-dialog-ux.spec.js`
- `tests/Browser/in-out-availability.spec.js`
- `tests/Browser/inventory-metrics.spec.js`
- `tests/Browser/leadership-catalog.spec.js`
- `tests/Browser/listing-column-position.spec.js`
- `tests/Browser/listing-columns.spec.js`
- `tests/Browser/listing-standard.spec.js`
- `tests/Browser/listing-views.spec.js`
- `tests/Browser/logistics-search.spec.js`
- `tests/Browser/logistics.spec.js`
- `tests/Browser/manual-issue.spec.js`
- `tests/Browser/manual-receipt.spec.js`
- `tests/Browser/master-data-concurrency.spec.js`
- `tests/Browser/master-list-ux.spec.js`
- `tests/Browser/module-list-sorting.spec.js`
- `tests/Browser/module-navigation-pdf.spec.js`
- `tests/Browser/movement-returns.spec.js`
- `tests/Browser/movements.spec.js`
- `tests/Browser/navigation.spec.js`
- `tests/Browser/partner-analysis-fixture.php`
- `tests/Browser/partner-analysis-pdf.spec.js`
- `tests/Browser/partner-analysis.spec.js`
- `tests/Browser/partner-movements.spec.js`
- `tests/Browser/partners.spec.js`
- `tests/Browser/pdf-preview-layout.spec.js`
- `tests/Browser/pdf-reports.spec.js`
- `tests/Browser/product-analysis-pdf.spec.js`
- `tests/Browser/product-analysis.spec.js`
- `tests/Browser/quality-queue.spec.js`
- `tests/Browser/responsive-topbar.spec.js`
- `tests/Browser/return-quality.spec.js`
- `tests/Browser/role-overview.spec.js`
- `tests/Browser/session-restoration.spec.js`
- `tests/Browser/shipment-dispatch-workspace.spec.js`
- `tests/Browser/shipment-planning.spec.js`
- `tests/Browser/shipments.spec.js`
- `tests/Browser/stock-analysis-fixture.php`
- `tests/Browser/stock-analysis-pdf.spec.js`
- `tests/Browser/stock-analysis.spec.js`
- `tests/Browser/stock-views.spec.js`
- `tests/Browser/stock.spec.js`
- `tests/Browser/topbar-geometry.spec.js`
- `tests/Browser/transfer-intents.spec.js`
- `tests/Browser/transfer-list-search.spec.js`
- `tests/Browser/transfer-packaging.spec.js`
- `tests/Browser/transfer-picking.spec.js`
- `tests/Browser/transfer-putaway.spec.js`
- `tests/Browser/transfers.spec.js`
- `tests/Browser/user-access.spec.js`
- `tests/Browser/user-management.spec.js`
- `tests/Browser/user-module-fixture.php`
- `tests/Browser/user-module-polish.spec.js`
- `tests/Browser/user-module-usability.spec.js`
- `tests/Browser/warehouse-capacity.spec.js`
- `tests/Browser/warehouse-details.spec.js`
- `tests/Browser/warehouse-floor-plan.spec.js`
- `tests/Browser/warehouse-load-check.spec.js`
- `tests/Browser/warehouse-pdf.spec.js`
- `tests/Browser/warehouse-picking-pages.spec.js`
- `tests/Browser/warehouse-receiving-putaway.spec.js`
- `tests/Browser/warehouse-relocation.spec.js`
- `tests/Browser/warehouse-statistics.spec.js`
- `tests/Browser/warehouse-workspace-ux.spec.js`
- `tests/Browser/warehouses.spec.js`
- `tests/Browser/workspace.spec.js`
- `tests/Concurrency/account-actions.php`
- `tests/Concurrency/business-writes.php`
- `tests/Feature/Auth/AccountLifecycleTest.php`
- `tests/Feature/Auth/PasswordResetTest.php`
- `tests/Feature/Auth/PasswordUpdateTest.php`
- `tests/Feature/Auth/SessionRestorationTest.php`
- `tests/Feature/LeadershipCatalogAuthorizationTest.php`
- `tests/Feature/NavigationPdfPresentationTest.php`
- `tests/Feature/PrivacyAuditTest.php`
- `tests/Feature/ProfileTest.php`
- `tests/Feature/UserManagementTest.php`
- `tests/Feature/UserModulePresentationTest.php`


## 2026.12.16. – Kapcsolódó 9/E.2.1 javítás

A jelszómegerősítés után újraindítást igénylő force-reset folyamat egy közös megerősítő ablakot kapott. A részletes hibabizonyítás, állapotjelzések, saját biztonsági levelek és az új ellenőrzések: [9/E.2.1 dokumentáció](9-e-2-1-fiokbiztonsagi-regresszio-es-ux.md). A fenti E.2 tesztszámok az eredeti szakasz történeti eredményei.


## 2026.12.16. – Kapcsolódó 9/E.2.2 fejlesztés

A gyökérútvonal, a kijelentkezés és az önálló hozzáférés-helyreállítás továbbfejlesztése: [9/E.2.2 dokumentáció](9-e-2-2-hozzaferes-helyreallitasa-es-auth-navigacio.md). A fenti teszteredmények az eredeti szakasz történeti eredményei.


## 2026.12.16. – Kapcsolódó 9/E.2.3 fejlesztés

A közös jelszópolicy, helyi tiltólista, jelszómezők és e-mailes kezdeményezési kontextusok: [9/E.2.3 dokumentáció](9-e-2-3-jelszopolicy-es-fiokbiztonsagi-ux.md). A fenti tesztadatok az eredeti szakasz történeti eredményei.

## 2026.12.17. – Kapcsolódó 9/E.3 MFA

A TOTP, helyreállítási kódok, korlátozott belépés, policy és adminhelyreállítás a meglévő fiókállapotokra és access-verzióra épül: [9/E.3 dokumentáció](9-e-3-tobbtenyezos-hitelesites.md). A jelszóreset önmagában nem törli az MFA-t, a remember-cookie nem helyettesíti a tényezőket. A kötelező policy alapból kikapcsolt; a tényleges helyi adatbázison az új migráció nem futott. A fenti eredmények történeti adatok maradnak, az MFA végső eredményei külön dokumentumban szerepelnek.
