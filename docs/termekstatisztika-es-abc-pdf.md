# 9/D.5.2 – Termékstatisztikai és ABC-elemzési PDF-riportok

## Rendeltetés és elérés

A Termékek / Statisztika fejlécében **Statisztika PDF**, az önálló ABC-oldalon **ABC-elemzés PDF** nyitja a közös, testreszabható előnézetet. Nincs új modulfül. A termékleltárív rendeltetése és útvonala változatlan: fizikai számláláshoz készült, nem értékhozzájárulás-elemzéshez.

- `GET /riportok/termekstatisztika.pdf` – `reports.product-statistics`.
- `GET /riportok/abc-elemzes.pdf` – `reports.product-abc`.
- `preview=1`: inline előnézet; különben letöltés. A cím, tájolás, bezárás, fókusz/görgetés, üres tartalom és késői iframe-események a meglévő közös komponenshez tartoznak.

## Adatforrás, pillanatkép, hatókör

A képernyő és a PDF a `ProductAnalysisController::analysisData()` közös olvasót használja. A `ProductAnalytics`, `InventoryMetrics`, `StockAnalysisScope`, `AbcClassification` és `ProductAnalysisPresentation` meglévő adatai az igazságforrások. A controller képernyős kimenete és részletes keresője megmaradt. Az eredeti kétszintű, NULL-t hátra helyező rendezés termékazonosítóval zárul; a képernyő lapozott, a PDF a teljes `detailRows` kollekciót kapja.

A teljes adatgyűjtés `InventoryReadSnapshot` alatt történik, majd a `PdfDocument` ezen kívül renderel. Nincs tárolt riportállapot, új készletszámítás, könyvelés vagy foglalás. A fejléc az előállítás idejét és az aktuális, nem történeti állapot jelentését közli. Az időszak Budapest-napokból számított UTC-határokkal szűri a forgalmat; az aktuális készletet nem dátumozza vissza.

Elemzési alaphalmaz: helyi/hálózati scope, jogosult raktár, kategóriaág és konkrét termék. A keresés, mozgás nélküli aktivitás, ABC-osztályszűrés, kétszintű rendezés és lapozás ezután következik; nem változtatja meg a fő mutatókat és a besorolást. A dokumentum megnevezi ezeket az eltérő köröket. Hálózati módban termékösszegek szerepelnek, idegen raktári készletsor/rekesz/névsor nélkül; nincs mesterséges, egy hálózati összeget 100%-os megoszlásként ábrázoló sáv.

## Tartalmi blokkok és függőségek

| Blokk | Alapbeállítás | Alárendelt elemek |
| --- | --- | --- |
| Fő termékmutatók | Statisztikán bekapcsolva | Jogosult fizikai készletérték |
| Termékrangsorok (Top 10) | Statisztikán bekapcsolva | Két vezetői vagy egy mennyiségi rangsor |
| Időszaki könyvelt termékforgalom | Kikapcsolva | A hét meglévő mozgássorozat külön kapcsolható |
| ABC-elemzés | Csak az ABC-belépési ponton bekapcsolva | ABC-diagram be, teljes részletes ABC-lista ki |
| Részletes terméklista | Kikapcsolva | Teljes szűrt, rendezett eredmény, minden listalap |

A függőség közös forrása a `ReportPdfOptions::dependencies()`. A gyermek a szülő alatt, behúzva látható, kikapcsolt szülőnél megőrzi a kliensválasztást, de szerveroldalon hatástalan. Gyermek önmagában nem tartalom. Az ABC összesítője diagram és részletezés nélkül is önálló blokk. Minden fő blokk nélkül a linkek inaktívak, nincs régi iframe, a szerver 422-t ad. A statisztikai összesítő készletértékének kikapcsolása nem tiltja a külön jogosult értékrangsort/ABC-t.

A fő mutatók a képernyőn is létező nyilvántartott, pozitív készletű, kifogyott, minimum alatti és ismeretlen elérhetőségű **termékfajtákat** számolják. Nem készletsorszám és nem árumennyiség. A fizikai készletérték aktuális áras érték, nem bevétel vagy nyereség.

A rangsor a képernyővel közös `ProductAnalysisPresentation::rank()` eredménye: legfeljebb tíz ismert, pozitív hozzájárulás, érték/mennyiség szerint csökkenően, holtversenyben termékazonosítóval. A részleges Top 10 feliratozott; nem teljes megoszlás. A teljes eredmény a részletes listában elérhető. Az ABC-oldalon opcionálisan bekapcsolt értékrangsor a választott elemzési alaphoz tartozik.

A forgalmi alapválasztás külső bevétel/kiadás; a képernyő sorozatkapcsolásait a PDF-komponens meglévő állapotába esemény adja át. Az export saját sorozatválasztása bezárás/újranyitás során megmarad. Nincs második tárolt preferenciarendszer. A hét sorozat: külső bevétel/kiadás, két visszáruirány, belső átvétel/feladás, selejtezés. A képernyő közös napi/heti/havi időegységeit és ismert nulla időegységeit használjuk. Egyszerre 12 időegység rajzolódik egy nyomtatható szakaszon, ugyanazzal a teljes idősorra számított skálával; minden időegység és a kijelölt sorozatok pontos értékei szerepelnek. Sorozat nélkül magyarázat jelenik meg, nem feltételezett nulla forgalom. A forgalmi blokk nélkül a kizárólag rajzhoz szükséges három streamelt idővonal-olvasás elmarad, a teljes mozgásaggregátum és az ABC-alap nem változik.

## ABC-szabályok és az önálló riport

A statisztikai belépés meglévő számítási alapja **stock**. Az önálló ABC-oldal képernyőn kiválasztott **stock/issue** alapját, A/B küszöbeit és időszakát átveszi az export. Az ABC-belépési pont többi fő blokkja alapból kikapcsolt, ezért önálló ABC-riportot ad. A statisztikai PDF-ben az ABC külön bekapcsolható.

- Stock: aktuális fizikai készlet × aktuális egységár.
- Issue: időszaki bruttó külső kiadás × aktuális egységár; megnevezése „Külső kiadások becsült értéke, aktuális egységárakon”. Visszárut nem vonunk le belőle, nem tekintjük árbevételnek.
- Alapértékek A=80%, B felső=95%, módosítható 0–100 között, két tizedessel, A < B.
- A teljes jogosult alaphalmazt pontos decimális érték alapján csökkenően rendezi a változatlan algoritmus. A csoport előtti kumuláció és a küszöb pontos keresztbeszorzása dönt; a határt átlépő és az azonos értékű csoport együtt marad az előző osztályban. Megjelenítési kerekítés nem sorol át.
- Nulla érték külön állapot, nem C. Ismeretlen teljes értéknél ismert pozitív sorok sem kapnak teljesnek látszó besorolást. Nulla/ismeretlen összeghez nincs hamis görbe.
- A kumulált grafikon a meglévő pontokat, osztálytartományokat, tényleges végpontokat és célküszöböket vetíti papírra. A célküszöb nem tényleges osztályhatár. A meglévő kb. 180 pontos rajzi ritkítás nem csonkítja a besorolást.

**Teljes részletes ABC-besorolás:** minden elemzett termék, eredeti elemzésiérték-rangsorban, mennyiséggel, értékkel, osztállyal, egyedi/kumulált aránnyal, nulla/ismeretlen sorokkal. Nem szűkül a képernyő részletes keresésére vagy B-osztályszűrésére.

**Részletes terméklista:** minden jogosult, szűrt és rendezett sor, az aktuális lapmérettől függetlenül. Fizikai/kitárolható készlet, külső bevétel/kiadás, jogosult fizikai készletérték. Az ABC kiadási alapja mellett sem nevezi fizikai értéknek a kiadási értéket. A két részletező csak kifejezett választással szerepel együtt, eltérő rendeltetésük feliratozva. Nem készült felesleges üres megjegyzési oszlop vagy nem létező „közvetlenül kiadható” termékmetrika.

## Jogosultság és közös komponensek

| Olvasó | Termékstatisztika PDF | ABC, ár/érték/értékrangsor |
| --- | --- | --- |
| Admin | Meglévő globális/helyi/hálózati módok | Igen |
| Manager | Tagsági helyi kör vagy külön hálózati termékösszesítés | Igen |
| Worker helyi supervisor | Csak supervise raktárak mennyiségi adatai | Nem |
| Worker csak requester/dispatch_operator/receiving_operator, vagy tagság nélkül | Részletes termékelemzés és PDF tiltott | Nem |

A `BusinessReadContext` új útvonalai ugyanazt az elemzési kaput alkalmazzák, a `StockAnalysisScope` ezeket is részletes elemzésként kezeli. Nem elég bármilyen worker tagság. A közös olvasó saját kapuja közvetlen hívásnál is ellenőriz. Manager hálózati módban nem adhat önkényes konkrét raktárszűrőt. Worker URL-manipulációval sem kap értéket, értéksorrendet, arányt vagy ABC-t; a terméklista/forgalom mennyiségi marad. Előnézet és letöltés ugyanúgy védett; `private, no-store`, hitelesítés, aktív fiók, session-verzió és friss requestengedélyezés megmarad.

A szerepkör-katalógus két leíró PDF-sorral bővült (64 → 66); a globális részletsorok száma 192 → 198. Nem engedélyezési igazságforrás. A hozzájuk tartozó tesztszámlálók szándékosan változtak, az új szabályazonosítókat külön ellenőrizzük.

A közös PDF-előnézet új, opcionális mennyiségi összesítőfeliratot fogad (a többi riport alapértéke változatlan), és kizárólag a forgalmi opciókkal rendelkező riportoknál veszi át a termékforgalmi eseményt. A partnerforgalmi komponens nem küld ilyen eseményt. Nem változott a többi PDF aláírása, navigációja, tájolása vagy előnézeti életciklusa.

## Nyomtatás és korlátok

Közös fejléc/stílus/lábléc; valódi álló/fekvő A4. SVG-alapú ABC és forgalmi rajz, számokkal és szöveges értéktáblával: a szín önmagában nem információ. A táblázatfejlécek folytatóoldalon ismétlődnek, a rövid sorok együtt maradnak; nincs egész táblázatra kiterjedő töréstiltás, merev oldaltörés, betűzsugorítás vagy adatcsonkolás. Üres részletes lista címet és mondatot mutat, üres oszlopfejléc nélkül. A hosszú cím/nevek tördelődnek. Egy rövid utolsó oldal természetes üres helye nem kitöltendő hiba.

A szinkron Dompdf-renderelés a teljes jogosult termékkészletet és a kért részleteket memóriában tartja. Nincs csendes sorlimit, új queue vagy riportarchívum; nagyon nagy katalógus és hosszú, hét sorozatos forgalmi időszak sok időt/memóriát igényelhet. Egy lapnál magasabb táblázatcella szétszedését a Dompdf nem garantálja. A mérések helyi izolált adatok, nem éles teljesítménygaranciák.

## Mérések és regresszió

| Termék | Riport | SQL | Adatolvasás (ms) | Render (ms) | PHP-csúcs (MiB) | Oldal |
| --- | --- | --- | --- | --- | --- | --- |
| 8 | Összesítő | 15 | 68.02 | 338.18 | 78 | 1 |
| 8 | Részletező | 15 | 15.61 | 177.2 | 86 | 1 |
| 120 | Összesítő | 15 | 35.67 | 130.74 | 90 | 1 |
| 120 | Részletező | 15 | 37.42 | 686.32 | 100 | 7 |

Külön PHP-folyamatban, izolált SQLite-adatokkal, a végleges kódon mérve. A PHP-memória a tesztfolyamat teljes, mérésenként visszaállított csúcsa, nem kizárólag a HTTP-kérés növekménye. Az első render font-/folyamatbemelegedést is tartalmaz; nem tekintjük lineáris skálázási ígéretnek. A mérés 8/120 termék mellett azonos 15 lekérdezést követel, nincs soronkénti SQL. A nyers helyi mérési napló: `storage/framework/testing/9d52-performance.json`.


| Záróellenőrzés | Végső eredmény |
| --- | --- |
| Teljes Laravel | 1591 teszt, 21 131 assertion, sikeres, 0 kihagyás |
| Érintett Playwright, 20 teljes spec egybefüggően | 170/170 sikeres, 11,8 perc, 0 retry |
| Izolált MySQL-listázási/integrációs regresszió | 563 teszt, 9347 assertion, sikeres |
| Teljes kapcsolódó PDF-csomag | 143 teszt, 3640 assertion, sikeres |
| Meglévő üzleti konkurenciacsomag | 244 sikeres |
| A/B/C jogosultsági konkurencia | 10 / 6 / 9 sikeres |
| Készlet/PDF-pillanatkép-konkurencia | 8 sikeres |
| Külön teljesítménymérés | 1 teszt, 12 assertion, sikeres |
| Production build és git diff --check | Sikeres |

Az új ProductAnalysisPdfTest 25 futó esetet ad a csomaghoz. A képernyő/PDF-paritás a két belépési ponton, mindkét alappal, tájolással és preview/download móddal ellenőrzött. Külön van keresés/osztályszűrés/lapozás alatti változatlan osztályozás, 36 hosszú nevű sor teljes exportja, tényleges ismétlődő fejlécek, 6 szintű kategórialánc, minden külön tartalmi blokk, gyermekkombinációs 422, üres/egytermékes/holtversenyes/ismeretlen állapot, worker manipuláció, három nem supervisor tagság, manager hálózat, szerep-visszavonás és inaktiválás. A besorolási küszöböket a változatlan AbcClassificationTest is lefedi. Az ismeretlen érték megjelenítési próbája a közös classifier NULL-bemenetére épül, nem az érvényes üzleti séma szándékos megrongálására.

A metrics.php két új valódi MySQL-es átfedést vizsgál: az adatolvasás közben másik kapcsolat véglegesíti a készlet 100 → 20 és az ár 1 → 7 módosítását. Mindkét termékriport összesítője, értéke, besorolása és részletes sora ugyanazt a korábbi 100 db / 1 Ft állapotot adja, miközben az új tárolt állapot már látható a tranzakció után. Az A/B/C friss jogosultság- és revokációs szabályok változatlanok.

A ProductAnalysisPdfTest első futásában a közös fejléc szöveges scope-ot várt, a nyers scope-objektum átadása 500-at okozott; a sablon most a többi riporthoz hasonlóan a scope címkéjét adja át a layoutnak. Egy új inaktiválási teszt kezdetben fillable-listán kívüli mezőt próbált modell-update-tel módosítani; az izolált teszt most a többi biztonsági próbához hasonló közvetlen tesztadat-frissítést használja, és a bejelentkezési átirányítást változatlanul megköveteli. A katalógus 64/192-es számlálói a két tényleges új dokumentumsor miatt 66/198-ra változtak. Nem lazítottunk jogosultsági, készletintegritási vagy megjelenítési elvárást.

Tényleges PDF-vizsgálat: 28 dokumentumváltozat, 68 oldal, 0 szövegkoordináta-kilógás. Hét reprezentatív oldalnézet Poppler-renderét is átnéztük: hosszú című álló ABC, fekvő részletező, 120 soros lista ismételt fejlécű utolsó oldala, nulla és pozitív forgalom, forgalom folytatóoldala, egyblokkos összesítő. A pontos értékeket a PDF-bájtokból nyert szöveg és a diagramok alatti értéktáblák is ellenőrzik. Az ideiglenes PDF-ek/renderképek nem átadandó csomagok.


Parancsok (mindig saját view-cache és izolált SQLite/MySQL):

```powershell
php vendor/phpunit/phpunit/phpunit --colors=never
npm run test:browser -- --trace off --retries 0 <az érintett teljes specfájlok>
php tests/Concurrency/listings.php
php tests/Concurrency/run.php
php tests/Concurrency/business-writes.php
php tests/Concurrency/business-reads.php
php tests/Concurrency/leadership-catalog.php
php tests/Concurrency/metrics.php
php vendor/phpunit/phpunit/phpunit --filter 'ProductAnalysisPdfTest|StockAnalysisPdfTest|PdfSignatureLayoutTest|PdfPrintLayoutTest|ExportPdfTest|ReportPdfTest|WorksheetPdfTest|PdfConfigurationTest|WarehouseInventoryPdfTest|LoadingPlanPdfOptionsTest|ShipmentIntentLoadingPdfTest|NavigationPdfPresentationTest'
npm run build
git diff --check
```

Az érintett teljes Playwright-specfájlok listája és a végső naplók a `storage/framework/testing/9d52-*` alatt; a teljes alkalmazásszintű böngészős zárófuttatás továbbra is 9/D.5.5 feladat. A csomagok átfednek, tesztszámaikat nem adjuk össze. A PDF-ek szövegét, geometriai határait és reprezentatív oldalait tényleges generált fájlokon ellenőriztük; az ideiglenes PDF/képanyag a végén eltávolított, nem átadandó csomag.

## E fázis érintett fájljai

- `app/Http/Controllers/ProductAnalysisController.php`
- `app/Http/Controllers/ReportPdfController.php`
- `app/Http/Middleware/BusinessReadContext.php`
- `app/Queries/ProductAnalytics.php`
- `app/Support/ProductAnalysisPresentation.php`
- `app/Support/ReportPdfOptions.php`
- `app/Support/RoleReference.php`
- `app/Support/StockAnalysisScope.php`
- `docs/jogosultsagi-rendszer-olvasasi-jogok.md`
- `docs/pdf-es-riportok.md`
- `docs/szerepkorok-es-jogosultsagi-matrix.md`
- `docs/termekstatisztika-es-abc-elemzes.md`
- `resources/js/components/pdf-preview.js`
- `resources/views/components/pdf-preview.blade.php`
- `resources/views/components/report-pdf.blade.php`
- `resources/views/products/abc.blade.php`
- `resources/views/products/flow-chart.blade.php`
- `resources/views/products/statistics.blade.php`
- `routes/web.php`
- `tests/Browser/user-module-usability.spec.js`
- `tests/Concurrency/listings.php`
- `tests/Concurrency/metrics.php`
- `tests/Feature/LeadershipCatalogAuthorizationTest.php`
- `tests/Feature/NavigationPdfPresentationTest.php`
- `tests/Feature/UserModulePresentationTest.php`
- `app/Support/ProductPdfPresentation.php`
- `docs/termekstatisztika-es-abc-pdf.md`
- `resources/views/pdf/product-analysis.blade.php`
- `resources/views/pdf/product-details.blade.php`
- `resources/views/pdf/product-flow.blade.php`
- `tests/Browser/product-analysis-pdf-fixture.php`
- `tests/Browser/product-analysis-pdf.spec.js`
- `tests/Feature/ProductAnalysisPdfTest.php`


A 9/D.5.1–9/D.5.1.1 korábbi változtatásai megmaradtak. Nincs migráció, függőségtelepítés, helyi üzleti adatbázisba írás, commit, push, merge vagy ágváltás. Partnerstatisztikai PDF nem készült, a 9/D.5.3 még nem indult el.

A 9/D.5.2 az ellenőrzött hatókörben kész, ismert javítatlan hiba nem maradt. A fenti szinkron renderelési korlátok megmaradnak. A 9/D.5.3 megkezdhető, de nem kezdtük el.

Végső munkafa-ellenőrzés: e fázis 33 fájlt érint, a kiindulási 32 nem commitolt fájl mind megmaradt. Az ág `feature/pdf-riportok-velegesitese`, HEAD `170525e294ae34f4da97f80e68dad1a92bf5f5f8` változatlan. Nincs staged fájl, váratlan módosított konfiguráció/.env/migráció, titkos kulcsra utaló mintatalálat vagy törölt kiindulási állomány. A saját 14 tesztkönyvtár, 7 renderkép és 48 automatikus tesztkép eltávolítva, a korábbi állományok megőrizve.
