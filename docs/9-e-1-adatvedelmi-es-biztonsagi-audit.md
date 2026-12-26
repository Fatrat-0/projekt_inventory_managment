# 9/E.1 – Adatvédelmi és biztonsági állapotfelmérés

Vizsgálat: **2026. december 15.**, Europe/Budapest. Ez forráskódra, helyi konfigurációra és célzott, izolált próbákra épülő audit; nem penetrációs tanúsítvány, nem éles környezeti vizsgálat és nem GDPR-megfelelőségi igazolás. Az alábbi célállapotok tervek, nem elkészült funkciók.

## 1. Kiindulási állapot, módszer és korlátok

Ág: `feature/adatvedelmi-es-biztonsagi-velegesites`. HEAD, helyi `main` és a rendelkezésre álló `origin/main`: `a005f43820ff3556c0cd788ce1db8ccfb4e5532f`. Ez a #62 PDF-riport merge; a feature utolsó commitja `14f8f7e`. A munkakönyvtár induláskor tiszta volt. Távoli referenciafrissítés nem történt, tehát az összevetés a helyben rendelkezésre álló referenciára vonatkozik.

Módszer: útvonalak és middleware-ek, kontrollerek, szolgáltatások, modellek, migrációk, konfigurációk, kliensoldali érzékeny adatkezelés, meglévő tesztek és dokumentáció összevetése; titokmentes runtime-konfiguráció és olvasási MySQL-verzió/jogosultság-ellenőrzés; elkülönített tesztadatokkal Laravel- és böngészős próbák. A dinamikus alkalmazástesztek nem a Laragon üzleti adatbázisán futottak. Teljes adatállományt, titkot vagy lockfile-t nem továbbítottunk külső elemző szolgáltatásnak. Nyilvános ajánlásokat és csomagközleményeket nyilvános webes forrásból ellenőriztünk.

Áttekintett történeti dokumentáció:

- `felhasznaloi-hozzaferes.md`, `adatvedelmi-audit.md`, `adatkezelesi-tajekoztato-tervezet.md`, `adatvedelmi-uzemeltetesi-ellenorzolista.md`;
- `jogosultsagi-rendszer-uzleti-audit.md`, `jogosultsagi-rendszer-irasi-jogok.md`, `jogosultsagi-rendszer-olvasasi-jogok.md`, `jogosultsagi-rendszer-vezeto-es-katalogus.md`, `szerepkorok-es-jogosultsagi-matrix.md`, `9-d-4-zaroellenorzes.md`;
- `munkamenet-es-atiranyitasi-regresszio.md`, `pdf-elonezet-es-modulnavigacio.md`, `pdf-alairas-es-felso-sav-regresszio.md`, `9-d-5-zaroellenorzes.md`.

Eltérések: a régi adatvédelmi audit jogosultsági megállapításait a későbbi közös írási/olvasási szolgáltatások felülírták; ezeket nem kezeljük újonnan nyitott hibaként. A `verified` útvonalcsoport viszont önmagában nem jelent kikényszerített e-mail-hitelesítést: a jelenlegi modell erre nem kötelezett. A korábbi teljes tesztszámok történeti bizonyítékok, nem ennek az auditnak új eredményei. Az eredeti átirányítási incidens okát a mostani sikeres tesztek nem bizonyítják és nem javítják visszamenőleg.

Nem történt teljes végpontfuzzolás, exploit, DoS, éles proxy/TLS/APM/SMTP/backup-vizsgálat vagy teljes tranzitív SCA. Az 51 migráció fájlneve egyezik az alkalmazott 51 migráció bejegyzéseivel: nincs függő vagy többlet migráció. A users, password_reset_tokens, sessions és user_access_events oszlopainak olvasási metadata-ellenőrzése megtörtént. Ez nem a teljes adatbázis minden oszlopának és indexének séma-diffje. Új MySQL-konkurenciateszt nem futott. A vizsgált védelem megléte és a teljes alkalmazás sérülékenységmentessége külön állítás.

## 2. Technológiai és konfigurációs leltár

| Terület | Ellenőrzött állapot | Jelentőség |
|---|---|---|
| PHP / MySQL | 8.3.33 / 8.4.3 tényleges runtime | Helyi verzió, nem éles bizonyíték |
| Laravel / PHPUnit | 12.53.0 / 11.5.55 | Lock és tényleges tesztfutás |
| PDF | barryvdh/laravel-dompdf 3.1.2; Dompdf 3.1.6 | Külső erőforrás és PHP tiltva |
| Symfony HttpFoundation | 7.4.6 | Lock alapján |
| Node / Vite | 24.21.0 / 7.3.7 | A Vite verzió ismert advisoryban érintett: E02 |
| Frontend | Axios 1.20.0, Alpine 3.17.4, Sortable 1.15.7, Tailwind 3.4.19 | Meglévő architektúra megtartandó |
| Playwright | 1.64.1 | Chrome, egy worker, izolált alkalmazás |
| Session | database; 120 perc; expire_on_close=false; encrypt=false | Csúszó tétlenség, nincs külön abszolút authhatár |
| Cookie | HttpOnly=true; SameSite=lax; Secure nincs kikényszerítve | Helyi HTTP; HTTPS-élesítéskor más követelmény |
| Cache / queue | database / database | Redis nem előfeltétel, terhelés esetén indokolható |
| Levelezés | log | Valódi authlevélre nem alkalmas, a szolgáltatás ellenőrzi |
| Naplózás | stack, alapértelmezett single; daily csatorna 14 nap | A 14 nap nem érvényes automatikusan a single fájlra |
| Password broker | 60 perc élettartam, 60 másodperc újraküldési fék | Nem azonos az útvonalszintű throttle-lal |
| Környezet | local, debug=true | Fejlesztéshez érthető; internetes élesítéshez tilos átvinni |
| DB-fiók | Globális adminisztratív jogosultságok | E03; az identitás és a teljes grant nem kerül a jelentésbe |

Források: `composer.lock`, `package-lock.json`, `config/{auth,session,cache,queue,logging,database}.php`, `vite.config.js`, vendori Dompdf-konfiguráció. A session payload adatbázisban tárolódik; az encrypt=false nem jelenti azt, hogy a jelszó nyers formában tárolódna. Adatbázis-/lemeztitkosítás és minimális hozzáférés külön üzemeltetési kérdés.

## 3. Meglévő védelem és fiókéletciklus

| Mechanizmus | Forrás / tényleges viselkedés | Értékelés |
|---|---|---|
| Jelszóhash | `User` hashed cast, framework Hash | Megtartandó; nyers jelszó nem exportálható |
| Bejelentkezés | `LoginRequest::authenticate`, `AuthenticatedSessionController::store` | Aktív fiók, sessionregenerálás; email+IP fék |
| Első jelszócsere | `EnsureActiveSession`, password setup útvonalak | Pending fiók üzleti HTML/JSON/PDF előtt megáll; izoláltan ellenőrizve |
| Friss hozzáférési állapot | `EnsureActiveSession`, `access_version` | Inaktiválás és jogosultságváltozás után régi session elutasítható |
| Globális visszavonás | `UserAccess::revoke` | Hozzáférési verzió nő, remember token cserélődik, reset token törlődik |
| Adminmódosítás | `UserAccess::administer`, használható adminok zárolása | Aktor és cél friss ellenőrzése; utolsó használható admin védelme |
| Profilmódosítás | `ProfileUpdateRequest`, `ProfileController` | Engedélyezett név/e-mail mezők; címmódosításhoz aktuális jelszó |
| Írási jogok | `TransferWorkflowOperations::currentActor`, üzleti szolgáltatások | Aktív/verziózott aktor és tranzakciós ellenőrzés; ne UI-gomb rejtése döntsön |
| Olvasás / PDF | `BusinessReadContext`, `ReportPdfController`, `ExportController`, `ShipmentController` | Rekord- és raktári scope; értékadatok szűrése; nem minden PDF dinamikusan újrafuttatva |
| Üzleti integritás | Meglévő zárolások, állapotátmenetek, UUID-idempotencia | Az audit ezeket nem változtatja meg és nem helyettesíti új rendszerrel |
| CSRF / kimenet | Laravel web middleware, Blade escaping | Megtartandó; 419 login helyreállítás nem játssza újra a jelszót |
| Érzékeny válaszok | No-store/private és reset no-referrer; PDF kliens hibafelismerés | Meglévő védelem, bfcache teljes böngészőmátrix később |

### Jelenlegi jelszó- és tokenfolyamat

`UserAccess::create` adminisztrátori művelet; megadott ideiglenes jelszó vagy erős véletlen induló jelszó és `password_change_required=true`. Önregisztrációs üzleti folyamat nem következik ebből. A kötelező jelszócsere flagtől a puszta aktív státusz különbözik.

`UserAccess::sendPasswordLink` az aktív fiókhoz brokerlinket küld és auditál, de **a link kérése önmagában nem kényszerít ki jelszócserét és nem vonja vissza rögtön a munkameneteket**. A kompromittált fiók sürgős lezárásához ez kevés; a célállapotban külön, egyértelmű intézkedés kell.

`DatabaseTokenRepository::createNewToken`: véletlen 40 karakterből HMAC-SHA256 token; tároláskor Hash-hash, nem nyers token. Egy e-mailhez egy rekord, új token leváltja a régit; 60 perc után érvénytelen. `PasswordBroker::reset` az ellenőrzés után callbacket futtat, majd törli a tokent. A `NewPasswordController::store` tranzakcióban, aktív felhasználóra zárolt lekérdezéssel végzi; a reset visszavonja a hozzáféréseket és lezárja a kötelező beállítást. Ez a konkurens visszaváltás elleni forrásbeli védelem, nem új, párhuzamos MySQL-reprodukció eredménye.

`PasswordController::update` az aktuális jelszót validálja és zárolás után ismét ellenőrzi; a saját megújított session az új hozzáférési verziót kapja. E-mail-változás törli a korábbi hitelesítést és a régi címes reset tokent, visszavonja a sessionöket. A signed verification hash/id ellenőrzése friss felhasználón történik, de a hitelesítés hiánya jelenleg nem zárja ki az egyébként használható fiókot: E01.

A publikus elfelejtettjelszó-válasz aktív, inaktív és ismeretlen címre általános. Ez nem bizonyít időzítésalapú megkülönböztethetetlenséget. A levélküldés tranzakción belüli külső hatás: a későbbi E.2-ben outbox/after-commit és újrapróbálás kellhet, hogy rollback után ne menjen érvénytelen link, illetve ne maradjon észrevétlen kézbesítési hiba. Most nincs ilyen módosítás.

## 4. Fenyegetési modell

Védett értékek: készletintegritás, forrás-/célfoglalás, üzleti előzmények, személyes adatok, ár- és értékadatok, hitelesítők, rendelkezésre állás. Bizalmi határok: böngésző–proxy–Laravel; session/remember–friss aktor; raktári tagság–globális szerep; Laravel–DB/cache/queue; sablon–PDF-renderer; alkalmazás–SMTP; éles rendszer–mentés/üzemeltető.

| Szereplő / esemény | Reális támadási út | Meglévő fék / következő teendő |
|---|---|---|
| Külső támadó | Credential stuffing, reset-visszaélés, hálózati dev szerver | Generikus hiba, CSRF, részleges limit; E02/E05 |
| Kompromittált raktáros | Más raktár rekord-ID-ja, költséges PDF, meglévő joggal visszaélés | Közös olvasás-/írásscope; limit és minimális események |
| Kompromittált raktárvezető | Szélesebb adatok és üzleti módosítások | Tényleges képességellenőrzés; kötelező MFA indokolt |
| Kompromittált admin | Fiók/jog módosítás, reset, jelentések | Utolsó admin védelem nem incidensvédelem; MFA és audit kell |
| Belső visszaélő | Jogos export, megjegyzésekbe PII, naplómegtekintés | Adattakarékosság, célhoz kötött log és szerephatárok |
| Elveszett/megosztott gép | Aktív session/remember újrahasználat | Globális revoke; egyedi eszközkezelés és abszolút határ |
| Ellopott session | MFA megkerülése már hitelesített cookie-val | TLS, cookie, sensitive-action reauth, session revoke |
| Szerver-/DB-hiba | Könyvelés megszakadása, adatvesztés | Tranzakciók és idempotencia; bizonyított restore külön kell |
| SMTP-kiesés | Aktiválás/reset nem érkezik meg | Ne adjunk üzleti hozzáférést helyette; újraküldés/outbox |
| Hibás telepítés | Debug, tág DB-jog, hibás proxy/host | Élesítési kapuk, minimális runtime-jog |

## 5. Egyedi megállapítások

Összesen **17 megállapítás: 0 kritikus, 3 magas, 9 közepes, 2 alacsony, 3 információs**. A számok eltérő kategóriákat foglalnak össze: igazolt konfiguráció, hiányzó funkció, hardening és nem reprodukált gyanú nem mind kihasznált sérülékenység. A kiadó Vite-advisoryjának kritikus besorolása nem jelenti, hogy itt bizonyított a szükséges hálózati kitettség. Ha ilyen dev szerver elérhető, a megszüntetése azonnali kiadási akadály.

### E01 – E-mail-hitelesítés nincs kikényszerítve

**Prioritás:** Közepes. **Jelleg:** Hiányzó funkció / történeti pontatlanság.

**Forrás:** app/Models/User.php:12; routes/web.php:41; vendor/laravel/framework/src/Illuminate/Auth/Middleware/EnsureEmailIsVerified.php:32

**Bizonyíték és leírás:** A modell nem implementálja a MustVerifyEmail szerződést. A verified middleware ilyen felhasználón nem vizsgálja az email_verified_at értékét. Az izolált próba nem hitelesített e-mailű adminnal HTML, JSON és PDF 200-at igazolt; a jelszócserére váró fióknál redirect/403 volt.

**Előfeltétel:** Érvényes jelszó, aktív fiók; a kötelező első jelszócsere már megtörtént.

**Következmény:** Postafiók-birtoklás nélkül használható fiók; nem szerepkör- vagy jelszómegkerülés.

**Bizonyosság:** Magas, forrás és dinamikus próba

**Meglévő védelem:** Első jelszócsere, aktív státusz és rekordjogok megmaradnak.

**Javasolt megoldás:** Jóváhagyott e-mailes beléptetés és egységes korlátozott authállapot, ne pusztán az interfészt kapcsoljuk be.

**Komplexitás:** Közepes

**Szükséges tesztek:** Unverified HTML/JSON/PDF, címmódosítás, pending+verify útvonalak és hurokmentesség.

**Szakasz:** 9/E.2

### E02 – Vite 7.3.7 ismert hálózati dev-server sérülékenysége

**Prioritás:** Magas. **Jelleg:** Igazolt érintett függőség, környezetfüggő kihasználhatóság.

**Forrás:** package-lock.json: node_modules/vite; vite.config.js; GHSA-p4f5-76q4-ffq7

**Bizonyíték és leírás:** A lock 7.3.7 verziója a kiadó érintett tartományában van; a javított 7.x verzió 7.3.8. A közlemény Critical 9.1 minősítésű, de feltétele a hálózatra explicit kitett fejlesztői szerver. A projekt konfigurációjában nincs server.host, a dev script sima vite. Aktív kitettséget vagy kompromittálódást nem igazoltam.

**Előfeltétel:** Hálózatról elérhető Vite dev szerver; nem a statikus production build önmagában.

**Következmény:** Fejlesztői szerveren kódfuttatás és adatvesztés/adatkiszivárgás lehetősége.

**Bizonyosság:** Érintettség magas; kihasználhatóság helyben nem bizonyított

**Meglévő védelem:** Alapértelmezett helyi fejlesztői elérés, productionban statikus build.

**Javasolt megoldás:** Első karbantartási lépésként ellenőrzött javítófrissítés, dev-port tiltása külső hálózaton. Ebben az auditban nem frissült.

**Komplexitás:** Alacsony–közepes

**Szükséges tesztek:** Lock+telepített verzió, build/PDF/tervrajz smoke; dev szerver ne legyen külső interfészen.

**Szakasz:** 9/E.2 előtti hardening

Forrás: [Vite kiadói biztonsági közlemény](https://github.com/vitejs/vite/security/advisories/GHSA-p4f5-76q4-ffq7), ellenőrizve 2026-12-15. Nincs kihasználási próba.

### E03 – Túl széles adatbázis-fiókjogok

**Prioritás:** Magas. **Jelleg:** Igazolt helyi konfiguráció, élesítési kockázat.

**Forrás:** Olvasási SELECT VERSION és SHOW GRANTS FOR CURRENT_USER; config/database.php

**Bizonyíték és leírás:** A helyi alkalmazásfióknak globális adminisztratív, FILE, DROP, CREATE USER és további szerverjogai vannak. Felhasználónevet, jelszót vagy teljes grant-kimenetet nem teszünk a jelentésbe.

**Előfeltétel:** A helyi beállítás élesbe kerül, vagy az alkalmazás/adatbázis hitelesítői kompromittálódnak.

**Következmény:** Az alkalmazási adatbázison túli szerverhatás; a kódbeli rekordjogok nem adatbázis-izolációk.

**Bizonyosság:** Magas a helyi jogokra; éles konfiguráció ismeretlen

**Meglévő védelem:** Laravel paraméterezett lekérdezések és tranzakciók.

**Javasolt megoldás:** Külön minimális futásidejű DB-fiók; migráció/mentés külön privilegizált identitással.

**Komplexitás:** Közepes, üzemeltetés

**Szükséges tesztek:** Minimumjogú DB mellett teljes MySQL művelet/regresszió; séma- és szerverművelet tiltása.

**Szakasz:** 9/E.8 élesítési minimum

### E04 – Nincs MFA és helyreállítási életciklus

**Prioritás:** Magas. **Jelleg:** Hiányzó, magas jogosultságú fiókoknál indokolt védelem.

**Forrás:** app/Models/User.php; routes/auth.php; composer.json; database/migrations

**Bizonyíték és leírás:** Nincs TOTP-titok, confirmed MFA státusz, recovery-kód, challenge middleware vagy per-session MFA-szint. Ez nem igazolt bejelentkezési megkerülés.

**Előfeltétel:** Jelszó lopása/phishing vagy megosztott munkaállomás; magas szerepkör.

**Következmény:** Adminisztráció és üzleti módosítás egyetlen ellopott faktorral.

**Bizonyosság:** Magas

**Meglévő védelem:** Jelszóhash, rate limiter, access_version és friss írásjog.

**Javasolt megoldás:** Admin/manager/supervise TOTP-kötelezettség fokozatos bevezetéssel; kód és recovery replay védelem.

**Komplexitás:** Magas

**Szükséges tesztek:** Teljes challenge megkerülés JSON/PDF-en; replay, párhuzamos recovery, promote/demote és kizáródás.

**Szakasz:** 9/E.3

### E05 – Bejelentkezési korlát kizárólag email+IP párra

**Prioritás:** Közepes. **Jelleg:** Hardening / korlátozott brute-force védelem.

**Forrás:** app/Http/Requests/Auth/LoginRequest.php:69–94

**Bizonyíték és leírás:** Öt hibás kísérlet/60 másodperc az email+IP kulcsra; siker törli. Nincs külön forrás-, fiók- és összesített belépési keret. Több IP/pár ellen nincs teljes védelem.

**Előfeltétel:** Több cím vagy elosztott forrás; nem hajtottunk végre terheléses támadást.

**Következmény:** Credential stuffing és CPU-terhelés.

**Bizonyosság:** Magas a szabályra, támadási hatás nincs mérve

**Meglévő védelem:** Generikus hiba, inaktív fiók kizárása és tranzakciós login.

**Javasolt megoldás:** Rétegzett account+source+globális fék, rövid cooldown; külső támadó ne tilthasson le célfiókot tartósan.

**Komplexitás:** Közepes

**Szükséges tesztek:** NAT, elosztott próbák, 429/422 UI, race az atomikus számlálóknál, trusted proxy.

**Szakasz:** 9/E.5

### E06 – Költséges olvasási végpontok dedikált kerete hiányzik

**Prioritás:** Közepes. **Jelleg:** Erőforrás-kimerítési kockázat.

**Forrás:** routes/web.php; ReportPdfController; SmartPutaway; AppSearch; pdf-preview.js

**Bizonyíték és leírás:** A 21 PDF, a legtöbb statisztika, gyorskereső és ajánlórendszer nem kap külön throttle/concurrency keretet. A 200 ms debounce csak böngészős kényelem.

**Előfeltétel:** Jogosult felhasználó ismételt/párhuzamos drága kérései.

**Következmény:** PHP worker, memória és DB túlterhelése.

**Bizonyosság:** Magas a hiányra, költség/határérték mérendő

**Meglévő védelem:** Scope és limitált találatok; 60 s előnézeti kliensjelzés nem szerveridőkorlát.

**Javasolt megoldás:** Felhasználó+végpont keret és párhuzamos PDF-szemafor; mérés alapján proxy/workerkorlát, később opcionális queue.

**Komplexitás:** Közepes

**Szükséges tesztek:** Normál gyors opcióváltás, 429 Retry-After, megszakítás, több tab és felszabaduló lock.

**Szakasz:** 9/E.5

### E07 – Egyedi sessionkezelés és abszolút lejárat nincs

**Prioritás:** Közepes. **Jelleg:** Hiányzó funkció.

**Forrás:** config/session.php; EnsureActiveSession; UserAccess::revoke; sessions migráció

**Bizonyíték és leírás:** 120 perc csúszó tétlenség; nincs sessionhez kötött bejelentkezési idő vagy abszolút authlejárat. Nincs eszközlista és egyedi revoke. A globális remember_token nem képez eszközönkénti tokenláncot.

**Előfeltétel:** Ellopott aktív session, megosztott vagy elveszett gép.

**Következmény:** Folyamatos aktivitással hosszú hozzáférés; egyedi megszüntetés után remember-me visszaéledés hibás új tervezésnél.

**Bizonyosság:** Magas

**Meglévő védelem:** Globális access_version, tokenrotáció, kijelentkezés és sessionregenerálás.

**Javasolt megoldás:** Sessionregiszter külön opaque kezelőazonosítóval, per-device remember vagy konzervatív összes-remember visszavonás; szerveroldali idle+absolute policy.

**Komplexitás:** Magas

**Szükséges tesztek:** Késői sessionmentés, revoke-verseny, remember restore, current/other device és jelszócsere.

**Szakasz:** 9/E.4

### E08 – Az üzleti audit nem biztonsági eseményközpont

**Prioritás:** Közepes. **Jelleg:** Hiányzó funkció.

**Forrás:** UserAccessEvent; UserAccess::audit; AppServiceProvider::boot; logging.php

**Bizonyíték és leírás:** Fiók létrehozás/módosítás/inaktiválás és linkkérés auditált. Nincs tartós, egységes success/failure login, jelszócsere/reset, lockout, unauthorized és admin security-intézkedés eseményfolyam. A framework esemény létezése nem tartós napló.

**Előfeltétel:** Incidens kivizsgálása vagy visszaélő belső fiók.

**Következmény:** Hiányos bizonyíthatóság és késői észlelés.

**Bizonyosság:** Magas

**Meglévő védelem:** Tranzakciós üzleti naplók és framework logok.

**Javasolt megoldás:** Külön minimális security event séma, indokolt admin-only vizsgálat és append-only intézkedéstörténet.

**Komplexitás:** Magas

**Szükséges tesztek:** Szerephatárok, PII-redakció, atomic outbox, naplózási hiba ne okozzon rejtett dupla könyvelést.

**Szakasz:** 9/E.6

### E09 – Megőrzési és érintetti végrehajtási rend nincs véglegesítve

**Prioritás:** Közepes. **Jelleg:** Adatkezelői döntés / hiányzó életciklus.

**Forrás:** docs/adatkezelesi-tajekoztato-tervezet.md; User::booted; migrációk audit FK-k

**Bizonyíték és leírás:** A tájékoztató kitöltendő. Nincs közös retention parancs, DSR export/korlátozás/anonimizálás munkafolyamat. Történeti FK-k miatt egyszerű delete nem helyes.

**Előfeltétel:** Valós munkatársi/partneradat éles kezelése.

**Következmény:** Indokolatlan hosszú megőrzés vagy történeti integritásvesztés hibás törlésnél.

**Bizonyosság:** Magas a repóra, szervezeti gyakorlat nem ismert

**Meglévő védelem:** Inaktiválás, archiválás, napló és törlésvédelem.

**Javasolt megoldás:** Adatkategóriánként cél/jogalap/megőrzés, ellenőrzött export és szelektív helyesbítés; új funkció előtt döntés.

**Komplexitás:** Magas

**Szükséges tesztek:** Kapcsolati leltár, történeti snapshotok, mentés utáni törlési újraalkalmazás, auditkövethetőség.

**Szakasz:** 9/E.7–8

### E10 – A helyi konfiguráció élesítésre nem megfelelő

**Prioritás:** Közepes. **Jelleg:** Igazolt helyi fejlesztői eltérés.

**Forrás:** Titokmentes runtime config; .env.example; config/session.php

**Bizonyíték és leírás:** APP_ENV local, debug igaz, secure cookie nincs kikényszerítve, mail log, session encrypt hamis. Ez a helyi HTTP-fejlesztésben önmagában nem éles sérülékenység.

**Előfeltétel:** Ezekkel a beállításokkal internetes/valós éles telepítés.

**Következmény:** Debuginformáció, hálózati sessionlopás, nem működő kézbesítés.

**Bizonyosság:** Magas helyben; éles nincs vizsgálva

**Meglévő védelem:** Auth-mail log transport tiltott UserAccess::mailAvailable által.

**Javasolt megoldás:** Kanonikus HTTPS, production/debug=false, Secure cookie, működő SMTP, külön titokkezelés és proxyteszt.

**Komplexitás:** Közepes

**Szükséges tesztek:** Éles konfigurációellenőrzés, HTTPS/cookie/host teszt és mail kiesés.

**Szakasz:** 9/E.8 élesítési minimum

### E11 – Hiányzó egységes böngészővédelmi fejlécek

**Prioritás:** Közepes. **Jelleg:** Megelőző hardening.

**Forrás:** bootstrap/app.php; routes/web.php; PdfDocument; frontend Alpine

**Bizonyíték és leírás:** Nincs alkalmazásszintű CSP, HSTS vagy frame-ancestors/X-Frame-Options központi policy. Proxy által adott fejléceket nem vizsgáltunk. Nem igazolt XSS.

**Előfeltétel:** Oldal iframe-be ágyazása, későbbi injekció vagy hibás HTTPS-beállítás.

**Következmény:** Clickjacking és meglévő hibák hatásának növekedése.

**Bizonyosság:** Magas az appforrásra; teljes hálózati válasz környezetfüggő

**Meglévő védelem:** CSRF, Blade escaping, védett válaszok private/no-store.

**Javasolt megoldás:** CSP report-only majd enforce; Alpine CSP-kompatibilitás vizsgálata, worker/font/data SVG és PDF iframe engedélyezése; HTTPS után HSTS.

**Komplexitás:** Közepes–magas

**Szükséges tesztek:** Teljes UI: diagram, tervrajz, inline stílus, PDF, külön lap, font; report adatok redakciója.

**Szakasz:** 9/E.5/8

### E12 – Eltérő jelszóminimumok

**Prioritás:** Alacsony. **Jelleg:** Arányos jelszó-hardening.

**Forrás:** NewPasswordController::store; PasswordController::update; routes/console.php

**Bizonyíték és leírás:** Default Laravel Password szabály legalább 8 karakter; CLI-bootstrap 12. Nincs alkalmazásban közös hosszabb passphrase/breached password policy.

**Előfeltétel:** Új vagy visszaállított gyenge jelszó.

**Következmény:** Könnyebben kitalálható jelszó; nem igazolt hashfeltörés.

**Bizonyosság:** Magas

**Meglévő védelem:** Hash cast; régi jelszó ellenőrzése és visszavonás.

**Javasolt megoldás:** Egységes hosszú passphrase minimum, jó maximum, jelszókezelő/paste támogatás; kompromittáltjelszó-lista csak jóváhagyott adatkezeléssel.

**Komplexitás:** Alacsony–közepes

**Szükséges tesztek:** Azonos szabály create/reset/change/bootstrap útvonalon; hosszú/Unicode jelszó.

**Szakasz:** 9/E.2

### E13 – Dompdf tág chroot és PDF-JavaScript alapérték

**Prioritás:** Alacsony. **Jelleg:** Megelőző PDF-hardening.

**Forrás:** vendor/barryvdh/laravel-dompdf/config/dompdf.php; pdf.ring; ProductPdfPresentation

**Bizonyíték és leírás:** Remote és PHP tiltott, chroot a projektgyökér, PDF-JavaScript engedélyezett alapból. Nincs tetszőleges HTML feltöltés; a raw SVG saját sablonból, escaped felirattal készül.

**Előfeltétel:** Új, nem biztonságos HTML/erőforrás-bemenet bevezetése.

**Következmény:** Helyi erőforrások vagy PDF-aktív tartalom kockázatának növekedése.

**Bizonyosság:** Magas a beállításra, exploit nem bizonyított

**Meglévő védelem:** Remote/PHP tiltás, Blade escape, javított Dompdf 3.1.6.

**Javasolt megoldás:** Szükséges assetgyökerekre szűkítés és JS kikapcsolhatóságának tesztje; nem a HTML iframe-viewer JS-ét tiltjuk.

**Komplexitás:** Alacsony–közepes

**Szükséges tesztek:** Összes PDF-font, SVG, logo és aláírás; külső URL/útvonal tiltott.

**Szakasz:** 9/E.5/8

### E14 – Logrotáció és hitelesítő URL-ek központi szűrése nem garantált

**Prioritás:** Közepes. **Jelleg:** Üzemeltetési hardening / információszivárgási kockázat.

**Forrás:** config/logging.php; AppServiceProvider reset-mail; bootstrap/app.php dontFlash

**Bizonyíték és leírás:** Stack alapból single csatornát használ. A daily 14 nap csak daily kiválasztásakor érvényes. A token dontFlash és reset no-referrer véd, de webszerver/APM/SMTP URL- és traceback-szűrés nincs bizonyítva.

**Előfeltétel:** Logok hozzáférése vagy külső hibagyűjtő.

**Következmény:** Token/PII kikerülése, lemezbetelés, túl hosszú logmegőrzés.

**Bizonyosság:** Magas a defaultokra, tényleges logszivárgás nem igazolt

**Meglévő védelem:** Jelszó/token flash-védelem és generikus publikus resetválasz.

**Javasolt megoldás:** Whitelist biztonsági mezők, reset útvonal/query redakció, külön retention/rotáció; token soha eseményadat.

**Komplexitás:** Közepes

**Szükséges tesztek:** Szintetikus canary token ne legyen proxy/app/APM logban, post-commit esemény és logkiesés.

**Szakasz:** 9/E.6/8

### E15 – Mentés és visszaállíthatóság nincs igazolva

**Prioritás:** Információs. **Jelleg:** Infrastruktúra-függő, nem ellenőrzött.

**Forrás:** routes/console.php; deploy.sh; config/queue.php; üzemeltetési ellenőrzőlista

**Bizonyíték és leírás:** Nincs repo Scheduler/backup job, deploy nem bizonyít mentést vagy restore-t. Külső üzemeltetői mentés létezhet, ezt nem vizsgáltuk.

**Előfeltétel:** DB-/szerverhiba vagy zsarolóvírus.

**Következmény:** Üzleti adatvesztés és hosszú leállás, ha nincs kipróbált mentés.

**Bizonyosság:** Közepes a repo hiányára, üzemeltetés ismeretlen

**Meglévő védelem:** Üzleti audit és tranzakciók, amelyek nem backupok.

**Javasolt megoldás:** Éles használat előtt titkosított elkülönített mentés és próba-restore kötelező üzemeltetési kapu; későbbi külön ág.

**Komplexitás:** Magas, üzemeltető

**Szükséges tesztek:** Üres izolált gépre helyreállítás, RPO/RTO mérés, kulcs és restore utáni accountrevokáció.

**Szakasz:** 9/E.8 specifikáció; külön backup ág

### E16 – Nincs teljes, friss tranzitív sérülékenységi minősítés

**Prioritás:** Információs. **Jelleg:** Korlátozott függőségellenőrzés.

**Forrás:** composer.lock; package-lock.json; kiadói advisory oldalak

**Bizonyíték és leírás:** A fő verziókat és a Vite konkrét advisoryját ellenőriztük. Teljes composer/npm audit szolgáltatásnak nem küldtünk projektlockot; minden tranzitív csomag CVE-mentessége nincs igazolva.

**Előfeltétel:** Új advisory vagy build-chain kompromittálás.

**Következmény:** Ellátási lánc és tranzitív függőségi kockázat.

**Bizonyosság:** Magas a vizsgálat határára

**Meglévő védelem:** Lockfile, npm ci, composer install --no-dev a deployban.

**Javasolt megoldás:** Jóváhagyott CI SCA/SBOM, függőségfrissítési SLA és lock/provenance ellenőrzés.

**Komplexitás:** Közepes

**Szükséges tesztek:** Teljes lock/advisory összevetés, artifact integritás, build és célzott regresszió.

**Szakasz:** 9/E.8; E02 sürgős

### E17 – Korábbi ERR_TOO_MANY_REDIRECTS nyitott diagnosztikai kérdés

**Prioritás:** Információs. **Jelleg:** Nem reprodukált gyanú.

**Forrás:** docs/munkamenet-es-atiranyitasi-regresszio.md; session-restoration.spec.js

**Bizonyíték és leírás:** A jelenlegi izolált sessionesetek véges láncokat adnak. Az eredeti Laragon/Chrome/cookie állapot nem ismert.

**Előfeltétel:** Az eredeti környezeti hiba ismét jelentkezik.

**Következmény:** Elérhetőségi hiba és kizáródás.

**Bizonyosság:** Alacsony az eredeti okra; magas a friss teszteredményre

**Meglévő védelem:** Session/remember verzióvédelem és HTML-hibafelismerés a PDF-ben.

**Javasolt megoldás:** Csak reprodukciónál titokmentes státusz/Location lánc; ne módosítsunk találgatással APP_URL-t vagy cookie-kat.

**Komplexitás:** Ismeretlen

**Szükséges tesztek:** Valós hibakori lánc, proxy és HTTPS sémaellenőrzés; régi regressziók megőrzése.

**Szakasz:** 9/E.9 és incidenskezelés

## 6. Kéréskorlátozási leltár és célstratégia

Jelenlegi explicit alkalmazásszabályok, a `routes/auth.php`, `routes/web.php`, `LoginRequest` és password broker alapján:

| Művelet | Jelenlegi korlát | Kulcs / megjegyzés |
|---|---|---|
| Login | 5 hibás kísérlet / 60 s | Normalizált email+IP pár; siker törli |
| Elfelejtett jelszó POST | 6 / perc | Útvonal throttle; vendégnél forrásalapú framework-kulcs |
| Broker új token / újraküldés | 60 s | Címhez tartozó tokenrekord; nem egy globális munkasor |
| Reset véglegesítése | 12 / perc | `reset-password` prefix |
| Signed e-mail-igazolás és újraküldés | 6 / perc külön megadva | Bejelentkezett framework-kulcs; a default kulcsképzés miatt közös keret is lehet |
| Jelszó megerősítése / módosítása | 12 / perc | `confirm-password`, `change-password` prefix |
| Saját profil módosítása | 20 / perc | `profile-update` prefix |
| Felhasználó módosítása | 20 / perc | `account-update` prefix |
| Admin jelszólink | 6 / perc | Bejelentkezett admin framework-kulcsa |
| Partnerduplikáció-keresés, két útvonal | 60 / perc | Explicit throttle; default kulcsok összevonását ellenőrizni kell |
| Globális kereső, autocomplete, elemzések | Nincs külön explicit keret | Bejelentkezési és adatscope nem erőforráskeret |
| 21 PDF-végpont | Nincs dedikált throttle/szemafor | Auth és egyedi adathatókör van; renderelési terhelés marad |
| Smart Putaway/Picking és nagy listák | Nincs közös dedikált drága-művelet keret | Korlátozott találat/lapozás nem teljes túlterhelésvédelem |
| Egyéb üzleti írások | Tranzakció, állapot- és jogosultságvédelem | Nincs általános kérésgyakoriság-korlát; nem minden írásra ugyanaz kell |

Az alap framework throttle bejelentkezett felhasználó-azonosítóból, vendégnél domain/IP-ből képez aláírást; az útvonalak neve nem automatikusan külön kulcs. Később névvel ellátott, célonként explicit kulcsot kell használni és tesztelni, hogy a jelszólevél ne fogyassza az e-mail-hitelesítési vagy partnerkeresési keretet. A konfigurációleltár nem mutatott saját `RateLimiter::for` definíciót vagy külön globális védelmet.

**Javasolt három réteg:**

1. Laravel: endpointcsalád + friss user ID, külön forrás- és összesített authkeret. Emailhez kulcsolásnál normalizált, HMAC-képzett azonosító; ne nyers email legyen megfigyelési adat. Rövid, mérhető cooldown, ne támadó által fenntartható fiókletiltás. Hitelesítetlen kérésnél nem megbízható user input alapján adunk végtelen új keretet.
2. Reverse proxy: kéréshossz, időkorlát, kapcsolatszám, bodyméret és külön auth/drága útvonal keret. Vállalati NAT mögött az IP csak kiegészítő jel; ne minden raktári dolgozó egyetlen szűk kereten osztozzon. Csak ismert proxyk továbbított IP/host/séma fejlécét szabad elfogadni; nincs bizonyított jelenlegi éles proxykonfiguráció.
3. Hálózat/szolgáltató: tűzfal, zárt DB/cache/dev port, upstream DDoS-védelem és kapacitásfigyelés. Laravel önmagában nem hálózati DDoS-védelem. A monolit megtartható, nincs indok külön login microservice-re vagy konténerre.

Database cache kezdetben elég lehet, de a limiter így maga is DB-terhelés. Több worker/node esetén közös, atomikus, megfigyelt store kell; Redis mérés alapján ajánlott, nem kötelező új architektúra. Külön prefixes kulcsok, TTL-es atomikus számlálók, hibakezelési politika; cachekiesés ne nyisson korlátlan reset/login kaput, és ne rontsa el a könyvelési tranzakciókat.

PDF-nél felhasználónkénti és összesített párhuzamossági korlát, TTL és biztos felszabadítás szükséges; a megszakított HTTP-kérés nem feltétlen állítja meg a renderert. Opcióváltás debounce/abort/latest-request védelemmel; 429-nél `Retry-After`, magyar üzenet, megmaradó opciók és utolsó érvényes előnézet egyértelmű elavultságjelzéssel. A timeout/retry ne indítson végtelen háttérterhelést. A konkrét számokat legitim PDF-, keresési és ajánlási terhelés mérése után kell rögzíteni; e jelentés nem talált ki bizonyított szerverkapacitást.

## 7. Tervezett fiókállapotok és MFA

### Aktiválás és jelszókezelés

Javasolt állapotok: inaktív → meghívás/jelszóbeállítás szükséges → e-mail igazolt és jelszó beállítva → szükség esetén MFA-beállítás/challenge → teljesen hitelesített. Az adminisztratív aktív/inaktív állapot, a postafiók igazolása, a jelszócsere és az MFA eltérő dimenziók, ne egyetlen kétértelmű `active` flag hordozza őket.

Az egyszer használatos, megfelelő célhoz kötött meghívólink birtoklása és beváltása a **célzott e-mail-cím birtoklását is igazolhatja**, így ugyanahhoz az új címhez nem kell még egy azonos értelmű megerősítő levél. Ne jelöljön viszont hitelesítettnek régi/eltérő címet; a token felhasználóhoz, célhoz és friss emailállapothoz kötött legyen. Régi, kizárólag konzolban vagy admin által kiadott jelszóval aktivált fiókoknál külön mailbox-igazolás szükséges lehet. Az e-mail-link nem önálló TOTP-faktor és nem phishingálló MFA.

Közös hitelesítési-szint middleware az összes üzleti HTML/JSON/PDF előtt; külön szűk engedélyezőlista setup/verify/challenge/logout számára, hurokmentes visszatérés és csak belső intended URL. A frontend státusz nem jogosultság. E-mail-váltásnál célszerű pending új címet igazolni, a régit addig megtartani; az aktív reset tokenek és sessionök sorsa explicit legyen. Ne a puszta `MustVerifyEmail` bekapcsolásával zárjuk ki váratlanul a meglévő adminokat.

Admin „link küldése” és „hozzáférés visszavonása, új jelszó kötelező” külön művelet legyen, utóbbi friss admin-hitelesítéssel, indoklással és tranzakciós eseménnyel. Mailkieséskor legyen általános felhasználói válasz, adminnak kézbesítési státusz és korlátozott újrapróbálás; ne ideiglenes üzleti hozzáférés. Outbox/after-commit munkasor esetén token TTL, újraküldési sorrend, elavult levelek és egyszeri beváltás kezelése szükséges. A felhasználó kapjon magyar, egyértelmű státuszt, jelszót/token URL-t ne listázzunk admin táblázatban.

### TOTP célállapot

| Képesség | Kötelezettség indoka |
|---|---|
| Adminisztrátor | Kötelező: fiók- és rendszerszintű hatás |
| Raktárvezető | Kötelező: széles üzleti módosítás és értékadat |
| Helyi felügyelő képesség | Kötelező: a tényleges képesség, nem kizárólag globális szerep számít |
| Egyéb raktáros | Opcionális/configurálható; közös terminál és helyi kockázat alapján döntendő |

Titkosított pending és megerősített TOTP-titok, megerősítési idő; kulcskezelés és rotációs terv. Titok/QR egyszeri, no-store megjelenítés, sem logba, sem eseménypayloadba nem kerülhet. A challenge alatti session korlátozott, még nem teljesen hitelesített. Végső faktor után sessionregenerálás és hozzáférési szint mentése.

Szűk időablak, megbízható szerveróra; elfogadott timestep atomikus összehasonlítás/csere vagy zárolás, hogy azonos TOTP két párhuzamos kéréssel se legyen újrajátszható. Rövid challengelejárat és rétegzett limit. Recovery-kódok nagy entrópiával, csak hash tárolás, egyszeri megjelenítés és **atomikus egyfelhasználás**. Regenerálás minden régi kódot érvénytelenít. Kikapcsolás/új titokhoz aktuális jelszó és meglévő faktor vagy jóváhagyott helyreállítás; globális sessionrevoke és értesítés. Jelszóreset nem kapcsolja ki a 2FA-t.

Elveszett faktor esetén ellenőrzött adminisztrátori helyreállítás, friss hitelesítés, indok és audit; magas jogúnál két személy jóváhagyása ajánlott, ha a szervezet tudja biztosítani. Önkényes email/IP-változás nem helyettesíti a személyazonosság ellenőrzését. Szerepemelés aktiválja az MFA-követelményt, korlátozott setupállapottal; lefokozás ne törölje a felhasználó MFA-ját.

Bevezetés: előbb legalább két használható, megerősített MFA-s admin vagy dokumentált, offline őrzött vészhelyzeti eljárás; felhasználónként látható türelmi idő, szervezeti határnap, majd kötelező policy. Az utolsó használható admin védelmét az új authfeltételekkel együtt kell vizsgálni. Rollback csak szabályozott vészhelyzeti policy, nem a titkok/kódok vak törlése.

Új eszköz: opcionális, rövid életű biztonsági értesítés és érzékeny műveletnél ismételt hitelesítés. IP-változás önmagában ne tiltson; ne legyen eszközujjlenyomat, geolokáció vagy munkavállalói mozgásfigyelés. WebAuthn/passkey későbbi, phishingálló lehetőség, de RP ID/origin/HTTPS, több hitelesítő, elvesztés és recovery saját életciklusa miatt nem E.3 kötelező első lépése.

## 8. Munkamenetek és Biztonsági központ

### Munkamenet-kezelés

Jelenleg DB session, regenerálás, globális access_version és remember-token rotáció van. A `sessions.last_activity` **nem bejelentkezési idő**, a user_agent állított kliensadat, az IP változhat vagy NAT mögött közös lehet. A login idejét nem szabad ezekből kitalálni.

Javaslat: külön minimális sessionregiszter vagy a meglévő tárolás szabályozott bővítése: belső kapcsolás, véletlen publikus kezelőazonosító, user, tényleges authenticated_at/MFA-szint, utolsó aktivitás, visszavonási állapot, abszolút lejárat. Saját profil „Eszközök” fülén jelenlegi/további munkamenet, hozzávetőleges böngésző/OS, időpontok, legfeljebb indokolt maszkolt hálózati jel. Nyers session ID, cookie, payload nem kerülhet API-válaszba vagy DOM-ba. Idegen session kezelőazonosítójára 403/404, ne metadata-szivárgás.

Szerveroldali revoke: tartós revocation/tombstone ellenőrzés; a későn mentő kérés ne élessze vissza a törölt sessiont. A hozzáférési verzió globális revoke esetén továbbra is marad. A session tárolás egyszerű törlése nem elég, ha a remember cookie azonnal újra beléptet.

Két konzisztens megoldás közül kell választani E.4-ben: (a) eszközönkénti, hash-elt, rotált remember credential és tokenlánc-visszavonás; (b) konzervatív minimumként minden remember token érvénytelenítése bármely egyedi távoli revoke-nál, ezt a UI világosan közölje. Ne ígérjünk precíz egyedieszköz-visszavonást a jelenlegi egyetlen globális tokennel. „Minden más munkamenet” jelszó/faktor megerősítéssel, jelenlegi session megőrzésének explicit szabályával. Admin revoke csak adminnak, friss hitelesítéssel és audittal.

Idle és abszolút időt szerver ellenőrizze; kezdeti döntési javaslat 15–30 perc közös terminál idle, legfeljebb műszaknyi abszolút idő, normál egyéni gépen külön szervezeti policy. Ezek tervezési értékek, nem jelenlegi beállítások. A remember-me nem kerülheti meg az abszolút/MFA-követelményt. Hosszú raktári űrlapnál mentés előtt érthető újrahitelesítés, automatikus üzleti POST-újrajátszás nélkül.

### Biztonsági események és incidensek

Meglévő `UserAccessEvent` és üzleti előzmények maradnak. Külön security event típusok: login success/failure/limit, aktiválás, reset/change, MFA/recovery, session revoke, jogosultságváltozás, ismételt hozzáférésmegtagadás, drága végpont küszöbe és belső hiba korrelációja. Ne naplózzunk minden gépelést, request bodyt, SQL-paramétert vagy dolgozói teljesítményt.

Minimális eseményadat: típus, szerveridő, súlyosság, aktor/cél hivatkozás ha ismert, végpontcsalád, kimenet, korrelációs azonosító, célhoz kötött rövid hálózati jel. Jelszó, MFA-titok, recovery/reset token, session ID, teljes URL/query és PDF-tartalom tiltott. Az esemény részben személyes adat: hozzáférés, retention és export külön szabályozandó. Biztonsági log ne váljon nyilvános hibakeresővé.

Egy adminisztrációs „Biztonság” modul, felső fülek: Áttekintés / Események / Vizsgálatok. Állapot: új → folyamatban → lezárt, indokkal; intézkedések append-only történettel. Friss admin-auth kell sessionrevoke-hoz és kivételes zároláshoz. A biztonsági zárolás különüljön el az üzleti inaktiválástól, legyen lejárat/feloldás és utolsóadmin-védelem. A raktárvezető ne lássa automatikusan minden munkatárs IP-jét vagy teljes authnaplóját.

Fokozatok: minimális napló → figyelmeztetés → rövid rate limit → érzékeny műveletnél reauth → konkrét kompromittált session revoke → ember által jóváhagyott ideiglenes korlátozás. Külső sikertelen loginok ne tilthassák le tartósan a célfiókot. Átlátható, konfigurálható, tesztelhető szabályok; SQL-darabszám önmagában nem incidens. Végpontköltség, időtartam, párhuzamosság és legitim raktári munkavégzés számít. AI-megfigyelés nem indokolt.

## 9. Személyesadat-leltár és érintetti kérelmek

A megőrzési időket nem lehet a forráskódból jogszerűen véglegesíteni. Az alábbi táblázat műszaki leltár és döntési keret; minden tételnél a szükséges célhoz tartozó jogalapot, időt és felelőst az adatkezelőnek kell meghatároznia. Üzleti irat megőrzése és authtechnikai log megőrzése nem azonos.

| Adatkategória / tárolás | Cél és hozzáférés | Export, helyesbítés, törlés/korlátozás és megőrzés |
|---|---|---|
| `users`: név, email, aktív státusz, szerep, hash, verziók | Fiók és elszámoltathatóság; saját szűk profil, globális kezelés admin | Saját/adatkezelői ellenőrzött exportból hash/remember kizárandó. Név javítható, email igazolandó. Történeti kapcsolatok miatt inaktiválás az első lépés; nem automatikus delete |
| Inaktív munkatársak | Korábbi műveletek összekapcsolhatósága | A szükséges azonosítás és felesleges kapcsolattartó adat külön választható; kapcsolati vizsgálat után részleges anonimizálás, ne a történeti könyvelés törlése |
| Raktári tagságok és több helyi szerep | Helyhez kötött műveleti jogosultság; admin és meglévő szabály szerinti vezető | Érvényes tagság módosítása friss aktorral és revoke-val; előzmény külön megőrzendő. Exportban érintett saját szerepek, más munkatárs adata minimalizálva |
| Partner és kapcsolattartó | Üzleti kapcsolattartás; engedélyezett törzsadatkezelők | Nem minden partner cégadat személyes adat, de kontakt név/email/telefon lehet. Javítás/archiválás; bizonylatkapcsolatok és jogalap ellenőrzése |
| `UserAccessEvent` és üzleti auditok | Jogosultság-, könyvelés- és jóváhagyás-történet | Admin/megengedett üzleti olvasók. Snapshot és FK hivatkozás külön vizsgálandó; export mások jogainak szűrésével; append-only korrekció indokolt lehet |
| Készletmozgások, igények, fuvarok aktorai és történeti névpillanatképek | Művelet hitelessége és visszakövethetőség | Aktuális név javítása nem írhatja át vakon a múltbeli bizonyítékot. Snapshot-helyesbítés/megőrzés indokolt és naplózott eljárással |
| Szabad szöveges megjegyzések | Üzleti magyarázat | Ne tartalmazzanak felesleges egészségügyi/magánéleti adatot. Célzott keresés és kézi felülvizsgálat szükséges; nem garantálható teljes PII-felderítés pusztán FK-kkal |
| `sessions`: IP, user_agent, payload, last_activity | Munkamenet és biztonság; szerver, saját kezelési projekció később | Payload és nyers ID nem exportálható kezelőfelületen. Rövid technikai retention, lejárat szerinti takarítás; nem munkavállalói helymeghatározás |
| Reset tokenek, remember token | Hozzáférés helyreállítása és tartóssága | Hash/token nem felhasználói exportadat; lejárat és visszavonás. Lejárt resetrekord takarítás külön üzemeltetési feladat |
| App/proxy/SMTP/queue/APM naplók | Hibakeresés, biztonság, kézbesítés | Üzemeltető szűk jogosultsága; URL-token és body redakció. Rotáció/retention egyeztetendő; sikertelen job payload is hordozhat PII-t |
| PDF és letöltések | Riport/munkalap, jogosult felhasználó | No-store szerverválasz nem törli a letöltött fájlt. Külső továbbítás/nyomtatás címzettjének és megőrzésének szabályozása kell; teljes tartalom ne kerüljön securitylogba |
| localStorage/sessionStorage | Fiókhoz kötött nézet/oszlop/szűrő, draft vagy műveleti kulcs | Megosztott gépen felhasználóváltási és kijelentkezési teszt; ne bearer token tárolása. Preferencia minimális, draft érzékenysége és élettartama külön vizsgálandó |
| Tervezett security event/incidens | Célhoz kötött visszaélésvizsgálat | Admin-only, rövid hálózati retention, lezárt incidensre külön indokolt szabály. Ne teljesítményprofilozás; jogszerű hozzáférés és export |
| Tervezett TOTP/recovery/eszközadat | MFA és hozzáférés-visszavonás | Titok titkosítva, recovery hash; soha nem DSR-letöltésben vagy admin listában. Visszavonás/törlés után is szükséges minimális intézkedési audit |
| Backup és binlog | Katasztrófa-helyreállítás | Az összes fenti adatkategóriát hordozhatja. Elkülönített szűk hozzáférés, titkosítás, lejáró mentéssor; restore után a törlési/korlátozási döntések szabályozott újraalkalmazása |

**Érintetti folyamat terve:** személyazonosság ellenőrzése → kérés/cél és érintett adatforrások rögzítése → összegyűjtés jogosult kezelővel → más személyek/titkok szűrése → ellenőrzött átadás → indokolt helyesbítés/korlátozás → minimális teljesítési nyom. Határidő és kivétel jogi/adatkezelői döntés. Ne adjon az export olyan készletértéket vagy más munkatársi adatot, amelyhez az érintett az alkalmazásban sem jogosult. A jelenlegi exportok üzleti riportok, nem teljes DSR-csomagok.

Törlés előtt FK- és snapshot-leltár, jogi megőrzés, aktív foglalás/feladat/függő fuvar, audit és mentési következmény elemzése kell. Nincs automatikus cascade, általános „mindenhol névcsere” vagy visszafordíthatatlan tömeges anonimizálás. Korrekció az üzleti összmennyiséget és történeti könyvelést nem változtathatja meg. Az adatkezelési tájékoztató tervezet jelenleg nem helyettesíti a tényleges adatkezelővel, címzettekkel, adatfeldolgozókkal és megőrzésekkel kitöltött dokumentumot. A GDPR-hozzáférés/törlés korlátait nem az alkalmazásfejlesztő állapítja meg önállóan. [Hivatalos GDPR-szöveg](https://eur-lex.europa.eu/eli/reg/2016/679).

## 10. Üzemeltetés, háttérfolyamatok és helyreállítás

Jelenlegi repo: database queue/cache támogatás; `routes/console.php` inspire és admin-létrehozó parancs, de nincs bizonyított saját `Schedule`-lánc vagy biztonsági takarító/backup-job. A `deploy.sh` install/build/migrate/cache/up lépése nem bizonyít előzetes mentést, sikeres restore-t vagy minden queue worker újraindítását. Ettől külső cron, mentés vagy felügyelet létezhet; nem vizsgáltuk és nem állítjuk, hogy biztosan nincs.

Javasolt ütemezések külön későbbi ágban:

- Lejárt session és reset/challenge tokenek, régi revocation tombstone-ok takarítása megfelelő biztonsági ráhagyással; `auth:clear-resets` szerinti framework-lehetőség figyelembevétele.
- Securityösszesítés és retention: darabolva, idempotensen, naplózva, `withoutOverlapping`/egy szerver szabállyal és közös locktárral; ne takarítson aktív incidenshez megőrzött bizonyítékot.
- Naplórotáció, failed job ellenőrzés és lejáratás; queue retries/backoff/timeout, after-commit/outbox levelek. A későn küldött token ne váljon határidő nélküli linkké.
- Olvasási készletintegritás-ellenőrzés: invariánsok eltéréséről jelentsen, ne „javítsa” automatikusan a készletet. Futtatási költség és párhuzamosság korlátozott.
- Scheduler/queue/backup sikerességi heartbeat, lemezhely, DB- és lockhibák, kézbesítési elakadás riasztása. Publikus health végpont ne adjon verziót, titkot vagy belső hibastacket.

**Előzetes, üzleti jóváhagyást igénylő cél: RPO legfeljebb 15 perc, RTO legfeljebb 4 óra.** Ez nem jelenlegi SLA és nem igazolt teljesítmény. Szakdolgozati demóhoz egyszerűbb cél is elfogadható, de valódi működéshez a vállalt értékhez kell eszköz és próba.

Lehetséges megoldás: konzisztens napi teljes mentés + ellenőrzötten archivált MySQL binlog/PITR, elkülönített és offsite tárolás, titkosítás és külön kulcskezelés; legalább egy módosíthatatlan vagy offline példány. A binlog puszta bekapcsolása nem mentés. Mentőfiók és runtime-fiók külön; key/app konfiguráció visszaállítása nélkül a titkosított MFA/session nem használható, ezért ezek biztonságos letéti eljárása is kell. Szükséges retention és földrajzi/adatfeldolgozói döntések E.8-ban, backup implementáció későbbi külön ág.

**Élesítés előtti minimum:** sikeres, mért próba-visszaállítás izolált környezetbe; tranzakciós konzisztencia és történeti/összkészlet invariánsok ellenőrzése; mentés- és restore-hozzáférés; riasztás sikertelen mentésre; dokumentált felelős és eljárás; felhasználó/session-visszavonás és megtörtént DSR-korlátozások újraalkalmazása restore után. Próbagépről levél/üzleti integráció ne induljon. Backup retention nem lehet végtelen „biztos ami biztos” tárolás.

Nem javasolt: üzleti táblánként `_backup` másolat, böngészős tetszőleges SQL-konzol vagy általános admin által indítható éles DB-restore. Az auditnapló és a biztonsági mentés más célú. Az alkalmazás adminisztrátora nem automatikusan infrastruktúra-admin.

## 11. OWASP szerinti keresztellenőrzés

A következő értékelés forrás- és célzott tesztbizonyítékot rögzít, nem minden végpont teljes támadási minősítése. A követelménykeret az [OWASP ASVS 5 hitelesítési](https://github.com/OWASP/ASVS/blob/master/5.0/en/0x15-V6-Authentication.md) és [sessionfejezete](https://github.com/OWASP/ASVS/blob/master/5.0/en/0x16-V7-Session-Management.md), valamint a [Laravel biztonsági útmutató](https://cheatsheetseries.owasp.org/cheatsheets/Laravel_Cheat_Sheet.html).

| Terület | Jelenlegi bizonyíték és fennmaradó ellenőrzés |
|---|---|
| Auth, horizontális/vertikális IDOR | Közös read/write szolgáltatások, friss aktor, raktári tagság és értékadatpolicy; célzott suite átment. Minden új route-nál HTTP/JSON/PDF külön jogosultságteszt; láthatatlan gomb nem védelem |
| Mass assignment | User fillable szerepet is tartalmaz, de a vizsgált request/service engedélyezőlistás és adminellenőrzött. Nem azonosítottunk konkrét publikus role-injection utat; új általános update használata kockázat |
| SQL injection | Vizsgált raw aggregációk/keresések kötött paraméterekkel és whitelistelt rendezéssel; konkrét injekció nem igazolt. Dinamikus oszlop/irány ne legyen nyers input |
| Tárolt/reflektált XSS | Blade escape, saját sablonból képzett grafika; raw SVG címkék escape-elve. Nem történt teljes payloadmátrix |
| DOM XSS | `warehouse-capacity-tree.js` belső HTML-válasz beillesztési határ; belső endpoint és escaping megőrzendő. Ne váljon tetszőleges URL/HTML befogadójává |
| CSRF | Web middleware és token, nincs új kivétel; login419 kontrollált helyreállítás. SameSite önmagában nem CSRF-védelem |
| Open redirect | Intended/session és canonical authlinkek áttekintve; aktuális tesztek véges belső láncok. Malicious host/proxy/encoded URL teljes mátrix még szükséges |
| SSRF / fájl / útvonal | Dompdf remote=false, PHP=false, nincs általános HTML-feltöltő út. Tág projektchroot és PDF-JS E13; teljes fájlhozzáférési fuzz nem történt |
| PDF | 21 központi riport jogosultságprojekció; snapshot és stop/item hozzárendelés forrásellenőrzés. Nem mind a 21 dinamikus negatív próba az auditban; renderköltség E06 |
| CSP / clickjacking | Közös appfejlécek hiányoznak, proxy ismeretlen. Report-only bevezetés után enforce; Alpine dinamikus kifejezések/CSP-build szükséglete felmérendő. Ne legyen végleges megoldás korlátlan unsafe-eval |
| iframe / diagram / alaprajz | Saját originű PDF iframe és külön lap, fontok, SVG/data/blob/worker igények leltára; `frame-ancestors` az alkalmazás beágyazását szabályozza, `frame-src` a saját PDF befogadását |
| CORS | A vizsgált Blade/web útvonalakhoz nincs igény általános cross-origin jogosultságra; teljes edge/header mérés nem történt. Credentials mellett ne legyen wildcard origin |
| Cache / bfcache | Érzékeny válaszok private/no-store és session regressziók; kijelentkezés utáni back/forward/MFA/lejárat böngészőmátrix E.9. No-store önmagában nem minden böngészőben UI-törlés |
| Cookie / HTTPS / HSTS | HttpOnly és Lax van, Secure helyben nincs; éles HTTPS és trusted proxy/host döntendő. HSTS csak működő HTTPS után, subdomain/preload külön jóváhagyással |
| Debug / hibák / titkok | Helyi debug fejlesztői; productionban tilos. `.env` nem módosult, tényleges titok nincs a dokumentumban. Ez nem teljes Git-history secret scan vagy éles logaudit |
| Függőségek / supply chain | E02 konkrét advisory, E16 vizsgálati korlát; lock alapján reprodukálható build. Nincs állítás minden tranzitív csomag CVE-mentességéről |
| Erőforrás-kimerítés | Debounce, lapozás és találatlimit csak részleges; app/proxy/workerkorlát E.5, hálózati védelem üzemeltetés |
| Tranzakció / konkurencia / idempotencia | Meglévő szolgáltatások rowlock és UUID-átmenetekkel; revoke friss aktorral. Nem változott; teljes MySQL suite most nem futott. Auth új állapotok bevezetésekor új versenytesztek kellenek |
| DB minimumjog | Helyi global admin jog igazolt; éles állapot ismeretlen. E03 élesítési kapu |

## 12. UX és célarchitektúra

Saját profilban felső fülek: **Profil / Biztonság / Eszközök / Adatvédelem**. A Biztonság tartalmazza a jelszó és TOTP állapotát és műveleteit, az Eszközök a sessionkezelést. Ne legyen külön második profil- vagy adminrendszer.

Felhasználók listában és adatlapon tömör, szövegesen is érthető státuszok: aktív/inaktív, jelszóbeállítás szükséges, email igazolt/függő, MFA kötelező/beállított/hiányzik, külön biztonsági korlátozás. Nem minden állapot kell állandó oszlopnak; a közös mezőválasztó, keresés és hárompontos műveletmenü használható. Audit és érzékeny intézkedés az adatlap megfelelő részén, magyar megerősítéssel, billentyűzetesen és mobilon is.

Egy admin-only Biztonság modul indokolt a valóban globális eseményeknek; felső modulfülek illeszkedjenek a jelenlegi felső navigációhoz. Operációs rendszerállapot későbbi, szűkített nézet lehet, nem SQL-admin. Ne kerüljön IP-/eszközlista a szokásos raktári munkafolyamat közepére.

Laravel monolit + közös authállapot-policy + meglévő üzleti szolgáltatások + kis securitylog/outbox + jelenlegi cache/queue bővítése elegendő. Feladatkiosztás, vonalkód, dark mode, high contrast, mértékegység-preferencia külön ág. Biztonsági függőségük: ugyanaz a jogosultság, fiókhoz kötött minimális preferencia és képernyőolvasóval is olvasható állapot; nem indok új funkciókat most behozni.

## 13. Pontosított 9/E megvalósítási ütemterv

**Sorrend:** az ismert Vite-kitettség megszüntetése és a konfigurációs minimum jóváhagyása után E.2 → E.3 → E.4. E.5 authkorlátainak alapjai E.2/E.3-mal együtt szükségesek, nem várhatnak minden UI-ra. E.6 eseményszerződése már E.2 előtt tervezendő, a teljes központ később készülhet. E.7–8 adatkezelési döntései az adatgyűjtő E.3/E.4/E.6 migrációkat megelőzik. E.9 mindet együtt zárja. E.1 most nem implementálja egyiket sem.

### 9/E.2 – Aktiválás, e-mail és jelszó

| Szempont | Tervezett feladat |
|---|---|
| Cél, hatókör | E01/E12; egyszeri meghívás/jelszóbeállítás, szükséges mailbox-igazolás, pending email, admin force-reset külön linkküldéstől |
| Megőrzendő | Password broker hash/TTL, első jelszócsere, generikus publikus válasz, utolsó admin, access_version és friss aktor |
| Adatmodell / függőség | Meglévő verified_at/password flag újrahasznosítása; csak szükség esetén pending email/célhoz kötött invite és outbox migráció. SMTP, canonical HTTPS, E.6 eseményszerződés; új csomag nem feltétlen kell |
| Backend | Közös authállapot és route-engedélyezőlista; atomikus tokenbeváltás; mail after-commit/outbox, retry és egységes jelszópolicy |
| Frontend | Magyar állapotok, célzott újraküldés/kézbesítési hiba; admin link és force-reset érthetően eltérő művelet |
| Jogosultság / adatvédelem | Fióklétrehozás és force-reset admin; saját emailhez aktuális hitelesítés; nincs token a listában/logban; minimális linkélettartam |
| Elfogadás | Pending/unverified nem jut üzleti HTML/JSON/PDF-hez; egy mailboxhoz nincs redundáns igazoló levél; utolsó admin nem záródik ki |
| Teszt | Lejárat/újraküldés/replay, párhuzamos MySQL reset, mail rollback/kiesés, régi email, közvetlen endpoint és redirecthurok |
| Bevezetés / rollback | Előbb meglévő fiókok besorolása, pilot, mailbox-elérhetőség. Policy-visszaállítás külön kapcsolóval; beváltott token ne éledjen újra, új oszlopot ne dobjunk el rollback során |
| Kötelezettség | Élesítés előtt a jóváhagyott aktiválási/authállapot-policy kötelező; UI-kényelmek halaszthatók |

### 9/E.3 – TOTP és helyreállítás

| Szempont | Tervezett feladat |
|---|---|
| Cél, hatókör | Magas jogosultságú fiókok kötelező MFA-ja, recovery és szerepemelés; passkey külön opcionális irány |
| Megőrzendő | Password reset nem törli a faktort, közös jogosultság/utolsó admin/inaktiválás továbbra is érvényes |
| Adatmodell / függőség | Titkosított pending/confirmed secret, confirmed_at, replay timestep, hash-elt recovery és egyszeri fogyasztás migrációja. Karbantartott TOTP-csomag kiválasztása jóváhagyott függőségi vizsgálattal, szerveróra és kulcskezelés |
| Backend | Challenge és assurance middleware, setup/confirm/disable/recover atomikusan, rate limit, revoke és események |
| Frontend | Profil Biztonság, egyszer megjelenő kódok, magyar recovery és elveszett eszköz útmutató; mobil/fókusz/űrlaphiba |
| Jogosultság / adatvédelem | Admin/manager/helyi supervise kötelező; recovery adminnal auditált, magas jognál ajánlott második jóváhagyó. Titok nem exportálható |
| Elfogadás | Jelszó önmagában nem éri el az üzleti végpontokat kötelező MFA esetén; egy TOTP timestep és recovery egyszer használható |
| Teszt | Replay és párhuzamos recovery MySQL-en; challenge timeout; JSON/PDF bypass; promote/demote; faktorcsere és utolsó használható admin |
| Bevezetés / rollback | Előbb két MFA-képes admin/break-glass, pilot és türelmi idő. Problémánál dokumentált policy-vészút; nem titoktörlés és nem automatikus teljes MFA-kikapcsolás |
| Kötelezettség | Magas jogokra élesítés előtt indokolt kapu; többi raktárosra szervezeti döntés; passkey halasztható |

### 9/E.4 – Eszközök és aktív munkamenetek

| Szempont | Tervezett feladat |
|---|---|
| Cél, hatókör | Saját sessionlista, current/other revoke, idle/absolute policy, admin revoke |
| Megőrzendő | Database session és globális access_version; auth/session-restoration regresszió, force-password és MFA állapot |
| Adatmodell / függőség | Minimális sessionregiszter/opaque kezelőazonosító, authidő, revocation és lejárat; opcionális külön per-device remember credential. E.2/E.3 assurance, E.6 események |
| Backend | Saját scope, visszavonás tombstone-nal, late-write védelem; globális vs egyedi remember stratégia explicit; adminnak friss auth |
| Frontend | Profil Eszközök fül, hozzávetőleges böngésző/OS és valós időadat; „minden más” érthető hatása |
| Jogosultság / adatvédelem | Saját sessionök; admin revoke elkülönítve. IP csak szükséges szinten, nyers ID/payload és fingerprint nincs |
| Elfogadás | Revoke után késői kérés és remember cookie sem állít helyre észrevétlen hozzáférést; más user sessionje nem kezelhető |
| Teszt | Két böngésző, eltérő session/remember; concurrent save/revoke; current/others; abszolút lejárat aktív forgalom mellett; bfcache és hosszú űrlap |
| Bevezetés / rollback | Additív séma, egyszeri kontrollált újrabeléptetés elfogadható. Per-device rollbackkor tokenláncok visszavonása kötelező, ne régi token legyen újra használható |
| Kötelezettség | Megbízható revoke és lejárat éles minimum; részletes eszköz-UX ajánlott |

### 9/E.5 – Limitek és böngészővédelmi hardening

| Szempont | Tervezett feladat |
|---|---|
| Cél, hatókör | Auth és költséges endpointcsaládok mérésalapú limitje, PDF párhuzamosság, 429 UX, CSP fokozatos bevezetés |
| Megőrzendő | Gyorskereső/autocomplete/PDF normál sebessége; üzleti validáció, tranzakció és idempotencia |
| Adatmodell / függőség | Tartós üzleti migráció nem várható; cache/lock konfiguráció, Redis csak mérés alapján. Trusted proxy és workerlimit üzemeltetési együttműködés |
| Backend | Névvel ellátott limiterkulcsok, forrás/account/endpoint dimenzió, globális drága-művelet fék, lock TTL/felszabadítás; headers és szűk PDF erőforrás-policy |
| Frontend | Retry-After, megszakítás/latest response, opciók megőrzése; report-only CSP hibák feldolgozása redakcióval |
| Jogosultság / adatvédelem | Limit nem jogosultságpótló; e-mailkulcs HMAC, nincs IP-alapú automatikus fiókletiltás; rövid technikai retention |
| Elfogadás | NAT mögött legitim munka működik, sok párhuzamos PDF korlátozott, renderlock nem szivárog; CSP nem töri a közös UI-t |
| Teszt | Több user/tab/IP, proxy spoof, cachekiesés, 429/retry és lockverseny; 21 PDF, diagram/alaprajz/font/iframe smoke |
| Bevezetés / rollback | Előbb mérés és jelző üzem, majd óvatos enforce; CSP report-only → enforce. Számszerű limit konfigurálható, hibánál ne authvédelem teljes kikapcsolása legyen |
| Kötelezettség | Auth és drága végpont alapkorlát/proxy minimum éles kapu; teljes CSP-finomhangolás fokozatos |

### 9/E.6 – Biztonsági események és incidensek

| Szempont | Tervezett feladat |
|---|---|
| Cél, hatókör | Minimális tartós auth/security események, admin szűrés és indokolt intézkedések; nem általános munkavállalói megfigyelés |
| Megőrzendő | UserAccessEvent és üzleti audit, könyvelés nem duplikálódhat naplóretry miatt |
| Adatmodell / függőség | Security event, vizsgálati állapot és append-only intézkedés; szükség esetén outbox. E.2–4 eseményszerződés, E.7 retention döntés |
| Backend | Redakció/whitelist, szerveroldali admin policy, post-commit események, szabályalapú küszöbök, külön lock/unlock lifecycle |
| Frontend | Egy Biztonság modul: összesítő/esemény/vizsgálat; magyar súlyosság, állapot és intézkedéstörténet |
| Jogosultság / adatvédelem | Admin-only globális események, sensitive action reauth; IP/UA minimális és lejár; letiltást ne külső támadó vezérelje |
| Elfogadás | Fontos auth- és revoke-esemény visszakereshető titok nélkül; intézkedés indoka és felelőse megőrzött |
| Teszt | Canary token és jelszó nem kerül logba; jogosulatlan listázás/intézkedés tiltva; esemény/idempotencia/queue failure és retention |
| Bevezetés / rollback | Először eseménynapló/figyelmeztetés, később intézkedés. Szabály kikapcsolható, történeti eseményeket ne töröljünk vak séma-rollbackkel |
| Kötelezettség | Minimális biztonsági napló éles minimum; fejlett incidensmunkafelület ajánlott |

### 9/E.7 – Személyes adatok életciklusa

| Szempont | Tervezett feladat |
|---|---|
| Cél, hatókör | Adatkategóriák megőrzése, ellenőrzött érintetti export/helyesbítés/korlátozás; elemzett anonimizálás |
| Megőrzendő | Készlet/fuvar/foglalás/bizonylat történeti integritása és az audit bizonyító értéke |
| Adatmodell / függőség | Retention/legal hold és kérelemállapot csak szükséges mezőkkel; FK/snapshot leltár előtt nincs törlési migráció. Adatkezelői/jogi döntések szükségesek |
| Backend | Dry-run leltár, export redakció, darabolt/idempotens retention, korlátozás és restore utáni újraalkalmazási jegyzék |
| Frontend | Saját tájékoztatás; kérelmet kezelő jogosult adminnak állapot/indok/előnézet. Nincs általános „törölj mindent” gomb |
| Jogosultság / adatvédelem | Identitásellenőrzés és célszerű elválasztott adatkezelői jogosultság; export lejár és nem tartalmaz más személy titkát |
| Elfogadás | Minden adatkategóriának felelőse/célja/retentionje van; kérelem végrehajtható történeti készletváltozás nélkül |
| Teszt | Összetett FK/snapshot, inaktív munkatárs, megjegyzések, legal hold, exporttitkok, megismételt job és restore-eljárás |
| Bevezetés / rollback | Először csak listázás/dry-run, jóváhagyás, majd szűk végrehajtás. Anonimizálás nem visszafordítható: backup/előnézet nem helyettesíti a jóváhagyást |
| Kötelezettség | Valós személyes adatok előtt szabály és kérelmi eljárás kötelező; teljes önkiszolgáló UI halasztható |

### 9/E.8 – Tájékoztató és üzemeltetés

| Szempont | Tervezett feladat |
|---|---|
| Cél, hatókör | Valós adatkezelői tájékoztató; production HTTPS/proxy/cookie/debug/DB-jog; log, queue, scheduler, mentési követelmény |
| Megőrzendő | Közös üzleti folyamat és jogosultság, működő PDF/JS, történeti adatok |
| Adatmodell / függőség | Alkalmazási migráció alapvetően nem kell; telepítési config és titokkezelés. SCA/SBOM, SMTP/adatfeldolgozó és hosting döntés; backup implementáció külön ág |
| Backend / frontend | Állapotellenőrzés szűk adatokkal, titokmentes hibák, elérhető magyar tájékoztató és elérhetőség; nincs SQL/restore adminpanel |
| Jogosultság / adatvédelem | Runtime/migráció/backup identitás külön; mentés és napló szűk hozzáférés, retention és adatfeldolgozói szerződések |
| Elfogadás | Debug off, HTTPS/Secure és kanonikus host működik; runtime DB nem szerveradmin; bizonyított mentés/restore és kijelölt felelős |
| Teszt | Éleshez hasonló konfiguráció smoke, logtoken-redakció, mail/queue kiesés, minimális DB-jog, izolált restore RPO/RTO-méréssel |
| Bevezetés / rollback | Staging próba, visszaállítási terv és titokrotáció; HSTS/preload nem egyszerűen visszavonható. Kulcsváltás előtt titkosított MFA/backup migrációs terv |
| Kötelezettség | Minimumok éles kapuk; részletes rendszerállapot-UI és teljes backup-automatizáló modul külön/halasztható |

### 9/E.9 – Integrációs záróellenőrzés

| Szempont | Tervezett feladat |
|---|---|
| Cél, hatókör | Teljes 9/E együttműködés, negatív jogosultság- és életciklus-mátrix, kiadási bizonyíték |
| Megőrzendő | Minden üzleti könyvelés/foglalás/tervezés/kapacitás és UX; nincs új funkció ebben a fázisban |
| Adatmodell / függőség | Tervezetten nincs új migráció; E.2–8 és külön mentési minimum teljesülése; verziózott konfiguráció- és lockáttekintés |
| Backend / frontend | Auditeltérések célzott javítása, 21 PDF/all authstates, session/MFA/limitek közös regresszió és dokumentáció |
| Jogosultság / adatvédelem | Globális/helyi több szerep, value scope, saját/idegen session és DSR; nincs titok tesztartifactban |
| Elfogadás | Teljes Laravel, Playwright, MySQL-konkurencia, build és diff-check eredmény tételes; nincs nyitott kiadási akadály |
| Teszt | Token/recovery/revoke-verseny, 429 és SMTP/cache/queue kiesés; backup/restore bizonyíték; mobil, billentyűzet, bfcache |
| Bevezetés / rollback | Staging canary, verziózott deploy/rollback; nem commitolható titok, külön jóváhagyott merge/push. Sikertelen teljes futás nem jelenthető sikeresnek célzott próbák alapján |
| Kötelezettség | Éles kiadási kapu; opcionális passkey/dark mode/vonalkód nem előfeltétel |

## 14. Hiányzó regressziós lefedettség és nyitott döntések

| Téma | Még szükséges bizonyíték |
|---|---|
| Aktiválás | E-mailt igazolatlan/pending/force-password minden közvetlen HTML, JSON és 21 PDF célon; mailcsere és hurokmentes visszatérés |
| Reset | Két valóban párhuzamos MySQL tokenbeváltás; actor-deactivate/reset; régi és új link, transport rollback és resendverseny |
| MFA | Replay/counter, időablak/óraeltérés, concurrent recovery, factor reset vs password reset és utolsó admin |
| Session | Késői mentés–revoke, globális/per-device remember, absolute timeout aktív forgalom mellett, bfcache és több böngésző |
| Limitek | NAT és spoofed proxy, cachehiba, több node, PDF-lock felszabadulás, normál debounce és megmaradó opciók |
| Securitylog | Titokszűrés app/proxy/APM/queue oldalon, esemény commit/rollback és ismétlés, adminjog, incidens hold/retention |
| Adatvédelem | FK és snapshot teljes kapcsolati próba, más személy adatait szűrő export, megosztott gép helyi tár, restore utáni korlátozás |
| Telepítés | Teljes SCA és secret-history vizsgálat jóváhagyott módszerrel, HTTPS/host/CSP és legkisebb DB-jog, restore mérés |

Termék-/adatkezelői döntések a megvalósítás előtt:

1. Kik a valós adatkezelők, adatfeldolgozók és incidensfelelősök; mi a jogalap és az adatkategóriánkénti megőrzés?
2. Van-e minden dolgozónak saját elérhető mailboxa és saját authenticator eszköze; mi a közös terminál szabálya?
3. Jóváhagyható-e az admin/manager/helyi supervise kötelező TOTP, és milyen bevezetési határidővel?
4. Ki igazolhat elveszett faktort, van-e második jóváhagyó és fizikailag védett vészhelyzeti hozzáférés?
5. Pontos idle/absolute/remember idő és újrahitelesítési követelmény műszakonként?
6. Elég-e kezdetben konzervatív globális remember-rotáció egyedi sessionrevoke-nál, vagy valódi per-device token kell?
7. Mely SMTP/hosting/proxy/cache/queue szolgáltatás lesz élesben, milyen adatfeldolgozási és monitorozási feltételekkel?
8. Elfogadható-e a javasolt RPO 15 perc/RTO 4 óra; milyen mentési retention, offsite és titokletét áll rendelkezésre?
9. Milyen hálózati jel indokolt a securitylogban, meddig, ki fér hozzá; hogyan különül el a dolgozói teljesítményfigyeléstől?
10. Ki hagyja jóvá az irreverzibilis adatkorlátozást/anonimizálást és az élesítési kivételeket?

Ezek nyitott döntések, nem mostani engedélykérések és nem indok az audit félbehagyására.

## 15. Tényleges ellenőrzések és eredmények

| Ellenőrzés | Eredmény | Határ |
|---|---|---|
| Git status / HEAD / main / origin/main / integráció | Induláskor tiszta, azonos a005f43, PDF #62 merge jelen | Nem fetch-elt távoli állapot |
| Verzió/config/DB-jog/séma | Titokmentes runtime, olvasási MySQL-jog és 4 auth/audit tábla metadata sikeres; 51/51 migráció, nincs függő/többlet | Nincs üzleti táblaírás vagy sémaátalakítás; nem teljes index/séma-diff |
| Célzott Laravel | **148 teszt, 2477 assertion, siker; 1:05.791** | Auth, PrivacyAudit, UserAccess/Management, BusinessRead/WriteAuthorization, LeadershipCatalog, RoleOverview |
| Célzott Playwright | **17/17 siker, 1,1 perc, retry 0** | auth-session, session-restoration, user-access, business-read-authorization; külön helyi port és fiktív SQLite runtime |
| Ideiglenes izolált auditpróba | **2 teszt, 13 assertion, siker; 1,252 s** | Nem igazolt emailű admin HTML/JSON/PDF elérés vs pending-password tiltás; broker hash és tokenleváltás |
| Nyilvános advisory | Vite érintettség megerősítve | Nem exploit, nem teljes tranzitív sérülékenységvizsgálat |
| Teljes Laravel/Playwright/MySQL konkurencia | **Most nem futott** | A felmérésben nem kötelező; E.9 kapu |
| Production build | **Most nem futott** | Alkalmazáskód/függőség nem változott |
| Diff / végső állapot | git diff --check sikeres; dokumentum whitespace-ellenőrzése sikeres | Végső git status: kizárólag ?? docs/9-e-1-adatvedelmi-es-biztonsagi-audit.md; staged változás nincs, ág és HEAD változatlan |

A Laravel futás szűrése: `Tests\\Feature\\Auth\\|PrivacyAuditTest|UserAccessTest|UserManagementTest|BusinessReadAuthorizationTest|BusinessWriteAuthorizationTest|LeadershipCatalogAuthorizationTest|RoleOverviewTest`. A PHPUnit a projekt `phpunit.xml` konfigurációját, elkülönített fordított nézetkönyvtárat használta. A böngészőfuttatás a meglévő `tests/Browser/run.mjs` runnerrel, az említett négy spec megadásával, külön 8057 porton és ideiglenes kimenettel történt. A runner valódi üzleti adatbázis helyett saját fiktív adatbázist állít fel.

Az ideiglenes próba nem pusztán a middleware nevét vizsgálta: nem igazolt email és kész jelszó esetén `/dashboard`, `/read-access`, illetve `/riportok/termekstatisztika.pdf?show_rankings=0` ténylegesen 200-as választ adott, utóbbi PDF-tartalommal. `password_change_required=true` mellett HTML setupirányítás, JSON és JSON-kérésű PDF 403 volt. Tokenpróbánál kizárólag boolean hash-/érvényességi eredmények kerültek a tesztbe, nyers token nem a jelentésbe.

A saját auditsegédek, próba, tesztnaplók, fordított nézetek, saját ideiglenes kimenetek és a tesztek által frissített generált PHPUnit-cache a munka végén eltávolítva; tartós új tesztfájl nem készült, mert a feladat kizárólag ezt a dokumentumot engedi tartós módosításként. Későbbi E.2-ben a reprodukció végleges regressziós tesztté alakítandó. A régi böngészős .runtime könyvtárban nem volt az audit alatt létrejött/módosult fájl, azt megőriztük; saját inventory-browser ideiglenes runtime nem maradt. Régi, más munkából származó tesztnaplót vagy képet nem töröltünk.

## 16. Összegzett kiadási álláspont

Nem igazoltunk jelenleg kihasznált kritikus alkalmazáshibát. **Ez nem biztonsági vagy GDPR-tanúsítás.** Különösen a Vite hálózati dev-server kitettségét kell kizárni és az érintett függőséget jóváhagyott javítással rendezni; az audit nem frissítette. Éles használat előtt minimum a production/TLS/cookie/host beállítás, minimális DB-jog, kipróbált mentés/restore, működő és adatvédelmileg rendezett levelezés/naplózás szükséges. A magas jogú fiókok MFA-ja, helyes korlátozott authállapota és visszavonása a további fejlesztés fő prioritása.

Következő implementáció: **9/E.2**, az ismert függőségi hardening jóváhagyott rendezésével és az E.3/E.6-hoz szükséges közös auth-/eseményszerződés előkészítésével. Az üzleti készlet-, kapacitás-, foglalás- és szállítmánylogikát ehhez nem kell újraépíteni. Nem indokolt login microservice, általános SQL-admin, tartós IP-alapú célfióktiltás, eszközujjlenyomat vagy automatikus dolgozói profilozás.

Az audit egyetlen tartós változása ez az új dokumentum. Alkalmazáskód, üzleti adatbázis, migráció, konfiguráció és függőség nem módosult; nem történt commit, push, merge vagy ágváltás, és nem indult E.2-implementáció.

## 17. Nyilvános elsődleges referenciák

- [OWASP ASVS 5 – Authentication](https://github.com/OWASP/ASVS/blob/master/5.0/en/0x15-V6-Authentication.md) és [Session Management](https://github.com/OWASP/ASVS/blob/master/5.0/en/0x16-V7-Session-Management.md): ellenőrzési keret, nem az alkalmazás tanúsítása.
- [OWASP Laravel útmutató](https://cheatsheetseries.owasp.org/cheatsheets/Laravel_Cheat_Sheet.html), [Session Management](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html), [MFA](https://cheatsheetseries.owasp.org/cheatsheets/Multifactor_Authentication_Cheat_Sheet.html): a tervezési ajánlások alapja, a konkrét helyi bizonyítékot a hivatkozott forrás és teszt adja.
- [Vite GHSA-p4f5-76q4-ffq7](https://github.com/vitejs/vite/security/advisories/GHSA-p4f5-76q4-ffq7): 2026-11-10 kiadói közlemény; az auditkor rögzített 7.3.7 érintett, javított 7.x: 7.3.8, feltétel az explicit hálózati dev-server kitettség.
- [Dompdf kiadások](https://github.com/dompdf/dompdf/releases), [Laravel advisoryk](https://github.com/laravel/framework/security/advisories), [Axios advisoryk](https://github.com/axios/axios/security/advisories): részleges kiadói ellenőrzés, nem teljes SCA.
- [GDPR – hivatalos rendeletszöveg](https://eur-lex.europa.eu/eli/reg/2016/679): a tényleges jogalapok, munkajogi kérdések és szervezeti megfelelőség külön adatkezelői/jogi feladat.

