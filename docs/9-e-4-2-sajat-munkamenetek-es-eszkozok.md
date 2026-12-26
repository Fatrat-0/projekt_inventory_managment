# 9/E.4.2 – Saját munkamenetek és eszközök

## Kapcsolódó későbbi kiegészítés: 9/E.4.3

A felhasználó a 4.2 működését manuálisan elfogadta. A [9/E.4.3](9-e-4-3-munkamenet-idokorlatok-es-lejarati-figyelmeztetesek.md) megtartja ezt a felületet és újrahitelesítést; új Munkamenet-biztonság kártyával, szerepkörös határidőkkel és közös figyelmeztetéssel egészíti ki. Az aktív és megszüntethető rekordok számlálása az új, eredeti időbélyegekből számolt lejáratokat is követi, törlés nélkül. Az alábbi tesztszámok és „még nem indult el a 4.3” megállapítások történeti jelentések, nem az aktuális fejlesztési állapot.

> [Utóellenőrzés – visszavonási határesetek](9-e-4-2-visszavonasi-edge-case-ellenorzes.md): az időközben kiürült egyéb állomány esetén is kötelező a párhuzamos bejelentkezések lezárása és a frissen megerősített jelenlegi munkamenet megújítása. Az alábbi eredeti tesztszámok történeti futásadatok; az új futásokat az utóellenőrzési jelentés tartalmazza.

## Hatókör és felület

Ág: `feature/adatvedelmi-es-biztonsagi-velegesites`. A korábbi, nem commitolt változások megmaradtak. Nem történt commit, push, merge, ágváltás, helyi üzleti adatbázis-módosítás vagy fiókbiztonsági adatváltoztatás. Nincs új migráció, függőség, konfiguráció vagy szükséges új bejelentkezés. A 9/E.4.3 és a biztonsági eseménytörténet nem része ennek a szakasznak.

A negyedik profilfül a **Munkamenetek és eszközök**, monitorikonnal. Útvonala `/profile/munkamenetek`. Megmarad a közös, legfeljebb 1440 px széles profilkeret, a három korábbi oldal és a reszponzív Továbbiak menü.

Az oldal sorrendje: három összesítő; külön jelenlegi munkamenet; lapozható egyéb aktív munkamenetek; biztonsági tájékoztató; veszélyes tömeges művelet. A jelenlegi kártyán nincs egyedi megszüntetés: arra a normál kijelentkezés szolgál. Azonos eszközadatú munkamenetek külön maradnak. Nincs valós idejű online-jelzés vagy automatikus frissítési ciklus.

Az eszközfelismerés becslés. Az időpontok pontos és relatív alakban jelennek meg, az aktivitás perces pontosságára figyelmeztetéssel. Ismeretlen adat helyett nincs kitalált érték. Az IP csak maszkolva szerepel. A hitelesítési mód az adott rekord tényleges `auth_method` értékéből származik, nem a fiók MFA-beállításából.

## Közös architektúra, összesítés és lapozás

A `SessionRegistry::ownPage()` a meglévő `ownAction()` zárolt, friss fiók- és munkamenet-ellenőrzését használja. Az `activeQuery()` azonos feltétellel számol és listáz:

- saját tulajdonú, nem visszavont, `authenticated` rekord;
- aktuális fiók-hozzáférési verzió és jövőbeli lejárat;
- használható fiók;
- ha MFA szükséges: aktív, helyreállítást nem igénylő beállítás, aktuális MFA-verzió és policy, érvényes idejű, nem jövőbeli MFA-bizonyíték.

A függő, korlátozott, lejárt, kijelentkezett, visszavont vagy elavult rekordok nem növelik az aktív számlálót. Az összes aktív és az egyéb aktív érték SQL-összesítés a teljes saját állományon. A jelenlegi rekord külön, a szerveroldali munkamenet-kötésből töltődik be, ezért nem veszhet el egy listakorlát miatt.

Az egyéb lista 12 rekordos oldalakat használ, `last_seen_at DESC, id ASC` sorrendben. A túl nagy oldalszám az utolsó létező oldalra igazodik; kiürült állomány esetén az elsőre. A magyar lapozó minden rekord bejárását biztosítja. A korábbi `ownSessions()` belső, 100 rekordos segédje megmarad, de nem ebből készül az új oldal vagy a számláló. Az új oldal nem tölti be szükségtelenül az összes rekordot.

A `revocable_count` külön fogalom: a még visszavonható egyéb teljes, függő és korlátozott folyamatokra vonatkozik. Így a tömeges művelet akkor is elérhető, ha nincs más teljesen aktív munkamenet, de van megszakítható bejelentkezés.

## Végpontok és adatvédelem

| Metódus és útvonal | Név | Működés |
| --- | --- | --- |
| GET `/profile/munkamenetek` | `profile.sessions` | Saját oldal, illetve kifejezett JSON-kérésre biztonságos adatprojekció |
| POST `/profile/munkamenetek/{reference}/megszuntetes` | `profile.sessions.destroy` | Saját egyéb munkamenet megszüntetése |
| POST `/profile/munkamenetek/egyebek` | `profile.sessions.others` | Minden egyéb folyamat megszüntetése újrahitelesítéssel |

A közös hitelesítési, fiók-, munkamenet-, MFA- és CSRF-védelem megmarad. Az írások a meglévő sebességkorlátokat is használják. A válaszok nem gyorsítótárazhatók. Mindhárom globális szerepkör csak a saját adatait éri el; az adminisztrátor sem kap idegen munkamenet-kezelési kivételt.

A JSON tartalmazza a jelenlegi kártya és az adott oldali kártyák engedélyezett adatait, az összesítőket, valamint az oldalszámot és utolsó oldalt. Nincs nyers session token, cookie, payload, kötési lenyomat, jelszóhash, MFA-titok, policy-lenyomat, remember token, biztonsági verzió vagy nyers IP. A művelethez szükséges nyilvános UUID nem látható technikai feliratként. A beküldött `user_id` és `current_session_id` tiltott; a szerver határozza meg a tulajdonost és a jelenlegi munkamenetet. A szövegek Blade-escape-eltek. Nincs külső geolokáció, ujjlenyomat vagy új eszközadatbázis.

## Egyedi és tömeges megszüntetés

Az egyedi folyamat közös megerősítő ablakot és `SessionRegistry::revokeOtherConfirmed()` belépési pontot használ. A végleges szabály szerint minden művelethez jelenlegi jelszó és aktív MFA esetén friss második tényező kell. A szerver kizárja a jelenlegi és más felhasználó rekordját. A UUID kis- és nagybetűs alakja ugyanazt a jelenlegi rekordot jelenti: ezt a védelem MySQL esetén is kezeli. Ismételt kéréshez is újrahitelesítés kell, de nem keletkezik új sikeres visszavonás vagy duplikált audit. A közben lejárt célrekord biztonságosan lezárható.

A tömeges `revokeOthersConfirmed()` a meglévő `Mfa::confirmSensitive()` és központi visszavonási mechanizmus köré épül. Kötelező a helyes jelenlegi jelszó, aktív MFA-nál pedig friss, egyszer felhasználható TOTP vagy a meglévő szabály szerinti helyreállítási kód. A kódelfogyasztás ugyanahhoz a tranzakcióhoz tartozik, mint a visszavonás; rollback esetén nem marad sikeres művelet vagy elfogyasztott helyreállítási kód.

A `UserAccess::revoke(..., request)` meglévő fiókverzió-váltása minden egyéb folyamatot érvénytelenít, beleértve a jelszóellenőrzésen már túljutott, de még fel nem vett párhuzamos bejelentkezést. A jelenlegi szerveroldali kötés megmarad; commit után a meglévő MFA-befejezési folyamat újítja meg a technikai munkamenetet. A nyilvános azonosító stabil, a ténylegesen használt friss hitelesítési mód pontosan megjelenik. Nincs új visszavonási algoritmus vagy párhuzamos verziórendszer.

**Mellékhatás:** a közös `UserAccess` biztonsági visszavonás a korábban kiadott, hozzáférési verzióhoz kötött e-mailes/jelszó-helyreállítási hivatkozásokat is érvénytelenítheti. Ilyenkor új hivatkozást kell kérni. Ez a meglévő fiókszintű biztonsági mechanizmus következménye.

A fiók és a kezdeményező ellenőrzése friss, zárolt adatokból történik. Két párhuzamos tömeges kérés közül a régi kezdeményező állapot már nem jogosít második intézkedésre. A meglévő strukturált audit tartalmazza a kezdeményezőt, érintettet, okot, időpontot és tényleges darabszámot; egyedi esetben a nem titkos rekordhivatkozást. Visszagörgetett tranzakció nem hagy sikeres intézkedésnaplót.

## Felületi hibakezelés

A meglévő `securityDialog` kezeli a beküldési állapotot, dupla kattintást, titkos mezők törlését, megszakítást és elavult választ. Sikeres válasz után friss GET tölti újra a szerveroldali számlálókat; nincs optimista rekordeltüntetés. Elveszett válasznál a felület bizonytalan eredményt jelez, nem küldi be automatikusan újra a műveletet. A felhasználó kifejezett frissítéssel ellenőrizheti az állapotot. Elhagyott oldal késői válasza nem navigál vissza.

## Ellenőrzések

A végleges futások izolált adatbázison történtek. A helyi Laragon üzleti adatbázisán nem futott migráció vagy tesztadat-generálás.

| Ellenőrzés | Végleges eredmény |
| --- | --- |
| Teljes Laravel-csomag | 1813 teszt, 23 438 assertion; sikeres |
| Érintett Playwright-készlet, újrapróbálkozás nélkül | 217/217, 28 specifikáció, 14 perc |
| Ebből az új sajátmunkamenet-specifikáció | 8/8; külön korrigált célzott futásban is sikeres |
| Izolált MySQL-listanézet/PDF | 570 teszt, 9612 assertion |
| Külön izolált MySQL sajátmunkamenet-futás | 17 teszt, 133 assertion |
| Munkamenet-konkurencia | 23/23 |
| MFA-konkurencia | 9/9 |
| Token-, jelszó- és aktiválási konkurencia | 9/9 |
| A/B/C jogosultsági konkurencia | 13/13, 6/6, 9/9 |
| Készlet/PDF-snapshot konkurencia | 9/9 |
| Teljes üzleti MySQL-konkurencia | 244 sikeres ellenőrzés |
| JavaScript-egységtesztek | 13/13 |
| Production build | Sikeres |
| Érintett PHP-fájlok szintaxisa | 13/13 sikeres |
| `git diff --check` | Sikeres |

A futások után a fázis ideiglenes diagnosztikai könyvtárai és a regresszió által újragenerált mérési JSON-ok eltávolításra kerültek. Képernyőkép vagy ZIP nem készült. A munkakönyvtár korábbi módosításai, köztük korábbi konfigurációs és függőségváltozásai megmaradtak; a jelen fázis nem változtatott rajtuk.

- Új Laravel-ellenőrzések: szerepkörök, idegen/current UUID elutasítása, nagybetűs UUID, aktívállapot-szűrés, MFA-élettartam és verzió, 105 egyéb munkamenet, teljes lapozás, kézi oldalfrissítés, jelszó/TOTP/helyreállítás, rollback, idempotencia, lejárt célrekord, manipulált hatókör, titokmentes projekció.
- Új Playwright: két tényleges böngészőkörnyezet; CSRF; HTML/JSON/PDF-hozzáférés megszűnése; friss MFA; egyszer használható helyreállítás; 105 egyéb rekord; függő folyamat; mobil/nagyított szöveg; elveszett és késői válasz.
- A munkamenet-konkurenciakészlet két új esete: párhuzamos tömeges megszüntetés és visszavonás előtti jelszóellenőrzés után érkező bejelentkezés.
- A MySQL-listanézet tesztfuttató `--profile-sessions` kapcsolója külön izolált adatbázison futtatja az új sajátmunkamenet-eseteket; az alapértelmezett listanézet/PDF-csomag változatlan.

A reszponzív próba 320, 375, 768, 1024, 1280, 1440 és 1920 px szélességen, mindkét oldalsávállapottal ellenőrizte a negyedik fület, Továbbiak menüt, kártyákat, hosszú adatokat, ablakokat és túlcsordulást. A 125/150/200%-os próba CSS gyökérbetűméret-növelés volt, **nem tényleges böngészőzoom**. A közös ablak billentyűzetes bezárása és fókuszkezelése is része a célzott regressziónak.

Az első új böngészős futásban az izolált tesztóra ezredmásodperces formátumát a tesztkiszolgáló nem ismerte fel. A tesztóra formátumát javítottuk; a production lejárati szabály nem változott. A korrigált új nyolc böngészős eset sikeres.

## Korlátok és későbbi megfigyelés

A 120 perces technikai lifetime és az aktivitás perces frissítése változatlan. A korábban látott körülbelül egyperces lejárati eltérés vizsgálata a 9/E.4.3 megfigyelési pontja; emiatt nincs önkényes algoritmusváltozás. A korábbi, egyszeri navigáció-inicializálási hiba oka továbbra sem bizonyított; a mostani regresszió külön ellenőrzi a profilnavigációt, de ez nem bizonyítja annak végleges megszűnését.

A megszüntetett böngészőben korábban kirajzolt tartalom magától nem tűnik el. A következő védett kérés elutasítást kap. Nincs push-alapú kijelentkeztetés, történeti eseményoldal, geolokáció, új inaktivitási policy vagy adminisztrátori idegenmunkamenet-lista. A teljes alkalmazás összes Playwright-specifikációja nem része ennek a célzott futásnak.

## Helyi kézi ellenőrzés

1. A már migrált helyi alkalmazásban nyisd meg a profil **Munkamenetek és eszközök** fülét. Újabb migráció, seed vagy konfiguráció nem kell.
2. Ellenőrizd a jelenlegi eszközadatot, maszkolt IP-t, pontos/relatív időt és valós hitelesítési módot. A jelenlegi kártyán ne legyen megszüntetési gomb.
3. Jelentkezz be ugyanazzal a fiókkal másik böngészőben vagy inkognitóban; aktív MFA esetén fejezd be az MFA-t. Frissítsd az első oldalt: kettő aktív, egy egyéb legyen. Azonos eszközadat esetén is külön munkamenetek maradjanak.
4. Az elsőből nyisd meg a második megszüntetési ablakát. A Mégse/Esc ne intézkedjen. Add meg a jelenlegi jelszót és aktív MFA-nál egy friss kódot; végrehajtás után a második következő védett kérése kérjen új belépést, az első maradjon használható.
5. Hozz létre újabb második bejelentkezést; külön próbában MFA előtt is hagyhatod. A függő folyamat ne növelje az aktív számlálót, de a tömeges művelet legyen elérhető.
6. A tömeges ablakban próbálj hibás jelszót, majd helyes jelszót és aktív MFA-nál új időablakhoz tartozó kódot. A hibánál ne történjen megszüntetés. Siker után minden egyéb folyamat záródjon, a jelenlegi maradjon meg. A frissen felhasznált TOTP nem használható fel ismét.
7. Telefonméreten ellenőrizd a Továbbiak menüt, a kártyákat és a megerősítő ablakot. Tényleges 125/150/200%-os böngészőzoommal is végezz kézi próbát.
8. A 100 feletti állomány, elveszett válasz és párhuzamos kérés izolált automatizált próbával igazolt; ezekhez ne generálj adatot a helyi üzleti adatbázisba.

## Érintett fájlok ebben a fázisban

- `app/Http/Controllers/ProfileSessionController.php` (új)
- `app/Support/SessionPresentation.php` (új)
- `app/Services/SessionRegistry.php`
- `app/Services/Mfa.php`
- `app/Services/UserAccess.php`
- `app/Support/AppNavigation.php`
- `resources/views/components/profile-layout.blade.php`
- `resources/views/components/icon.blade.php`
- `resources/views/components/session-time.blade.php` (új)
- `resources/views/components/session-metadata.blade.php` (új)
- `resources/views/profile/sessions.blade.php` (új)
- `routes/web.php`
- `tests/Feature/ProfileSessionsTest.php` (új)
- `tests/Feature/ProfileNavigationTest.php`
- `tests/Feature/AppNavigationTest.php`
- `tests/Browser/profile-sessions.spec.js` (új)
- `tests/Browser/profile-sessions-fixture.php` (új)
- `tests/Concurrency/sessions.php`
- `tests/Concurrency/listings.php`
- ez a dokumentum (új), valamint a kapcsolódó `9-e-4-1-munkamenet-architektura-es-visszavonas.md`, `9-e-3-1-profilnavigacio-es-mfa-ux.md`, `9-e-3-tobbtenyezos-hitelesites.md`, `felhasznaloi-hozzaferes.md`, `navigacio.md`.

## Vizuális véglegesítés és alkalmazásfavicon

Ez a 9/E.4.2 célzott felületi lezárása, nem új fejlesztési szakasz. A korábban elfogadott főoldal, számlálók, jelenlegi kártya és profilnavigáció megmarad.

### A gombelrendezés tényleges oka és javítása

A végrehajtási gomb az űrlap része volt, míg a Mégse gombot a közös modal az űrlap után renderelte. Így nem ugyanazon elrendezési konténerben szerepeltek: a helyi távolságok módosítása önmagában nem adott volna közös gombsort.

A meglévő `x-modal` natív ága opcionális `actions` slotot kapott. Ezzel jobbra igazított, természetesen tördelődő flex-gombsor készül, előbb a meglévő semleges `x-secondary-button`, utána a piros végrehajtási gomb. A végrehajtás szabványos HTML `form` attribútummal kapcsolódik a megfelelő űrlaphoz. Nem készül új modalrendszer vagy pozicionálási kerülőmegoldás. Az opcionális slotot nem használó MFA-, adminisztrátori és más megerősítések korábbi ága változatlan.

Az egyedi ablak összefoglalója eszközikont, elsődleges böngésző/rendszer megnevezést, eszköztípust, feliratozott maszkolt IP-címet és pontos/relatív aktivitási időt mutat. A már meglévő biztonságos adatprojekcióból dolgozik, új adat vagy technikai azonosító nélkül.

### Dinamikus engedélyezés és titkos mezők

A közös `securityDialog` opcionális `validate` beállítása a végleges szabályozás szerint mindkét munkamenet-visszavonási ablakban aktív. A `securityFormReadiness()` az űrlap meglévő HTML-korlátait (`willValidate`, `validity`) olvassa. Így az inaktív, letiltott MFA-mező nem akadályozza a beküldést, és nem duplikáljuk JavaScript-regexszel a TOTP/helyreállítási formátumot.

MFA nélkül nem üres jelenlegi jelszó kell; külön megerősítő jelölő kizárólag a tömeges műveletnél kötelező. Aktív MFA-nál ezen felül az aktív kódmező meglévő formai feltételei is szükségesek. Beküldés és bizonytalan eredmény alatt a gomb tiltott marad. Rövid, élő szöveges jelzés mutatja a hiányzó feltételt; ez nem pusztán színes állapotjelzés. Nincs gépelésenkénti hálózati ellenőrzés.

Ez kizárólag kényelmi validáció. A helyes jelszót, a friss és felhasználatlan kódot, CSRF-et, jogosultságot és tranzakciós állapotot változatlanul a szerver ellenőrzi. Nem alkalmazunk új jelszópolicy-t a jelenlegi jelszóra, és az értékét nem trimmeljük vagy csonkítjuk. A reaktív állapot csak készenléti jelzőt és szöveget tárol, titkos mezőértéket nem.

A meglévő érzékenymező-törlést, jelszóláthatóság-visszaállítást, MFA-módváltást és ablakéletciklust újrahasználjuk. Bezárás/újranyitás után a jelszó, mindkét kódmező és a megerősítő jelölő üres, a jelszó rejtett. Módváltás törli a kódokat és az elavult helyi hibákat. Nincs titkosadat-tárolás böngészős tartós tárolóban. A bizonytalan eredményt és késői válaszokat kezelő generációs védelem változatlan. Az új készenléti eseménykezelők a komponens megszűnésekor leválnak.

### Favicon és közös head

Az eredeti forrás a `resources/views/components/application-logo.blade.php`: 40×40-es nézet, `#4f46e5` hátterű lekerekített négyzet, fehér vektoros kocka. Nem készült új logó, szöveges felirat vagy képernyőképes kivágat.

A `tools/build-favicon.mjs` az eredeti SVG-ből reprodukálja:

- `public/favicon.svg`: önálló, helyi, külső erőforrás és script nélküli SVG;
- `public/favicon.ico`: 16×16 és 32×32, 32 bites, tömörítetlen DIB-képek AND-maszkkal; nem igényel PNG-in-ICO támogatást.

Újragenerálás: `node tools/build-favicon.mjs`. A már meglévő Playwright/Chrome eszközkészletet használja, képernyőkép és külső szolgáltatás nélkül; nincs új projektfüggőség.

A `x-favicon` közös head-komponens az `app` és `guest` layoutba került. Az ICO kompatibilitási hivatkozást a modern böngészőknek szánt, `sizes="any"` SVG-hivatkozás követi. A query-verzió az SVG-tartalom stabil SHA-256 lenyomatának első 12 karaktere, nem véletlen és nem időalapú. A közvetlen `/favicon.ico` is az új fájlt szolgálja ki.

A két layout együtt lefedi a hitelesített alkalmazást, profilt, nyilvános belépést és helyreállítást, MFA-t, fiókműveleteket és korlátozott hozzáférésű oldalakat. A saját, guest-layoutos érvénytelenhivatkozás-oldalak is megkapják. Külön saját hibaoldal-layout, manifest vagy apple-touch-icon hivatkozás nem volt; új PWA-funkció nem készült. E-mail- és PDF-sablonokhoz nem adunk böngészőfavicont.

### Vizuális és akadálymentességi ellenőrzés

Az új böngészős teszt mindkét ablakot 320, 375, 768, 1024, 1280, 1440 és 1920 px szélességen, mindkét oldalsávállapottal ellenőrzi. Asztalon a két gomb egy sorban, megfelelő sorrendben van; mobilon természetesen tördelődik, az ablakon belül sincs vízszintes túlcsordulás. A hosszú eszközadat és a pontos idő olvasható.

375×420 px méreten 125/150/200%-os CSS-gyökérbetűmérettel a gombsor görgetéssel elérhető. Ez **szövegnagyítás, nem valódi böngészőzoom**. A tényleges böngészőzoom a helyi kézi ellenőrzés része.

A natív `<dialog>` háttér-inaktivitása, Tab-kezelése, Esc-bezárása és fókuszvisszaállítása is ellenőrzött. Az első új fókuszteszt hibásan feltételezte, hogy a natív Chrome sosem léphet saját böngészőfelületére; ilyenkor a DOM-ban a BODY az aktív elem. A diagnosztika ezt igazolta. A pontosított teszt elfogadja ezt a böngészőhatárt, de megköveteli a következő Tab visszatérését az ablakba, és külön bizonyítja, hogy a háttéroldal fókuszolási kísérlete hatástalan. Nem írtuk felül saját csapdával a böngésző natív működését.

Az ikonok HTTP-elérhetősége, MIME-típusa és SVG-dekódolása tesztelt. 16×16 és 32×32 méretben világos/sötét háttéren képpontszintű ellenőrzés igazolja a lila és fehér forma jelenlétét. Ez nem a böngésző saját fülsávjának kézi vizuális vizsgálata: azt helyileg kell elvégezni.

### Ezen véglegesítés érintett fájljai

- `resources/views/components/modal.blade.php`
- `resources/views/profile/sessions.blade.php`
- `resources/js/components/mfa-ui.js`
- `resources/views/components/favicon.blade.php` (új)
- `resources/views/layouts/app.blade.php`
- `resources/views/layouts/guest.blade.php`
- `public/favicon.svg` (új)
- `public/favicon.ico` (csere)
- `tools/build-favicon.mjs` (új)
- `tests/Feature/FaviconTest.php` (új)
- `tests/JavaScript/mfa-ui.test.mjs`
- `tests/Browser/profile-sessions-ui.spec.js` (új)
- ez a dokumentum.

### Frissített helyi kézi próba

1. Nyisd meg a **Munkamenetek és eszközök** oldalt. A helyi fiókod és meglévő munkameneteid a fejlesztés során nem módosultak.
2. Egy másik munkamenet megszüntetési ablakában ellenőrizd az ikon/adatok kártyáját, az IP/aktivitás feliratait és a pontos időt. Asztalon a Mégse balra, a piros gomb jobbra legyen, közös sorban. Mégse/Esc ne intézkedjen.
3. Nyisd meg a tömeges ablakot. Üres mezők mellett a gomb legyen tiltott, a rövid szöveg nevezze meg a következő szükséges lépést. Aktív MFA-nál próbálj hiányos kódot, teljes hatjegyű kódot, majd helyreállítási módot. Módváltás után ne maradjon korábbi kód. A gomb formai készenléte nem jelenti a kód szerveroldali elfogadását.
4. Jelszómegjelenítés után zárd be és nyisd újra az ablakot: a jelszó ismét rejtett és üres, a kódok és a jelölő is üresek legyenek. A valódi megszüntetést csak akkor erősítsd meg, ha az adott saját tesztmunkamenetet tényleg le szeretnéd zárni.
5. Próbáld telefonméretben, alacsony ablakban és tényleges 125/150/200%-os böngészőzoommal; minden mező és gomb legyen elérhető.
6. Nézd meg a böngészőfület belépve és a nyilvános belépési oldalon, világos és sötét böngészőtémával. Ha a régi ikon látszik, próbálj friss böngészőprofilt/inkognitóablakot, frissítsd az oldalt a gyorsítótár megkerülésével, és ellenőrizd a verziózott `/favicon.svg` kérést. A közvetlen `/favicon.ico` is az új logó legyen. Nincs szükség a munkamenet-cookie vagy jelszó/MFA-adatok törlésére.

Új migráció, függőség, konfiguráció vagy központi biztonsági algoritmus nem készült. A helyi üzleti adatbázist, a fejlesztő jelszavát, MFA-beállítását és munkameneteit nem módosítottuk. Nincs commit, push, merge, ágváltás vagy automatikus továbblépés a 9/E.4.3-ra.

### A vizuális véglegesítés saját tesztfutásai

| Ellenőrzés | Eredmény |
| --- | --- |
| Teljes Laravel-csomag | 1817 teszt, 23 484 assertion; sikeres, 360,97 másodperc |
| Végleges érintett Playwright-készlet | 91/91, 10 specifikáció, újrapróbálkozás nélkül; 7,6 perc |
| Célzott favicon/profil/munkamenet Laravel-futás | 24 teszt, 253 assertion; sikeres |
| Új felületi Playwright-specifikáció külön, pontosított fókuszpróbával | 4/4; sikeres, 31,7 másodperc |
| Külön ICO-dekódolási és faviconhivatkozás-próba | 1/1; sikeres, 7,3 másodperc |
| Végleges favicon-hivatkozások ismételt Laravel-ellenőrzése | 2 teszt, 32 assertion; sikeres |
| JavaScript-egységtesztek | 15/15; sikeres |
| Production build | Sikeres, 3,90 másodperc |
| Új PHP-teszt és három JS-forrás szintaxisellenőrzése | Sikeres |
| `git diff --check` | Sikeres |

Az első 13-as célzott böngészős futásban 12 eset sikerült, a natív Chrome BODY-fókuszát hibásan értelmező új teszt elbukott. A külön diagnosztika igazolta a böngészőhatárt; a pontosított új négyes futás sikeres lett. Ez tesztkorrekció volt, nem a háttéroldal működését megváltoztató javítás.

A végső 91-es futás specifikációi: `profile-sessions-ui`, `profile-sessions`, `session-registry`, `profile-layout`, `mfa`, `account-security`, `navigation`, `module-navigation-pdf`, `user-access`, `user-management`. Lefedi a korábbi MFA-kikapcsolást, hitelesítőcserét, kódújragenerálást és adminisztrátori MFA-helyreállítást is. Az új négyes specifikáció mindegyik esete a végleges futásban is sikeres. Az ideiglenes naplók, Playwright-kimenetek és a régi profilteszt által újragenerált geometriai JSON-ok eltávolításra kerültek; nincs átadandó képernyőkép vagy ZIP.

Nem futott újra a teljes alkalmazás összes Playwright-specifikációja, illetve az üzleti MySQL-konkurenciakészlet. A változás felületi/kliensoldali és statikus erőforrásokra korlátozódik; nem változott központi visszavonási, újrahitelesítési vagy tranzakciós jogosultsági algoritmus. A korábbi szakasz MySQL-eredményeit nem jelentjük jelen módosítások utáni futásként.

## Gombállapotok és ablakéletciklus utóellenőrzése

A vizuális véglegesítés utáni célzott vizsgálat két hibát új, a javítás előtt elbukó böngészős teszttel reprodukált:

1. A natív `close` esemény késleltetve érkezik. Gyors bezárás–újranyitás után a régi esemény törölhette az újonnan beírt jelszót és megerősítést. Az `open()` ráadásul a már nyitott saját ablakot is bezárta és újranyitotta, ugyanezt a késői eseményt előidézve.
2. A modal `clear()` művelete az egész oldalra kiterjedő `mfa-clear` jelzést küldött. Egy másik ablak lezárási eseménye így a jelenleg aktív ablak helyreállítási módját is visszaállíthatta TOTP-ra.

A javítás az ablak saját bezárásakor azonnal elvégzi a törlést, a már feldolgozott natív eseményeket pedig külön kezeli. A késői esemény nem ürítheti az újranyitott ablakot. Már nyitott ablak ismételt megnyitása nem módosítja az állapotot. Másik ablakra váltáskor a korábbi ablak szinkron, közös lezárási folyamatot kap, nem utólagos fókuszvisszaállítást.

A modal saját MFA-törlési jelzése most DOM-hatókört tartalmaz. A módválasztó és másolás-visszajelző csak a hozzá tartozó ablak törlésére reagál. Az oldalelhagyás közös, hatókör nélküli törlése továbbra is az egész oldalt megtisztítja; ezt külön böngészős ellenőrzés is igazolja. A titkos mezők értékei nem kerülnek az eseménybe.

További megerősítésként minden kérés időzítője az adott kérés saját `AbortController` példányát tartja meg. Egy régi, későn lefutó időzítő így nem szakíthatja meg az új kérését. Ezt olyan egységteszt ellenőrzi, amelyben a régi aszinkron művelet a megszakítás után is függőben marad, és közben új kérés indul.

A folyamatban lévő beküldés alatt az ablak lecserélését a tulajdonos komponens szinkron, megszakítható eseménnyel utasítja el. Nem a később frissülő `aria-busy` HTML-attribútumból következtetünk az állapotra. A böngészős regresszió a beküldéssel azonos eseményfordulóban próbál másik ablakot megnyitni, és ellenőrzi az ismételt beküldés, Esc és Mégse tiltását is. Validációs hiba után a bezárás–újranyitás üres mezőket, rejtett hibajelzést és tiltott végrehajtási gombot eredményez.

Az ellenőrzés nem módosította a szerveroldali munkamenet-, jelszó-, MFA-, jogosultsági vagy tranzakciós szabályokat. Az előző fázis faviconjai és elfogadott elrendezése megmaradtak. Nem készült migráció, konfiguráció vagy függőség, és nem történt commit/push/merge/ágváltás. A helyi üzleti adatbázis, jelszó, MFA és munkamenetek érintetlenek.

Az utóellenőrzés érintett fájljai:

- `resources/js/components/mfa-ui.js`
- `resources/views/components/modal.blade.php`
- `resources/views/components/mfa-code-mode.blade.php`
- `resources/views/components/mfa-code-list.blade.php`
- `resources/views/auth/mfa-setup.blade.php`
- `tests/JavaScript/mfa-ui.test.mjs`
- `tests/Browser/profile-sessions-ui.spec.js`
- ez a dokumentum.

Az utóellenőrzés célzott Laravel-futása: **101 teszt, 786 assertion, sikeres**. A JavaScript-egységtesztek: **16/16 sikeres**. A javítás utáni első célzott Playwright-futás: **15/15 sikeres**, benne mindkét korábban elbukó reprodukcióval. Ezek külön futások; a korábbi 1817-es teljes Laravel- és 91-es böngészős eredmény történeti adat, nem ezen új javítások utáni teljes futás.

A végleges, minden itt leírt javítás utáni Playwright-regresszió **56/56 sikeres**, 6 specifikációból, újrapróbálkozás nélkül, 5,7 perc alatt: `profile-sessions-ui`, `profile-sessions`, `session-registry`, `profile-layout`, `mfa`, `account-security`. A végleges új UI-specifikáció már hét esetet tartalmaz. A production build sikeres (2,36 másodperc), a JS-szintaxis és a `git diff --check` is sikeres. A futtatók izolált környezetüket, majd a saját ideiglenes naplókat, tesztkimeneteket és újragenerált geometriai JSON-okat eltávolítottuk. Képernyőkép vagy ZIP nem készült.

Nem ismételtük meg a teljes Laravel-, teljes alkalmazásszintű Playwright- vagy üzleti MySQL-konkurenciakészletet. A változások kizárólag közös felületi komponenseket és kliensoldali életciklust érintenek; a megfelelő profil/MFA/munkamenet-regresszió futott újra. A 9/E.4.3 nem indult el.

## A visszavonási biztonsági követelmények egységesítése

Az utólagos szabályozási felülvizsgálat megszüntette az egyedi és tömeges művelet eltérő újrahitelesítését. A korábbi egyszerű egyedi megerősítés ismétlésével ugyanis jelszó/MFA nélkül is sorban megszüntethetők voltak a többi aktív belépések. A két művelet hatóköre továbbra sem azonos: a tömeges a függő folyamatokat is lezárja.

| Művelet | Friss jelenlegi jelszó | Friss faktor aktív MFA-nál | Külön jelölő |
| --- | --- | --- | --- |
| Saját lista megtekintése/frissítése | Nem | Nem | Nem |
| Normál kijelentkezés | Nem | Nem | Nem |
| Egy kiválasztott egyéb saját munkamenet | Igen | Igen | Nem |
| Minden egyéb munkamenet és folyamat | Igen | Igen | Igen |

### Szerveroldali végrehajtás és hatókör

A két POST-végpont a `ProfileSessionController::credentials()` közös formai validációját használja. Az egyedi művelet már nem fogad el régi, csak `confirmed=1` jellegű megerősítést. Az egyedi kéréshez `current_password`, opcionális `factor` és `recovery` tartozik, a tömegeshez ezen felül kötelező a `confirmed`. A szerver a tulajdonost és a jelenlegi belépést saját hitelesített kapcsolatból állapítja meg; a kliens `user_id` / `current_session_id` mezői továbbra is tiltottak.

Az egyedi belépési pont `SessionRegistry::revokeOtherConfirmed()`, a tömegesé `revokeOthersConfirmed()`. Mindkettő az eredeti `ownAction()` friss felhasználózárolását és kezdeményező-ellenőrzését, majd **minden kérésben** a meglévő `Mfa::confirmSensitive()` jelszó- és faktor-ellenőrzését alkalmazza. Nincs új jelszóellenőrző vagy OTP-algoritmus, ötperces engedély, korábbi jelszó-megerősítésből átvett jogosultság vagy másik célra átvihető köztes token. A jelszó pontos értéke és a jelenlegi jelszavak meglévő validációja változatlan.

Egyedi esetben az ownership és a jelenlegi UUID kizárása a faktor elfogyasztása előtt történik. A célrekord zárolt, tulajdonoshoz kötött keresése és az újrahitelesítés ugyanabban a tranzakcióban fut a tényleges visszavonással. A nagybetűs jelenlegi UUID is elutasított. A már lejárt/visszavont saját cél idempotensen kezelhető; a megismételt művelethez is újrahitelesítés kell, új sikeres visszavonási audit nem keletkezik.

Az egyedi művelet nem növeli az `access_version` értékét, nem törli a jelszó-helyreállítási hivatkozásokat, és nem von vissza másik aktív vagy függő rekordot. A meglévő `Mfa::renewAfterConfirmation()` a jelenlegi technikai session-ID-t megújítja, a nyilvános UUID-t megtartja és a tényleges hitelesítési módot frissíti. A tömeges művelet változatlanul a `UserAccess` fiókverzió-váltását használja, a dokumentált hivatkozás-érvénytelenítési mellékhatással együtt.

A friss jelszó, MFA-verzió, szerepkör, fiókállapot, hozzáférési verzió és kezdeményező kötés a szerver meglévő zárolási szabályai szerint kerül ellenőrzésre. A commit utáni megújítás is újra ellenőrzi a fiókot; egy közben történt visszavonás nem írható felül.

A route/controller/service-előfordulások ellenőrzése alapján nincs más, hitelesítés nélkül elérhető sajátmunkamenet-visszavonási HTTP-út. A régi, megbízható szerverműveleti segédek és `revokeRecordLocked()` belső teszt-/rendszerhívások; nem kapnak publikus útvonalat. A normál, kizárólag aktuális kötést lezáró kijelentkezés változatlan.

### Közös, párhuzamos kérések mellett is sorosított korlát

Mindkét POST a `SessionRevocationThrottle` middleware-t használja. Ez nem új limitert vezet be: a meglévő Laravel `throttle:mfa-sensitive` névhez regisztrált összes korlátot futtatja, változatlan kulcsképzéssel. A fióksor rövid kizárólagos zárolása alatt együtt történik az ellenőrzés és a számlálás; ez a két visszavonási út között megszünteti a check/hit párhuzamos időrését.

Az alapértelmezett korlátok a meglévő konfigurációból származnak: fiókonként 5 érzékeny kérés/perc, az adott névterű faktor-korlát szintén 5/perc, technikai sessionenként 10/perc, forrásonként 120/perc. A konfiguráció szigoríthatja ezeket. A Laravel névterezése miatt ezek az `mfa-sensitive` csoport kulcsai; nem állítjuk, hogy valamennyi más nevű hitelesítési limiter egyetlen globális számlálót használ.

A két végpont váltogatása, új cél-UUID, TOTP/helyreállítási mód vagy újranyitott modal nem ad új fiókkeretet. A sikeres és hibás, illetve formai validáción elbukó, kapuig eljutott POST is számít. Az admission-tranzakció a tényleges parancs előtt véget ér, így a hibás jelszó/kód későbbi visszagörgetése nem törli a már elszámolt próbálkozást. A 429-válasz és a meglévő, deduplikált `mfa_throttled` audit is megmarad. Nincs hitelesítési engedély kiadása a korlátellenőrzésből.

Tartós, a kiszolgáló folyamatok között megosztott cache szükséges; a helyi konfigurációt nem módosítottuk. A teljes alkalmazás további limitercsoportjainak és több kiszolgáló üzemeltetésének auditja továbbra is 9/E.5. A sorosítás a két sajátmunkamenet-visszavonási végpontra vonatkozik; más érzékeny műveletek meglévő limiterei nem lettek általánosan átépítve.

### Egyszer használható faktor és audit

Az egyedi és tömeges művelet ugyanazt a zárolt `consumeLocked()` megvalósítást éri el. Egy TOTP vagy helyreállítási kód nem használható fel egyedi→egyedi, egyedi→tömeges vagy tömeges→egyedi sorrendben újra. A bejelentkezés és más MFA-művelet korábbi fogyasztása is a meglévő központi replay-szabályok alá esik. Két külön PDO-kapcsolat sem fogadhatja el ugyanazt a faktort két művelethez.

Teljes tranzakció-visszagörgetéskor a kódfogyasztás, a visszavonás és az audit együtt visszagörgetődik; nem keletkezik újrafelhasználható engedély. Ha az első tranzakció már commitolt, de a későbbi megújítás/értesítés vagy a hálózati válasz hibázik, a faktort felhasználtnak kell tekinteni: állapotfrissítés, majd szükség esetén új TOTP vagy másik helyreállítási kód kell. Nincs automatikus ismételt beküldés. Elveszett cookie-frissítés esetén új bejelentkezés is szükségessé válhat; a szerver nem állítja vissza a régi kötést.

A `sessions_revoked` esemény `changes.scope` mezője megkülönbözteti a `single`, `others` és egyéb fiókszintű intézkedést. A tényleges darabszám, nem titkos célhivatkozás és ok megmarad. Nincs jelszó, faktor, cookie, payload, kötési lenyomat vagy nyers IP az új naplóadatban. Hibás hitelesítés nem ír sikeres visszavonást; nullás ismétlés nem duplikál eseményt. A sikertelen hitelesítések meglévő kezelése nem bővült teljes eseménykatalógussá.

### Felületi megőrzés és kézi próba

Az egyedi ablak megtartja a címet, következményleírást, eszközikonos összefoglalót, maszkolt IP-t és pontos/relatív időt. Ezek után jelenik meg a közös jelenlegijelszó- és aktív MFA-mező. Külön jelölő nincs. A már meglévő formai készenléti ellenőrzés mindkét ablakot kezeli; az egyedi gomb kezdetben tiltott. A jelszó megjelenítése, módváltás, titkosmező-törlés, gyors újranyitás, késői események, kérésenkénti időzítő, fókusz és hálózati bizonytalanság javításai megmaradtak. A főoldal, lapozás, profilnavigáció és favicon változatlan.

Helyileg nincs új migráció, konfiguráció vagy szükséges előzetes új belépés. Három elkülönített böngészőben bejelentkezett saját tesztfiókkal az elsőből nyisd meg a második megszüntetését. Üres jelszónál/kódnál legyen tiltott a gomb, helyes adatokkal csak a második lépjen ki; a harmadik maradjon használható. Újabb műveletnél újra add meg a jelszót és szükség esetén várd meg a következő kódot, vagy használj másik helyreállítási kódot. Több egyszerre megszüntetendő belépéshez a tömeges műveletet válaszd. Ellenőrizd a Mégse/Esc utáni üres mezőket, az alacsony ablakot, a mobilos tördelést és a valódi böngészőzoomot. A fejlesztés során a helyi fiók és munkamenetek nem változtak; csak a saját kézi végrehajtásod szünteti meg a kiválasztott tesztbelépéseket.

### Fájlok és aktuális ellenőrzések

- `app/Services/SessionRegistry.php`
- `app/Http/Controllers/ProfileSessionController.php`
- `app/Http/Middleware/SessionRevocationThrottle.php` (új)
- `routes/web.php`
- `resources/views/profile/sessions.blade.php`
- `tests/Feature/ProfileSessionsTest.php`
- `tests/Browser/profile-sessions.spec.js`
- `tests/Browser/profile-sessions-ui.spec.js` (build-eredet ellenőrzése)
- `tests/Browser/router.php` (a helyi Vite/HMR-től független tesztkiszolgálás)
- `tests/Concurrency/sessions.php`
- ez a dokumentum, továbbá `9-e-3-tobbtenyezos-hitelesites.md` és `9-e-4-1-munkamenet-architektura-es-visszavonas.md`.

A JavaScript-készlet tényleges összetétele: `mfa-ui.test.mjs` 6 eset, `password-field-state.test.mjs` 8 eset, `password-policy.test.mjs` 2 eset, összesen **16**. A korábbi 15-ös eredmény még nem tartalmazta az utólag hozzáadott, régi időzítőt és új kérésvezérlőt szétválasztó regressziós esetet. A jelen szabályozási módosítás nem vezetett ki tesztet.

Az új MySQL-munkamenet-próbák a régi 24 esetet 38-ra bővítették. Az új esetek: két egyedi visszavonás, egyedi/tömeges ütközés, azonos TOTP és azonos helyreállítási kód, ismételt jelszavas művelet, azonos és eltérő végpont párhuzamos korlátpróbája, közben visszavont kezdeményező/cél, jelszó-, MFA-, szerepkör-, fiókállapot- és hozzáférésiverzió-változás. A próbák tényleges rekordot, faktorfogyasztást, auditot és változatlan készletet is ellenőriznek.

A konkurenciafixture cache-ét már bootstrap előtt az izolált adatbázishoz kellett kötni, majd megőrizni a limiter által is használt kapcsolatpéldányt; az utólagos kapcsolat-purge félrevezető korlátpróbát okozott. A kezdeti kétfolyamatos tesztet nem lazítottuk: a javított fixture-rel a szigorú egy-szabad-helyes eset és a teljes 38-as futás is sikeres. A régi tokenértesítési runner első, explicit `APP_ENV=testing` nélküli futása nem küldte el a tesztértesítést; a processz tesztkörnyezetének beállításával mind a kilenc eset sikeres lett. A `.env` nem változott, éles értesítést nem küldtünk.

Az első széles böngészős futás **94 sikeres és 2 hibás** esetet adott, összesen 96-ból. A jelszóerősség-becslés hibáját külön is reprodukáltuk: az izolált oldalon a Worker a helyi `http://[::1]:5173` Vite szerverről próbált indulni, amit a `http://127.0.0.1:8019` tesztorigintől eltérő eredet miatt a böngésző tiltott. A teszt véletlenül figyelembe vette a fejlesztő `public/hot` fájlját. A másik, helyreállítási módra vonatkozó MFA-eset külön futásban már sikeres volt; annak önálló kiváltó oka nem bizonyított, nem tekintjük külön javított termékhibának.

A böngészős teszt-router most saját, nem létező runtime-hotfile-t állít be a Vite komponensnek, ezért minden teszt az elkészített buildet használja. A fejlesztő `public/hot` fájlja és Vite szervere érintetlen marad. A közös layoutok új ellenőrzése azt is megköveteli, hogy a modulscript ugyanazon tesztorigin `/build/assets/` erőforrása legyen. A két hibázó teszt változatlan elvárásokkal így **2/2 sikeres**. A fejlesztői, eltérő originen futó Worker általános támogatását nem építettük át: a javítás a tesztizolációt teszi helyessé, a végleges ellenőrzés production builden történik.

| Ezen szabályozási kör ellenőrzése | Eredmény |
| --- | --- |
| Teljes Laravel-csomag | 1821 teszt, 23 524 assertion; sikeres |
| Végleges érintett Playwright-készlet, buildes izolációval | 96/96, 10 specifikáció, újrapróbálkozás nélkül; 7,5 perc |
| Izolált MySQL-listanézet/PDF | 570 teszt, 9612 assertion; sikeres |
| Izolált MySQL sajátmunkamenet-csomag | 23 teszt, 187 assertion; sikeres |
| Teljes munkamenet-konkurenciakészlet | 38/38 |
| MFA-konkurencia | 9/9 |
| Token-/jelszóbiztonsági konkurencia | 9/9 |
| A/B/C jogosultsági konkurencia | 13/13, 6/6, 9/9 |
| Készlet/PDF-snapshot konkurencia | 9/9 |
| Teljes üzleti MySQL-konkurencia | 244 sikeres ellenőrzés |
| JavaScript-egységtesztek | 16/16 |
| Production build | Sikeres, 3,02 másodperc |
| Érintett PHP- és JS-források szintaxisa | Sikeres |
| `git diff --check` | Sikeres |

A teljes alkalmazás összes Playwright-specifikációja nem része ennek a futásnak; az érintett specifikációk végső újrafuttatása az izoláció javítása után történt. A 320–1920 px reszponzív, mindkét oldalsávállapotú és CSS-alapú 125/150/200%-os próbák megmaradtak. A tényleges böngészőzoom és a helyi fejlesztői mód kézi ellenőrzése külön feladat. A helyi cache beállítása olvasás alapján `database`; nem kellett konfigurációt módosítani.

A végső böngészős specifikációk: `profile-sessions-ui`, `profile-sessions`, `session-registry`, `profile-layout`, `mfa`, `account-security`, `navigation`, `module-navigation-pdf`, `user-access`, `user-management`. A két kezdeti hibás eset ugyanebben a teljes végső futásban is sikeres lett. Ez az új eredmény helyettesíti a kezdeti 94/96-os futást; az elvárásokat nem gyengítettük.

Az ideiglenes próbafájl, naplók, Playwright-kimenetek és újragenerált geometriai JSON-ok eltávolításra kerültek. Nincs új migráció, függőség, `.env`-változás vagy előzetes új helyi bejelentkezési követelmény; a nyitott munkamenetoldalt frissíteni kell az új mezőkhöz. A fejlesztő üzleti adatbázisa, jelszava, MFA-beállítása és munkamenetei érintetlenek maradtak. Nem történt commit, push, merge vagy ágváltás, és nem indult el a 9/E.4.3. A technikai ellenőrzések lezárhatók; a végleges helyi működési és vizuális elfogadás a fejlesztő kézi próbája után történik.

## Kiegészítő ellenőrzés: újrahitelesítés, korlátozás és párhuzamosság

Két reprodukált hibát javítottunk a meglévő szabályok és időkorlátok megváltoztatása nélkül:

1. A `SessionRevocationThrottle` csak a limiter kivételes elutasítását kezelte. A Laravel név szerinti limitere azonban közvetlen választ is adhat a folytatás meghívása nélkül. Ilyenkor a burkoló továbbengedte a visszavonást. Most kizárólag a limiter folytató függvényének tényleges meghívása jelent engedélyezést; a közvetlen válasz változatlanul visszatér. A státuszkód önmagában nem jogosultság: a tesztek 429, 503 és akár 204 közvetlen válaszát is vizsgálják mindkét végponton. A jelenlegi alaplimiter korlátelérése a kivételes ágon működött; ez a javítás a teljes Laravel-middleware szerződését kezeli helyesen. A korlátlan limiter sem váltja ki az újrahitelesítést.
2. Az egyedi visszavonás kezdetén még érvényes kezdeményező munkamenet a jelszó ellenőrzése alatt lejárhatott. A visszavonás így megtörtént, mielőtt a későbbi munkamenet-megújítás elutasította volna a kérést. A közös `confirmRevocation()` most a jelszó/MFA ellenőrzése után, még a tranzakcióban és az első visszavonási módosítás előtt ismét ellenőrzi a munkamenetet és az MFA-bizonyítékot. A regressziós próba befagyasztott órával, az ellenőrzés közbeni időléptetéssel bizonyítja, hogy lejárt kezdeményező esetén nincs célvisszavonás, verzióemelés vagy sikeres audit. A tömeges műveletet is ugyanígy teszteljük; az már korábban is elutasította ezt az esetet a közös fiókszintű visszavonás ellenőrzésénél.

A kilenc új Laravel-eset nem váltott ki korábbi tesztet. Az érintett források: `app/Http/Middleware/SessionRevocationThrottle.php`, `app/Services/SessionRegistry.php`, `tests/Feature/ProfileSessionsTest.php` és ez a dokumentum. Nincs új adatmodell, végpont, cache-kulcs, hitelesítési engedély vagy konfiguráció.

A kiegészítő futások eredményei az alábbiakban szerepelnek. A régebbi szakaszok számai történeti eredmények.

| Ellenőrzés | Eredmény |
| --- | --- |
| Célzott Laravel: munkamenetek és MFA-életciklus | 108 sikeres, 766 assertion |
| Teljes Laravel-csomag | 1830 sikeres, 23573 assertion, 344,28 másodperc |
| Érintett Playwright-specifikációk, újrapróbálkozás nélkül | 58/58 sikeres, 6,4 perc |
| Izolált MySQL-munkamenet-konkurenciapróbák | 38/38 sikeres |
| Izolált MySQL MFA-konkurenciapróbák | 9/9 sikeres |
| Production build | Sikeres, 4,66 másodperc |
| A három érintett PHP-forrás szintaxisa | Sikeres |
| `git diff --check` | Sikeres |

A mostani Playwright-futás a `profile-sessions-ui`, `profile-sessions`, `session-registry`, `profile-layout`, `mfa` és `account-security` specifikációkat tartalmazta, kikapcsolt trace-szel. Ez nem a teljes alkalmazás Playwright-csomagja. A teljes Laravel-csomag és a fenti két konkurenciacsomag ténylegesen végigfutott; a korábbi teljes üzleti MySQL-csomagot most nem ismételtük meg. A vizsgált esetekben nem maradt további reprodukált hiba. A munkafolyamat közbeni hálózati bizonytalanság és a helyi Vite-eredet korábban dokumentált korlátai továbbra is érvényesek.

A futások elkülönített tesztadatbázisokat használtak, amelyeket a futtatók eltávolítottak. Az ideiglenes naplókat, Playwright-kimenetet és újragenerált geometriai JSON-okat a végén eltávolítottuk. Nincs képernyőkép vagy ZIP, migráció, helyi adatbázis- vagy `.env`-módosítás; a korábbi munkakönyvtárbeli változtatások megmaradtak. Nem történt commit, push vagy ágváltás, és nem kezdődött el a 9/E.4.3.
