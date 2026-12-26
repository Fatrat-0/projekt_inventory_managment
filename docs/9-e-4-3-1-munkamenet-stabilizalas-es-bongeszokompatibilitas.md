# 9/E.4.3.1 – Munkamenet-stabilizálás és böngészőkompatibilitás

## Végleges dokumentációs lezárás és Git-mérföldkő – 2026.12.26.

**Minősítés: a szakasz commitolásra előkészített a vizsgált hatókörben.** Az implementáció, a korábban dokumentált célzott tesztkörök és a jelen feladat §6 szerinti felhasználói manuális elfogadás összhangban vannak. A mostani célzott kód/teszt/Git-diff összevetés nem azonosított új lezárást akadályozó problémát. Ez nem új teljes kódaudit, nem teljes alkalmazásos regresszió, nem éles kiadási minősítés. **Nem történt commit, push vagy merge; Git-lezárás még nincs.**

Ez a fejezet az aktuális átadás. Az alább megőrzött korábbi „manuális elfogadás még hátravan”, „a jelen szakasz irányadó” és részeredmény-mondatok történeti állapotok; a most kifejezetten megerősített kézi pontok tekintetében ez a lezárás felülírja őket. A köztes sikertelen futások és a WebKit-diagnosztika továbbra is bizonyítéktörténet, nem töröltük vagy írtuk át őket.

### Végső megvalósítási és tesztkód-egyezés

A kódot és a teszteket kizárólag olvastuk; az alábbiak statikus megfeleltetések, nem most újrafuttatott működési próbák.

| Ellenőrzött terület | Meglévő megoldás / releváns bizonyíték |
|---|---|
| Szerveroldali határ, idle és abszolút lejárat | SessionTimeouts::deadlines/expiredReason és SessionRegistry::timeoutState/assertCurrent; a controller külön olvasási status és aktivitási POST. A kliens nem dönt jogosultságról. SessionTimeoutTest és SessionTimeoutPresentationTest. |
| Három figyelmeztetési mód | session-timeout.js timeoutView: idle, overlap, absolute; canRenew és effective szerverállapotból. A timeout Blade módonként a megfelelő gombokat/számlálókat mutatja. |
| Folytatás kontra Vissza a munkához | extend → explicit aktivitási POST; acknowledge csak nyugtázás, tárolt UI-állapot/jelzés, nincs automatikus POST. Abszolút határ nem indul újra. JS-unit és finalization.spec. |
| Kompakt abszolút visszaszámláló | data-timeout-absolute és ack-állapot; a modal nyugtázása után kompakt jelzés marad. |
| Több fül és életciklus | scope-hoz kötött BroadcastChannel/storage jel, Web Locks/lease; másik fül eseménye szerverolvasást kér, nem önálló hosszabbítás. pagehide/pageshow/visibility/focus, destroy és sorszámvédelem megmarad. |
| Hálózati hiba és késői válasz | AbortController, kérésazonosító, 8 s timeout; bizonytalan eredmény, ellenőrző GET, nincs automatikus POST-replay. finally csak aktuális kérés busy állapotát oldja. Loading-layout/JS-unit regressziók. |
| Mentetlen űrlap és lemondott kijelentkezés | Users közös létrehozó/szerkesztő űrlap :data-form-dirty kötése és form-state meglévő dirty-jelzése; prepareLogout natív megerősítés lemondásakor preventDefault. Nincs új draft-adatbázis vagy automatikus mentés. |
| Fókusz hiba/ellenőrzés/újranyitás után | focusAvailableAction sorszám/open/busy/ended/leaving/suspended védelemmel; tudatos másik fókuszt megőriz, aktuális engedélyezett műveletre áll, preventScroll + szükséges nearest görgetés. Normál GET nem lop fókuszt. |
| Spinner és beragadt busy elleni védelem | A folytatásgomb egycellás gridjében foglalt helyű normál/loading szöveg és SVG; élő státusz, busy miatti tiltás; hiba/finally/pagehide/leave/destroy feloldás. Nincs külön lebegő sáv vagy mesterséges késleltetés. |
| Mobilos jelenlegi/egyéb munkamenetkártyák | profile/sessions.blade.php rácsa, nem zsugorodó ikon, tördelhető név, külön mobiljelvény/művelet; profile-session-header.spec. |
| Görgetés nagy zoomnál, átméretezés és újranyitás | Natív dialog egy természetes függőleges görgetővel; timeout-ra szűkített max-width/overscroll CSS, nem sticky takaró lábléc. Loading-layout és stability valódi Tab/Shift+Tab, geometriák, resizing/újranyitás. |
| Háttérgörgetés zárolása/feloldása | html:has és body:has timeout dialog[open] overflow:hidden; bezáráskor a szelektor többé nem aktív. Nem marad kézzel beállított timeout-overflow. |
| Magyar dátum és hitelesítési színek | SessionPresentation::dateTime/deadlines közös YYYY.MM.DD. HH:mm HTML/JSON; AuthFeedback és alert/login komponens közös info/success/warning/error palettája. SessionPresentationTest, AuthFeedbackTest, finalization/header próbák. Ez nem időzóna-átállás. |
| Késleltetett lejáratrögzítés | SessionRegistry::find/ownPage/activeQuery tényleges lejáratot szűr, terminationReason az észlelt lejáratot egyszer rögzíti. revoked_at felismerési idő; technikai sessions GC nem auth_sessions retention. A korábbi „A. Lejárt munkamenetek…” fejezet részletei változatlanok. |

### Végleges eredményjegyzék – korábbi futások

| Korábbi kör | Eredmény és határ |
|---|---|
| Legutóbbi alkalmazáskód utáni érintett Laravel | **140/140, 1052 assertion**; nem az alkalmazás teljes Laravel-készlete. |
| Teljes JavaScript-egységtesztkészlet az akkori végállapoton | **47/47**. |
| Hét érintett Playwright-spec, Chromium | **71/71**, 4,3 perc; végleges alkalmazáskód, utolsó geometriai tesztpontosítás előtti futás. |
| Ugyanez Firefox | **71/71**, 4,7 perc; azonos határ. |
| Ugyanez WebKit végső teljes érintett újrafutás | **71/71**, 5,1 perc. Az első **70/71** és a képkockadiagnosztika alább megmarad. |
| Két geometriailag pontosított spec, mindhárom motor | Motoronként **25/25**, külön részhalmaz; nem új teljes Chromium-/Firefox-futás. |
| Utolsó offline/online és lemondott logout folyamat | Motoronként **2/2**, összesen **6/6**, desktop és mobil; BrowserContext.setOffline(true/false), retries=0. Teszt/docs-kiegészítés, alkalmazáskód-változás nélkül. |
| Build/szintaxis/diff az alkalmazáskód utáni körben | Dokumentáltan sikeres; build 2,48 s, JS app-BedYlxf9.js, CSS app-CYbgzd5f.css. Az utolsó csak teszt/docs körben nem volt új build vagy teljes unit/Laravel-futás. |

A hét spec: session-timeout-loading-layout, profile-session-header, profile-sessions, profile-sessions-ui, session-timeout-finalization, session-timeout-stability, session-timeout. A kód jelenleg tartalmazza az utólag hozzáadott két offline-esetet is; ebből nem következik új, egyben lefutott 73-as eredmény. A 6/6 és 71/71 külön időpont/hatókör, nem összeadott zárófutás. A kezdeti fókusz/logout-reprodukciók, 65/66 és 63/66 köztes körök, 70/71 WebKit és a tesztmérés pontosításának indokai az alábbi történetben megmaradnak. A 18.2 központi táblázat ugyanezeket a határokat őrzi.

### Felhasználói kézi elfogadás és fennmaradó feladatok

A jelen feladat §6 a felhasználó által elvégzett kézi ellenőrzésként megerősítette: jelenlegi és egyéb munkamenetek mobilkártyái; magyar dátum; hitelesítési színek; nagy böngészőzoom mellett használható modal; gombon belüli spinner; korábban vizsgált lejárat. **Konkrét böngésző, zoomérték, OS vagy eszköz nincs megadva**, ezért nincs kitalált 125/150/200/300/400/500%-os vagy több-böngészős kézi mátrix. A 6/6 offline kör automatizált, nem felhasználói hardverteszt.

A [központi terv v1.3](fejlesztesi-terv-es-kontextusatadas.md) mind a **65 B-tételt és 12 D-döntést** megőrzi. B-013 a közölt zoomhatókörre Lezárva; B-062 a dokumentációs/kézi részlezárás után Git-követésként Folyamatban. Nem keletkezett új B/D tétel. Külön megmarad:

- B-003: fizikai érintőképernyő, virtuális billentyűzet, képernyőolvasó.
- B-004: valódi eszközalvás/ébredés és fizikai helyreállítási viselkedés.
- B-002: auth-session megőrzés/takarítás; nem automatikus state-rendező.
- B-006: teljes munkamenet-integráció .4.5; B-011 teljes alkalmazásos biztonsági regresszió E9.
- B-001: magyar időzóna/DST; B-005: adminisztratív munkamenet-kezelés.
- Valamennyi további, korábban rögzített üzemeltetési/függőségi/adatvédelmi és kiadási korlát, különösen B-007. Ez a lezárás nem ad éles sérülékenységmentességi minősítést.

### Git-felmérés és a munkafa csoportosítása

Ág: **feature/adatvedelmi-es-biztonsagi-velegesites**, HEAD **a005f43820ff3556c0cd788ce1db8ccfb4e5532f**. Az ágnak **nincs upstreamje**. main és a helyileg ismert origin/main ugyanitt áll, mindkét összevetés **0/0**. Nincs fetch, a GitHub távoli aktuális állapotát ebből nem állítjuk. A javasolt feature/9-e-4-3-2-timezone-handling sem helyi, sem helyileg ismert remote refként nem létezik.

Teljes fájlfelbontású status: **339 útvonal = 172 módosított + 1 törölt + 166 új**, staging üres. Az alap status **317** összevont bejegyzése azért kisebb, mert az untracked könyvtárakat csoportosítja. Nincs staged módosítás vagy Git által nyilvántartott R-átnevezés. A központi terv felhasználói átnevezése logikai átnevezés: az előző v1.2 fájl ellenőrzőösszegével egyezik, de a régi név sem volt a HEAD-ben, így Git most csak az új fájlt látja. A régi példány nincs jelen.

| Csoport | Bizonyított tartalom / commitkövetkezmény |
|---|---|
| .3.1 stabilizálás | Timeout UI/JS, magyar megjelenítés, közös modal, mobilkártyák, dirty/fókusz/loading/görgetés, hárommotoros regressziók. Több fájl korábbi sessionfunkciót is tartalmaz; önálló kis fixként nem izolált. |
| Korábbi commitolatlan fejlesztések | E1 audit; E2 aktiválás/e-mail/jelszópolicy és felhasználói űrlap/mátrix; E3 MFA/profil; E4.1 registry/guard/migráció; E4.2 saját revoke/UI/favicon; E4.3 timeout. A HEAD még a D5 merge, tehát ezek nem találhatók meg külön korábbi commitként. |
| Központi terv | Egyetlen új docs/fejlesztesi-terv-es-kontextusatadas.md, v1.2 konszolidáció és most v1.3; külön docs-commitra alkalmas. |
| Más modulokat érintő regresszió/segéd | Sok böngészőspecben magyar login-feliratok; feature-fixture-ökben friss hitelesített belépés/szimulált idő; tests/TestCase registry-cookie életciklus. Nem új készletfunkció. Az egyes módosítások szerzője/körönkénti eredete Git-munkafából nem bizonyítható. |
| Konfiguráció/függőség | composer+lock MFA-könyvtárak, package+lock Vite patch/jelszóerősség; config/auth és négy új security/hash/MFA/timeout config; teszt-Argon paraméterek és motorválasztó. Korábbi szándékos fázistartalom, nem e docs-kör módosítása. .env nincs az átadandó listában. |
| Szándékos, generált forrásasset | public/favicon.ico/svg és build-favicon; helyi tiltólista/manifeszt/kliensadat/licencek és építő/benchmark toolok; public/licenses/password-strength.txt. Ezek a funkció reprodukálható elemei, nem eldobandó tesztkimenetek. |
| Törlés | resources/views/welcome.blade.php; a gyári landing kivezetése az auth-navigációval együtt, nem felhasználói fájl mostani törlése. A listázott explicit útvonal a későbbi git add során a törlést is stage-eli. |
| Egyéb felhasználói/ideiglenes fájl | Nem azonosítottunk külön, nyilvánvalóan idegen fejlesztési célt vagy PNG/PDF/ZIP/log/DB-dump/.env útvonalat a változáslistában. Ettől a szerzőség nem bizonyított, és a mintakeresés nem teljes titokfelderítés. Nincs automatikus törlés vagy minden ignored fájlra kiterjedő tisztítás. |

A fájlon belüli biztos részfázisszétválasztáshoz korábbi snapshotok/commitok nélkül nem szabad kézzel visszaszerkeszteni az auth/MFA/session függőségeket. A statikusan azonosított, közösen változó fő fájlok a következő alfejezetben szerepelnek; az első javasolt commit ezek teljes jelenlegi tartalmát viszi, nem részleges hunkszelekciót.

### Commitstratégia – csak később, a felhasználó által végrehajtandó

**Első commit: `feat(auth): add account security, MFA and session management`.** Célja a teljes, egymásra épülő E1–E4.3.1 mérföldkő, forrás/teszt/függőség/migráció/kapcsolódó docs együtt. A javasolt szűk `fix(auth): stabilize session timeout handling and browser compatibility` félrevezető volna: 338 útvonalból számos teljes új funkció, öt migráció és közös tesztalap. Mostani végrehajtás nem történt.

**Második commit: `docs: consolidate development roadmap and deferred tasks`.** Pontosan egy fájl: docs/fejlesztesi-terv-es-kontextusatadas.md. Cél: központi terv létrehozása/konszolidációja, átnevezett állandó név, 65 tétel/12 döntés és v1.3. A részletes .3.1 dokumentum az első commitban van, mert annak lezárási bizonyítéka. A két docs egymásra hivatkozik; a teljes átadási mérföldkő mindkét commit után áll össze.

**Előfeltétel:** a jelenlegi teljes auth-mérföldkő fájllistájának felhasználói review-ja; változatlan üres staging/aktuális ág, korábbi módosítások megőrzése. A következő lista e felmérés végállapotára érvényes; később megjelenő új fájl nem kerül bele automatikusan. Éles migráció/rollout külön feladat, nem a commit része. A teljes alkalmazásos integrációs/kiadási tesztkaput nem helyettesíti a checkpoint-commit.


### Kiemelt, fájlon belül vegyes vagy több kört tartalmazó fájlok

- `app/Http/Middleware/EnsureActiveSession.php`
- `app/Services/SessionRegistry.php`
- `app/Support/SessionTimeouts.php`
- `app/Support/SessionPresentation.php`
- `app/Support/AuthFeedback.php`
- `app/Support/AuthRedirect.php`
- `app/Services/TransferWorkflowOperations.php`
- `app/Services/UserAccess.php`
- `app/Providers/AppServiceProvider.php`
- `bootstrap/app.php`
- `resources/css/app.css`
- `resources/js/app.js`
- `resources/js/components/session-timeout.js`
- `resources/js/components/user-form.js`
- `resources/js/components/form-state.js`
- `resources/js/components/app-shell.js`
- `resources/js/components/module-navigation.js`
- `resources/views/components/modal.blade.php`
- `resources/views/users/create.blade.php`
- `resources/views/layouts/app.blade.php`
- `routes/web.php`
- `routes/auth.php`
- `tests/TestCase.php`
- `tests/Browser/router.php`
- `tests/Browser/run.mjs`
- `playwright.config.js`
- `tests/JavaScript/session-timeout.test.mjs`
- `tests/Browser/session-timeout-stability.spec.js`
- `tests/Browser/session-timeout-loading-layout.spec.js`
- `docs/9-e-4-3-1-munkamenet-stabilizalas-es-bongeszokompatibilitas.md`

A CSS profil/jelszó/mátrix/timeout szabályokat is tartalmaz; a users/create űrlapkiadás/mátrix és dirty-kötés együtt; a registry/auth middleware E2/MFA/session/timeout; a router/run korábbi auth-fixture és kézi mód; a timeout JS és tesztek az alapkifejlesztést és az utólagos javításokat együtt. A részletes docs több fázis eredményeit őrzik. Ezért a lista nem hunkszintű történeti szerzőség-bizonyíték.

### Az első commit teljes, explicit 338 útvonalas listája és előkészítő parancsa

Az alábbi PowerShell-blokk **nem futott le**. A lista a fájlok teljes felsorolása, a törölt welcome sablonnal együtt; nincs git add . vagy git add -A. Az első blokk csak stage-el és megmutatja az ellenőrizendő eredményt. Commit kizárólag az utána külön adott blokkban van.

```powershell
Set-Location -LiteralPath 'C:\laragon\www\inventory-app'
if ((git branch --show-current) -ne 'feature/adatvedelmi-es-biztonsagi-velegesites') { throw 'Nem a felmért ágon állsz.' }
if ((git rev-parse HEAD) -ne 'a005f43820ff3556c0cd788ce1db8ccfb4e5532f') { throw 'A HEAD megváltozott; előbb frissítsd a committervet.' }
if (git diff --cached --name-only) { throw 'A staging nem üres; előbb tekintsd át.' }
$authFiles = @(
    'app/Auth/InventorySessionGuard.php'
    'app/Auth/InventoryUserProvider.php'
    'app/Console/Commands/MfaEmergencyRecovery.php'
    'app/Console/Commands/MfaReadiness.php'
    'app/Http/Controllers/Auth/AccountActionController.php'
    'app/Http/Controllers/Auth/AuthenticatedSessionController.php'
    'app/Http/Controllers/Auth/CancelEmailChangeController.php'
    'app/Http/Controllers/Auth/ConfirmablePasswordController.php'
    'app/Http/Controllers/Auth/EmailVerificationNotificationController.php'
    'app/Http/Controllers/Auth/EmailVerificationPromptController.php'
    'app/Http/Controllers/Auth/MfaController.php'
    'app/Http/Controllers/Auth/NewPasswordController.php'
    'app/Http/Controllers/Auth/PasswordController.php'
    'app/Http/Controllers/Auth/PasswordResetLinkController.php'
    'app/Http/Controllers/Auth/VerifyEmailController.php'
    'app/Http/Controllers/ProfileController.php'
    'app/Http/Controllers/ProfileSessionController.php'
    'app/Http/Controllers/SessionTimeoutController.php'
    'app/Http/Controllers/UserController.php'
    'app/Http/Middleware/BusinessReadContext.php'
    'app/Http/Middleware/EnsureAccountVerified.php'
    'app/Http/Middleware/EnsureActiveSession.php'
    'app/Http/Middleware/RequireRecentAccountPassword.php'
    'app/Http/Middleware/SessionRevocationThrottle.php'
    'app/Http/Requests/Auth/LoginRequest.php'
    'app/Http/Requests/ProfileUpdateRequest.php'
    'app/Models/AuthSession.php'
    'app/Models/User.php'
    'app/Models/UserAccessEvent.php'
    'app/Notifications/AccountActionLink.php'
    'app/Notifications/MfaChanged.php'
    'app/Providers/AppServiceProvider.php'
    'app/Rules/PasswordValue.php'
    'app/Services/AccountActions.php'
    'app/Services/Mfa.php'
    'app/Services/PasswordLinks.php'
    'app/Services/SessionRegistry.php'
    'app/Services/TransferWorkflowOperations.php'
    'app/Services/UserAccess.php'
    'app/Support/AccountState.php'
    'app/Support/AppNavigation.php'
    'app/Support/AuthFeedback.php'
    'app/Support/AuthOrigin.php'
    'app/Support/AuthRedirect.php'
    'app/Support/MfaClock.php'
    'app/Support/MfaState.php'
    'app/Support/PasswordBlocklist.php'
    'app/Support/PasswordPolicy.php'
    'app/Support/RoleReference.php'
    'app/Support/SecurityMessage.php'
    'app/Support/SessionMetadata.php'
    'app/Support/SessionPresentation.php'
    'app/Support/SessionTimeouts.php'
    'bootstrap/app.php'
    'composer.json'
    'composer.lock'
    'config/account_security.php'
    'config/auth.php'
    'config/hashing.php'
    'config/mfa.php'
    'config/session_security.php'
    'database/migrations/2026_12_15_000001_add_account_lifecycle_state.php'
    'database/migrations/2026_12_15_000002_create_account_actions.php'
    'database/migrations/2026_12_15_000003_bind_password_tokens_to_accounts.php'
    'database/migrations/2026_12_17_000001_add_multi_factor_authentication.php'
    'database/migrations/2026_12_18_000001_create_auth_sessions.php'
    'database/seeders/DatabaseSeeder.php'
    'docs/9-e-1-adatvedelmi-es-biztonsagi-audit.md'
    'docs/9-e-2-1-fiokbiztonsagi-regresszio-es-ux.md'
    'docs/9-e-2-2-hozzaferes-helyreallitasa-es-auth-navigacio.md'
    'docs/9-e-2-3-jelszopolicy-es-fiokbiztonsagi-ux.md'
    'docs/9-e-2-fiokaktivalas-es-jelszobiztonsag.md'
    'docs/9-e-3-1-profilnavigacio-es-mfa-ux.md'
    'docs/9-e-3-2-profiloldalak-vizualis-velegesitese.md'
    'docs/9-e-3-tobbtenyezos-hitelesites.md'
    'docs/9-e-4-1-edge-case-ellenorzes.md'
    'docs/9-e-4-1-mfa-utolagos-ellenorzes.md'
    'docs/9-e-4-1-munkamenet-architektura-es-visszavonas.md'
    'docs/9-e-4-2-sajat-munkamenetek-es-eszkozok.md'
    'docs/9-e-4-2-visszavonasi-edge-case-ellenorzes.md'
    'docs/9-e-4-3-1-munkamenet-stabilizalas-es-bongeszokompatibilitas.md'
    'docs/9-e-4-3-munkamenet-idokorlatok-es-lejarati-figyelmeztetesek.md'
    'docs/felhasznaloi-hozzaferes.md'
    'docs/munkamenet-es-atiranyitasi-regresszio.md'
    'docs/navigacio.md'
    'docs/pdf-elonezet-es-modulnavigacio.md'
    'docs/szerepkorok-es-jogosultsagi-matrix.md'
    'package-lock.json'
    'package.json'
    'phpunit.xml'
    'playwright.config.js'
    'public/favicon.ico'
    'public/favicon.svg'
    'public/licenses/password-strength.txt'
    'resources/css/app.css'
    'resources/js/app.js'
    'resources/js/components/app-shell.js'
    'resources/js/components/email-validation.js'
    'resources/js/components/form-state.js'
    'resources/js/components/mfa-sensitive-page.js'
    'resources/js/components/mfa-ui.js'
    'resources/js/components/module-navigation.js'
    'resources/js/components/password-field.js'
    'resources/js/components/password-policy-client.js'
    'resources/js/components/password-strength.js'
    'resources/js/components/password-strength.worker.js'
    'resources/js/components/session-timeout.js'
    'resources/js/components/user-form.js'
    'resources/security/common-passwords.sha256'
    'resources/security/password-client-data.json'
    'resources/security/password-list-manifest.json'
    'resources/security/SecLists-LICENSE.txt'
    'resources/security/zxcvbn/dictionary-compression-LICENSE'
    'resources/security/zxcvbn/language-common-NOTICE.md'
    'resources/security/zxcvbn/language-en-NOTICE.md'
    'resources/security/zxcvbn/LICENSE.txt'
    'resources/views/auth/account-action.blade.php'
    'resources/views/auth/confirm-password.blade.php'
    'resources/views/auth/first-password.blade.php'
    'resources/views/auth/forgot-password.blade.php'
    'resources/views/auth/invalid-link-content.blade.php'
    'resources/views/auth/invalid-link.blade.php'
    'resources/views/auth/login.blade.php'
    'resources/views/auth/mfa-challenge.blade.php'
    'resources/views/auth/mfa-codes.blade.php'
    'resources/views/auth/mfa-setup.blade.php'
    'resources/views/auth/rate-limited.blade.php'
    'resources/views/auth/reset-password.blade.php'
    'resources/views/auth/verify-email.blade.php'
    'resources/views/components/alert.blade.php'
    'resources/views/components/auth-session-status.blade.php'
    'resources/views/components/autocomplete-picker.blade.php'
    'resources/views/components/favicon.blade.php'
    'resources/views/components/icon.blade.php'
    'resources/views/components/input-error.blade.php'
    'resources/views/components/mfa-code-input.blade.php'
    'resources/views/components/mfa-code-list.blade.php'
    'resources/views/components/mfa-code-mode.blade.php'
    'resources/views/components/mfa-code-stock.blade.php'
    'resources/views/components/mfa-countdown.blade.php'
    'resources/views/components/mfa-credentials.blade.php'
    'resources/views/components/mfa-steps.blade.php'
    'resources/views/components/modal.blade.php'
    'resources/views/components/password-input.blade.php'
    'resources/views/components/profile-account-summary.blade.php'
    'resources/views/components/profile-layout.blade.php'
    'resources/views/components/profile-password-guide.blade.php'
    'resources/views/components/session-metadata.blade.php'
    'resources/views/components/session-time.blade.php'
    'resources/views/components/session-timeout.blade.php'
    'resources/views/components/warehouse-membership-editor.blade.php'
    'resources/views/emails/mfa-text.blade.php'
    'resources/views/emails/mfa.blade.php'
    'resources/views/emails/security-text.blade.php'
    'resources/views/emails/security.blade.php'
    'resources/views/layouts/app.blade.php'
    'resources/views/layouts/guest.blade.php'
    'resources/views/profile/edit.blade.php'
    'resources/views/profile/partials/mfa.blade.php'
    'resources/views/profile/partials/update-password-form.blade.php'
    'resources/views/profile/partials/update-profile-information-form.blade.php'
    'resources/views/profile/password.blade.php'
    'resources/views/profile/security.blade.php'
    'resources/views/profile/sessions.blade.php'
    'resources/views/users/create.blade.php'
    'resources/views/users/show.blade.php'
    'resources/views/users/status.blade.php'
    'resources/views/welcome.blade.php'
    'routes/auth.php'
    'routes/console.php'
    'routes/web.php'
    'tests/Browser/access-overview-fixture.php'
    'tests/Browser/access-overview.spec.js'
    'tests/Browser/account-lifecycle-fixture.php'
    'tests/Browser/account-security-fixture.php'
    'tests/Browser/account-security.spec.js'
    'tests/Browser/auth-session.spec.js'
    'tests/Browser/business-read-authorization.spec.js'
    'tests/Browser/business-write-authorization.spec.js'
    'tests/Browser/categories.spec.js'
    'tests/Browser/category-statistics.spec.js'
    'tests/Browser/column-first-paint.spec.js'
    'tests/Browser/column-help-lifecycle.spec.js'
    'tests/Browser/compact-layout.spec.js'
    'tests/Browser/context-help.spec.js'
    'tests/Browser/dashboard-drag.spec.js'
    'tests/Browser/dashboard-layout.spec.js'
    'tests/Browser/dashboard-replenishment.spec.js'
    'tests/Browser/dashboard.spec.js'
    'tests/Browser/email-validation-fixture.php'
    'tests/Browser/email-validation.spec.js'
    'tests/Browser/form-dialog-ux.spec.js'
    'tests/Browser/in-out-availability.spec.js'
    'tests/Browser/inventory-metrics.spec.js'
    'tests/Browser/leadership-catalog.spec.js'
    'tests/Browser/listing-column-position.spec.js'
    'tests/Browser/listing-columns.spec.js'
    'tests/Browser/listing-standard.spec.js'
    'tests/Browser/listing-views.spec.js'
    'tests/Browser/logistics-search.spec.js'
    'tests/Browser/logistics.spec.js'
    'tests/Browser/manual-issue.spec.js'
    'tests/Browser/manual-receipt.spec.js'
    'tests/Browser/master-data-concurrency.spec.js'
    'tests/Browser/master-list-ux.spec.js'
    'tests/Browser/membership-matrix-fixture.php'
    'tests/Browser/membership-matrix.spec.js'
    'tests/Browser/mfa-fixture.php'
    'tests/Browser/mfa.spec.js'
    'tests/Browser/module-list-sorting.spec.js'
    'tests/Browser/module-navigation-pdf.spec.js'
    'tests/Browser/movement-returns.spec.js'
    'tests/Browser/movements.spec.js'
    'tests/Browser/navigation.spec.js'
    'tests/Browser/partner-analysis-fixture.php'
    'tests/Browser/partner-analysis-pdf.spec.js'
    'tests/Browser/partner-analysis.spec.js'
    'tests/Browser/partner-movements.spec.js'
    'tests/Browser/partners.spec.js'
    'tests/Browser/password-edge-cases.spec.js'
    'tests/Browser/password-layout-fixture.php'
    'tests/Browser/password-layout.spec.js'
    'tests/Browser/password-policy.spec.js'
    'tests/Browser/pdf-preview-layout.spec.js'
    'tests/Browser/pdf-reports.spec.js'
    'tests/Browser/product-analysis-pdf.spec.js'
    'tests/Browser/product-analysis.spec.js'
    'tests/Browser/profile-layout.spec.js'
    'tests/Browser/profile-session-header.spec.js'
    'tests/Browser/profile-sessions-fixture.php'
    'tests/Browser/profile-sessions-ui.spec.js'
    'tests/Browser/profile-sessions.spec.js'
    'tests/Browser/quality-queue.spec.js'
    'tests/Browser/responsive-topbar.spec.js'
    'tests/Browser/return-quality.spec.js'
    'tests/Browser/role-overview.spec.js'
    'tests/Browser/router.php'
    'tests/Browser/run.mjs'
    'tests/Browser/session-registry-fixture.php'
    'tests/Browser/session-registry.spec.js'
    'tests/Browser/session-restoration.spec.js'
    'tests/Browser/session-timeout-finalization.spec.js'
    'tests/Browser/session-timeout-fixture.php'
    'tests/Browser/session-timeout-loading-layout.spec.js'
    'tests/Browser/session-timeout-stability.spec.js'
    'tests/Browser/session-timeout.spec.js'
    'tests/Browser/shipment-dispatch-workspace.spec.js'
    'tests/Browser/shipment-planning.spec.js'
    'tests/Browser/shipments.spec.js'
    'tests/Browser/stock-analysis-fixture.php'
    'tests/Browser/stock-analysis-pdf.spec.js'
    'tests/Browser/stock-analysis.spec.js'
    'tests/Browser/stock-views.spec.js'
    'tests/Browser/stock.spec.js'
    'tests/Browser/topbar-geometry.spec.js'
    'tests/Browser/transfer-intents.spec.js'
    'tests/Browser/transfer-list-search.spec.js'
    'tests/Browser/transfer-packaging.spec.js'
    'tests/Browser/transfer-picking.spec.js'
    'tests/Browser/transfer-putaway.spec.js'
    'tests/Browser/transfers.spec.js'
    'tests/Browser/user-access.spec.js'
    'tests/Browser/user-management.spec.js'
    'tests/Browser/user-module-fixture.php'
    'tests/Browser/user-module-polish.spec.js'
    'tests/Browser/user-module-usability.spec.js'
    'tests/Browser/warehouse-capacity.spec.js'
    'tests/Browser/warehouse-details.spec.js'
    'tests/Browser/warehouse-floor-plan.spec.js'
    'tests/Browser/warehouse-load-check.spec.js'
    'tests/Browser/warehouse-pdf.spec.js'
    'tests/Browser/warehouse-picking-pages.spec.js'
    'tests/Browser/warehouse-receiving-putaway.spec.js'
    'tests/Browser/warehouse-relocation.spec.js'
    'tests/Browser/warehouse-statistics.spec.js'
    'tests/Browser/warehouse-workspace-ux.spec.js'
    'tests/Browser/warehouses.spec.js'
    'tests/Browser/workspace.spec.js'
    'tests/Concurrency/account-actions.php'
    'tests/Concurrency/business-writes.php'
    'tests/Concurrency/listings.php'
    'tests/Concurrency/mfa.php'
    'tests/Concurrency/sessions.php'
    'tests/Feature/AppNavigationTest.php'
    'tests/Feature/Auth/AccountLifecycleTest.php'
    'tests/Feature/Auth/AccountSecurityUxTest.php'
    'tests/Feature/Auth/AuthenticationTest.php'
    'tests/Feature/Auth/AuthFeedbackTest.php'
    'tests/Feature/Auth/MfaLifecycleEdgeTest.php'
    'tests/Feature/Auth/MfaTest.php'
    'tests/Feature/Auth/PasswordPolicyTest.php'
    'tests/Feature/Auth/PasswordResetTest.php'
    'tests/Feature/Auth/PasswordUpdateTest.php'
    'tests/Feature/Auth/RecoveryNavigationTest.php'
    'tests/Feature/Auth/SecurityMailContextTest.php'
    'tests/Feature/Auth/SessionRestorationTest.php'
    'tests/Feature/EmailValidationRegressionTest.php'
    'tests/Feature/ExampleTest.php'
    'tests/Feature/FaviconTest.php'
    'tests/Feature/FormUxTest.php'
    'tests/Feature/LeadershipCatalogAuthorizationTest.php'
    'tests/Feature/LogisticsListingTest.php'
    'tests/Feature/MovementListingTest.php'
    'tests/Feature/MovementReturnTest.php'
    'tests/Feature/NavigationPdfPresentationTest.php'
    'tests/Feature/PartnerArchiveAndDuplicatesTest.php'
    'tests/Feature/PrivacyAuditTest.php'
    'tests/Feature/ProductAnalysisPdfTest.php'
    'tests/Feature/ProfileNavigationTest.php'
    'tests/Feature/ProfileSessionsTest.php'
    'tests/Feature/ProfileTest.php'
    'tests/Feature/ProfileVisualTest.php'
    'tests/Feature/ReportPdfTest.php'
    'tests/Feature/ReturnQualityTest.php'
    'tests/Feature/SessionQueryCountTest.php'
    'tests/Feature/SessionRegistryTest.php'
    'tests/Feature/SessionTimeoutPresentationTest.php'
    'tests/Feature/SessionTimeoutTest.php'
    'tests/Feature/ShipmentDispatchTest.php'
    'tests/Feature/ShipmentPlanningTest.php'
    'tests/Feature/TransferIntentWorkflowTest.php'
    'tests/Feature/UserManagementTest.php'
    'tests/Feature/UserModulePresentationTest.php'
    'tests/Feature/WarehouseMembershipEditorTest.php'
    'tests/JavaScript/app-shell.test.mjs'
    'tests/JavaScript/mfa-ui.test.mjs'
    'tests/JavaScript/module-navigation.test.mjs'
    'tests/JavaScript/password-field-state.test.mjs'
    'tests/JavaScript/password-policy.test.mjs'
    'tests/JavaScript/session-timeout.test.mjs'
    'tests/TestCase.php'
    'tests/Unit/MfaTotpTest.php'
    'tests/Unit/SessionPresentationTest.php'
    'tools/build-favicon.mjs'
    'tools/build-password-client-data.py'
    'tools/password-client-benchmark.mjs'
    'tools/password-policy-benchmark.php'
    'tools/update-password-blocklist.py'
)
if ($authFiles.Count -ne 338) { throw 'Hiányos fájllista.' }
git add -- $authFiles
if ($LASTEXITCODE -ne 0) { throw 'A fájlok stagingje nem sikerült.' }
$stagedAuthFiles = @(git diff --cached --name-only)
if (Compare-Object ($authFiles | Sort-Object) ($stagedAuthFiles | Sort-Object)) { throw 'A staging eltér a megadott fájllistától; ne commitolj.' }
git diff --cached --stat
git diff --cached --name-status
git diff --cached --check
if ($LASTEXITCODE -ne 0) { throw 'A diff-ellenőrzés hibát jelzett; ne commitolj.' }
```

A staged tartalom felhasználói átnézése után, ugyanebben a PowerShell-ablakban:

```powershell
git commit -m "feat(auth): add account security, MFA and session management"
if ($LASTEXITCODE -ne 0) { throw 'Az első commit nem készült el.' }
git show --stat --oneline HEAD
git status --short
```

### A második commit teljes fájllistája és parancsai

Teljes lista: **docs/fejlesztesi-terv-es-kontextusatadas.md**. Az első commit sikerét és az egyébként üres staginget ellenőrizni kell. Az alábbi blokk sem futott le:

```powershell
if (git diff --cached --name-only) { throw 'A staging nem üres; előbb tekintsd át.' }
git add -- 'docs/fejlesztesi-terv-es-kontextusatadas.md'
if ($LASTEXITCODE -ne 0) { throw 'A központi terv stagingje nem sikerült.' }
git diff --cached --stat
git diff --cached --check
if ($LASTEXITCODE -ne 0) { throw 'A diff-ellenőrzés hibát jelzett; ne commitolj.' }
```

A staged dokumentum átnézése után:

```powershell
git commit -m "docs: consolidate development roadmap and deferred tasks"
if ($LASTEXITCODE -ne 0) { throw 'A dokumentációs commit nem készült el.' }
git status --short
git log -2 --oneline
```

### Következő branch és kiindulási pont

Elfogadott sorrend: **9/E.4.3.2 → 9/E.4.4 → 9/E.4.5**. A javasolt **feature/9-e-4-3-2-timezone-handling** érvényes Git-név; illeszkedik a meglévő feature/ előtagos, kötőjeles leíró névadáshoz. A számozott angol utótag új részletezési forma a többnyire magyar nevű korábbi ágakhoz képest, de nincs a repóban ezt tiltó elnevezési szabály. A név a jelen feladatban javasolt konkrét név marad.

**Kiindulás:** a fenti két commit utáni aktuális auth-feature tip. main/origin/main most a régi D5 merge, ezért az onnan nyitott ág még nem tartalmazná az auth-mérföldkövet. A következő fejlesztés biztonságosan elkülöníthető a teljes mérföldkő commitolása után; technikailag nem szükséges előtte merge. Ha a felhasználó külön PR/merge rendet választ, akkor annak ellenőrzött új tipje lehet az alternatív alap, de most nincs ilyen művelet vagy friss remote-bizonyíték.

A két sikeres commit és tiszta munkafa után, **később**:

```powershell
if ((git branch --show-current) -ne 'feature/adatvedelmi-es-biztonsagi-velegesites') { throw 'Másik ágon állsz; ellenőrizd a kiindulópontot.' }
if (git status --porcelain) { throw 'A munkafa nem tiszta; még ne nyiss új ágat.' }
git switch -c feature/9-e-4-3-2-timezone-handling
```

Az időzóna-szakasz első feladata kizárólag műszaki felmérés és tervezés lesz; **most nem kezdődött el**. Javasolt, még nem végleges architektúra: UTC-alapú időpillanat-tárolás, Europe/Budapest megjelenítés és helyi üzleti időszak/dátumszűrés, DST helyes kezelése, történeti adatok jelentésének ellenőrzése; session/MFA/token időtartam változatlan. A következő branch létrehozása nem automatikus implementációs döntés.

### Legutóbbi releváns commitok a felméréskor

```text
a005f43 Merge pull request #62 from Fatrat-0/feature/pdf-riportok-velegesitese
14f8f7e feat: PDF-riportok véglegesítése és közös előnézet egységesítése
170525e Merge pull request #61 from Fatrat-0/feature/keszlet-elemzes-es-utanpotlas
8d51e25 Teljes rendszer egységesítése és hibák keresése
1d08752 Merge pull request #60 from Fatrat-0/feature/keszletmutatok-egysegesitese
b0c5b4f Készletmutatók egységesítése, hierarchikus statisztikák és pdf-ek
3cfd6ec Merge pull request #59 from Fatrat-0/feature/ux-egysegesites
58fc64e UX-egységesítés lezárása és teljes regressziós ellenőrzés
7796d96 Minden oldalon, ahol vannak listák egységesítettem a nézetet
8bb7a1e Merge pull request #58 from Fatrat-0/feature/felhasznaloi-hozzaferes-biztonsag
```

### A jelen dokumentációs kör ellenőrzései és határai

Most csak a két kijelölt Markdown-dokumentum változott. A kezdő fájl-ellenőrzőösszegekhez képest az alkalmazás, tesztkód, config, függőségfájlok és .env változatlanok; az új/törölt útvonalak, HEAD, ág és staging nem változhatnak. A Markdown-kódfencek, helyi fájlhivatkozások, táblázati oszlopszámok, UTF-8, a 65 egyedi B-tétel/12 D-döntés/64 forrássor és a pontos 338 útvonalas commitlista szerkezeti ellenőrzése sikeres. A git diff --check és git diff --cached --check egyaránt 0 kilépési kóddal sikeres. A még nem követett két docs külön no-index whitespace-ellenőrzése is tiszta (az 1-es kód csak a NUL-hoz képesti tartalmi eltérés, nincs whitespace-hibakimenet). A javasolt branchnév git check-ref-format ellenőrzése 0 kóddal sikeres. A végső fájl-ellenőrzőösszeg-összevetés eredményét a záró beszámoló rögzíti.

A változáslistán privátkulcs-/ismert API-token mintakeresés nem adott találatot; PNG/PDF/ZIP/log/adatbázis-dump/.env útvonal sem volt. Ez korlátozott mintavizsgálat, nem minden titok felismerése. A meglévő favicon/tiltólista/licencek szándékos funkcionális artefaktumok, nem új tesztkimenetek.

Nem indokolt új tesztkör a csak dokumentációs lezárás miatt; nem futott Laravel/JS/Playwright/build/MySQL, és a régi eredményeket nem jelentjük mostani futásnak. Nem találtunk olyan új kódeltérést, ami e szűk lezáráshoz újrafuttatást tenne szükségessé. A .4.5 és E9 friss integrációs/kiadási tesztkapui megmaradnak.

Nincs alkalmazás-/teszt-/config-/adatbázis-módosítás, migráció, függőségtelepítés, commit/push/fetch/pull/merge/rebase/stash/reset/ágváltás/új ág vagy staging-módosítás. Felhasználói vagy generált fájlt nem töröltünk. A fenti Git-parancsok kizárólag később végrehajtható javaslatok. Az új feltárt probléma hiányában a dokumentációs lezárás indokolt, a Git-mérföldkő csak a felhasználói végrehajtás után lesz kész.

---

## Célzott végső próbafolyamat – kijelentkezés lemondása és böngésző-offline helyreállítás

A felhasználó által külön kért öt lépést egyetlen összefüggő böngészős folyamatként is ellenőriztük. A `session-timeout-loading-layout.spec.js` két új esete **1280 × 900** és **320 × 930** CSS pixelen futott; a korábbi segéd opcionálisan e-mail-piszkozatot is kitölt, a meglévő hívások változatlanul működnek.

A teszt ezúttal `BrowserContext.setOffline(true/false)` használatával a tényleges böngészőkörnyezet hálózati elérhetőségét állította át. Nem HTTP-válaszhamisítás vagy `route.abort()` helyettesítette az offline állapotot. Ez nem a számítógép Wi-Fi-/hálózati beállításainak módosítása és nem fizikai eszközös kézi próba.

| Ellenőrzött lépés | Igazolt eredmény |
| --- | --- |
| Mentetlen felhasználói űrlap mellett kijelentkezés | A natív megerősítés megjelent; a teszt lemondta. |
| Lemondás utáni állapot | A modal megmaradt, a név és e-mail-cím pontosan megmaradt, a mentetlenadat-jelzés aktív maradt; **0 logout POST**. |
| Hálózat megszakítása a folytatás előtt | Offline böngészőkörnyezetben a folytatás meghiúsult, magyar bizonytalansági hiba jelent meg. A szerveren sem az idle, sem az abszolút határ nem változott. |
| Sikertelen folytatás utáni UI | A spinner eltűnt, a folyamatjelző élő státusz kiürült, `busy=false`, az elsődleges gomb letiltott, a fókusz az Állapot ellenőrzése gombon volt. A két piszkozatmező megmaradt. |
| Hálózat helyreállítása | A böngésző online állapotba állítása után tényleges sikeres állapot-GET érkezett; a hiba eltűnt, az elsődleges gomb engedélyezett és fókuszált lett. Maga a visszakapcsolódás nem újította meg a munkamenetet. |
| Felhasználó által indított új folytatás | Egyetlen sikeres aktivitási POST, szerver által igazolt idle-hosszabbítás, változatlan abszolút határ és rekordszám; a modal bezárult, a név/e-mail megmaradt. **0 felhasználómentési POST**, nincs automatikus mentés vagy folytatás-újraküldés. |

| Célzott, retries=0 futás | Eredmény |
| --- | --- |
| Chromium, asztali és mobilos folyamat | **2/2**, 12,8 s |
| Firefox, asztali és mobilos folyamat | **2/2**, 12,1 s |
| WebKit, asztali és mobilos folyamat | **2/2**, 11,2 s |

Ez **6 sikeres célzott eset**, nem új teljes alkalmazás- vagy 73 esetes teljes regressziós futás. A korábbi teszteredményeket nem számítottuk új eredménynek. Ebben a próbában nem volt sikertelen, kihagyott vagy újrapróbált eset; a megszakított beszélgetés után a már lezárt futásokat nem indítottuk újra.

Alkalmazáskód-javításra nem volt szükség. Kizárólag a meglévő böngészős tesztfájl és ez a dokumentáció bővült. A teljes `app/`, `resources/`, konfigurációs fájlkészlet és `.env` a kezdő ellenőrzőösszegekkel megegyezik. A HEAD, Git-ág és staging változatlan; a korábbi módosítások megmaradtak. Nem történt helyi üzleti adatbázismódosítás, commit, push vagy ágváltás. A teszt JavaScript-szintaxisa és a `git diff --check` sikeres. Mivel az alkalmazáskód nem változott, ebben a körben nem készült új production build, és nem futott új teljes Laravel/JavaScript-regresszió.

A saját ideiglenes tesztkimeneteket a beszámoló rögzítése után célzottan eltávolítottuk. Képernyőkép vagy ZIP nem készült. A valódi zoomos, fizikai eszközös és képernyőolvasós kézi elfogadást ez az automatizált offline-próba továbbra sem helyettesíti.

---

## Legutóbbi edge case-ellenőrzés – hiba utáni fókusz, újranyitás és megszakított kijelentkezés

A kör **316** meglévő Git-bejegyzéssel indult a változatlan `feature/adatvedelmi-es-biztonsagi-velegesites` ágon. A korábbi módosításokat megőriztük. A jelen szakasz az irányadó utóellenőrzés; az alábbi korábbi futások eredményei történeti adatok.

### Talált és javított hibák

**1. Hibás folytatás után elvesző fókusz.** A szerverhiba és a megszakított hálózati válasz két külön Chromium-reprodukciója **0/2** lett. Az elsődleges gomb a `busy` alatt letiltódik, majd hiba esetén továbbra is letiltva marad; a böngészőben a fókusz a **BODY** elemre került. Az új Állapot ellenőrzése művelet megjelent, de nem kapott használható fókuszt. A hiba utáni helyreállítási ciklusban a sikeres ellenőrzés az ellenőrző gombot elrejti, ezért a fókusz ismét eltűnő vezérlőn maradhatott. A javítás utáni két teljes szerver-/hálózatihiba-ciklus **2/2**, 8,0 s: hiba → ellenőrzés → újra engedélyezett elsődleges művelet → sikeres folytatás, megőrzött piszkozattal.

A `session-timeout.js` csak prezentációs fókusz-helyreállítást kapott. Egy aktivitási kérés vagy hibát tisztázó olvasás befejezésekor, ha a figyelmeztetés továbbra is nyitva van, és nincs más szándékosan fókuszált, látható, engedélyezett vezérlő, a megfelelő műveletre fókuszál: hiba esetén az állapotellenőrzésre, tisztázott állapotban a jelenlegi mód elsődleges gombjára. Az Alpine-frissítés és a renderelés után `preventScroll` fókusz, majd a legközelebbi szükséges görgetés teszi láthatóvá a műveletet. Nem mozgatja a fókuszt egy normál háttér-GET, és nem görget vissza a felhasználó által szándékosan olvasáshoz beállított helyről. A már látható, engedélyezett másik műveletre helyezett fókuszt megőrzi.

A kérés sorszáma, a nyitott modal, a busy/ended/leaving/suspended állapot ismételten ellenőrzött a késői callbackben is. Lezárt, elhagyott vagy újabb kérés által meghaladott állapot nem kap fókuszt. A figyelmeztetés megnyílhat egy már elindult aktivitási kérés közben is; a helyreállítás ilyenkor a befejezéskori nyitott állapotot veszi figyelembe. Nincs új eseményfigyelő, kérés, automatikus ismétlés vagy munkamenet-üzletiállapot-változás.

**2. A felhasználói űrlap hiányzó mentetlenadat-jelzése a kijelentkezés felé.** Az első öt új Chromium-esetből **4/5** ment át; a lemondott kijelentkezés esete helyett tényleges kijelentkezés történt. A felhasználólétrehozó/szerkesztő űrlap már rendelkezett `dirty` állapottal és látható mentetlenadat-jelzéssel, de nem adta át a közös `data-form-dirty` attribútumot, amelyet a meglévő `prepareLogout` keres. Ez a hiány már a jelen utóellenőrzés előtt is szerepelt a sablonban; nem a spinner vagy a görgetés hozta létre.

A közös felhasználói űrlap egyetlen `:data-form-dirty="dirty"` kötést kapott. Nem jött létre új piszkozatnyilvántartás, és nem változott a dirty számítása, az űrlap beküldése, szerepköre vagy adatmentése. A meglévő kijelentkezési megerősítés így fel tudja ismerni a módosított űrlapot. A teszt ellenőrzi a valódi natív megerősítés lemondását, a **0 logout POST** eredményt, a modal/piszkozat megmaradását és az utána is használható folytatást.

### További ellenőrzött határesetek

- Kérés közbeni **320 × 256 → 1440 × 900 → 375 × 420** átméretezés: egyetlen POST, látható loading, elérhető letiltott gomb, siker után felszabaduló oldalgörgetés.
- Sikeres folytatás utáni új figyelmeztetés: nincs beragadt spinner vagy letiltott elsődleges művelet, a modal ismét kezelhető.
- Normál állapotlekérés alatt szándékosan a Kijelentkezés gombon tartott fókusz és a modal tetejére állított olvasási pozíció megmarad.
- Hiba utáni állapotellenőrzés nem készít újabb aktivitási POST-ot; a következő folytatás kizárólag új felhasználói műveletre indul.
- A korábbi méretstabilitás, természetes görgetés, három mód, lejárat, késői válasz, többfüles működés és mentetlenadat-megőrzés regressziói megmaradtak.

### Új regressziók és futások

A `session-timeout-loading-layout.spec.js` öt új böngészős esetet kapott (két hibatípusú helyreállítási ciklus, átméretezés/újranyitás, lemondott kijelentkezés, fókuszt és görgetést megőrző olvasás). A végleges célzott körök **5/5 Chromium**, 16,3 s; **5/5 Firefox**, 19,2 s; **5/5 WebKit**, 20,0 s. Ezek önálló célzott futások, nem a teljes alkalmazás eredményei.

A teljes JavaScript-egységtesztkészlet **47/47**, kihagyás és hiba nélkül. A hat új egységteszt a hiba/ellenőrzés fókuszváltását, tudatos fókusz megőrzését, késői callback életciklusvédelmét, normál GET nem-fókuszáló jellegét és a figyelmeztetés előtt indult kérés közbeni megnyílást ellenőrzi.

Az érintett Laravel-kör **140/140**, **1052 assertion**, 18,79 s: a korábbi session/profil esetek mellett a `UserManagementTest` és `FormUxTest` is lefutott. A production build **2,48 s**, sikeres; CSS változatlanul `app-CYbgzd5f.css`, a fókuszkiegészítést tartalmazó JavaScript `app-BedYlxf9.js`.

A hét teljes érintett Playwright-specifikáció motoronként **71 eset**; ugyanaz a korábbi hét fájl, az öt új esettel. Egy worker, motoronként sorban, retries=0, trace/screenshot/video nélkül. Az alábbi teljes eredmények ténylegesen lezárt körökből származnak, nem a célzott 5-ös futásokból következtettük őket.

A teljes érintett alkalmazáskódon Chromium **71/71**, 4,3 perc; Firefox **71/71**, 4,7 perc eredménnyel végzett. A WebKit első teljes köre **70/71**, 5,0 perc: a három régi görgetési eset közül az idle mód Shift+Tab utáni azonnali helyzetmérése bukott el, **y=-75 px** értékkel. Az öt új funkcionális határeset mind sikeres volt ebben a körben is.

Az instrumentált, változatlan elvárású külön ismétlés **3/3**, 34,5 s eredményt adott, így a pillanatfelvételes eltérés nem jelentkezett minden futásban. Egy egyszeri natív billentyűesemény-/képkockadiagnosztika **1/1**, 5,9 s lett: **mind a nyolc Shift+Tab lépésben** a gomb `keyup` idején és az első képkockán még **y=-75, bottom=23, scrollTop=1357**, a második/harmadik képkockán már **y=79, bottom=177, scrollTop=1203** értéket mutatott. Ez közvetlenül igazolta, hogy a fókuszváltás és a natív görgetés eltérő renderelési képkockán fejeződik be. Nem volt tartósan képernyőn kívül maradó gomb, és nem volt szükség böngészőspecifikus alkalmazásjavításra. Az egyszeri diagnosztikai tesztmásolatot eltávolítottuk.

A két érintett böngészős specifikáció most a **változatlan** geometriai korlátok teljesülését várja meg natív Tab/Shift+Tab után: az új görgetési esetekben továbbra is `top>=-1`, `bottom<=viewport+1`; a korábbi rövid viewportos stabilitási esetben `top>=0`, `bottom<=361`. Legfeljebb egy másodpercig, rendereléshez igazodó 16/32/50/100 ms mintákkal olvassa a geometriát. Nem ismétli meg a billentyűműveletet, nem növeli a pixelhatárokat, nem hagy el fókuszellenőrzést és nem ad mesterséges várakozást az alkalmazáshoz. A tartósan hibás láthatóság ugyanúgy teszthiba marad.

Ezután a két módosított specifikáció teljes készletét külön mindhárom motoron ellenőriztük, majd a teljes WebKit 71-es kört is megismételtük. A Chromium/Firefox teljes 71-es eredménye végleges alkalmazáskódon, a geometriai mintavétel pontosítása előtt született; az utólagos tesztpontosítás nem alkalmazásváltozás. A kiegészítő köröket nem tüntetjük fel újabb teljes Chromium/Firefox-futásként.

| Lezárt futás | Eredmény |
| --- | --- |
| Teljes érintett Chromium-kör, végleges alkalmazáskód | **71/71**, 4,3 perc |
| Teljes érintett Firefox-kör, végleges alkalmazáskód | **71/71**, 4,7 perc |
| WebKit teljes érintett újrafutás a geometriai tesztpontosítás után | **71/71**, 5,1 perc |
| Mindkét módosított specifikáció teljes készlete, Chromium | **25/25**, 1,5 perc |
| Mindkét módosított specifikáció teljes készlete, Firefox | **25/25**, 1,7 perc |
| Mindkét módosított specifikáció teljes készlete, WebKit | **25/25**, 1,9 perc |

Ezekben a lezárt sikeres körökben nem volt kihagyott, sikertelen vagy automatikusan újrapróbált eset. A kezdeti hibás és diagnosztikai futások ettől külön szerepelnek. A teljes alkalmazás összes Laravel-/Playwright-tesztjét és MySQL-konkurenciacsomagját nem futtattuk újra; ez célzott frontend- és kapcsolódó felhasználókezelési regresszió, PHP üzletilogika-változás nélkül. A jelen vizsgálati körben nem maradt sikertelen automatizált eset.

A végső ellenőrzés a kezdő állapottal egyező HEAD-et, Git-ágat, staginget, `.env`-et, konfigurációt, az `app/` alatti teljes PHP-forrást és elfogadott munkamenetkártyát igazolt. A build manifest minden hivatkozott fájlja létezik. A négy módosított JavaScript-forrás/teszt szintaxisa és a `git diff --check` sikeres. A fizikai zoom/érintés és képernyőolvasó manuális elfogadása továbbra is külön lépés.

### Fájlok és megőrzött állapot

- `resources/js/components/session-timeout.js` – sorszám- és életciklusvédett prezentációs fókusz-helyreállítás.
- `resources/views/components/session-timeout.blade.php` – a meglévő állapotellenőrző gomb stabil, helyi azonosítója.
- `resources/views/users/create.blade.php` – a már meglévő dirty állapot közös attribútumhoz kötése, létrehozásnál és szerkesztésnél egyaránt.
- `tests/JavaScript/session-timeout.test.mjs` – hat új regresszió.
- `tests/Browser/session-timeout-loading-layout.spec.js` – öt új valós böngészős eset.
- `tests/Browser/session-timeout-stability.spec.js` – az eredeti geometriai korlát megvárása a natív billentyűzetes görgetés után.
- Ez a meglévő dokumentáció.

A CSS, a közös modal, az elfogadott munkamenetkártyák, PHP üzleti logika, szerveroldali lejárat/megújítás, jogosultságok, adatbázisséma, normál konfiguráció és időkorlátok változatlanok. Nem készült automatikus állapotrendező, mentés vagy új foglalási folyamat. A helyi üzleti adatbázist, `.env`-et és staginget nem módosítottuk; nincs commit, push vagy ágváltás. A saját ideiglenes kimeneteket a végső beszámoló előtt célzottan eltávolítottuk; az egyszeri képkockadiagnosztikai tesztmásolatot szintén töröltük. Korábbi felhasználói fájlt vagy kézi tesztkiszolgálót nem töröltünk/állítottunk le. Nem készült képernyőkép vagy ZIP.

Kézi ellenőrzés: `node tests/Browser/run.mjs --manual-timeouts`; a már futó elkülönített kiszolgáló címét is használhatod. Chrome-ban és Firefoxban, keskeny/alacsony nézetben ellenőrizd a sikertelen folytatás utáni használható fókuszt, az állapotellenőrzés utáni elsődleges gombot, a kérés közbeni átméretezést és újranyitást. Kitöltött felhasználói űrlappal mondj le egy kijelentkezést: a piszkozat maradjon meg, a folytatás működjön. A korábbi tényleges zoomos/érintéses/képernyőolvasós kézi elfogadást az automatizált sikerek továbbra sem helyettesítik.

---

## Aktuális célzott UI-zárás – stabil folyamatjelzés és természetes modalgörgetés

A felhasználó kézzel elfogadta a mobilos munkamenetkártyákat és megszüntető gombokat, a dátumformázást, a hitelesítési visszajelzéseket, a tényleges lejáratot és a késleltetett lejáratrögzítés magyarázatát, valamint a figyelmeztető modal normál nézetét. A mostani kör kizárólag a folyamatjelzés miatti ugrást és a kis rendelkezésre álló helyen átfedő műveleti sávot javítja. A későbbi fejezetek korábbi futások és kézi elfogadási állapotok történeti beszámolói.

### Bizonyított hibaokok

1. A `session-timeout.blade.php` tartalmában a `busy` állapot külön látható bekezdést kapcsolt be. A `space-y-4` térközzel ez a mért asztali esetben **375-ről 411 px-re** növelte a natív modal magasságát; a középre igazítás miatt az ablak teteje **262,5-ről 244,5 px-re** került, azaz **18 px-t ugrott**. Nem a spinner vagy a határidőszámítás mozdította el.
2. A timeout a közös modal `sticky-actions=true` lehetőségét használta. A `sticky bottom-0` műveleti sor ugyanannak az egyetlen görgethető dialognak a része, nem külön elválasztott panel. A javítás előtti **320 × 256 px** összevont esetben a tartalom alja **571 px**, a műveleti sor teteje viszont **102 px** volt: a sáv a tartalomra húzódott. A fehér háttér és z-index a takarást láthatóvá tette, de nem ezek önálló módosítása oldja meg a hibás elrendezési kapcsolatot. Nincs új egymásba ágyazott görgető.

Az első két új, javítás előtti teszt **0/2** volt (hiányzó gombon belüli loading, illetve sticky pozíció). A geometriai reprodukcióra pontosított, továbbra is javítás előtti két eset szintén **0/2**: közvetlenül a 18 px-es ugrást és a 102/571 px-es átfedést mérte. Nem kezeltük ezeket környezeti vagy tesztelőkészítési hibaként.

### Megvalósítás

- A külön látható folyamatjelző bekezdés megszűnt. A folytatás gomb egyetlen gridcellájában helyezkedik el a normál és a loading felirat; a pillanatnyilag láthatatlan felirat is részt vesz a természetes méretezésben. Így mindkettő helye előre rendelkezésre áll, mobilos tördeléskor is. Nincs rögzített gomb-/modalmagasság vagy JavaScriptes méretmérés az alkalmazásban.
- A loading állapot a közös `refresh` SVG-ikont használja, Tailwind forgással és csökkentett mozgásnál kikapcsolt animációval. A felirat „Folytatás folyamatban…”. Az `aria-label` követi a látható feliratot; külön `sr-only`, `role=status` élő régió jelzi az állapotot a letiltott gombon kívül, méretezési hatás nélkül. A két vizuális felirat nem ad kettős akadálymentes nevet.
- A meglévő `busy`/single-flight és hibaállapotokat használjuk. Nincs új kérés, mesterséges várakozás, automatikus ismétlés vagy új munkamenet-állapot. A visszaszámlálás működik a folyamatban lévő kérés alatt is. Valódi hiba továbbra is külön, érthető visszajelzést kap; annak tartalmi méretnövekedése megengedett.
- A timeout többé nem kér sticky műveleti sávot. A gombok normál dokumentumfolyamban, a tartalom után következnek; keskenyen sorba törhetnek. A korábbi elválasztó, fehér háttér és függőleges térköz helyi, timeout-ra szűkített CSS-ben megmaradt. A közös modal implementációját és a többi modalt nem módosítottuk.
- A dialog marad az egyetlen görgethető felület; helyi `overscroll-behavior:contain` és a nyitott timeout alatt a `html` és `body` elemre is érvényes gyökérgörgetés-zárolás akadályozza a háttéroldal együttgörgetését. A CSS automatikusan megszűnik hatni a dialog bezárásakor, nincs visszamaradó kézi body-stílus vagy új eseménykezelő.
- A dialog explicit `max-width:calc(100vw - 1rem)` korlátot is kap, a már létező szélességi szabállyal összhangban. Így a natív böngészőstílus betűmérettől függő max-width értéke nem szűkíti tovább a vezérlőket. Nincs zoomfelismerés vagy user-agent alapú kivétel.
- A három figyelmeztetési mód, gombjelentések, küszöbök, fókuszkezelő, szerveroldali lejárat/megújítás, nyilvántartás, visszavonás, dátumok, elfogadott kártyák és hitelesítési színek változatlanok. Nem készült karbantartó folyamat.

### Tesztlefedettség és eredmények

Új `tests/Browser/session-timeout-loading-layout.spec.js`: **10 eset**. Négy késleltetett, valódi szerveres folytatás (idle/overlap, 1280 × 900 és 320 × 300) méri a gomb és dialog x/y/szélesség/magasság változatlanságát **1,5 px** toleranciával; a loading feliratot/spinnert, élő státuszt, a tovább működő számlálót, dupla kattintás/programozott ismételt esemény elutasítását, bezárást és piszkozatmegőrzést. Három görgetési eset mindhárom módban vizsgálja a tartalom és sáv függőleges kapcsolatát, az ablakon belüli helyzetet, vízszintes túlcsordulást, további görgetők hiányát, cím és mindkét művelet elérhetőségét, fókuszt és háttérgörgetés hiányát. Két további eset szerverhibát és hálózati hibát, egy eset pedig a folytatás közben a szerver szerint lejáró munkamenet elutasítását ellenőrzi. A gyors sikeres válaszok és billentyűzetes Enter/Esc elvárásai a megőrzött korábbi timeout-specifikációkban is szerepelnek.

A viewportok: **1440 × 900**, **320 × 930**, **375 × 420**, **427 × 256**, **320 × 256**, **256 × 205**; külön **125/150/200%-os alapbetűméret** 320 × 256 nézetben. A 427/320/256 CSS-pixeles szélességek szűk reflow-/stresszpróbák, nem valódi 300/400/500%-os böngészőzoom. A W3C [WCAG 2.2 Reflow magyarázata](https://www.w3.org/WAI/WCAG22/Understanding/reflow.html) szerint a 320 CSS px a 1280 CSS px kiinduló szélesség 400%-os nagyításának felel meg; az útmutató nem teljes WCAG-megfelelőségi audit, és nem helyettesíti a tényleges böngészős zoompróbát.

A javítás utáni célzott Chromium-kör **10/10**, 37,6 s. A teljes JavaScript-egységtesztkészlet **41/41**, kihagyás és hiba nélkül. Az érintett Laravel-kör **119/119**, **820 assertion**, 8,18 s; a végleges Blade-változaton megismételt teljes érintett kör szintén **119/119**, **820 assertion**, 5,86 s. Ez nem a teljes alkalmazás Laravel-csomagjának újrafuttatása. A végleges production build sikeres, **2,21 s**, CSS `app-COqmOp99.css`, a változatlan JavaScript `app-DqqUSDo_.js`. A két érintett JavaScript-specifikáció szintaxisa és a `git diff --check` sikeres.

Az első teljes érintett Chromium-kör **65/66**, 3,9 perc volt. A régi `session-timeout-stability` kis magasságú tesztje a már aktív elsődleges gomb ismételt `focus()` hívásától várta a visszagörgetést viewportváltás után; ennek a hívásnak a böngészőben nem feltétlenül van új fókusz-/görgetési hatása. A korábbi sticky sáv ezt a feltételezést elfedte. A teszt most a Kijelentkezés gomb fókuszából valódi **Tab** billentyűvel lép az elsődleges műveletre. A fókusz és a **0–361 px** közötti teljes gombelhelyezés eredeti elvárásai változatlanok. Nem tettük vissza a tartalmat takaró sticky sávot és nem növeltük a toleranciát.

Az új három görgetési esetben is szerepel valódi **Tab / Shift+Tab / Esc**: mindkét művelet fókusza és teljes láthatósága ellenőrzött, az Esc nem rejti el a nem elrejthető figyelmeztetést. Az új három eset és a korábban hibás régi geometriai teszt közös célzott Chromium-köre **4/4**, 22,5 s. Ez a felhasználó által kért természetesen görgethető felület valós navigációs ellenőrzése, nem a geometriai elvárás gyengítése. A következő teljes kör már ezt a tesztváltozatot használja; a célzott 4-es eredményt nem állítjuk teljes körnek.

A motoronként sorban futó Playwright-körökben egy worker, retries=0, trace/screenshot/video kikapcsolva; ugyanaz a hét teljes specifikáció szerepel: `session-timeout-loading-layout`, `profile-session-header`, `profile-sessions`, `profile-sessions-ui`, `session-timeout-finalization`, `session-timeout-stability`, `session-timeout`. Ez **66 eset motoronként**, nem a teljes alkalmazás összes Playwright-tesztje. A 10-es célzott sikert nem tekintjük teljes körnek. A köztes és a véglegesen lezárt futásokat alább külön rögzítjük.

A köztes teljes futások Chromiumon **66/66**, 4,0 perc és Firefoxon **66/66**, 4,4 perc eredményt adtak, de az akkori WebKit-kör **63/66**, 4,7 perc lett. Két új görgetési esetben a nagyított szöveg/viewport kombináció, egy régi esetben a Tab-fókusz elvárása bukott el. Egy köztes felhasználói frissítés az új WebKit-esetek teljes sikeréről túl korai volt; ezt a záróösszesítés alapján kifejezetten korrigáltuk. A teljes WebKit-futást nem minősítettük sikeresnek.

Az instrumentált, elkülönített négyes WebKit-próba **2/4**, 33,6 s lett. Idle és overlap módban 320 × 256 nézet és 200%-os alapbetűméret mellett **250 px** széles dialogban **272 px** magas folytatásgomb alakult ki, miközben a modal 192 px magas volt. Egy korábbi teljes futásban az idle-próba a háttér **0 → 173 px** elmozdulását is észlelte. A natív Tab-fókuszhiba ebben a diagnosztikai körben nem ismétlődött.

Egy egyszeri, elkülönített UA-stílusvizsgálat **1/1**, 4,8 s eredménnyel közvetlenül bizonyította a szélességi okot: az explicit max-width nélkül a böngésző `calc(100% - 70px)` korlátja **250 px**-re szűkítette a modalt. Az általános, explicit korláttal **288 px** marad, és a gomb **272 helyett 176 px** magasra törik ugyanabban a teszthelyzetben. A diagnosztika csak az adott tesztoldal inline stílusát állította át, majd vissza; nem módosított böngészőbeállítást vagy alkalmazásforrást. Az ideiglenes diagnosztikai tesztmásolatot eltávolítottuk.

Az explicit max-width és a mindkét gyökérelemre kiterjedő görgetészárolás utáni közös négyes WebKit-kör **4/4**, 38,3 s lett, változatlan geometriai elvárásokkal. A korábbi egyszeri Tab-fókuszhiba pontos időzítési okát nem állítjuk külön bizonyítottnak: az alkalmazás fókuszkezelője változatlan, a régi teszt most előbb megvárja az alkalmazás saját elsődleges fókuszát, és csak ezután kezdi az átméretezéses billentyűzetpróbát. Ez új előfeltétel-ellenőrzés, nem fókuszelvárás elhagyása. A teljes érintett csomagot az új CSS miatt mindhárom motoron ismét futtatjuk; a korábbi Chromium/Firefox 66-os sikert nem tekintjük az utolsó CSS-változat ellenőrzésének.

A legutóbbi production build **2,25 s**, sikeres; CSS `app-CYbgzd5f.css`, a JavaScript továbbra is változatlan `app-DqqUSDo_.js`.

**Véglegesen lezárt, a legutolsó CSS-en és tesztváltozaton egybefüggően futott teljes érintett körök:**

| Böngészőmotor | Eredmény |
| --- | --- |
| Chromium | **66/66**, 4,1 perc |
| Firefox | **66/66**, 4,7 perc |
| WebKit | **66/66**, 5,0 perc |

Nincs sikertelen, kihagyott vagy automatikusan újrapróbált eset ezekben a végső körökben. A korábbi hibákat, diagnosztikai próbákat és célzott eredményeket nem olvasztjuk bele ebbe az eredménybe. A teljes alkalmazás összes Laravel-/Playwright-specifikációját és a MySQL-konkurenciacsomagokat ebben a tisztán felületi körben nem futtattuk újra; korábbi eredményt nem állítunk mostani futásnak.

A kör eleji ellenőrzőösszegekkel összevetve a teljes alkalmazás PHP-forrása, JavaScript-forrása, az elfogadott munkamenetkártya, a `.env` és konfigurációs fájlok változatlanok. A HEAD, Git-ág és staging megegyezik a kezdő állapottal. A build manifest minden hivatkozott fájlja létezik. A végső két JavaScript-szintaxisellenőrzés és a `git diff --check` sikeres. A későbbi fizikai/zoomos/képernyőolvasós kézi elfogadást ezek az automatizált sikerek nem helyettesítik.

### Módosított fájlok és korlátok

- `resources/views/components/session-timeout.blade.php`
- `resources/css/app.css` – kizárólag timeout-ra szűkített új szabályok.
- Új `tests/Browser/session-timeout-loading-layout.spec.js`.
- `tests/Browser/session-timeout-stability.spec.js` – a viewportváltás utáni valódi Tab-navigáció, változatlan fókusz- és láthatósági elvárásokkal.
- Ez a meglévő dokumentáció.

Nem módosult PHP üzleti logika, munkamenet-JavaScript, időkorlát, `.env`, normál konfiguráció, helyi üzleti adatbázis, staging vagy Git-ág. A korábbi módosítások megmaradtak. Nincs commit, push vagy új függőség. A saját ideiglenes kimeneteket a végső beszámoló előtt célzottan eltávolítottuk: **35 saját előtagos fájl/könyvtár**, valamint a korábban eltávolított egyszeri UA-diagnosztikai teszt. Korábbi felhasználói fájlt vagy kézi tesztkiszolgálót nem töröltünk/állítottunk le. Nem készült képernyőkép vagy ZIP.

### Hátralévő kézi elfogadás

Indítás: `node tests/Browser/run.mjs --manual-timeouts`. Csak a kiírt elkülönített cím/fiók használható; itt változatlanul **3 perc idle / 8 perc abszolút** limit él. Foglalt portnál külön PowerShell-ablakban `$env:INVENTORY_BROWSER_PORT='8020'` állítható be a parancs előtt. Leállítás: `stop` + Enter vagy Ctrl+C. A meglévő tesztkiszolgáló címét új indítás nélkül is használhatod.

1. Chrome-ban és Firefoxban, normál asztali nézetben és 320 × 930 mobilnézetben nyiss figyelmeztetést egy nem titkos piszkozattal. A gombon legyen a folyamatjelzés, a modal ne ugorjon, a számláló működjön, a sikeres folytatás őrizze meg a piszkozatot. Gyors hálózaton nem kötelező hosszan látni a spinnert; nincs mesterséges késleltetés. Lassú hálózattal a saját fejlesztői eszközben is megfigyelhető a várakozás.
2. Valódi **200%, 300%, 400%**, illetve támogatás esetén **500%** böngészőzoom mellett is ellenőrizd az idle, összevont és abszolút módot. A 500% best-effort próba, nem külön kialakított dizájn.
3. Görgess a teljes modal elejére és végére: ikon, cím, szöveg, számláló(k), kiegészítés és gombok természetes sorrendben legyenek elérhetők. A gombok ne takarják a számlálót, a háttéroldal ne görgessen együtt.
4. Tab/Shift+Tab és Enter használatával érj el minden műveletet; a megszokott fókusz és a nem elrejthető figyelmeztetés működése maradjon meg. Érintéssel is próbáld ki a görgetést, ha rendelkezésre áll fizikai eszköz.
5. Abszolút módban a Vissza a munkához továbbra is csak nyugtázás legyen, folytatás vagy lejárat után a korábban elfogadott visszajelzések maradjanak helyesek.

A valódi zoom, fizikai érintés és képernyőolvasós érzékelhetőség kézi ellenőrzése még hátravan. Az automatizált CSS-/viewport-/ARIA-ellenőrzés nem ezek manuális elfogadása. A javítást ennek megtörténtéig nem tekintjük véglegesen vizuálisan elfogadottnak.

---

## Aktuális utóellenőrzés – késleltetett lejárat és mobilos kártyafejlécek

A felhasználó kézzel megfelelőnek találta a Firefox alsó sárga dobozának megszűnését, a piszkozatok megőrzését, a figyelmeztető modal mobilos nézetét, az első renderelés és fókuszváltás utáni dátumformátumot, a kék login-tájékoztatást, valamint az idle/abszolút kijelentkeztetést. Ezeket nem terveztük újra. A mostani kártyajavítás valódi böngészős kézi elfogadása még hátravan. Az alábbi korábbi szakaszok eredményei az előző körök eredményei.

### A. Lejárt munkamenetek tárolt és tényleges állapota

A rendszer **kéréskor felismert, késleltetett lejáratrögzítést** használ. A tárolt `state` önmagában nem jelent érvényességet. Ez a forráskód explicit elkülönítésével és a korábbi dokumentációval összhangban álló tervezési döntés, nem bizonyított hozzáférésbiztonsági hiba. Nem módosítottunk lejárati üzleti logikát vagy auditmező-jelentést.

| Forrás / metódus | Szerep |
| --- | --- |
| `app/Support/SessionTimeouts.php`: `policy`, `deadlines`, `expiredReason` | Szerepkörös idle, az eredeti teljes hitelesítésből származó abszolút határ, technikai `expires_at` korlát, részleges/MFA-állapotok, hibás/jövőbeli időbélyegek elutasítása. Pontos határpillanatban már lejárt; egyezéskor abszolút ok. |
| `app/Services/SessionRegistry.php`: `find`, `assertCurrent` | Rekord, tulajdonos, kötés, hozzáférési verzió, visszavonás és tényleges lejárat friss ellenőrzése. A `find` nem írja át pusztán a lekérdezéssel a lejárt rekordot. |
| `app/Http/Middleware/EnsureActiveSession.php`: `handle` | Kérés eleji, kivétel utáni és pufferelt válasz előtti védelem; sikertelen aktuális munkamenetnél `terminationReason`, session érvénytelenítése és magyar visszajelzés. |
| `SessionRegistry::terminationReason` | Felhasználó, majd rekord zárolása mellett az észlelt lejáratot `state=expired`, `revocation_reason`, `revoked_at=now()` és egy `session_expired` esemény formájában rögzíti. Már lezárt rekordot nem dátumoz újra és nem duplázza az eseményt. Biztonsági verzióeltérés külön ok, nem automatikusan idle. |
| `SessionRegistry::touch`, `writeTouch`, `timeoutState`, `rotate` | A meglévő szabályok szerinti állapotfrissítés/aktivitás/rotáció; megújítás előtt friss érvényesség-ellenőrzés. A `SessionTimeoutController::status` olvasási állapotot, `activity` a meglévő explicit aktivitást szolgálja ki. |
| `SessionRegistry::activeQuery`, `ownPage`; `SessionTimeouts::activeQuery` | A teljes aktív számláló és lapozott lista ugyanazt a feltételt használja: authenticated, nincs lezárva, megfelelő fiók/verzió/MFA, technikai TTL, idle és abszolút határ. A megszüntethető rekordok száma külön, részleges hitelesítést is figyelembe vevő lekérdezés. |
| `SessionRegistry::ownSessions`, `project`, `state` | A történeti saját projekció a tényleges állapotot számítja: lejárt rekordot expired-ként adhat vissza adatbázis-írás nélkül. Ez nem aktív lista, és nem azonos a `ownPage` teljes számlálójával. |
| `TransferWorkflowOperations`, `UserAccess`, `Mfa`: `assertCurrent` hívások | A meglévő zárolt érzékeny műveletek munkamenet-ellenőrzése; a jelen feladat nem változtatott rajtuk. |

Az alkalmazás forrásaiban nem találtunk másik, pusztán `state=authenticated` alapján készülő adminisztrátori munkamenetszámlálót vagy külön session-statisztikát. Egy közvetlen adatbázisos `COUNT WHERE state='authenticated'` viszont **nem aktív munkamenetszámláló**: a jövőbeli adminisztráció/riport is a közös tényleges érvényességi szabályt használja.

| Mező | Jelentés |
| --- | --- |
| `state` | Utoljára rögzített életciklusállapot; az idő múlásával önmagában nem változik. |
| `expires_at` | Tárolt technikai lejárati korlát, aktivitáskor a meglévő idle/abszolút/storage minimumhoz igazítható. Önmagában nem helyettesíti a szerepkörös határok számítását. |
| `revoked_at` | A lezárás rögzítésének ideje: lejáratnál a felismerés időpontja, kézi/biztonsági visszavonásnál a visszavonás ideje. Nem a múltbeli effektív lejárati határ visszadátumozása. |
| `revocation_reason` | A rögzített megszűnés oka, például `idle_timeout`, `absolute_timeout`, `user_request`. |
| `last_seen_at` | Ritkított szerveroldali észlelés; olvasási állapotellenőrzés is frissítheti. Nem valós idejű jelenlét vagy kizárólag érdemi aktivitás. |
| `last_activity_at` | A meglévő szabályok szerinti elfogadott érdemi aktivitás időpontja; az idle számítás alapja. |

A felhasználó példájában `17:13:30 + 15 perc = 17:28:30`, miközben a lezárás csak `18:06:20`-kor lett rögzítve. Ez összeegyeztethető az idle lejárat későbbi felismerésével. A konkrét helyi rekordot nem olvastuk vagy módosítottuk; a kézzel megadott időket forráskód alapján értelmezzük. A `last_seen_at=17:15:16` nem köteles az idle kiindulópontja lenni. A végleges határhoz mindig kell az akkor alkalmazott szerepkör/policy és abszolút határ is.

**Leállás és újraindítás:** álló szervernél nincs végrehajtás, a rekord nem módosul. Újraindítás nem hitelesít újra és nem hosszabbít. A következő azonosítható hozzáférés a már elmúlt határok miatt tiltott, és a middleware rögzítheti a lezárást. Ha többé nincs kérés, vagy a Laravel technikai session-payload már eltűnt és a rekordhoz nincs több azonosítható kötés, az auditrekord tárolt állapota tartósan régi maradhat. Ettől nem ad hozzáférést. A technikai payload megőrzése és az auditrekord megőrzése két külön kérdés.

**Karbantartás:** nincs `auth_sessions`-t rendező Artisan-parancs, Scheduler-regisztráció, queue job, Prunable/MassPrunable modell vagy lejárt auditrekordokra vonatkozó automatikus törlés. A `routes/console.php`, `bootstrap/app.php`, `app/Console`, `AuthSession` modell és az alkalmazás lekérdezései alapján ezt nem oldja meg önmagában a `schedule:run` bekapcsolása. Az eredeti architektúra-dokumentum már kifejezetten a 9/E.7-re halasztja a végleges megőrzési/takarítási szabályt.

A Laravel külön technikai session-tárolójánál a `config/session.php` alapértelmezett `lottery=[2,100]` kéréshez kötött, valószínűségi szemétgyűjtés. Adatbázisos driver esetén a keretrendszer `StartSession::collectGarbage` a `DatabaseSessionHandler::gc` útján a konfigurált **sessions** táblából törli a túl régi `last_activity` payloadokat. Ez nem periódusos 2%-os időzítő, nem garantált induláskori takarítás, nem az `auth_sessions` állapotrendezése, és nem hoz létre `session_expired` auditot. Más driver saját tárolóját kezeli. A helyi `.env`-et ehhez nem változtattuk meg.

**Ajánlás:** a jelentett jelenség hozzáférésbiztonsági kérdésként lezárható; állapotrendező fejlesztés most nem szükséges. A megőrzési és auditüzemeltetési döntés továbbra is nyitott 9/E.7-feladat. Egy később külön jóváhagyott kötegelt állapotrendező javíthatná az adatbázis közvetlen olvashatóságát, de nem növelné a már meglévő lejárati védelmet. Kockázatai a verseny a megújítással/visszavonással, hibás visszadátumozás, duplikált audit, többletzárolás és nagy kötegek. Bevezetés előtt rögzíteni kellene a mezőszemantikát, friss zárolt vizsgálatot, idempotenciát, terhelési korlátot és éles ütemezést/monitorozást. Ilyen mechanizmust itt nem implementáltunk. A törlés külön megőrzési döntés, nem azonos az expired-re állítással.

**Tesztek:** a korábbi `SessionTimeoutTest` pontos idle/abszolút határ, megújíthatatlanság, olvasási nem-megújítás, policy miatt lejárt régi rekordok számlálása és tiltott PDF/üzleti művelet esetei megmaradtak. Két új adatsoros regresszió (`test_unobserved_expiry_is_excluded_without_writing_and_observation_records_its_own_time_once`) idle/abszolút esetben kérés nélküli időmúlást modellez, kizárja a lejárt rekordot új érvényes bejelentkezés listájából, igazolja a tárolt authenticated állapot megőrzését, a hozzáférés tiltását, a felismerési időt és az egyszeri auditot. Ez determinisztikus szimuláció, nem a felhasználó Laragonjának leállítása. Nincs ütemezett rendező, ezért annak konkurencia-/batch-lefedettsége sincs; csak külön fejlesztésnél lenne szükséges.

### B. Mobilos munkamenetkártyák

A fejléc régi flexsorában a `flex-1; min-width:0` eszközszöveg a mellette maradó teljes jelvény/gomb miatt nagyon keskenyre zsugorodott. Az `overflow-wrap:anywhere` a maradék helyen betűnkénti tördelést is engedett; a flex-wrap nem adott megbízható eszköznév-szélességet. Az ikon sem kapott külön zsugorodásvédelmet.

A `resources/views/profile/sessions.blade.php` jelenlegi kártyája kétoszlopos gridet használ (ikon + minmax(0,1fr) szöveg), a jelvény keskeny nézetben a szöveg alá kerül. A meglévő sm töréspont felett a jelvény harmadik oszlopba kerül. Az egyéb kártyák keskenyen függőlegesek, a megszüntetés külön sor; szélesebben az eredeti vízszintes elrendezés marad. Az ikon nem zsugorodik. A szöveg természetes szóhatárokon törik, csak ténylegesen túl hosszú egybefüggő szóra marad `break-words` védelem. A munkalap külső grid-eleme explicit `min-w-0` méretezést, a helyi megszüntető trigger a rendelkezésre álló helyhez igazodó maximális szélességet kapott. Nincs fix magasság, rejtett információ, kisebb betűméret, abszolút pozicionálás vagy böngészőspecifikus ág. A timeout modal és minden munkamenet-JavaScript változatlan.

A privát `profile-sessions-fixture.php` új `layout` állapota rövid és hosszú, az adatmezők megengedett hosszába illő neveket, egyetlen/több bejelentkezést és különböző eszköz-/hitelesítési feliratokat készít kizárólag a már védett elkülönített tesztadatbázisban. Az új `profile-session-header.spec.js` 320, 360, 375, 390, 414, 768, 1024 és 1440 × 930 CSS pixelen vizsgálja a tényleges geometriát: minimum szöveghely, nem zsugorodó ikon, badge/gomb megfelelő sora, átfedés- és túlcsordulásmentesség. DOM Range-mérés igazolja, hogy a rendelkezésre álló helyre kiférő szavak nem törnek karakterenként. Mindhárom teljes dátummező pontos alakját is ellenőrzi, és a megszüntető modal megnyitása/bezárása megmarad.

### Ennek az utóellenőrzésnek a fájljai és eredményei

Módosított alkalmazásfájl: kizárólag `resources/views/profile/sessions.blade.php`. Tesztek: `tests/Feature/SessionTimeoutTest.php`, `tests/Browser/profile-sessions-fixture.php`, új `tests/Browser/profile-session-header.spec.js`. Dokumentáció: ez a meglévő dokumentum. Nincs lejárati/munkamenet-, jogosultsági vagy hitelesítési üzletilogika-változás.

A végleges alkalmazáskódon az egybefüggő, célzott Laravel-kör **119/119**, **820 assertion**, 8,14 s (`SessionTimeoutTest`, `ProfileSessionsTest`, `SessionTimeoutPresentationTest`, `SessionPresentationTest`, `SessionRegistryTest`, `SessionQueryCountTest`, `ProfileVisualTest`, `ProfileNavigationTest`). Ez nem a teljes alkalmazás Laravel-csomagjának újrafuttatása. A teljes JavaScript-egységtesztkészlet **41/41**, kihagyás és hiba nélkül. A production build sikeres, 2,31 s; a JavaScript asset változatlan `app-DqqUSDo_.js`, a stíluslap `app-5aQrSn-k.css`. A módosított két PHP-teszt/fixture és az új JavaScript-specifikáció szintaxisa hibamentes. A `git diff --check` sikeres.

Az első normál viewportos Chromium-kártyakör **3/3** volt. Az első szélesebb, 56 esetes Chromium-regresszió **55 sikeres, 1 hibás** eredményt adott: a korábban létező profilteszt 200%-os alapbetűméretnél oldalszintű túlcsordulást jelzett. Az új kártyatesztet ezért 125/150/200%-os betűméret-próbával is bővítettük; ez **2/3**, majd az egyetlen hibás eset további diagnosztikája **0/1** lett. A hiba 375 px szélességnél **378 px** dokumentumszélességet jelentett több munkamenettel. A külső grid-elem automatikus minimális szélességét és a helyi trigger méretezését javítottuk, az eredeti elvárást nem lazítottuk. A javítás utáni három új eset és a korábban hibás teljes profilgeometriai eset közös, célzott köre **4/4**, 23,6 s. Ez nem teljes 56-os újrafutás.

A végső teljes érintett Playwright-kör ugyanazt a hat teljes specifikációt futtatta motoronként, sorban, egy workerrel, retries=0, trace/screenshot/video nélkül: `profile-session-header`, `profile-sessions`, `profile-sessions-ui`, `session-timeout-finalization`, `session-timeout-stability`, `session-timeout`. Ez **56 eset motoronként**, nem a teljes alkalmazás Playwright-készlete. A korábbi `ERR_NO_BUFFER_SPACE` miatt nem volt párhuzamos böngészőmotor-futtatás. A mostani kezdeti hibák tényleges megjelenítési hibát, nem ilyen erőforrásproblémát jeleztek. A végső futások explicit külön kimeneti mappát kaptak.

| Végleges alkalmazáskód, teljes érintett kör | Eredmény |
| --- | --- |
| Chromium | **56/56**, 3,4 perc; az első 55/56 után teljes újrafutás |
| Firefox | **56/56**, 3,6 perc; első teljes kör |
| WebKit | **56/56**, 3,9 perc; első teljes kör |

A mostani körben nem volt kihagyott vagy automatikusan újrapróbált eset; a kezdeti sikertelen és a célzott futásokat fent külön rögzítettük. A végleges, javított alkalmazáskódhoz tartozó ismert automatizált hiba nem maradt. A teljes alkalmazás összes Laravel-/Playwright-tesztjét és MySQL-konkurenciacsomagját ebben a tisztán felületi javításban nem futtattuk újra; korábbi eredményt nem tüntetünk fel mostani futásként.

A HEAD, ág, staging, `.env` és konfigurációs fájlok a kör eleji ellenőrzőösszegekkel megegyeznek; a build manifest minden hivatkozott fájlja létezik. A korábbi módosítások megmaradtak. Nem futott helyi üzleti adatbázismódosítás, reset, seeder, migráció, állapotrendező vagy időkorlát-konfigurálás; nincs új függőség, commit, push vagy ágváltás. A saját ideiglenes tesztkimeneteket a végső ellenőrzést követően eltávolítottuk (23 saját előtagos fájl/könyvtár). Az első összetett parancs alapértelmezett `test-results` mappájában keletkezett egyetlen saját hibakimenetet és annak azonosított állapotjelzőjét is célzottan eltávolítottuk, más meglévő fájl törlése nélkül. Képernyőkép, videó vagy ZIP nem készült. A felhasználó meglévő kézi tesztkiszolgálóját nem állítottuk le.

### Rövid kézi ellenőrzés

Indítás: `node tests/Browser/run.mjs --manual-timeouts`. Csak a kiírt elkülönített loopback cím és tesztfiók használható; itt 3 perc idle és 8 perc abszolút korlát érvényes. Foglalt portnál külön PowerShell-ablakban `$env:INVENTORY_BROWSER_PORT='8020'` adható meg. Leállítás: `stop` + Enter vagy Ctrl+C. A meglévő kézi tesztkiszolgálót nem állítottuk le.

1. Chrome-ban és Firefoxban nyisd meg a Profil → Munkamenetek és eszközök oldalt 320 × 930 nézetben. A böngésző/platform olvasható, a jelenlegi jelvény alatta legyen.
2. Második privát böngészőablakból is jelentkezz be ugyanazzal a tesztfiókkal, majd az elsőben Lista frissítése. A másik kártya gombja keskenyen külön sorba kerüljön; megnyitás és Mégse/Esc után maradjon használható.
3. Próbálj 360–414 px nézetet, majd 768/1024/1440 px szélességet. Szélesen a jelvény/gomb ismét a jobb oldalon legyen. Ne legyen oldalszintű vízszintes görgetés.
4. Ellenőrizd a fizikai telefonos megjelenítést és valódi 125/150/200%-os böngészőzoomot is; az automatizált CSS viewportpróba ezt nem helyettesíti.
5. A korábban elfogadott timeout modal két gombja, piszkozatmegőrzése, pontos dátumai és kék lejárati üzenete maradjon változatlan.

A javítás implementációja és automatizált ellenőrzése nem jelenti az új kártyafejlécek végleges kézi elfogadását.

---

## Aktuális működés a legutóbbi kézi ellenőrzés után

Ág: `feature/adatvedelmi-es-biztonsagi-velegesites`. A kör 312 meglévő Git-bejegyzéssel indult. A szerveroldali munkamenet-ellenőrzés és lejárati döntések nem változtak; a `SessionRegistry::timing()` csak megjelenítési metaadatot kapott. Nincs migráció, függőség, normál időkorlát- vagy időzóna-konfiguráció változás. A kék login-tájékoztatások és a négy visszajelzési típus változatlan.

### Bizonyított hibaokok és javítás

A modal kattintását a globális aktivitásfigyelő a gyökérelem alapján már kizárta. A nyugtázás azonban meghagyta a `pendingInput` értékét, és a `sendActivity()` abszolút figyelmeztetés alatt, nyitott modalnál is elküldhette egy korábbi szerkesztés várakozó jelzését. A `tick()` a modal bezárása után is hívja ezt a függvényt. Ezért a nyugtázás után, új szerkesztés nélkül is létrejöhetett egy mintavételezett aktivitási POST. A reprodukcióban a várt 0 helyett 1 POST ment ki; két Node-regresszió ugyanezt külön bizonyította. Az első célzott Node-futás 20 esetéből 18 sikeres és 2 hibás volt; a javítás utáni teljes JavaScript-kör 41/41. Ez nem a nyugtázó művelet explicit megújítási kérése volt.

A figyelő most nyitott lejárati modal alatt nem gyűjt és nem küld implicit aktivitást; a blokkoló figyelmeztetés megnyitása és az abszolút nyugtázás törli a még el nem küldött korábbi jelzést. Egy már szerverhez érkezett kérés eredményét nem próbáljuk visszacsinálni. A bezárás utáni új, valódi szerkesztés a változatlan mintavételezési szabály szerint működik; ezt a pozitív ágat is ellenőrzi a böngészős teszt. A fókusz, láthatóság és állapot-GET nem megújítás. A késői és megszakított válaszok generációs védelme megmaradt.

A dátumhiba két külön íróból származott: a Blade `Y.m.d. H:i` alakban renderelt, az `accept()` viszont `Intl.DateTimeFormat('hu-HU', {dateStyle:'short',timeStyle:'short'})` eredménnyel írta felül az idle szöveget. A korrigált tesztórával a nyers kezdeti HTML helyes volt; a fókusz utáni frissítés a várt `2026.01.05. 08:18` helyett `2026. 01. 05. 8:18` értéket adott. Külön szerveroldali kezdeti formázási hibát nem állapítottunk meg.

A közös `SessionPresentation::dateTime()` a már beállított alkalmazás-időzónában állítja elő a `YYYY.MM.DD. HH:mm` szöveget. A JSON-állapot `presentation` mezője az `idle`, `absolute`, `effective` megjelenítési értéket és a `reason` indokot adja. Az első Blade-render és minden sikeres kliensoldali frissítés ugyanebből dolgozik; nincs lokalizált kliensoldali újraformázás, szóköztörlő utómunka vagy időzített DOM-korrekció. A relatív munkamenet-idők megmaradtak. A hónap/nap/óra/perc vezető nulláját, éjfélt és eltérő beállított időzónát is teszteljük; nincs fix UTC+1/+2 eltolás.

### Végleges műveleti mátrix

| Mód | Másodlagos művelet | Elsődleges művelet | Eredmény |
| --- | --- | --- | --- |
| Inaktivitási | Kijelentkezés | Munkamenet folytatása | A meglévő explicit, szerver által ellenőrzött megújítás. |
| Összevont | Kijelentkezés | Munkamenet folytatása | Megújítás, abszolút figyelmeztetés nyugtázása, bezárás. |
| Abszolút, beleértve az azonos határidőt | Kijelentkezés | Vissza a munkához | Nyugtázás és bezárás, megújítási kérés nélkül. |

Az összevont módban két számláló és az idle kiemelése marad. Kiegészítő szöveg: „A munkamenet folytatásával az inaktivitási idő megújul, de a végső határidő nem hosszabbítható meg.” Nincs harmadik fő művelet vagy Mégse. Az explicit folytatás közös gombot használ idle/overlap módban; sikert csak friss szerverválasz igazol. A valódi hálózati hiba külön állapotellenőrző művelete megmarad, nem üzleti vagy megújítási kérés automatikus ismétlése.

### Tényleges lejárat és frissítési szerződés

A biztonsági kártya eredeti kéthasábos időtartamai és külön idle/abszolút határidői megmaradtak. Alattuk finom elválasztás után szerepel a hangsúlyos tényleges lejárat és indoka. Az érték a már létező `SessionTimeouts::deadlines()` szerveroldali `effective` eredménye. Normál állapotban a két határ korábbija, egyezéskor az abszolút ok az irányadó; ezt a valódi `expiredReason()` eredményével is összevetjük. A már meglévő technikai tárolási korlátot sem kerüljük meg: ha kivételesen az rövidebb, annak szerveres tényleges ideje és külön technikai indoka jelenik meg. A nyers idle határ lehet későbbi az abszolútnál.

A kliens nem választ új lejárati okot és nem hoz új hozzáférési döntést: a négy mezőt együtt, a sikeresen elfogadott szerverállapotból frissíti. Hiányzó megjelenítési adat esetén nem marad korábbi dátum: „Nem állapítható meg” szerepel. A sorszámvédelem miatt régi válasz nem írhatja felül az új dátumokat vagy az indokot. Állapotfrissítés, folytatás, focus/visibility esemény, restauráció, Vissza/Előre és a Lista frissítése ugyanazt a szerződést használja. Az automatizált fókusz-/restaurációs esemény nem azonos a fizikai Alt+Tab vagy biztos BFCache-találat manuális ellenőrzésével.

### Ennek a körnek a módosított fájljai

- `app/Support/SessionPresentation.php`
- `app/Services/SessionRegistry.php` – kizárólag a `timing()` megjelenítési kimenete.
- `resources/js/components/session-timeout.js`
- `resources/views/components/session-timeout.blade.php`
- `resources/views/components/session-time.blade.php`
- `resources/views/profile/sessions.blade.php`
- `tests/Feature/SessionTimeoutPresentationTest.php`
- `tests/JavaScript/session-timeout.test.mjs`
- `tests/Browser/session-timeout-fixture.php` – kizárólag az elkülönített adatbázis új tesztállapotai.
- `tests/Browser/session-timeout-finalization.spec.js`
- `tests/Browser/session-timeout-stability.spec.js`
- `tests/Browser/session-timeout.spec.js`
- `tests/Browser/profile-layout.spec.js` – a belépési/navigációs tesztsegéd és a szándékos kilépések natív megerősítése.
- `tests/Browser/profile-sessions.spec.js` – az MFA-mező ellenőrzése előtt a bejelentkezési átirányítás és DOM-betöltés megvárása.
- A jelen dokumentum és a közvetlenül kapcsolódó `9-e-4-3-munkamenet-idokorlatok-es-lejarati-figyelmeztetesek.md`.

### A mostani kör automatizált ellenőrzései

A különleges lejárati állapotokat kizárólag a véletlen nevű/elkülönített tesztadatbázisban állítjuk be. A production build az összes böngészős végső kör előtt elkészült; futás közben nem töröljük vagy cseréljük az asseteket. A Chromium, Firefox és WebKit végső csomagja egymás után, egy workerrel, retries=0 és trace/screenshot/video nélkül fut; nincs párhuzamos böngészőmotor-terhelés a korábbi `ERR_NO_BUFFER_SPACE` miatt.

A célzott első kör 35 esetéből 34 sikeres volt. A másik biztonsági modalnál egy már meglévő fixture-versenyt azonosítottunk: a megnyitó kattintás aktivitási POST-ja még folyamatban lehetett, amikor a teszt 90 másodperces idle határt írt az adatbázisba. A pillanatképben a normál 12:15 szerepelt a beállítani kívánt 12:01 helyett; emiatt helyesen nem jelent meg lejárati banner. A teszt most megvárja a megnyitáshoz tartozó valódi aktivitásválaszt a fixture átállítása előtt, és a következő JSON-válasz 90 másodperces határát is külön ellenőrzi. Az eredeti banner-, fókusz- és jelszómegőrzési elvárás megmaradt. Az önálló javított eset 1/1.

A reprodukció első dátumtesztjeiben két tesztelőkészítési eltérést is korrigáltunk: a privát router másodperces ISO-órát vár, nem ezredmásodperces alakot; a fókusz miatti lekérésnél a teszt az utolsó ellenőrzés kliensoldali időbélyegét az ötmásodperces ritkítási tartományon kívülre állítja, majd tényleges HTTP-választ vár. A javított tesztórával a nyers első HTML formátuma helyes volt, és az eredeti kliens fókusz utáni hibás alakja külön, pontos szöveges összehasonlítással reprodukálhatóvá vált. Nem módosítottuk a router időóra-szerződését vagy a normál ritkítást.

Az első Firefox-zárókört 29 lezárt eset után megszakítottuk a hibák elkülönítésére: **27 sikeres, 2 hibás**, nem teljes 85-ös eredmény. Az egyik a helyreállítási kódra váltás utáni fókuszellenőrzés volt. Ugyanez külön diagnosztikai ismétlésben **3/3** sikeres; az eredeti fókuszelvárást és az alkalmazás MFA-kódját nem módosítottuk. A szórványos első fókuszhiba pontos okát nem állítjuk bizonyítottnak.

A másik Firefox-hiba a hosszú profilteszt 120 másodperces megszakadása és az átmeneti dokumentumon végzett `localStorage`-értékelés „The operation is insecure” hibája volt. A köztes profilfutásokat diagnosztikához megszakítottuk; ezek nem teljes sikeres négyes körök. A teszt belépési segédje a jelszó/MFA utáni navigáció és DOM-betöltés megvárása nélkül térhetett vissza. A másik vizuális eset szándékosan módosított jelszóűrlapot hagyott el; a diagnosztika tényleges `beforeunload` párbeszédablakot rögzített. A segéd most megvárja az elvárt céloldalt, és a teszt kifejezetten elfogadja a szándékos navigációhoz tartozó natív mentetlenadat-figyelmeztetést. Az alkalmazás védelme bekapcsolva marad, az ismeretlen típusú natív párbeszédablak a tesztben hiba. Nem emeltük az időkorlátot és nem változtattunk geometriai elvárást.

Az instrumentált profilpróba 3/4 volt: a diagnosztikai segédben először túl általános dashboard-célt adtunk, ami a kötelező MFA-beállításhoz irányított vezetőnél helytelen. Ezt explicit elvárt céloldal-paraméter váltotta fel; a vezető MFA-kapujának eredeti külön ellenőrzése megmaradt. A végleges profilsegéddel a Chromium teljes profilspecifikációja **4/4**, 47,2 s. A korábbi Chromium 85/85 alkalmazásregressziót ez az új, célzott tesztsegéd-ellenőrzés egészíti ki; nem tekintjük automatikusan a teljes 85 eset újrafuttatásának.

A WebKit első teljes köre **81/85** volt. Mind a négy hiba a `profile-sessions.spec.js` belépési segédjénél állt meg: a várt dashboard helyett az MFA-kihívás maradt látható, mert a segéd az átirányítás és DOM-betöltés megvárása nélkül vizsgálhatta a kódmezőt. A segéd most megvárja az új dokumentumot, majd továbbra is valódi érvényes kóddal fejezi be az MFA-t, és ugyanazt a dashboard-célt követeli meg. Nincs MFA-kihagyás vagy elvárásgyengítés. Ezt külön régi tesztelőkészítési regresszióként kezeljük; a végleges WebKit-kör teljes ismétlése lent külön szerepel.

A teljes Laravel-csomag **1882/1882** (23 844 assertion, 335,71 s), a teljes JavaScript-egységtesztkészlet **41/41**. A MySQL időkorlátcsomag **23/23, 127 assertion**, a saját munkamenetek csomagja **32/32, 236 assertion**; a lejárati és visszavonási/belépési konkurenciapróbák **18/18** és **38/38**, az MFA és token csomagok **9/9–9/9**. A megfelelő teszt-folyamatkörnyezet `APP_ENV=testing`, `MAIL_MAILER=array`, tényleges levélküldés nélkül.

A szintaxisellenőrzés 4 PHP- és 7 JavaScript-fájlon hiba nélküli. A production build 3,14 s alatt sikeres; JS `app-DqqUSDo_.js`, a változatlan vizuális stíluslap `app-if6TeC8L.css`. A teljes üzleti 244-es és általános MySQL lista/statisztika/PDF 570-es csomag újbóli futtatása nem indokolt: nem változott szerveroldali jogosultsági, tranzakciós, készletkönyvelési vagy lejárati döntés. A teljes Laravel és a saját session/MFA/token MySQL-próbák mellett a böngészős visszavonási regresszió HTML/JSON/PDF hozzáférés-elutasítást is ellenőriz.

A végső, motoronként egybefüggő körben ugyanaz a kilenc teljes specifikáció fut: `session-timeout-finalization`, `session-timeout-stability`, `session-timeout`, `auth-session`, `email-validation`, `profile-sessions-ui`, `profile-sessions`, `profile-layout`, `mfa`. Ez **85 eset motoronként**, nem a teljes alkalmazás összes Playwright-tesztje. A dokumentum későbbi 1871-es, 69-es és 220/221-es számai az előző fejlesztési kör történeti eredményei.

| A mostani kör végső böngészős futása | Eredmény |
| --- | --- |
| Chromium, egybefüggő, retries=0, 1 worker | **85/85**, 5,7 perc |
| Firefox, egybefüggő, retries=0, 1 worker | **85/85**, 6,9 perc; az első megszakított kör után teljes újrafutás |
| WebKit, egybefüggő, retries=0, 1 worker | **85/85**, 7,1 perc; a kezdeti 81/85 után teljes újrafutás |
| Profil-elrendezés, végleges navigációs segéddel, Chromium | **4/4**, célzott teljes specifikáció, 47,2 s |
| Saját munkamenetek, végleges belépési segéddel, Chromium / Firefox | **11/11 és 11/11**, célzott teljes specifikáció, 1,0 / 1,1 perc |

A WebKit 85-ös újrafutása már mindkét pontosított tesztsegédet tartalmazta. A Chromium és Firefox teljes 85-ös körének alkalmazáskódja végleges volt; az utólagos belépési tesztsegéd-pontosítást a külön 11-es, a profil-navigációs segédet a külön 4-es kör ellenőrzi. Ezeket a célzott kiegészítéseket nem állítjuk újabb teljes 85-ös futásnak.

A geometriai próbák 320, 375, 768, 1024, 1280, 1440 és 1920 px szélességet és mindkét oldalsávállapotot lefedik, a profilok még szélesebb nézetet is. A CSS-méretezés és a szövegnagyítás nem natív böngészőzoom. A fizikai OS-alkalmazásváltást és a natív zoomot a kézi elfogadási menet külön tartalmazza.

### Záró integritás és takarítás

A kör elején rögzített `.env` és konfigurációs fájlok ellenőrzőösszege a végén megegyezik. A HEAD, ág és staging tartalma megegyezik a kezdő állapottal; a working tree a kért javításokat és a megőrzött korábbi módosításokat tartalmazza. A normál Laragon-adatbázison nem futott reset, seedelés vagy üzleti adatot módosító művelet. A tesztfuttatók saját, ellenőrzött útvonalú/adatbázisnevű környezeteit használtuk. A build manifest minden hivatkozott fájlja létezik; a production build megmarad a működéshez.

A két saját, ideiglenes diagnosztikai tesztmásolatot eltávolítottuk; az eredeti tesztelvárások megmaradtak. A `9e431g*` tesztkimeneteket és az e futások által létrehozott ismert geometriafájlokat a beszámoló rögzítése után eltávolítottuk. Képernyőkép-, videó- vagy ZIP-fájl nem készült. Más korábbi felhasználói fájlt vagy kézi tesztkiszolgálót nem törlünk és nem állítunk le. Nincs commit, push, merge, ágváltás vagy automatikus továbblépés.

### Célzott kézi elfogadás

Indítás: `node tests/Browser/run.mjs --manual-timeouts`. Csak a kiírt loopback cím és tesztfiók használható. A kézi kör 3 perc idle / 8 perc abszolút korlátja, az elkülönítés és leállításkori takarítás változatlan. Foglalt port esetén külön PowerShell-folyamatban `$env:INVENTORY_BROWSER_PORT='8020'` adható meg; a normál `.env` nem változik. Leállítás: `stop` + Enter vagy Ctrl+C.

1. Chrome-ban és Firefoxban nyiss egy-egy tesztbejelentkezést. Az inaktivitási modalon pontosan Kijelentkezés és Munkamenet folytatása szerepeljen.
2. A harmadik perc körül az összevont modalon is csak ez a két művelet legyen, két számlálóval. Ne legyen külön Vissza a munkához vagy Inaktivitási idő megújítása gomb a modalon.
3. Új/szerkesztett felhasználó vagy új készletmozgás nem titkos piszkozatával folytass: bezárás, megőrzött adatok, nincs automatikus mentés vagy azonnali visszanyitás.
4. Abszolút módban Vissza a munkához legyen az elsődleges gomb. A nyugtázás ne küldjön aktivitás-POST-ot; a későbbi új valódi szerkesztés továbbra is jelezhet aktivitást. Ha az aktuális abszolút figyelmeztetést már nyugtáztad (akár sikeres összevont folytatással), a kompakt számláló marad, nem kell új abszolút modalt várni.
5. A Munkamenetek és eszközök kártyán a tényleges lejárat és indoka egyezzen a korábbi határidővel; azonos határnál a maximális élettartam legyen az ok.
6. Frissítsd az oldalt: már az első megjelenés `YYYY.MM.DD. HH:mm`, vezető nullákkal és az idő előtt egy szóközzel történjen.
7. Fizikailag válts másik alkalmazásra, majd vissza (Alt+Tab). A dátum ne váltson szóközös alakra; ne jelenjen meg indokolatlan sárga hálózati sáv.
8. Várj állapotfrissítést, folytass, válts böngészőfület, használd a Lista frissítését és a Vissza/Előre navigációt: a formátum és a négy összetartozó kártyamező maradjon helyes.
9. Hasonlítsd össze Chrome és Firefox működését; az első Firefox-fókuszjelenség miatt az MFA helyreállítási módjára váltás fókuszát is ellenőrizd. Próbálj 320–1920 px nézetet, nyitott/összecsukott oldalsávot és valódi 125/150/200%-os böngészőzoomot.
10. Friss belépéssel ne folytasd az idle figyelmeztetést: 3 perc után kijelentkezés. Másik friss belépéssel maradj aktív: 8 percnél így is kijelentkezés. A kék indoklás és az abszolút határ megváltoztathatatlansága maradjon meg.

A fizikai alkalmazásváltás, natív zoom és manuális elfogadás a felhasználó ellenőrzésére vár. Az első, elszigetelve és a megismételt teljes körben nem visszatérő MFA-fókuszhiba pontos okát nem állítjuk véglegesen tisztázottnak. Ez a dokumentum nem jelenti a 9/E.4.3.1 végleges manuális elfogadását.


> Az alábbi korábbi körök megállapításai és teszteredményei történeti adatok. A mostani, irányadó működést a dokumentum elején a legutóbbi kézi ellenőrzés utáni javítás írja le. A korábbi futások számait nem tekintjük a mostani futások eredményének.

## Hatókör és megőrzött állapot

Ág: `feature/adatvedelmi-es-biztonsagi-velegesites`. Induláskor 297 Git-bejegyzés volt; a korábbi fejlesztések megmaradtak. Nem történt commit, push, merge vagy ágváltás. A helyi Laragon-adatbázis, felhasználók, jelszavak, MFA-beállítások, munkamenetek és `.env` nem változtak. Nincs új migráció vagy alkalmazásfüggőség.

A változás a kliensoldali figyelőre, a közös modal megjelenítési lehetőségeire, az e-mail-mezők közös visszajelzésére és az időtartamok formázására terjed ki. A `SessionRegistry`, `SessionTimeouts`, middleware-ek, végpontok, zárolások és biztonsági szabályok e szakaszban változatlanok. Nem indult el a 9/E.4.3.2 vagy 9/E.4.4.

## Jelenségek és bizonyítékok

| Jelenség | Vizsgálat és következtetés |
| --- | --- |
| Alsó sárga doboz | A `components/session-timeout.blade.php` alkalmazásszintű sávja. Eredetileg másik modal/folyamatban lévő beküldés mellett elhalasztott figyelmeztetés, tudomásul vett abszolút figyelmeztetés, hálózati bizonytalanság és megszűnés megjelenítésére szolgált. Ezeket összekeverte. Nem Firefox böngészőüzenet. |
| Ismétlődő hiba | A sáv egyszerre írta ki a `banner` és az `error` értékét; a catch ág ugyanazt a mondatot mindkettőbe betehette. Nyitott modalban is megismétlődhetett. Most egyetlen helyen jelenik meg. |
| Régi hálózati hiba megerősített lejárat előtt | Új egységteszt bizonyította: egy korábbi network error után a 401-es lezárás meghagyta az error értékét, így az error-or-banner megjelenítés a régi hibát választhatta. A stop állapotváltás most törli a korábbi hibát. A regresszió javítás előtt elbukott, utána a megerősített lejárati szöveg az egyetlen aktuális állapot. |
| Folytatás után megmaradó inaktivitási ablak | Bizonyított a 3/8 perces környezetben: belépés t=0, folytatás t=61, majd új folytatás t=181. A második megújítás után az idle határ t=361, az abszolút t=480. A warning az abszolút közelsége miatt igaz, a régi kind viszont a korábbi idle határból számolt, és hibás inaktivitási ablakot tartott nyitva. A regresszió javítás előtt „Hamarosan lejár…” szöveget kapott az elvárt abszolút figyelmeztetés helyett. |
| Mégse és azonnali újranyitás | A nem elrejthető native modalhoz az actions slot közös sablonja mégis automatikus Mégse gombot adott. Ez bezárta az ablakot, de nem szüntette meg az indokolt warning állapotot, ezért a következő tick újranyitotta. Most a közös komponens az actions ágban is tiszteletben tartja a dismissible tulajdonságot. |
| Sávból indított műveletek hibás célcíme | Új regresszióval bizonyított: az abszolút sáv megújító gombjára kattintás nem küldött kérést az aktivitásvégpontra. Az Alpine `$el` a kifejezést kiváltó gomb lehetett, a kód pedig annak datasetjében kereste a végpontot. A komponens inicializáláskor rögzített gyökéreleme a mérvadó, a sáv és modal ugyanazt a helyes végpontot használja. Ez az ellenőrző gombot is érinthette. |
| Normál navigáció és megszakadó fetch | A régi capture click kezelő a dokumentumnavigációt indító hivatkozásra is indított fölösleges aktivitás-POST-ot. Az új dokumentum önmagában is szerveroldali aktivitás. A fetch megszakadása a pagehide előtt hibaként kerülhetett feldolgozásra. Most a valódi, nem megakadályozott dokumentumnavigáció külön életciklus, érvényteleníti a régi kérésgenerációt; nincs fölösleges link-POST. A felhasználó által lemondott navigáció után legfeljebb olvasási ellenőrzés következik. |
| Friss oldal önmagában hibás modalja | Az abszolút időablak előtti, frissen megnyitott felhasználó-létrehozás a javítás előtti Chromium-próbában is helyesen bezárta a modalt, és megtartotta a piszkozatot. A jelentett összes manuális előfordulást nem lehet egyetlen bizonyított okkal azonosítani. |
| Alacsony ablak | A 360 px magas próbában a fő gomb alsó széle 413 px-re került. Az automatikus figyelmeztetés a közös modal választható, tapadó műveletsávját használja. |
| Visszaállítás közben megszakított friss ellenőrzés | Mindhárom motoron reprodukáltuk: a szülő pageshow kezelője elindította a friss GET-et, majd a beágyazott securityDialog clear metódusa megszakította. A dialog nem deklarált saját controller mezőt, ezért Alpine-scope-örökléssel a szülő aktív AbortControllerét érhette el. Most mindkét komponensnek saját, null értékkel deklarált kontrollere van. Az új egységteszt örökölt szülői és saját kérés mellett is ellenőrzi a határt. A visszaállítási böngészőteszt ettől függetlenül a teljes eseménysort vizsgálja. |
| Tört óraszám | A sablon közvetlenül osztott 3600-zal. Most közös magyar formázó ad például 8 percet vagy 1 óra 30 percet, a tényleges határidőszámítás módosítása nélkül. |
| WebKit mobilos modulmenü-link | Az MFA-profil navigációs tesztje a Személyes adatok menülinkre kattintva a régi oldalon maradt. Izolált diagnosztikában a dokumentumig nem jutott el link-click esemény; a session nem volt ended/checking/leaving állapotban. A menü null relatedTarget értékű focusout-ja túl korán elrejtette a kattintandó elemet. A null átmenet már nem zárja be, a valódi külső fókusz, natív light-dismiss és Esc változatlan. Az eredeti click-kezelő megmaradt. Ugyanaz a hét szélességes MFA-navigációs próba ezután Firefoxon és WebKiten is sikeres. |
| WebKit mobilos oldalsáv fókusza | A teljes célzott körben a Tab-próba egy lépésben a menün kívüli aktív elemet talált. A régi csapda csak a DOM-lista első/utolsó elemén avatkozott közbe, míg WebKit natív Tab-sorrendje kihagyhat linkeket. A közös kezelő most minden sima Tab/Shift+Tab lépésnél a látható menüelemek között mozgat. Nincs user-agent ág, a böngésző Ctrl/Meta/Alt gyorsbillentyűit nem fogja el. |

Ugyanez a WebKit-próba a Tab-javítás után az Esc utáni fókuszvisszatérés külön hibáját is megmutatta: a motor kattintáskor nem feltétlenül fókuszálja a nyitógombot, ezért a natív dialog-visszaállítás önmagában nem elég. A bezárási életciklus most explicit, egyszeri fókuszt ad vissza a látható triggerre; az újranyitott menüt és a desktop-átméretezés saját fókuszkezelését nem írja felül.

A szélesebb MFA-tesztek korábbi segédje a belépési kattintás után rögtön új goto-t indíthatott, anélkül, hogy ellenőrizte volna a belépés eredményének betöltését. Most a belépési oldal tényleges elhagyása és a dokumentum betöltődése, kijelentkezésnél a login céloldal is megvárt feltétel. Az üzleti, faktor- és fókuszelvárások nem gyengültek.

**Firefox-specifikusság:** a felhasználó helyi Firefoxában látott teljes eredeti eseménysor nem bizonyítottan kizárólag Firefox-hiba. A megszakítás/pagehide sorrendjétől függő régi hibautat az eseménykezelésből azonosítottuk; a navigáció alatti késői megszakítás külön egységtesztet kapott. Nincs user-agent alapú kivétel, Firefox-CSS vagy általános hibaelnyelés. A motorok eltérő fókusz- és renderelési időzítését valódi Firefox/WebKit próbák ellenőrzik. Playwright WebKit nem manuális Safari-teszt.

## Végleges állapotkezelés

- Érvényes: nincs állandó figyelmeztetés. Szokásos állapotlekérés nem jelent folytatási bizonytalanságot, és nem blokkolja az érvényes felhasználói aktivitást.
- Inaktivitási warning: közös, nem elrejthető modal, egy látható cím, kiemelt tabuláris számláló, Kijelentkezés és Munkamenet folytatása. Nincs Mégse, Esc-kerülőút vagy hallgatólagos hosszabbítás.
- Folyamatban lévő folytatás: látható folyamatjelzés, letiltott ismételt beküldés, szerverválasz utáni állapotváltás. A környező űrlap megmarad, nincs reload.
- Abszolút warning: külön szöveg és abszolút visszaszámláló. Ha az idle előbb következik be, az összevont mód két számlálója jelenik meg, és a Munkamenet folytatása megújít. A Vissza a munkához kizárólag az abszolút módban érhető el; csak tudomásulvétel, nem POST.
- Tudomásul vett abszolút warning: kis, normál dokumentumfolyamban lévő sáv, nincs nagy lebegő panel és hálózati hibának látszó ellenőrző gomb. A korábbi idle határt továbbra is közli. Tényleges munka továbbra is küldhet ritkított aktivitást, az abszolút plafon változatlan.
- Tudomásulvétel lapváltáson/több fülön: kizárólag a nyilvános scope-hoz és abszolút határidőhöz kötött megjelenítési jelölő tárolódik. Nincs titok, mezőérték vagy hitelesítési felhatalmazás. A koordináció után a többi fül a szerverrel ellenőriz.
- Bizonytalan POST / hálózati hiba: egyetlen magyar hiba, nincs optimista hosszabbítás vagy automatikus újraküldés. Az új üzleti műveletek a friss ellenőrzésig blokkoltak; az ellenőrzés GET.
- Kliens szerint elért határ: ellenőrzés és blokkolás, nem önkényes szerveroldali kijelentkezés állítása. Offline állapot nem jelenhet meg megerősített lejáratként.
- Szerverrel megerősített megszűnés: a meglévő szerverflash és biztonságos belépési útvonal mellett átirányítás. A 409/419 elavult oldalkontextus továbbra is frissítést igényel, nem új session átvételét.
- Oldalelhagyás: generációváltás, megszakítás, nincs régi hibafelirat. Pagehide után nem fut régi callback; pageshow/BFCache friss olvasással áll helyre. Nincs új állandó beforeunload figyelő, amely Firefoxban önmagában rontaná a BFCache használatát.

A figyelő továbbra is szerveridőből és monoton eltelt időből számol. A visszaszámláló nem aria-live régió; a halasztott sáv szövege nem változik másodpercenként. A modal fókuszát a ténylegesen megfelelő fő gomb kapja a következő kirajzolásban, a közös párbeszédablak-rendszer megtartásával.

## E-mail-validáció

A `email-validation.js` dokumentumszintű közös invalid/input kezelője a natív `ValidityState` mezőit használja. Nincs új reguláris kifejezés, fiókkeresés, szerverpolicy-változás vagy `setCustomValidity`-ben beragadó régi állapot.

A széles regresszió bizonyította, hogy egy új, focusout közben beszúrt üzenet a pointerdown és click között elmozdíthatja a Mentés gombot. Ezért a kezdeti hiba a tényleges invalid eseményre jelenik meg, nem a kattintás közbeni blurra. A már látható visszajelzés inputra azonnal frissül. Az eredeti partner-validációs teszt elvárásai változatlanok, külön első kattintásos regresszió is van.

- Üres kötelező mező: „Add meg az e-mail-címet.”
- Hibás formátum: „Adj meg érvényes e-mail-címet, például: nev@pelda.hu.”
- Üres opcionális partnermező: érvényes.
- Javítás: az elavult szöveg, hibaállapot és mezőstílus frissül.
- Az üzenet a mező alatt, egyedi id-val és aria-describedby kapcsolattal jelenik meg. A natív lebegő buborék helyett a közös magyar visszajelzés látható.
- Bejelentkezés, helyreállítás, érvényes broker-linkkel megnyitott reset űrlap, felhasználó-létrehozás/szerkesztés, saját profil/e-mail-csere és partner e-mail egyaránt érintett. Más tényleges email típusú mező is ugyanazt az alapkezelőt kapja.
- A véglegesítési modal hibás címnél nem nyílik meg, a többi adat megmarad. Közvetlen manipulált HTTP-kérést továbbra is a szerver utasít el.

A nyilvános folyamatban az üzenet kizárólag formátumot jelez, nem fióklétezést. Az e-mail-küldés, aktiválás, tokenek és jelszó-visszaállítás nem változott.

## Teljesítmény

A meglévő `SessionQueryCountTest` ugyanazzal a meleg Laravel-mérési eljárással újrafutott. A 9/E.4.3 utolsó konkurenciaauditjában ténylegesen mért referencia és az új mérés:

| Végpont | Előző audit | Most |
| --- | ---: | ---: |
| Profil | 13 | 13 |
| Terméklista | 16 | 16 |
| Vezérlőpult | 31 | 31 |
| Saját munkamenetlista | 19 | 19 |
| Állapot | 8 | 8 |
| Kifejezett aktivitás | 9 | 9 |

A külön HTTP-s SQLite-próba hideg kérésenkénti számai 14/20/35/20/9/10; ez más mérési környezet, nem keverhető a fenti meleg teszttel. Csak összesített darabszám és fehérlistás útvonal kerül a privát, törlendő tesztfájlba. SQL, paraméter, cookie és egyéb titok nem.

A csendes kétfüles próba egy perces ellenőrzési alkalomra egy állapot-GET-et és nulla aktivitás-POST-ot vár. Normál dokumentumlinkek nem generálnak külön aktivitás-POST-ot. A meglévő perces ritkítás, vezetőválasztás és eseményösszevonás megmaradt. Nincs másodpercenkénti szerverlekérés, új párhuzamos timer vagy második munkamenet-nyilvántartás.

## Tesztek

Az alábbi táblázat a javítások utáni, változatlan production builden lefutott záróellenőrzések eredménye. A köztes diagnosztikai és megszakított futásokat nem számítjuk sikeres végellenőrzésnek.

| Hatókör | Végső eredmény |
| --- | --- |
| Teljes Laravel | 1864/1864, 23 738 assertion, 359,99 s |
| Chromium érintett teljes készlet | 219/219, 25 spec, két diszjunkt izolált shard: 110 + 109; 9,6 és 10,5 perc; retries=0 |
| Firefox célzott készlet | 65/65, 6 spec, 7,2 perc, retries=0 |
| WebKit célzott készlet | 65/65, ugyanaz a 6 spec, 7,6 perc, retries=0 |
| JavaScript | 35/35 |
| Build, szintaxis, diff | Production build sikeres (2,47 s); érintett PHP/JS szintaxis és git diff --check sikeres |

A két Chromium-shard külön SQLite-adatbázist, szervert és tárolási könyvtárat használt, shardonként egy workerrel. A 219 tesztet nem egészíti ki további 130 külön teszteset: a Firefox/WebKit 65-65 esete átfed a Chromium-készlettel, más motoron ellenőrzi ugyanazt a működést. A három motoron egyik végső futásban sem volt hiba vagy automatikus újrapróbálkozás. A teljes alkalmazás minden Playwright-specjének futását ez nem állítja.

A köztes diagnosztikában build alatt is maradt nyitott tesztszerver; annak izolált naplójában Vite-manifeszt-hiány is előfordult. Ezt nem alkalmazásszintű hibaelnyeléssel kezeltük: a végső körök a build befejezése után indultak, közben az alkalmazás nem változott és nem épült újra.

Nem történt új MySQL-konkurencia-futtatás ebben a szakaszban: szerveroldali munkamenet-, lejárati, foglalási és tranzakciós logika nem változott; a PHP-változás kizárólag megjelenítési formázó. A korábbi MySQL-eredményeket nem jelentjük új futásként. A teljes alkalmazás Playwright-készlete továbbra is a 9/E.4.5 feladata.

## Érintett fájlok ebben a szakaszban

- `resources/js/components/session-timeout.js`
- `resources/js/components/mfa-ui.js` – a modal saját kérésmegszakítójának deklarálása.
- `resources/js/components/module-navigation.js` – WebKit null fókuszcél kezelése.
- `resources/js/components/app-shell.js` – teljes mobilos Tab-sorrend a közös fókuszkezelőben.
- `resources/views/components/session-timeout.blade.php`
- `resources/views/components/modal.blade.php`
- `app/Support/SessionPresentation.php`
- `resources/views/profile/sessions.blade.php`
- `resources/js/components/email-validation.js`
- `resources/js/app.js`
- `resources/css/app.css`
- `playwright.config.js`
- `tests/Browser/router.php`
- `tests/Browser/session-timeout.spec.js`
- `tests/Browser/session-timeout-stability.spec.js`
- `tests/Browser/email-validation.spec.js`
- `tests/Browser/email-validation-fixture.php`
- `tests/Browser/mfa.spec.js` – navigációs várakozás a közös segédekben.
- `tests/Browser/profile-sessions-ui.spec.js` – a belépés/MFA befejezésének megvárása a következő navigáció előtt.
- `tests/JavaScript/session-timeout.test.mjs`
- `tests/JavaScript/mfa-ui.test.mjs`
- `tests/JavaScript/module-navigation.test.mjs`
- `tests/JavaScript/app-shell.test.mjs`
- `tests/Unit/SessionPresentationTest.php`
- `tests/Feature/EmailValidationRegressionTest.php`
- Ez a dokumentum és a 9/E.4.3 dokumentáció hivatkozása.

## Rövid helyi kézi elfogadási menet

Indítás a projektkönyvtárban:

```powershell
node tests/Browser/run.mjs --manual-timeouts
```

Nyisd meg a kiírt loopback címet Firefoxban. A futtató külön SQLite-adatbázist, tárolási könyvtárat és tesztfiókot készít; a normál Laragon-adatokat nem használja. A kiírt tesztfiók: `warehouse-admin@example.test`, tesztjelszó: `browser-test-password`. Csak itt 3 perc az idle és 8 perc az abszolút korlát, a warning továbbra is 2/5 perccel korábbi.

1. Válts többször a Termékek, Raktárak és Felhasználók között: ne jelenjen meg hálózati hiba.
2. Nyisd meg az Új felhasználó oldalt, adj meg néhány adatot, majd kb. egy percig ne dolgozz. Az idle figyelmeztetésben ne legyen Mégse.
3. Folytasd: az ablak záródjon, a piszkozat maradjon meg. További mozgás nélkül ne nyíljon vissza.
4. Adj meg kukac nélküli címet: mező alatti magyar hiba jelenjen meg; javítsd, ellenőrizd a hiba eltűnését. Érvényes adatokkal hozz létre egy tesztfelhasználót.
5. Böngésző Vissza, majd figyelmeztetés és folytatás, végül Előre: ne maradjon régi függő gomb/modalkeret.
6. Új belépéssel ne folytasd az idle warningot: három perc után belépési oldal és inaktivitási indok várható.
7. Új belépéssel dolgozz tovább és folytasd az indokolt idle warningokat. A harmadik perc körül már az abszolút warning is indokolt. Az összevont módban a folytatás megújít, az abszolút mód nyugtázása nem hosszabbíthat; a nyolcadik percben aktív használat mellett is megszűnik a hozzáférés.
8. Ugyanabban a böngészőben nyiss két fület, az egyikből folytass, a másik elavult ablaka tűnjön el. Külön böngészőprofil külön munkamenet.
9. Alvó mód / kapcsolatvesztés után ellenőrizd a visszatérést. Offline ne állítson megerősített szerveres kijelentkezést, és ne küldjön újra POST-ot.
10. Próbáld ki valódi böngészőzoommal 125%, 150% és 200% mellett, alacsony ablakkal is. A gombok legyenek elérhetők görgetéssel/billentyűzettel; a szokásos profil- és menüelrendezés maradjon meg.

Leállítás: a futtató termináljában `stop` + Enter vagy Ctrl+C. A futtató leállítja a saját szerverét és törli a saját ideiglenes adatbázisát. Ne hagyd ezt a környezetet éles kiszolgálóként futni.

## Korlátok és átadás

A valódi helyi Firefox manuális jelenségeinek és a 125/150/200%-os böngészőzoomnak a felhasználói elfogadása még szükséges. A viewport-méretezés nem valódi böngészőzoom; CSS-szövegnagyítást sem állítunk annak. A BFCache tényleges használata motor-, fejléc- és környezetfüggő; valódi Vissza/Előre és külön pagehide/pageshow-restaurációs próba is van, nem állítjuk, hogy minden visszalépés BFCache-találat.

A meglévő mentetlenadat-figyelmeztetés egy automatikus navigációnál is kérhet felhasználói döntést; nem kapcsoltuk ki a piszkozat védelmét. A szerver által lezárt sessionből ilyenkor sem indítható új üzleti művelet.

A magyarországi időzóna továbbra is külön **9/E.4.3.2** feladat. Az APP_TIMEZONE, adatbázis-időzóna, régi időbélyegek, dátumszűrők és üzleti időszakok változatlanok; nincs kézi UTC-eltolás.

Képernyőkép vagy ZIP nem készült. A feladat a helyi manuális elfogadásra vár, nem lép tovább a következő fázisra.

A saját `9e431*` diagnosztikai kimeneteket és az e futásokkal létrehozott geometria-/mérési fájlokat a beszámoló rögzítése után eltávolítottuk. A tesztportokon nem maradt kiszolgáló. A korábbi fázisok ideiglenes eredményeihez és felhasználói fájlokhoz nem nyúltunk; a használathoz szükséges production build megmaradt.


## Korábbi véglegesítési kör – összevont határidők és hitelesítési üzenetek

A kör indulásakor 307 Git-bejegyzés volt. A korábbi módosítások megmaradtak. A manuálisan elfogadott Firefox-javítást és időtartam-formázást nem alakítottuk újra.

### Bizonyított ok és az új állapotok

A `timeoutView` korábbi döntése az inaktivitási küszöb átlépésekor újra az idle típust választhatta, miközben az abszolút figyelmeztetés továbbra is aktuális volt. A sikeres megújítás nem nyugtázta a már megjelent abszolút figyelmeztetést; a következő render ismét megnyithatta. A régi nyugtázás csak az abszolút időpontot tárolta, az újonnan jelentkező inaktivitási veszélyt nem különítette el a már látottól. Három új Node-regresszió javítás előtt elbukott; a javítás után sikeres.

A tiszta `timeoutView` függvény határozza meg a módot, a két számlálót, a nyugtázást és a megújítás érdemi elérhetőségét. A modal, a visszajelző sáv és a gombok ugyanazt az állapotot használják.

| Mód | Feltétel | Megjelenítés és műveletek |
| --- | --- | --- |
| `idle` | Az abszolút figyelmeztetés még nem aktuális | A meglévő inaktivitási ablak; Kijelentkezés és Munkamenet folytatása. |
| `overlap` | Az abszolút figyelmeztetés aktuális, az idle korábbi és érdemben megújítható | Egyetlen ablak, két számláló; a korábbi idle kiemelve. Kijelentkezés és elsődleges Munkamenet folytatása. Nincs külön nyugtázó gomb az összevont módban. |
| `absolute` | Az abszolút figyelmeztetés aktuális, a megújítás nem tolhatja ki a tényleges lejáratot | Csak végső számláló, Kijelentkezés és Vissza a munkához; nincs megújítógomb. Azonos határidők ebbe a módba kerülnek. |

A megújítás feltétele: még egyik határidő sem járt le, `idle < absolute`, és `min(serverNow + idle_seconds, absolute) > effective`. A végső határidőig hátralévő rövid idő tehát önmagában nem tiltja a hasznos megújítást. Ez kizárólag megjelenítési döntés; a szerver változatlanul újra ellenőriz.

A sikeres explicit megújítás az új szerverállapotot veszi át, bezárja az ablakot, és az aktuális abszolút figyelmeztetést nyugtázza. A nyugtázás `{absolute, idle, idle_warning}` alakban, a meglévő munkamenethez kötött kulcson marad; régi számérték is olvasható. Nincs benne titkos adat, nem jogosultsági bizonyíték. Újonnan veszélyessé váló idle határ újra figyelmeztethet, a már nyugtázott azonos veszély nem nyitási ciklus.

Az abszolút módban elérhető Vissza a munkához csak nyugtáz, nem küld aktivitás-POST-ot; a korábbról várakozó, még el nem küldött aktivitás is törlődik. A lap tetején a meglévő visszajelzési területen kompakt „Kötelező újrabejelentkezés: mm:ss” jelzés marad. A figyelmeztetés és a számlálók nem indítanak külön lekérdezési ciklust. A két számláló mobilon egymás alá kerül, a számok azonos szélességűek, nem élő régiók másodpercenkénti felolvasással.

A megőrzött generációs védelem, saját kérésvezérlő, többfüles jelzés, ritkítás, pagehide/pageshow és visszanavigálási ellenőrzés továbbra is működik. Másik fül jelzése friss szerveres GET-et indít, nem tekintjük hitelesített határidő-adatnak. A bizonytalan POST-ot nem ismételjük meg. A piszkozatokhoz és az üzleti beküldésekhez nem nyúlunk.

### Visszajelzések – korábbi és új besorolás

Az `auth-session-status` korábban rögzített zöld stílust adott minden statusnak. Most az esemény előállítója ad explicit `status_type` értéket; az `AuthFeedback` és az `alert` komponens közös megjelenítést biztosít. Nincs szövegelemzés vagy üzenetrészlethez kötött CSS. Ismeretlen típus alapértelmezése tájékoztatás.

| Esemény/felület | Korábbi megjelenítés | Új típus és ikon |
| --- | --- | --- |
| Inaktivitás, abszolút lejárat, visszavonás, újrabelépés | Zöld status | Kék `info`, információs ikon |
| Lejárt bejelentkezési vagy MFA-űrlap | Zöld status | Borostyán `warning`, háromszög |
| Lejárt MFA-folyamat, hiányos/nem olvasható beállítás | Zöld status vagy szöveg | Borostyán figyelmeztetés |
| Nyilvános helyreállítási kérelem általános válasza | Zöld status | Kék tájékoztatás; nem igazol fióklétezést vagy kézbesítést |
| E-mail-hitelesítési levél igénylése | Zöld / küldést állító szöveg | Kék tájékoztatás a levél átadásának kezdeményezéséről |
| Aktiválás, jelszóbeállítás/-csere, e-mail-hitelesítés/-csere | Zöld status | Explicit zöld `success`, pipa |
| Profiladatok mentése, függő e-mail-csere visszavonása | Zöld / nem mindenhol látható status | Explicit zöld sikerjelzés |
| Normál kijelentkezés, saját session visszavonása | Zöld status | Explicit zöld sikerjelzés |
| MFA-beállítás és új helyreállítási kódok | Kódlista, külön sikerjelzés nélkül | Zöld sikerjelzés a kódlista előtt, a dinamikus ablakban is |
| MFA kikapcsolása, adminisztrátori MFA-helyreállítás | Zöld status / nem mindenhol látható | Explicit zöld sikerjelzés |
| Hibás jelszó/kód és hitelesítési validáció | Piros mezőhiba | Piros `error`, hibajelző ikon az érintett auth űrlapokon |
| Próbálkozáskorlátozás | Piros login-validáció / általános HTTP-lap | Borostyán figyelmeztetés; a korlát, HTTP-státusz és Retry-After megmarad |
| Bizonytalan érzékeny kérés / offline állapot | Piros általános hiba | Borostyán figyelmeztetés; nincs automatikus ismétlés |
| Érzékeny művelet 401 / 403 | Piros általános hiba | Kék újrabelépési tájékoztatás / piros elutasítás |
| Érvénytelen vagy lejárt aktiválási/helyreállítási GET-hivatkozás | Általános szöveg | Borostyán figyelmeztetés, meglévő biztonságos újraigénylés |

Az üzleti `operation-feedback` nem változott; a közös mezőhibák alapértelmezett piros megjelenítése megmaradt. Az érzékeny dialógusok típusát a HTTP-eredmény vagy a hálózati esemény adja. A login-CSRF-helyreállítás továbbra is 303-as friss űrlap, kizárólag az e-mail megőrzésével; jelszó soha nincs visszatöltve. Megőrzött, nem hibás e-mail esetén a jelszómező kap fókuszt. A publikus válaszok nem árulják el a fióklétezést.

Nincs új migráció, konfigurációs fájl vagy függőség. A jogosultsági döntések, szerveres időkorlátok, zárolások és próbálkozáskorlátok nem változtak. A middleware/vezérlő módosításai visszajelzési metaadatot adnak, a HTTP-korlátozásnál csak a HTML-megjelenítés változik. Emiatt a teljes üzleti 244-es és általános MySQL-lista/PDF 570-es csomag ismétlése nem szükséges; a teljes Laravel, érintett üzleti böngészős és célzott MySQL/konkurencia-csomagok futnak.

### Aktuális kézi elfogadási menet

Az előző kézi menet helyett ezt használd. Indítás: `node tests/Browser/run.mjs --manual-timeouts`. Csak a kiírt loopback cím és tesztfiókok használhatók; az alapértelmezett port foglaltsága esetén külön PowerShell-ablakban `$env:INVENTORY_BROWSER_PORT='8020'` állítható be a futtatás előtt. A normál Laragon-adatok és `.env` nem változnak.

1. Jelentkezz be a kiírt admin tesztfiókkal Chrome-ban és Firefoxban, külön munkamenetként.
2. Nyisd meg az Új felhasználó lapot, tölts ki nem titkos piszkozatot; kb. egy perc tétlenség után idle modal várható.
3. Válaszd a Munkamenet folytatását: bezárás, új idő, nincs azonnali visszanyitás.
4. Ellenőrizd a piszkozat megmaradását; ne küldd be pusztán a session folytatása miatt.
5. Folytasd a használatot a harmadik percig, amikor a végső figyelmeztetési tartomány elkezdődik.
6. Ha az idle korábbi, egyetlen összevont modalban két számláló legyen; az idle kapjon hangsúlyt.
7. Újítsd meg az inaktivitási időt: az abszolút időpont változatlan, az ablak bezárul.
8. Az abszolút módban elérhető Vissza a munkához esetén bezárul, de nincs aktivitás-POST és nincs megújítási ígéret. Az összevont módban csak a folytatás és kijelentkezés választható.
9. Ellenőrizd a kompakt végső számlálót. Azonos, már nyugtázott állapot nem nyithatja vissza a modalt.
10. Amikor az idle már eléri a végső határt, ne legyen megújítógomb. Új idle ablak sem jelenhet meg.
11. Friss belépéssel ne folytasd az idle figyelmeztetést: három perc tétlenség után kijelentkezés.
12. Új belépéssel maradj aktív: nyolc percnél így is kijelentkezés következik.
13. Mindkét lejárati ok kék tájékoztatás legyen a loginon; hibás jelszó piros, normál kijelentkezés zöld.
14. Lejárt login-CSRF biztonságos próbája: az elkülönített böngésző A fülén hagyd nyitva a login űrlapot. Ugyanott B fülön jelentkezz be, majd a felületen jelentkezz ki (CSRF/session megújul). A régi A űrlapot tudatosan küldd be: sárga figyelmeztetés, friss token, megőrzött e-mail, üres és fókuszált jelszó várható. Csak kézi újbóli beküldés történhet. Nincs CSRF-kikapcsolás vagy tokenhamisítás.
15. Új felhasználónál kukac nélküli e-maillel próbálj menteni: magyar mezőhiba, nincs megerősítő beküldés; javításkor eltűnik a hiba.
16. Ugyanabban a böngészőben két fülön folytass/nyugtázz, majd Vissza/Előre navigálj. Külön böngészőprofil külön session marad. Ne ismétlődjön fióklétrehozási POST.
17. Kézzel próbáld a valódi 125/150/200%-os böngészőzoomot és a fizikai alvásból visszatérést. Offline bizonytalanságot jelezzen, ne állítson szerveresen megerősített lejáratot; helyreálláskor friss ellenőrzés kell.

Leállítás: `stop` + Enter vagy Ctrl+C. A futtató a saját tesztadatbázisát törli. A már futó, felhasználó által indított kézi környezetet a fejlesztői tesztek nem állítják le. A viewport-próbákat nem nevezzük natív zoomnak; a BFCache használata motorfüggő, a valódi Vissza/Előre és a restaurációs esemény külön ellenőrzés.


### Érintett fájlok ebben a véglegesítési körben

- Központi állapot és megjelenítés: `resources/js/components/session-timeout.js`, `resources/views/components/session-timeout.blade.php`.
- Szemantikai típusok és közös komponensek: `app/Support/AuthFeedback.php`, `resources/views/components/{alert,auth-session-status,input-error,icon,modal,mfa-countdown}.blade.php`, `resources/js/components/mfa-ui.js`.
- Események típusmetaadata: `app/Http/Controllers/Auth/{AccountActionController,AuthenticatedSessionController,CancelEmailChangeController,EmailVerificationNotificationController,MfaController,NewPasswordController,PasswordController,PasswordResetLinkController}.php`, `app/Http/Controllers/{ProfileController,ProfileSessionController,UserController}.php`, `app/Http/Middleware/EnsureActiveSession.php`, `app/Http/Requests/Auth/LoginRequest.php`, `app/Services/Mfa.php`, `app/Providers/AppServiceProvider.php`, `bootstrap/app.php`.
- Hitelesítési felületek: `resources/views/auth/{account-action,confirm-password,first-password,forgot-password,invalid-link-content,login,mfa-challenge,mfa-codes,mfa-setup,rate-limited,reset-password,verify-email}.blade.php`.
- Profil és felhasználó: `resources/views/profile/edit.blade.php`, `resources/views/profile/partials/{mfa,update-password-form,update-profile-information-form}.blade.php`, `resources/views/users/show.blade.php`.
- Regressziók: `tests/Feature/Auth/AuthFeedbackTest.php`, `tests/JavaScript/session-timeout.test.mjs`, `tests/Browser/{auth-session,session-timeout,session-timeout-stability,mfa}.spec.js`.
- A jelen dokumentum és a kapcsolódó `9-e-4-3-munkamenet-idokorlatok-es-lejarati-figyelmeztetesek.md` frissült; nem készült párhuzamos jelentés.

A production CSS vizsgálata egy további hibát bizonyított: a PHP-segédosztályban felsorolt `bg-blue-50` és `border-blue-200` osztály nem került a buildbe, mert a Tailwind a meglévő beállítás szerint Blade-forrásokat olvas. A teljes megjelenítési osztályok ezért a közös `alert.blade.php` komponensben szerepelnek literálként; nincs konfigurációbővítés vagy szövegfüggő stílus. A regresszió tényleges `background-color` értéket is vizsgál, nem csak data-attribútumot. A friss build külön ideiglenes célkönyvtárba készült, a manifest cseréje egyetlen fájlcserével történt; a nyitott lapok régi assetjei megmaradtak. Nem töröltük a manifestet futó böngészős próbák közben.


### Teljesítmény és változatlan biztonsági határok

A meleg Laravel-mérés friss, elkülönített futása: `/profile` 13, `/products` 16, `/dashboard` 31, `/profile/munkamenetek` 19, állapot-GET 8 SQL-lekérdezés; ezek a korábbi dokumentált értékekkel azonosak. Az aktivitás-POST ebben a mérésben 8 (korábban 9); a feltételes időbélyeg-frissítések miatt a darabszám időzítésfüggő, ezt nem állítjuk külön optimalizálásnak. Nincs új SQL az üzenettípusokhoz vagy számlálókhoz.

A böngészős, hidegebb HTTP-mérés külön módszer: 14 / 20 / 35 / 20 / 9 / 10 ugyanezekre az oldalakra és végpontokra, a korábbi böngészős méréssel azonos. Nem keverjük a két mérési környezetet. A csendes többfüles próba, az egyszeres folytatás és a normál navigáció közbeni fölösleges aktivitás-POST hiánya külön regresszióban szerepel.

A normál 15/30/60 perces idle és 8/12 órás abszolút limitek változatlanok. Nincs időzónamódosítás, új konfiguráció, új adatbázis vagy migráció az alkalmazásban. A tesztfuttatók saját, ellenőrzött nevű ideiglenes adatbázisait nem tekintjük alkalmazás-adatmodellváltozásnak. A saját token-konkurenciapróba külön folyamatkörnyezete `APP_ENV=testing`, `MAIL_MAILER=array`; ez nem módosítja a `.env`-t és nem küld tényleges levelet.


### Próbálkozáskorlátozás utóellenőrzése

A név szerinti login- és MFA-korlátozók saját válaszfüggvényt adnak, ezért a közös HTTP-kivételkezelő önmagában nem formázta meg a tényleges 429-es válaszaikat. A két új feketedobozos regresszió ezt javítás előtt bizonyítottan elbukta: a státusz és fejléc megvolt, a warning megjelenítés hiányzott. A válaszfüggvények HTML-ága most a közös figyelmeztető oldalt használja, az eredeti magyar üzenettel. A JSON-ág, a Retry-After és limitfejlécek, a számlálók, identitáskulcsok, költségkeretek és naplózás nem változtak. A limitált kérés nem juthat el a művelethez; a MFA-próba azt is ellenőrzi, hogy nem indult új beállítás. A névtelen POST `/login` felismerése útvonal alapján is működik a tartalék HTTP-kivételkezelőben.

A javítás utáni célzott Laravel-kör 79/79 (684 assertion). A korábbi körök után a végleges forráson új teljes Laravel-futás is indult; annak eredménye az alábbi záró táblázatban szerepel.


### Záró ellenőrzések: backend és több böngésző

| Ellenőrzés | Végleges eredmény |
| --- | --- |
| Teljes Laravel, az utolsó limiter-HTML javítás után | **1871/1871**, 23 799 assertion, 379,69 s |
| JavaScript teljes egységtesztkészlet | **38/38**, nincs skip vagy hiba |
| MySQL munkamenet-időkorlátok | **23/23**, 127 assertion |
| MySQL saját munkamenetek | **32/32**, 236 assertion |
| MySQL lejárati konkurencia | **18/18** |
| MySQL visszavonási és belépési konkurencia | **38/38** |
| MySQL MFA-konkurencia, a végleges limiter-megjelenítés után is | **9/9** |
| MySQL fiókműveleti/token-konkurencia, végleges forráson is | **9/9** |
| Firefox, 7 teljes érintett specifikáció, retries=0 | **69/69**, 6,8 perc |
| WebKit, ugyanaz a 7 specifikáció, retries=0 | **69/69**, 7,6 perc |
| Chromium és Firefox külön záró állapot-/login-kör, 3-3 teljes specifikáció | **27/27** mindkét motoron, retries=0 |
| Production build | Sikeres; végleges CSS `app-if6TeC8L.css`, JS `app-B0ZNVqy2.js`, 3,65 s |
| Szintaxis és `git diff --check` | Sikeres |

A két széles Chromium-shard összesen 25 specifikációt, 221 esetet fed le. A Chromium részletes eredménye és a környezeti megszakítás megismétlése az alábbi bekezdésben szerepel; nem állítjuk a teljes alkalmazás minden Playwright-specifikációjának lefutását. Az alkalmazásszintű összes böngészős specifikáció végső futtatása továbbra is 9/E.4.5.

A hét motorfüggetlen specifikáció: `session-timeout-stability`, `session-timeout`, `auth-session`, `email-validation`, `profile-sessions-ui`, `mfa`, `navigation`. A Chromium szélesebb köre ezek mellett saját session-nyilvántartást, profiloldalakat, fiókbiztonságot, jogosultságokat, felhasználókezelést, partnereket, navigációt, átirányításokat és raktári/készlet-/termék-/partner-PDF-eket is ellenőriz.

Az első célzott Chromium-kör 30/31 volt: az új hibásjelszó-teszt kezdetben nem a már létező magyar hiba pontos szövegét várta. Az elvárást a változatlan alkalmazásszövegre javítottuk. A széles Chromium és első Firefox körben egy korábbi kompakt számláló-felirat elvárása maradt: az új, kért „Kötelező újrabejelentkezés” helyett a régi szöveget kereste. Az új felirat mellett a megújítás elérhetetlenségére és az abszolút módra is kiterjesztettük a tesztet. A végleges Firefox teljes érintett köre és a külön 27-es állapotkör már ezt a szigorúbb ellenőrzést is tartalmazza. Nem módosítottunk számítási vagy biztonsági elvárást a siker érdekében.

Az első token-konkurenciapróba még nem a szükséges teszt-folyamatkörnyezettel indult, a fake értesítés előállításánál megállt. A tesztüzemmód és array levelező kizárólag a futtató folyamatban lett megadva; az ismétlés 9/9. A böngészős indítás elsőre a már futó kézi 8019-es portot találta, egy másik porton pedig nem teljesült a készültségi ellenőrzés; az elkülönített, szabad 8020–8023 portokon a futások elindultak. A felhasználó kézi szerverét nem állítottuk le.


### Chromium – pontos széleskörű eredmény és elkülönített ismétlés

Az első shard **111/111** sikeres. A második shard kezdeti futásában **109/110** volt sikeres a régi számláló-felirat elvárása miatt. A javított második shard teljes megismétlésében szintén **109/110** zárult, de ekkor már a felirat/lejárat teszt sikeres: a `profile-layout.spec.js:75` navigációját a Chromium `net::ERR_NO_BUFFER_SPACE` hibája szakította meg a `/profile/jelszo` betöltése előtt. A hiba nem túlcsordulási assertion, nem HTTP 500 és nem a szerver által adott alkalmazáshiba volt. A további böngészős esetek folytatódtak.

Minden más futó böngészős csomag befejezése után, új elkülönített környezetben, retries=0 mellett a **teljes `profile-layout.spec.js` 4/4 sikeres** (57,3 s), benne ugyanazzal a változatlan nagyított szöveges/CSS-méretezési teszttel. Nem növeltünk timeoutot és nem gyengítettünk elvárást. A külön Chromium állapot-/login-zárókör szintén **27/27** sikeres.

A széles Chromium-kör tényleges összege így **220/221**, egy dokumentált hálózati erőforrás-megszakítással; a külön profilspecifikáció ismétlése 4/4. Nem nevezzük a széles kört egyben hibamentes 221-es futásnak, és nem keverjük a célzott ismétlést egy teljes csomag megismétlésével. A végleges Firefox 69/69 és WebKit 69/69 tényleges, teljes érintett-specifikációs futás volt.

A végső szintaxisellenőrzés 21 PHP- és 7 JavaScript-fájlon hiba nélküli, a `git diff --check` kilépési kódja 0. A build manifest minden hivatkozott fájlja létezik. Automatizáltan nyitott alkalmazáshibát nem azonosítottunk; a natív zoom, fizikai alvás és a manuális elfogadás megmarad kézi pontnak. A széles Chromium futás környezeti megszakítását a fenti eredmények mellett is feltüntetjük.

A saját `9e431f*` diagnosztikai fájlokat, ideiglenes buildkönyvtárat, böngészős kimeneteket és az e futásokkal létrehozott ismert három geometria-/mérési fájlt a beszámoló rögzítése után eltávolítottuk. Képernyőkép-, videó- vagy ZIP-csomag nem készült. A production assetek megmaradnak a működéshez; a korábbi fázisok kimeneteit és a felhasználó által indított kézi tesztkiszolgálót nem töröljük vagy állítjuk le. Nem történt commit, push, merge vagy ágváltás.
