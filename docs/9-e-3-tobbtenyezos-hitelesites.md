# 9/E.3 – Többtényezős hitelesítés

## Kapcsolódó munkamenetkorlát: 9/E.4.3

A [szerepkörös munkamenet-időkorlátok](9-e-4-3-munkamenet-idokorlatok-es-lejarati-figyelmeztetesek.md) az MFA-bizonyíték meglévő érvényességétől függetlenül korlátozzák a teljes bejelentkezést. Új jelszavas/MFA-s belépésnél a teljes MFA-ellenőrzés befejezése indítja az abszolút időt. Megtartott korábbi belépés MFA-bekapcsolása, cseréje, kikapcsolása, kódregenerálása vagy újrahitelesítése ezt nem indítja újra. Egy korábban teljes belépés új függő MFA-állapotának ötperces ellenőrzési keretét is korlátozza az eredeti abszolút határidő. A visszavonási és egyszer használható kódokra vonatkozó szabályok megmaradnak.

> A 9/E.4.2 végleges szabálya szerint az egyedi és a tömeges sajátmunkamenet-visszavonás egyaránt műveletenkénti jelenlegi jelszót és aktív MFA-nál friss faktort igényel. Mindkettő a meglévő `Mfa::confirmSensitive()` és replay-védelem felhasználózárolás alatti ellenőrzését használja; nincs újrafelhasználható újrahitelesítési időablak. A részleteket és az új futásokat a [munkamenet-kezelési dokumentáció](9-e-4-2-sajat-munkamenetek-es-eszkozok.md) tartalmazza.

> A [9/E.4.2 munkamenet-kezelő](9-e-4-2-sajat-munkamenetek-es-eszkozok.md) tömeges visszavonása is a meglévő jelszó- és egyszer használható MFA-ellenőrzést alkalmazza. Aktív MFA-nál friss TOTP vagy a meglévő policy szerinti helyreállítási kód kell. A jelenlegi munkamenet megújul, tényleges hitelesítési módja megmarad a nyilvántartásban; nincs új MFA-algoritmus.

> Újabb célzott ellenőrzés: [MFA-beállítás megszakítása és hibás sessionállapotok](9-e-4-1-mfa-utolagos-ellenorzes.md). Bejelentkezett felhasználó megszakításakor a saját sessionkötés is megújul; sérült állapotból nem keletkezik 500-as hiba vagy érvényes MFA-bizonyíték.

> A munkamenetek MFA-eseményekhez kötött megújítása, központi visszavonása és a tartós automatikus belépés megszüntetése: [9/E.4.1 – Munkamenet-architektúra](9-e-4-1-munkamenet-architektura-es-visszavonas.md). A korábbi teszteredmények történeti adatok; az MFA bizonyítási követelményei továbbra is érvényesek.

> A szélesebb profilkeret, az MFA-kártyák hierarchiája és a darabszámot megjelenítő szegmentált kódjelző: [9/E.3.2 – Vizuális véglegesítés](9-e-3-2-profiloldalak-vizualis-velegesitese.md). A biztonsági szolgáltatások változatlanok.

> 2026.12.18.: a három profilaloldal, az új megerősítő ablakok és a véglegesített beállítási/belépési felület leírása: [9/E.3.1 – Profilnavigáció és MFA UX](9-e-3-1-profilnavigacio-es-mfa-ux.md). A jelen dokumentum eredeti felületi leírásai és tesztszámai történeti adatok; a biztonsági invariánsok megmaradtak.

> A felhasználó az új feladatleírásban sikeres helyi telefonos beállítást és hitelesítőkódos belépést jelzett. Az alábbi korábbi, migráció előtti helyi állapot nem új állapotfelmérés; a 9/E.3.1 nem módosította a helyi adatbázist vagy a már beállított hitelesítőt.

Vizsgálat és fejlesztés: 2026. december 17. Ág: `feature/adatvedelmi-es-biztonsagi-velegesites`, kiinduló HEAD: `a005f43`. A 9/E.1–9/E.2.3 munkafája megmaradt. Ez implementációs és tesztbeszámoló, nem penetrációs vagy NIST-megfelelőségi tanúsítás.

## Felmérés és architektúra

A megoldás a meglévő Laravel-monolit, Blade, Alpine, session guard, `InventoryUserProvider`, `AccountState`, `EnsureActiveSession`, `BusinessReadContext`, `UserAccess::revoke` és `TransferWorkflowOperations::currentActor` kiegészítése. Nincs második felhasználó-adatbázis vagy külön hitelesítési alkalmazás. A korábbi első jelszó, force-reset, e-mail-hitelesítés, függő e-mail-csere, utolsó-admin-védelem és biztonságos belső intended-URL megmaradt.

Áttekintett előzmények: `9-e-1-adatvedelmi-es-biztonsagi-audit.md`, `9-e-2-fiokaktivalas-es-jelszobiztonsag.md`, `9-e-2-1-fiokbiztonsagi-regresszio-es-ux.md`, `9-e-2-2-hozzaferes-helyreallitasa-es-auth-navigacio.md`, `9-e-2-3-jelszopolicy-es-fiokbiztonsagi-ux.md`; továbbá a fiók-, session-, reset-, aktor- és szerepkörszolgáltatások, közös levelek és izolált tesztfuttatók.

Az algoritmus forrása könyvtár, nem saját kriptográfia. A [RFC 6238](https://www.rfc-editor.org/rfc/rfc6238.txt) adja a TOTP és a nyilvános tesztvektorok alapját. A [NIST SP 800-63B-4](https://pages.nist.gov/800-63-4/sp800-63b.html) egyszeri kódhasználatra és védett csatornára vonatkozó szempontjait figyelembe vettük. A helyreállítás külön támadási felület, ezért nem lehet puszta kikapcsoló; ezt az [OWASP MFA útmutató](https://cheatsheetseries.owasp.org/cheatsheets/Multifactor_Authentication_Cheat_Sheet.html#resetting-mfa) is kiemeli. Nem állítunk formális AAL- vagy más tanúsítást. A TOTP nem ad WebAuthn-szintű adathalászat-ellenállást.

## Rövid fenyegetési modell

| Kockázat | Védelem és fennmaradó határ |
|---|---|
| Csak a jelszóval közvetlen üzleti URL/JSON/PDF/írás | Jelszó után szerveroldali pending állapot, még nincs guard-login vagy remember-cookie; a közös session/aktorvédelem kizárja a részleges hozzáférést |
| Régi session, remember-token, hozzáférési vagy MFA-verzió | Sessionregenerálás; fiók-, access- és MFA-verzió, szerepkör és policy kötése; remember-cookie önmagában új jelszavas belépést igényel |
| Ugyanazon TOTP vagy helyreállítási kód párhuzamos elfogadása | Fióksor zárolása, lépés ellenőrzése és mentése egy tranzakcióban; helyreállítási kód egyszeri feltételes update-je |
| Más fiók/munkamenet/lejárt beállítás | Pending fiók/verzió/policy/lejárat; átmeneti titok titkosítva, sessionazonosító-hashhez és folyamatverzióhoz kötve |
| Brute force új challenge-ekkel | Közös fiókszintű faktorkeret, műveleti, session- és IP-keret; új bejelentkezés nem törli a fiókszintű MFA-keretet |
| TOTP-adatbázis megszerzése | Laravel titkosított cast; a kulcsot az adatbázistól elkülönítve kell védeni; együttes DB+kulcs kompromittálódásakor a titkok olvashatók |
| Helyreállítási kódok adatbázisának megszerzése | 128 bites véletlen kódok SHA-256 lenyomata; nincs visszafejthető kódkészlet |
| MFA-adminreset mint kerülőút | Csak globális admin, saját jelszó, aktív MFA esetén új faktor, indok és külön személyazonosság-ellenőrzés megerősítése; régi hozzáférés elvész, új jelszó + új MFA kötelező |
| Kulcs/cipher vagy időhiba | Hiba esetén nincs MFA-siker; lejárt/olvashatatlan beállítás újrakezdhető; utolsó lépés nem csökkenthető. NTP és helyreállítási gyakorlat üzemeltetési feladat |
| XSS, ellopott teljes session, kompromittált kliens/szerver | Az MFA nem helyettesíti a böngésző-/session-/szerverbiztonságot. HTTPS, hozzáférés-kezelés, CSP/APM/backup és incidenseljárás külön is szükséges |

## Függőségek és audit

Csak négy csomag került újonnan a Composer-lockba; a korábbi csomagverziók megmaradtak. A telepítés közben fölöslegesen frissült `symfony/deprecation-contracts` visszaállt az eredeti 3.6.0 verzióra. Nem futott Composer-migrációs vagy alkalmazástelepítési script.

| Csomag | Rögzített verzió | Licenc | Szerep |
|---|---|---|---|
| `spomky-labs/otphp` | 11.6.0 | MIT | TOTP, CSPRNG-secret, provisioning URI |
| `bacon/bacon-qr-code` | 3.1.1 | BSD-2-Clause | Helyi SVG QR-kód |
| `paragonie/constant_time_encoding` | 3.1.5 | MIT | OTPHP Base32 kódolása |
| `dasprid/enum` | 1.0.7 | BSD-2-Clause | QR-könyvtár függősége |

A [OTPHP](https://packagist.org/packages/spomky-labs/otphp) és [BaconQrCode](https://packagist.org/packages/bacon/bacon-qr-code) kiadói leltára és tényleges Composer-telepítése PHP 8.3.33 mellett ellenőrizve. Mindkét közvetlen könyvtár PHP 8.1-től használható; ez illeszkedik a projekt PHP 8.2+ követelményéhez. A konkrét telepített MFA-csomagokra és új tranzitív csomagjaikra a Composer-audit nem adott jelzést. Egy csomag történeti advisoryszáma nem azonos a telepített verzió érintettségével.

A friss Composer-jelentés **135 advisoryt, 17 meglévő csomagot** jelzett: guzzlehttp/guzzle, guzzlehttp/psr7, laravel/framework, laravel/pint, league/commonmark, league/flysystem, masterminds/html5, nesbot/carbon, symfony/error-handler, symfony/http-foundation, symfony/http-kernel, symfony/mailer, symfony/mime, symfony/polyfill-intl-idn, symfony/routing, symfony/yaml, vlucas/phpdotenv. Ezek nem az MFA-függőségekkel bevezetett verziók. A jelentés nem tiszta; érintettségük és célzott javításuk külön kiadási feladat, nem maradhatnak el élesítés előtt. Nem végeztünk általános keretrendszer-frissítést.

Az npm-audit továbbra is **4 jelzés: 1 moderate, 1 high, 2 critical**. Nem került be új npm-függőség, a `package.json`/lock ebben az MFA-fázisban nem változott. A korábbi jelzéseket nem számítjuk új MFA-kockázatnak, és nem állítjuk javítottnak. A nyers függőségi auditok helyben, titkot nem tartalmazó eredményként maradnak meg.

## Adatmodell és tranzakciók

Új migráció: `2026_12_17_000001_add_multi_factor_authentication.php`. Meglévő termékhez, készlethez, raktárhoz, fuvarhoz vagy szerepkörhöz nem nyúl; a meglévő fiókoknál nem kapcsol be kötelező MFA-t.

`users` új oszlopai:

- `mfa_secret`: nullable titkosított szöveg; Eloquent `encrypted` cast, rejtett szerializáció.
- `mfa_confirmed_at`: tényleges aktiválási idő.
- `mfa_last_step`: utoljára elfogadott TOTP-lépés, rejtett szerializáció.
- `mfa_version`: hitelesítő-/helyreállításikód-generáció.
- `mfa_recovery_required`: új hitelesítő regisztrációját kikényszerítő helyreállítási állapot.

`mfa_recovery_codes`: fiókhoz és MFA-verzióhoz kötött SHA-256 kódhash, nullable felhasználási idő, egyedi hash és fiók/verzió-index. Kódonként 16 CSPRNG-bájt, négy nyolchexás blokk. A kód 128 bites véletlen entrópiája miatt a gyors hash nem teszi reálissá a visszakeresést; ez nem felhasználó által választott jelszó hash-elése.

A `Mfa` szolgáltatás fiókzárolás után dolgozik. Az elfogadás és utolsó lépés mentése, aktiválás és kódkészlet, regenerálás és visszavonás, adminreset és korlátozás egy-egy tranzakció. A `consume()` atomikus ellenőrzési interfész önmagában nem jelent belépést; a privát `consumeLocked()` csak a zároló szolgáltatáson belül használható. A login véglegesítése csak az elfogadást rögzítő tranzakció sikeres commitja után indulhat, külön `afterCommit` folytatásban. Ez ismét zárolja és ellenőrzi a fiók/access/MFA-verziót és lejáratot, majd a lock alatt bocsát sessiont/remember tokent. Így egy visszagörgetett kódfelhasználás nem hagy teljes sessiont maga után; a két lépés közé ékelődő visszavonás pedig megelőzi a logint. Ha a login már korábban véglegesült és csak utána történik visszavonás, a következő üzleti aktorellenőrzés a régi verziót elutasítja. A régi és új hitelesítő közötti csere a régi megőrzésével indul, csak az új kód sikeres megerősítésekor cserél.

A security-változás a meglévő `UserAccess::revoke` segítségével növeli az access verziót, új remember tokent és MFA-verziót alkalmaz, valamint érvényteleníti a korábbi resettokeneket. A régi fiókműveleti linkek access-verzióhoz kötése továbbra is érvényes. A régi aktív munkamenetek nem kapnak kivételt.

A migráció `down()` aktív/tárolt MFA-secret, helyreállítási állapot vagy kódrekord mellett **megtagadja az adatok eldobását**. Biztonsági adatot tartalmazó rollback nem rutin telepítési lépés; ellenőrzött mentési és helyreállítási eljárás kell.

## Policy, fiókállapotok és belépés

Alapértelmezés: `MFA_REQUIRED_ROLES` üres. Minden használható, megfelelő jelszó-/e-mail-állapotú fiók önként bekapcsolhatja. Javasolt későbbi érték: `admin,manager`; raktárosnál opcionális. A lokális raktári szerepkörök jelentése változatlan.

Állapotok: nincs beállítva → munkamenethez kötött beállítás folyamatban → aktív. Kötelező policy + nincs beállítva: csak regisztráció; adminhelyreállítás: jelszóbeállító korlátozás, majd új MFA-regisztráció. Aktív titok mellé indított csere nem inaktiválja a régit.

Sikeres jelszó után MFA-igény esetén a `LoginRequest` a meglévő providerrel ellenőriz, de még nem hív végleges guard-logint. Rövid pending session készül a fiókhoz, access- és MFA-verzióhoz, szerepkörhöz, policyhez, kezdéshez és lejárathoz kötve. Ez nem sikeres teljes Login esemény, nem ad üzleti jogosultságot és remember-cookie-t.

Az aktív MFA-s pending felhasználó kódot ad meg; kötelező vagy helyreállítási állapotú, hitelesítő nélküli fiók a beállításra jut. A második tényező teljesítésekor friss fiókellenőrzés, végleges guard-login és sessionregenerálás történik. A belső intended útvonal és szűrők megmaradnak, a külső/manipulált célokat a meglévő `AuthRedirect` szűri. A listák később normalizálhatják a paraméterek sorrendjét, az értékük megmarad.

Az aktív session MFA-bizonyítéka fiók/access/MFA-verzió/policy/idő értékeket köt a szerveroldali sessionhöz. A policy szerepkörlistájának változása is új ellenőrzést kíván. A `TransferWorkflowOperations::currentActor` a friss zárolt aktornál is ellenőrzi a szükséges MFA-bizonyítékot HTTP-munkamenet esetén, a korábbi tranzakciós védelmet megtartva.

Az inaktív/visszavont fiók előbb kizárásra kerül. Az első jelszó és e-mail-igazolás szűk authvégpontjai megmaradnak; aktív MFA esetén a jelszavas belépés már ezeket megelőzően kéri a második tényezőt. Ha egy authművelet utána visszavonja a hozzáférési verziót, az új üzleti hozzáféréshez új MFA kell. Függő e-mail-cserénél a régi igazolt cím tovább él. A normál jelszóreset nem kapcsolja ki az MFA-t, az adminisztratív MFA-helyreállítás flagjét sem törli.

A remember-cookie soha nem második tényező: MFA-val védett fióknál puszta cookie-visszahívás új jelszavas és MFA-belépést kér. A sikeres kétfaktoros login után kért cookie később sem jelent megbízható eszközt. Az eszköznyilvántartás 9/E.4, itt nincs ilyen funkció.

## Kódok, idők, limitek

TOTP: SHA-1, 6 számjegy, 30 másodperc, 32 véletlen bájtos (256 bites) secret. Időeltérés alapérték ±1 lépés; a konfigurált ablak nem növelhető egy lépés fölé. Csak az utolsó elfogadottnál nagyobb lépés fogadható el. A jövőbeli toleranciaablakból elfogadott kód után a korábbi aktuális lépés már nem használható.

| Érték | Alap |
|---|---:|
| Pending challenge | 300 másodperc |
| Átmeneti beállítás | 300 másodperc |
| Teljes MFA-bizonyíték felső határa | 43 200 másodperc, a session ennél korábban is lejárhat |
| Érzékeny változás | A műveletnél újra megadott jelszó és aktív MFA esetén új, még fel nem használt faktor |
| Korábbi force-reset adminművelet | Legfeljebb 600 másodperces MFA-bizonyíték, a meglévő friss jelszó mellett |
| Közös fiókszintű faktor-/MFA-POST-keret | 5/perc |
| Beállítás / érzékeny művelet | 5/perc/művelet/fiók, a közös 5/perc keret mellett |
| Adminhelyreállítás | 3/perc/fiók, a közös keret mellett |
| Munkamenet | 10/perc, az összes MFA-POST közösen |
| Forrás-IP | 120/perc, közösen; közös raktári NAT esetén mérendő |

A `config/mfa.php` limitek hangolhatók. A keretek a sikeres POST-okat is számítják, ezért például gyors beállítás + többszöri újrakezdés együtt elérheti a keretet. Nincs tartós automatikus fiókletiltás. Új challenge/lap/login nem nullázza a közös fiókkeretet. A limit elérése percenként legfeljebb egy audit-eseményt hoz létre fiókonként; hibás kódonként nem készül levél vagy korlátlan napló.

Visszafelé mozduló óránál a tárolt lépés nem csökken; a fiók a korábbi lépés túllépéséig nem kap új TOTP-sikert. A jövőbeli kezdésű pending/flow/proof érvénytelen. A szolgáltatás nem szinkronizál szerverórát: üzemeltetett NTP, órafigyelés és eltérésvizsgálat szükséges. A replay-számlálót kézzel nullázni tilos hibakerülésként.

## Helyreállítás és értesítések

Aktiváláskor/regeneráláskor tíz kód készül. Csak a sikeres POST válaszában jelennek meg, nincs plaintext flash/session/adatbázis. A tárolt hashből később nem kérhetők vissza. Másolás és helyi szövegfájl-mentés elérhető; nincs levél vagy PDF kódtartalommal. A mentett fájlt a felhasználónak a hitelesítőjétől elkülönített, védett helyen kell tartania. Másolásnál a rendszer vágólaptörténetét nem tudjuk szabályozni.

Regenerálás/kikapcsolás: jelenlegi jelszó, új TOTP vagy egyszer használatos kód és egyértelmű megerősítés kell. Kötelező policy esetén a szerver megtagadja a kikapcsolást; hitelesítőcsere lehetséges. A saját jelenlegi session új proofot kap, más régi sessionök és a régi kódkészlet elvesznek.

Az admin adatlap csak állapotot/időpontot mutat; nincs secret, QR vagy kódtartalom. Globális admin másik fiókot indokkal és külön igazolt személyazonosság mellett állíthat helyre. Aktív MFA-s admin új faktort is megad. Saját adminreset nincs; nem MFA-s fióknál nincs értelmetlen helyreállítógomb. Az utolsó használható adminra vonatkozó közös zárolási védelem megmarad.

A helyreállítás minden korábbi hozzáférést visszavon és új jelszót **és új MFA-t** követel. Az e-mailes jelszóbeállító link önmagában nem ad üzleti hozzáférést. A személyazonosság ellenőrzése nem automatizálható egy jelölőnégyzettel: a checkbox az arra jogosult admin külső eljárásban elvégzett ellenőrzésének megerősítése. Szervezeti eljárásként személyes vagy korábban rögzített független csatornás ellenőrzés, dokumentált ügy és második jóváhagyó szükséges; a kérelmező által frissen megadott címre küldött levél önmagában nem elegendő.

Események: bekapcsolás, kikapcsolás, csere, recoverykód-használat, regenerálás, adminhelyreállítás, limit és levélátadási hiba a meglévő `UserAccessEvent` mechanizmusban. A payload csak zárt művelettípust/indokot és korlátozási metaadatot tartalmaz; nincs kód, kulcs, jelszó, sessionazonosító vagy teljes auth-URL. A magyar HTML/plain levelek a meglévő lila arculatot követik, titok nélkül. A levélküldés commit után történik; hiba nem görget vissza biztonsági állapotot, külön titokmentes esemény készül.

### Szerveroldali vészhelyreállítás

Nincs nyilvános helyreállítási endpoint vagy mesterkód. A parancs alapértelmezésben tiltott; kizárólag CLI-n és ideiglenesen engedélyezett `MFA_EMERGENCY_ENABLED` mellett fut. Ellenőrzött üzemeltető, dokumentált incidens, független személyazonosság-ellenőrzés és második személy jóváhagyása kell. Előbb korlátozzátok a hálózati elérést, készítsetek védett mentést és ellenőrizzétek a hiteles levelezést. A parancs nem igazolja automatikusan ezeket.

Példa külön, ellenőrzött PowerShell-folyamatban; az azonosítót a tényleges célra kell cserélni:

```powershell
$env:MFA_EMERGENCY_ENABLED = 'true'
php artisan mfa:emergency-recovery 123 --confirm=123 --identity-verified --reason=lost_authenticator
Remove-Item Env:MFA_EMERGENCY_ENABLED
```

Cache-elt konfiguráció esetén a környezeti változó önmagában nem érvényesül: előbb szabályozott karbantartásban konfigurációs cache-kezelés szükséges. A vészengedély ne maradjon tartós konfigurációban. A parancs aktív admint korlátoz és visszavon, nem ad kész belépést. A cél az igazolt e-mailre küldött jelszóbeállítás, majd új MFA-regisztráció. Sikertelen levelezésnél a korlátozás megmarad; nem szabad kézi „verified”, MFA-bypass vagy replay-reset mezőállítással megkerülni. Ez a parancs teljesen kompromittált infrastruktúrát nem tesz megbízhatóvá.

## Titkok, cache és kulcskezelés

QR-kód csak helyi BaconQrCode SVG; provisioning URI nem kerül külső API-hoz vagy a böngésző címsorába. A kulcs csak az aktuális beállításban látszik. Az átmeneti titok Laravel-titkosítással kerül a szerveroldali sessionbe, konkrét sessionhash/policy/verzió/lejárat mellett. Érzékeny oldalak `private, no-store` és `no-referrer` fejléceket kapnak. `pagehide` törli a kulcsot, QR-t és egyszeri kódokat a visszalépési cache-ben maradó DOM-ból. A mentett fájl és a felhasználó tudatos másolása kivétel: ez a felhasználó saját védett tárolása.

Az exception-handler nem flasheli a code/factor/recovery/secret mezőket. Érzékeny szolgáltatásparaméterek `SensitiveParameter` jelölést kapnak. Új teszteknél nincs trace/kép/video; a böngészős utókezelés üres oldalra navigál, a kódok csak memóriában/anonim stdin csövön jutnak a teszteszközökhöz, nem CLI-argumentumban vagy jobfájlban. Az esetleges sikertelen, érzékeny diagnosztikai kimeneteket el kell távolítani a munka végén.

A ténylegesen lejárt session/CSRF miatt érvénytelen MFA-POST nem kerül újrajátszásra: a szűk MFA-exception ág a pending/beállítási állapotot eldobja és 303-mal friss belépésre/profilra irányít, magyar üzenettel. Érvényes régi MFA-secretet ez nem töröl. Ez a konkrét új MFA-folyamat kezelése, nem bizonyíték a korábbi nem reprodukált redirectincidens okára vagy javítására.

Az `APP_KEY` elvesztése a titkosított TOTP-adatok és érvényes session/cookie-k használhatóságát érinti; a jelszóhash nem pótolja az MFA-t. A kulcs és a DB együtt kompromittálódva felfedi a TOTP-secreteket. A kulcs mentése legyen a DB-mentéstől elkülönített, hozzáférésvédett és visszaállítási próbával ellenőrzött. Rotációkor a Laravel előző kulcsainak szabályozott használata, zárolt újratitkosítás és session-visszavonás szükséges; a kód nem végez automatikus kulcsrotációt. Kulcsvesztéskor az ellenőrzött recoverykódos vagy admin/üzemeltetői újraregisztráció használható, nem néma MFA-kikapcsolás.

## Helyi telepítés és teljes kézi próba

**A fejlesztés során a tényleges Laragon-adatbázison nem futott migráció, .env- vagy Mailpit-módosítás.** A helyi csak olvasó `mfa:readiness` jelenleg hiányzó sémát, működő titkosítási konfigurációt és kikapcsolt kötelező policyt jelzett. Ez nem sikertelen fejlesztés vagy automatikus telepítés: az alábbi lépéseket a felhasználónak kell elvégeznie.

1. Készíts adatbázismentést és elkülönített, védett konfiguráció-/APP_KEY-mentést. Ne commitold vagy küldd el ezeket. Ellenőrizd a visszaállítás módját.
2. Nézd át a függő migrációkat: `php artisan migrate:status`. A korábbi 9/E-fázisok esetleg függő migrációit is ellenőrizd; ne feltételezd, hogy csak az új MFA-migráció van hátra.
3. Az ellenőrzött helyi adatbázison te futtasd: `php artisan migrate`. Ne használj `migrate:fresh` vagy `db:wipe` parancsot.
4. A kötelező policy kezdetben maradjon kikapcsolva (`MFA_REQUIRED_ROLES` üres); `MFA_EMERGENCY_ENABLED=false`. A meglévő host/SMTP/Mailpit konfigurációt ne cseréld a tesztfuttató adataira.
5. Futtasd: `php artisan mfa:readiness`. Ez csak metadata- és konfigurációs ellenőrzés; az új titkosítás roundtripje nem igazolja minden régi secret olvashatóságát vagy a mentések helyreállíthatóságát.
6. Jelentkezz be az első adminnal. Profil → Fiókbiztonság → MFA bekapcsolása. Add meg a jelszót, olvasd be a QR-t egy TOTP-alkalmazással, és erősítsd meg a kódot. A beállítás 5 percig él. Ellenőrizd a telefon és szerver óráját.
7. Mentsd a tíz egyszeri kódot elkülönített, védett helyre. Ne küldd el a kódokat vagy a QR-t. Lépj ki, próbáld ki az új belépést, a beillesztést/vezető nullát, majd egy recoverykódot. Ugyanaz a kód másodszor nem működhet.
8. Próbáld ki a megszakított beállítást, a hitelesítőcserét és a regenerálást tesztfiókon. A régi hitelesítő a csere véglegesítéséig maradjon használható. Regenerálás után a régi recoverykód ne működjön. A most felhasznált TOTP után várj új időlépést vagy használj külön recoverykódot.
9. Készíts/beállíts egy második használható, MFA-s admint is. Tesztfiókon, külön személyazonosság-ellenőrzéssel próbáljátok ki az adminresetet: a régi session megszűnik, új jelszó és új MFA nélkül nem lehet üzleti oldalra jutni. Mailpitben ellenőrizd a magyar HTML/plain értesítéseket. Soha ne küldj valódi levelet külső címzettnek tesztelésből.
10. Kontrollált próbában ellenőrizzétek a szerveroldali vészhelyreállítást és mentés-visszaállítást. A tényleges gyakorlat dátuma `MFA_RECOVERY_DRILL_AT` lehet; ezt csak valóban elvégzett gyakorlat után szabad megadni.
11. A későbbi kötelező bevezetésnél javasolt `MFA_REQUIRED_ROLES=admin,manager`. Előbb legalább két MFA-s admin, igazolt recoverygyakorlat, támogatási eljárás és felhasználói tájékoztatás kell. Frissítsétek egységesen a konfigurációs cache-t minden példányon; futtassátok újra a readiness-t és kézi belépési próbát.

A readiness a kötelező policy élesítését blokkoltnak jelzi két MFA-s admin és dokumentált recoverygyakorlat nélkül. A parancsban szereplő dátum/beállítás nem bizonyítja önmagában a gyakorlatot. Az önkéntes helyi kipróbálás és a kötelező éles bevezetés külön döntés.

A helyi HTTP csak saját, ellenőrzött gépen végzett fejlesztési próba. **Élesben HTTPS, helyes proxy/origin, Secure/HttpOnly/SameSite cookie és szerveróra-kezelés szükséges**; különben a jelszó, TOTP, setupkulcs vagy session lehallgatható. A clipboard API HTTP-n korlátozott lehet; a kijelöléses másolási tartalék megmarad. A tényleges telefonos authenticator-próbát, Mailpit-kézi ellenőrzést, HTTPS/proxy/NTP/backup- és recoverygyakorlatot az automatizált teszt nem helyettesíti.

## Tesztek és eredmények

Az új céltesztek közül 18 a nyilvános RFC-vektorokat vizsgálja, külön teszt a hatjegyű vezető nulla, ±1 lépés, lejárat és visszafelé mozduló idő. A funkcionális tesztek a titkosítást, hash-eket, pending logint, guard/remember hiányát MFA előtt, HTML/JSON/PDF/POST tiltását, account-/policy-/access-változást, egyszeri kódot, scoped setupot, cserét, regenerálást, tiltott kikapcsolást, adminhatárokat, force-resetet, hibás kulcsot, old-input titokmentességét és rollbackvédelmet fedik.

A MySQL-MFA-runner új, őrzött nevű adatbázison valódi párhuzamos folyamatokkal vizsgálja a TOTP/kód dupla használatát, adminreset és ellenőrzés, illetve hozzáférés-visszavonás és ellenőrzés versenyét. A kód/jelszó nem kerül jobfájlba vagy processargumentumba; csak anonim stdin csövön utazik, a barrierfájlok nem érzékenyek. A runner saját adatbázist és barrierkönyvtárat töröl a végén.

Köztes tesztelési pontosítások: a Laravel tesztkliens nem automatikus böngészős sütitár, ezért a sessionhez kötött setuppróbánál a tényleges session-süti átvitele szükséges. A MySQL-munkás kérését előbb a Laravel konténerhez kell kötni, majd beállítani az aktorresolvert, mert a request-rebinding a guard resolverét állítja vissza. A tokenrunner első indítása nem valódi testing alkalmazáskörnyezetben történt, ezért a rendszer helyesen nem engedte tesztlevélként az array mailert; a titokmentesen jelzett AssertionError után kifejezett, csak a tesztfolyamatra érvényes APP_ENV=testing mellett mind a kilenc token/force-reset eset sikeres lett. Ezek tesztkörnyezeti korrekciók, nem jogosultságlazítások. A böngészős kijelentkezés a zárt fiókmenüt is megnyitja, az intended-szűrés ellenőrzése pedig paraméterértékeket, nem URL-paramétersorrendet vár.

Az első teljes, 185 esetből álló böngészős futás 183 sikeres és 2 hibás tesztet adott. Valódi új felületi hibák voltak: az MFA-adminűrlap indokválasztójának összetett címkéje nem volt egyértelmű, az MFA-kártya pedig a már közös visszajelzőben kiírt általános hibát ismételte, a korábbi hozzáférési teszt így két azonos hibát talált. A külön for/id címke és az egyszeri közös hibamegjelenítés ezt javítja; nem az elvárásokat lazítottuk. A végleges célzott futás mind a nyolc MFA- és két korábbi hozzáférés-visszavonási esetet egyben sikeresen lefuttatta. A megszakított köztes tesztfutások nem számítanak teljes sikernek. A böngészőfuttató most a jel miatt null exitkóddal lezárt gyermekfolyamatot is hibának jelzi, nem értelmezi sikeres futásnak.

| Ellenőrzés | Végső eredmény |
|---|---|
| Új MFA célcsomag | 50/50 sikeres, 304 assertion, 3,299 másodperc |
| Végleges célzott böngészős MFA + korábbi hozzáférés | 10/10 sikeres, 1,3 perc; 8 MFA-eset és 2 korábbi hozzáférési regresszió |
| Új valódi MySQL MFA-konkurencia | 9/9 sikeres, beleértve a végleges login és reset versenyét |
| Teljes Laravel | 1731 sikeres teszt, 22 812 assertion; 5:30.891 |
| Érintett Playwright + teljes kapcsolódó PDF/munkalap, 25 spec | 186/186 sikeres, 10,7 perc; egybefüggően, retry nélkül, trace off |
| Általános MySQL-konkurencia | 244 sikeres ellenőrzés |
| Korábbi token/force-reset MySQL | 9/9 sikeres |
| A/B/C jogosultsági MySQL | A: 13, B: 6, C: 9 sikeres eset |
| Készlet/PDF/partner-pillanatkép MySQL | 9/9 sikeres |
| MySQL listing/regressziós Laravel-részcsomag | 570 sikeres teszt, 9606 assertion; 3:55.196 |
| JavaScript-unitok | 10/10 sikeres |
| Production build | Tesztek előtt sikeres; záróismétlés 2,39 másodperc, a tesztelt assetmanifest változatlan |
| PHP-szintaxis és git diff --check | Mind a 27 érintett PHP-fájl és a végső diffellenőrzés sikeres |
| Helyi csak olvasó readiness | Séma hiányzik; titkosítás rendben; kötelező policy kikapcsolva. Helyi migráció nem történt |

A teljes alkalmazásszintű Playwright továbbra is 9/E.9. Az érintett csomag teljes futása és a teljes alkalmazás minden tesztje külön állítás. A 9/E.4 eszközkezelése, 9/E.5 további terhelésvédelme, 9/E.6 biztonsági központja és a további rollout/auditfázisok nem részei ennek a változásnak. A korábbi nem reprodukált átirányítási incidenst és vizuális vonalmaradványt nem minősítjük javítottnak.

A végső 186/186-os futás mind a nyolc MFA-esetet, a korábban hibás admincímkét és hozzáférési visszajelzést, a helyi SMTP-átadást, a lejárt CSRF-űrlapot, a képernyőolvasóhoz kapcsolt kódhibát és a teljes érintett PDF/munkalap-csomagot is tartalmazta. Nem célzott újrafuttatásból összeadott eredmény. A végleges MySQL-batch mind a nyolc futtatója nulla exitkóddal zárult; minden saját adatbázis eltávolításra került. Az új migráció mellett a korábbi migrációk kezdő hashértékei változatlanok.

Az ellenőrzött automatizált folyamatokban nincs ismert, javítatlan hiba. A saját ideiglenes böngészős eredménykönyvtárak, félbeszakított/sikertelen futások diagnosztikái, nyers méretmérések és barrieradatok eltávolítva. Nincs megőrzött MFA-kulcs, QR-kép vagy recoverykódkészlet a tesztartefaktumokban. A tartós tesztek és titokmentes végső eredménylogok megmaradtak. A szakasz automatizált fejlesztési ellenőrzése lezárható; a valós telefonos, helyi migrációs, Mailpit-, mentés-/helyreállítási és éles HTTPS/NTP-próba hátravan. A meglévő npm/Composer auditjelzések értékelése és célzott rendezése továbbra is kiadási előfeltétel. A kötelező éles policyt nem kapcsoltuk be, éles bevezethetőséget nem igazoltunk.

## Utólagos edge case-ellenőrzés – 2026. december 18.

A módosítás előtti kódon négy új Laravel-regressziós teszt hibázott. Három külön okot igazoltak:

- **Hiányos, tárolt MFA-állapot:** ha a kulcs vagy az aktiválási időpont külön hiányzott, az önkéntes MFA kikapcsoltnak számíthatott. A `configured`, `active` és `broken` állapot elkülönül. A hiányos állapot hozzáférést nem ad, jelszóval nem írható felül, használható adminisztrátorként sem számolható; ellenőrzött adminisztrátori helyreállítás szükséges. A beállítófelület külön jelzi a problémát. Ez mesterségesen előidézett adatkonzisztencia-hiba tesztje; nem állítás arról, hogy a helyi adatbázisban ilyen fiók volt.
- **Szabályos, különleges e-mail-cím:** a `%3A` karakterláncot tartalmazó e-mailt az alkalmazás elfogadja, de az OTPHP provisioning-formátuma fenntartja ezt az elválasztót. Ilyenkor a hitelesítőben egyedi `Fiók #<azonosító>` címke szerepel; a belépési e-mail változatlan. A megjelenített hitelesítőcímke a beállítóoldalon is olvasható.
- **Visszagörgetett beállítás:** a sessionben az adatbázis-tranzakció sikere előtt létrejöhetett az új beállítás. Az átmeneti enrollment csak `afterCommit` után kerül a sessionbe; a rollback nem hagy új beállítást.

További kapcsolódó felületi javítás: az `AccountState::label()` MFA-hiány vagy helyreállítás esetén a szükséges teendőt mutatja a félrevezető „Használható” helyett. A jelszó-, aktiválási és e-mail-feltételek kijelzési elsőbbsége megmaradt.

Az utóellenőrzés érintett fájljai: `app/Support/MfaState.php`, `app/Support/AccountState.php`, `app/Services/Mfa.php`, `app/Services/UserAccess.php`, `app/Http/Controllers/Auth/MfaController.php`, `resources/views/auth/mfa-setup.blade.php`, `resources/views/users/show.blade.php`, `tests/Feature/Auth/MfaTest.php`, `tests/Browser/mfa-fixture.php`, `tests/Browser/mfa.spec.js` és ez a dokumentum. Új migráció és függőség nem szükséges.

A regressziók a hiányos MFA két irányát, a használhatóadmin-számítást, a helyreállítást, a különleges e-mailt, a rollbacket és a fiókállapot-feliratokat fedik. Két új Playwright-eset a valós jelszavas belépésből induló hiányos állapotot és a különleges e-maillel végigvitt aktiválást ellenőrzi. Az első böngészős próbában az új teszt hibásan 403-at várt a csak pending MFA-azonosságú vendégtől; a ténylegesen helyes 401-es állapotot várja a végső teszt. Az `actingAs`-szal már hitelesített, de MFA-bizonyíték nélküli fiók Laravel-tesztje továbbra is 403-at vár. Mindkét eset üzleti hozzáférés nélkül marad.

A fenti korábbi eredménytábla az eredeti fejlesztési futás történeti eredménye. Az utóellenőrzés új futási eredményeit külön rögzítjük, nem adjuk össze célzott futásokból.

| Utóellenőrzés | Eredmény |
|---|---|
| Teljes Laravel | 1736 sikeres teszt, 22 839 assertion; 5:59.852 |
| Célzott MFA unit + feature | 55 sikeres teszt, 331 assertion |
| Érintett Playwright, 25 spec | 188/188 sikeres egyetlen végső futásban; 10,4 perc; retry és trace nélkül. Nem a teljes alkalmazás összes böngészős tesztje. |
| Izolált MySQL MFA-konkurencia | 9/9 sikeres |
| Izolált MySQL account-actions | 9/9 sikeres |
| Izolált MySQL business-writes | 13/13 sikeres, a kontrollesettel együtt |
| Izolált MySQL business-reads | 6/6 sikeres |
| Izolált MySQL leadership-catalog | 9/9 sikeres |
| JavaScript-jelszóregresszió | 10/10 sikeres |
| Production build | sikeres, 4,34 másodperc |
| PHP-szintaxis | mind a hét érintett PHP-fájl rendben |
| `git diff --check` | sikeres, nincs whitespace-hiba |

A helyi üzleti adatbázist, a `.env`-et és a Mailpitet ez az ellenőrzés sem módosította. Új migrációt nem vezetett be. A valódi telefonos QR-beolvasás és az ellenőrzött bevezetési/helyreállítási gyakorlat továbbra is kézi feladat; a fent dokumentált korábbi függőségi auditkockázatok nem változtak. Commit, push és ágváltás nem történt.

## Érintett fájlok ebben a fázisban

Új: `config/mfa.php`; `database/migrations/2026_12_17_000001_add_multi_factor_authentication.php`; `app/Support/MfaState.php`, `MfaClock.php`; `app/Services/Mfa.php`; `app/Http/Controllers/Auth/MfaController.php`; `app/Notifications/MfaChanged.php`; `app/Console/Commands/MfaReadiness.php`, `MfaEmergencyRecovery.php`; `resources/views/auth/mfa-challenge.blade.php`, `mfa-setup.blade.php`, `mfa-codes.blade.php`; `resources/views/components/mfa-credentials.blade.php`; `resources/views/profile/partials/mfa.blade.php`; `resources/views/emails/mfa.blade.php`, `mfa-text.blade.php`; `resources/js/components/mfa-sensitive-page.js`; `tests/Unit/MfaTotpTest.php`; `tests/Feature/Auth/MfaTest.php`; `tests/Browser/mfa-fixture.php`, `mfa.spec.js`; `tests/Concurrency/mfa.php`; ez a dokumentum.

Módosított: `composer.json`, `composer.lock`; `app/Models/User.php`, `UserAccessEvent.php`; `app/Support/AccountState.php`; `app/Services/UserAccess.php`, `TransferWorkflowOperations.php`; `app/Http/Requests/Auth/LoginRequest.php`; `app/Http/Controllers/Auth/AuthenticatedSessionController.php`; `app/Http/Middleware/EnsureActiveSession.php`, `BusinessReadContext.php`, `RequireRecentAccountPassword.php`; `app/Providers/AppServiceProvider.php`; `bootstrap/app.php`; `routes/auth.php`; `resources/views/profile/edit.blade.php`, `resources/views/users/show.blade.php`; `resources/js/app.js`; `tests/Browser/router.php`, `run.mjs`; `docs/9-e-2-fiokaktivalas-es-jelszobiztonsag.md`, `docs/9-e-2-3-jelszopolicy-es-fiokbiztonsagi-ux.md`.

Nem történt commit/push/merge/ágváltás, tényleges .env-, Mailpit- vagy üzleti adatbázis-módosítás. A migráció csak izolált tesztadatbázisokon futott. Az éles bevezethetőséghez az auditjelzések rendezése és a fent felsorolt üzemeltetési/kézi előfeltételek külön szükségesek.
