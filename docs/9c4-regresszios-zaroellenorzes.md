# 9/C.4 – Teljes regressziós záróellenőrzés

Dátum: 2026. december 1. Ág: `feature/keszletmutatok-egysegesitese`; HEAD: `3cfd6ec5f664e2a121efe4a95ad441753cf0a852`.

Ez a dokumentum a 9/C.1–9/C.3.1 korábbi célzott eredményeitől elkülönített, teljes alkalmazásszintű záróellenőrzés. A korábbi eredmények a kapcsolódó műszaki dokumentumokban megmaradtak. A végleges merge-állásfoglalás a lent felsorolt összes kötelező futás befejezése után érvényes.

## Talált és javított hibák

1. **Átfedő kategóriamegoszlás nem folytonos azonosítóknál.** Az Eloquent `only()` az elemeket újraindexeli, miközben a globális főág-kiválasztás a szülő valódi azonosítóját kereste a gyűjtemény kulcsai között. Magas vagy törlések miatt hézagos azonosítóknál szülő és gyermek egyszerre kerülhetett a sávok közé. A `CategoryAnalytics` a részhalmazt ismét `category_id` szerint kulcsolja. A közös készletegyenleg, minimumszámítás és tranzakciók nem változtak. Új Laravel- és böngészős regresszió ellenőrzi a főág/gyermek elkülönítését; Laravel alatt a sávok összege a pontos főösszeggel is összevetett. A reprodukció javítás előtt elbukott, utána sikeres.
2. **PDF-magyarázatkapcsoló.** `show_notes=0` mellett a raktári diagram általános alcíme megmaradt. Most az opcionális alcím is kikapcsolható, de az ismeretlen, túlterhelt, korlátozott állapot és az adatlefedettség kötelező figyelmeztetései nem rejthetők el. A korábbi `WarehouseCapacityTest` ezt már ellenőrizte, a teljes futás hozta felszínre.
3. **Elavult teszthivatkozások.** A kategóriaűrlap „Kategóriaág minimuma (db)” mezőjét két lépés még a korábbi nevén kereste. A navigációs tesztek a 9/C.2 óta meglévő felső kategóriamodul-füleket nem vették figyelembe. A visszáru PDF-tesztje a közös előnézet korábbi hivatkozásfeliratát várta, egy oszloppreferencia-teszt pedig az összevont kategóriaoszlopok előtti hat oszlopot. A frissített ellenőrzés a négy tényleges oszlop kulcsát is pontosan ellenőrzi. A felhasználólista „Globális szerepkör” szűrőjének tesztje a fejléc azonos ARIA-neve miatt két elemre illeszkedett; a javítás szerep szerint a `combobox` mezőt választja, a teljes szerepkör- és mentési elvárás megmarad. A szelektorok a végleges feliratot/modult követik; a navigáció új listás és statisztikai esetet, aktív fület és dokumentumcímet is ellenőriz.
4. **Részleges raklapkapacitás elavult elvárása.** Egy korábbi teszt az egyik raktár ismert 8 raklaphelyére számolt 62,5%-ot hálózati értékként várta el, miközben a másik raktár kapacitása ismeretlen. Az elvárás most külön ellenőrzi a változatlan `[használt=1, foglalt=4, szabad részadat=3]` részeket, az 1/2 lefedettséget, az ismeretlen állapotot és a normál gyűrű tiltását. A súlykapacitás ismert 42,5%-os ellenőrzése megmaradt.
5. **Bővebb tesztadatok miatt rejtett raktár az előnézetben.** Az utánpótlási böngészőteszt feltételezte, hogy a célraktár mindig az első három dashboard-sorban van. A statisztikai próbaadatokkal ez nem igaz. A teszt a valós „Több megjelenítése” és lapozás útján keresi meg a raktárat, majd változatlanul ellenőrzi a 9 db átmozgatását, a 20→11 db forráskészletet és az ismétlésvédett művelet eredményét.

6. **Korai szimulált BFCache-esemény a profiltesztben.** Egy későbbi futásban az űrlap szerveroldali hibajelzése már látszott, de az Alpine eseménykezelője még nem inicializálódott, amikor a teszt `pageshow(persisted=true)` eseményt küldött. Szándékosan késleltetett JavaScript-betöltéssel a diagnosztika ezt reprodukálta (`initializedBefore=false`, korai eseménynél nem ürült, inicializálás után ürült). A teszt most a látható „Mentetlen módosítások” állapotot is megköveteli a visszatérés szimulálása előtt; az összes eredeti jelszóürítési, tiszta állapoti és beküldési elvárás megmarad. Nincs önkényes várakozás vagy alkalmazásbeli biztonsági logikamódosítás. Az ideiglenes diagnosztikai teszt törölve; a stabilitást tíz ismétlés és az utána újraindított teljes csomag is igazolta.

A két külön kért PDF-finomság is elkészült: a pozitív minimum-alatti kategóriaszám visszafogott piros; a nulla és ismeretlen érték nem kap kritikus kiemelést. A figyelmeztető lista megmagyarázza, hogy saját minimum alatt lévő, hiányos leszármazottal rendelkező és ismeretlen állapotú ágakat is tartalmaz, ezért nem kötelező a sorszámának a fő mutatóval egyeznie.

## A 9/C.4 során célzottan érintett fájlok

- Számítás: `app/Queries/CategoryAnalytics.php`.
- PDF-megjelenítés: `resources/views/pdf/chart.blade.php`, `summary.blade.php`, `shared-style.blade.php`, `category-statistics.blade.php`, `category-minimums.blade.php`.
- Laravel-regresszió: `tests/Feature/CategoryAnalyticsTest.php`, `PdfConfigurationTest.php`, `AppNavigationTest.php`, `WarehouseCapacityTest.php`.
- Böngészős regresszió és tesztkarbantartás a `tests/Browser` alatt: `category-statistics-fixture.php`, `category-statistics.spec.js`, `categories.spec.js`, `compact-layout.spec.js`, `dashboard-replenishment.spec.js`, `form-dialog-ux.spec.js`, `listing-columns.spec.js`, `movement-returns.spec.js`, `user-management.spec.js`.
- Dokumentáció: ez a zárójelentés, valamint `docs/keszletmutatok.md`, `kategoriak.md`, `raktarak.md`, `pdf-es-riportok.md`, `listanezet-szabvany.md`.

A teljes 158 fájlos munkadiff ezen felül a megőrzött 9/C.1–9/C.3.1 fejlesztést is tartalmazza; nem kizárólag most létrehozott változtatásokból áll.

## Készletmutatók és tranzakciók

- Közös adatforrás: `WarehouseStockAvailability` → `InventoryMetrics`; a fizikai egyenleg továbbra is `stocks.quantity`. Nincs párhuzamos készlet vagy tárolt aggregátum.
- Tárolási bontás: tárhelyen + szabadon álló, nem elkülönített + elkülönített + aktívan összekészített + betárolásra váró = fizikai készlet. A forrásfoglalás részhalmaz, nem külön fizikai szelet.
- A fizikai, közvetlenül kiadható és teljesen kitárolható mennyiség eltérő fogalom. A termékoldal raktárszűrője termékkört szűkít; a termékösszeg globális marad. A készletlista teljes szűrt összesítője nem azonos a terméklista oldalösszesítőjével.
- Régi és új tényleges tranzit uniója: csak a még át nem vett maradék. A tervezet/jóváhagyás/picking nem tranzit. A feladás csökkenti a forrás fizikai készletét; az átvétel egyszer növeli a célt és csökkenti a tranzitot. A betárolási védelem már a fizikai készlet része; elhelyezéskor nem növeljük újra.
- Ismeretlen elérhetőség nem lesz nulla. A készletérték pontos decimális `StockValue`-számítás és rendezés, a termék aktuális egységárán; nem történeti bekerülési érték.
- A teljes Laravel-csomag és a MySQL-versenypróbák lefedik a kézi IN/OUT, visszáru/minősítés, foglalás, részleges/teljes picking, feladás, átvétel, betárolás, áthelyezés, inaktív/terhelési eltéréses rekesz, UUID, stale-state és rollback eseteket.
- A 9/C.1-es átvételi zárolási sorrend változatlan: a zárolt fuvarmegálló aktuális hozzárendeléseiből rendezett termékzárak kerülnek a tranzitsorok elé. A teljes konkurenciafutás rendes és korábbi külső tranzakcióból is ellenőrzi az átvétel–utánpótlás párhuzamosságát és a hálózati mennyiség megmaradását. A külön `metrics.php` a régi tranzit átvételét/visszavonását fedi le ugyanilyen versenyben.

## Kategóriák, diagramok és teljesítmény

A hierarchikus készlet levéltől szülőig összegződik, a felső elemzés és a részletes szűrés külön hatókör. A részfák uniója kizárja a kettős összesítést. A közvetlen termékek külön szeletet, a közvetlen gyermekágak egymást kizáró további szeleteket adnak. A saját globális minimum és a hiányos leszármazott nem ugyanaz az állapot; raktárszűréskor a globális minimum jelentése megmarad.

A teljes csomag lefedi az üres, átsorolt, mély, körkörösen hibás, NULL/0/pontosan elért és ismeretlen eseteket; a dashboard ugyanazt a kategóriaállapotot használja. A sávok, százalékok, lefúrás/visszanavigálás, mutatóváltás, kis pozitív arány, hiányos kapacitás, túlterhelés és korlátozás közös számításból készülnek. Más raktár szabad helye nem rejti el a helyi túlterhelést.

A meglévő N+1-regressziók 150 szintes fát, 1200 terméket és 2400 készletsort is vizsgálnak SQLite és MySQL alatt. A kategóriaolvasás 4/6, a megoszlást is tartalmazó elemzés 5/7 adatlekérdezése nem nőtt kategóriánként/termékenként; a validáció és választók külön számítanak. Ez lekérdezésszám-regresszió, nem éles teljesítménygarancia.

Az `InventoryReadSnapshot` új MySQL-olvasásnál REPEATABLE READ tranzakciót használ, meglévő írótranzakciót nem hangol át. A PDF-adatgyűjtés konzisztens, a Dompdf-renderelés a gyűjtőtranzakció lezárása után fut. A teljes konkurenciacsomag egy közben commitoló készletíróval ellenőrzi a több lekérdezésből álló összesítő pillanatképét.

## PDF-ek, adatvédelem és felületek

A 15 meglévő típus valódi PDF-bájtsorozatát és tartalmát a teljes csomag ellenőrzi: termék- és raktári leltár, készletkimutatás, kategória-/raktári statisztika, mozgásnapló, minősítés, igénykimutatás, picking, átvétel, fuvaros/kézi betárolás, szállítmányjegyzék, rakodási terv és korábbi átmozgatás.

A teljes jogosult/szűrt eredmény exportja, tájolás, magyar ékezet, egyéni cím, opciókombináció, előnézet/letöltés egyezése és olvasási működés megmarad. A termékleltár globális, a helyi leltár raktári fizikai készlet. A jogosult helyi rövidítés és a vakleltár mezőkből/szűrőkből/összesítőkből való mennyiség- és árrejtése tesztelt.

A `ReportPdfTest`, `WorksheetPdfTest`, `PrivacyAuditTest`, `UserAccessTest` és a teljes szerepkörös szolgáltatástesztek vendég, inaktív fiók, első jelszócsere, munkamenet/verzió, visszavont szerepkör/tagság, módosított azonosító, idegen megálló/feladat, személyes oszlopok elrejtése, escaped cím és `private, no-store` eseteket ellenőriznek. A dokumentált közös globális készletnézetek és helyi raktári műveletek jogosultsági jelentése változatlan. Ez technikai regresszió, nem teljes GDPR-megfelelőségi tanúsítás.

A teljes Playwright-készlet tartalmazza a 19 közös listát és a részletes kategóriastatisztikát, a keresést, kétszintű és fejlécből indított rendezést, vissza/előrenavigálást, oszlop- és kártyamező-választást, mentett preferenciákat és lapozást. A hét szélesség: 320, 375, 768, 1024, 1440, 1920, 2048 px. Ugyanez a készlet lefedi a Smart Putaway, fuvartervezés, kitárolás, átvétel, betárolás és terhelésellenőrzés munkafelületeit.

A 9/C.3.1 teljes vizuális auditját nem ismételtük meg: a most érintett kategória- és raktári PDF-eket külön memóriabeli SQLite-adatbázisból rendereltük. Megtekintett oldalak: kategória álló 1–2., fekvő 1–3.; nulla hiányszámú összesítő 1.; magyarázat nélküli raktári riport álló/fekvő 1. oldal. A piros kiemelés, magyarázat, együtt tartott cím/első sor, folytatófejléc és kötelező kapacitásfigyelmeztetés rendben. Fizikai nyomtatópróba nem történt. Az ideiglenes renderelő segédfájlt és az öt PDF-et, illetve tizenöt belső ellenőrzőképet az ellenőrzés után töröltük.

## Helyi adatok csak olvasó ellenőrzése

Az ellenőrzés külön `READ ONLY / REPEATABLE READ` MySQL-tranzakcióban történt. A megfigyelt aktuális értékek mind egyeztek a megadott referenciával:

| Mutató | Érték |
|---|---:|
| Fizikai | 3610 db |
| Kitárolható | 3216 db |
| Közvetlenül kiadható | 2422 db |
| Tárhelyen | 794 db |
| Szabadon álló, nem elkülönített | 2432 db |
| Elkülönített | 63 db |
| Összekészített | 320 db |
| Betárolásra váró | 1 db |
| Forrásfoglalás | 10 db |
| Úton lévő | 366 db |
| Hálózati készlet | 3976 db |
| Fizikai készletérték | 27 659 550,00 Ft |
| Minimum alatti kategória | 3 |

Az ellenőrzés előtti, a folytatáskor és a záróellenőrzés alatt végzett írásvédett olvasásban mind a 47 üzleti tábla rendezésfüggetlen tartalmi ellenőrzőösszege azonos; minden felsorolt mutató változatlan. A teljes tesztfutás utáni záró olvasás is ugyanezt igazolta. A munkamenet/cache/háttérsor technikai táblái nem részei ennek a tartalmi összevetésnek.

## Kötelező futások és végleges eredmények

| Csomag | Parancs | Eredmény |
|---|---|---|
| Teljes Laravel | `php artisan test --compact` | 1353 sikeres, 14 842 állítás |
| Teljes Playwright | `npm run test:browser -- --trace off --retries 0 --output storage/framework/testing/9c4-playwright-closure` | 384 sikeres; 0 hibás, 0 kihagyott, 0 újrapróbált; 25,8 perc |
| Teljes MySQL-konkurencia | `php tests/Concurrency/run.php` | 244 sikeres versenyellenőrzés |
| Külön MySQL-lista, készletmutató és riport | `php tests/Concurrency/listings.php` | 295 sikeres teszt, 3001 állítás |
| Külön régi tranzit–utánpótlás | `php tests/Concurrency/metrics.php` | 4 sikeres versenyellenőrzés |
| Production build | `npm run build` | Sikeres |
| Whitespace | `git diff --check` | Sikeres |

A böngészős futtató külön, véletlen nevű ideiglenes SQLite-adatbázist, portot és tárolókönyvtárat használ; a végleges futás portja 8021 (`INVENTORY_BROWSER_PORT`). A MySQL-futtatók saját véletlen nevű sémákat hoznak létre és a végén törlik azokat. Nem a Laragon-adatbázist migrálják/seedezik. A funkcionális fájlokról vett SHA-256 jegyzék ellenőrzi, hogy a végleges futások alatt az alkalmazáskód nem változott.

Az első teljes Laravel-futás három hibáját a fenti javítások után a teljes csomag újrafuttatása követte. A négy kezdeti és a két további célzott böngészős regresszió, valamint a három felhasználókezelési teszt is sikeres; ez önmagában nem helyettesíti a végleges teljes Playwright-eredményt. Az ismerten hibás böngészős részfutásokat azonosított saját tesztfolyamatuk leállításával megszakítottuk; a futtatók felszámolták a saját környezetüket. Egy teljes köztes futás 383 sikeres és egy felhasználókezelési szelektorhibás esetet jelzett; a célzott javítás utáni mindhárom felhasználókezelési teszt sikeres. A következő teljes futás a munkamenet megszakadásáig 341 sikeres esetet rögzített, teljes eredménye nincs. A folytatáskor az alkalmazáskód ellenőrzőösszege változatlan volt. Az utolsó teljes futás új, tiszta adatbázisból indul, explicit `--retries 0` kapcsolóval. Egy későbbi részfutás a korai profil-esemény időzítési hibáját találta; a késleltetett JavaScriptes reprodukció és a látható inicializált állapot megkövetelése után mind a tíz stabilitási ismétlés sikeres. A végleges teljes futás eredménye 384/384 sikeres: nincs sikertelen, kihagyott vagy újrapróbálással sikeres eset. Egy köztes tesztkörnyezet-indítás a készenléti ellenőrzésnél, még a tesztek előtt megállt; a végleges futás új, külön környezetben sikeresen befejeződött.

## Git, korlátok és merge

A helyi `main` HEAD-je is `3cfd6ec5f664e2a121efe4a95ad441753cf0a852`; a `main...HEAD` eltérés 0/0 commit. Így a vizsgált teljes fejlesztési diff a munkamódosításokból és az új fájlokból áll. A 158 módosított vagy új fájlt tartalmazó teljes munkadiff és az új fájlok név- és tartalmi mintavizsgálata nem talált bekerülő titkos konfigurációt, tokent, privát kulcsot, helyi adatbázist vagy generált PDF/PNG/ZIP-fájlt. Nincs változás a függőségjegyzékekben, konfigurációban vagy migrációkban. A legitim teszt- és dokumentációs fájlok megmaradnak. Az ideiglenes csak olvasó segédszkript, diagnosztikai teszt, PDF-renderelési fájlok és a mostani böngészős futások belső kép-/PDF-/ZIP-állományai eltávolítva; nincs átadandó képcsomag vagy ZIP. A korábbi két üzleti módosítás (utánpótlás közös készletmutatói és átvételi termékzár-sorrend) a 9/C.1 dokumentált javítása, nem véletlen új szemantika.

Nincs új migráció vagy konfigurációs teendő. A szokásos frontend build szükséges. A nagy szinkron Dompdf-export erőforrásigénye, a natív PDF-olvasó böngészőfüggése, a megosztott gépek kezelése és a telepítési adatvédelmi kontrollok dokumentált korlátok maradnak. Nincs új gyorsítótár, aszinkron export vagy telepítési fejlesztés.

A Git-ág és HEAD változatlan, a munkakönyvtár a teljes szándékos 9/C fejlesztés miatt módosított és új fájlokat tartalmaz. Commit, push, merge és ágváltás nem történt. Merge-alkalmasság: az összes kötelező ellenőrzés sikeres, a jelenlegi módosítások commitolása után az ág alkalmas a manuális merge-re. Nyitott regressziós akadály nem maradt. A helyi üzleti adatbázis 47 táblájának záró tartalmi összevetése is változatlan eredményt adott.
