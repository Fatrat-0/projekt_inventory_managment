# 9/D.5.3 – Partnerstatisztika PDF

## Rendeltetés és elérés

A Partnerek / Statisztika fejlécében a **Statisztika PDF** dokumentumművelet nyitja a közös előnézetet. Nincs új modulfül. Végpont: `GET /riportok/partnerstatisztika.pdf`, név: `reports.partner-statistics`. `preview=1` inline megjelenítés, egyébként letöltés; mindkettő friss, aktuális adatolvasás, nem archivált történeti példány.

## Adatforrás és pillanatkép

A képernyő és a PDF közös `PartnerAnalysisController::analysisData()` olvasót használ. A meglévő `PartnerAnalytics` és `MovementFlow` üzleti szabályai változatlanok. Az `InventoryReadSnapshot` fogja össze az összesítőt, rangsort, idővonalat, lefedettséget és részletes sorokat. A `PdfDocument` csak az adatgyűjtés tranzakciója után renderel; nincs új könyvelés, foglalás vagy tárolt riportállapot.

A PartnerAnalytics új, alapból igaz includeTimeline paramétere csak a kizárólag rajzhoz szükséges streamelt olvasást hagyja el, ha a PDF-ben nincs forgalmi blokk. A mozgásaggregátumok ettől változatlanok. Nem készült párhuzamos készlet-/partnerforgalmi számítás.

A metadata-vetítés kizárólag a meglévő id, name, type, archived, mennyiségi mutatók, sor-/termékfajtaszám és utolsó mozgás adataiból dolgozik. A PDF nem exportál címtárat: nincs kontakt, telefon, email, személyes megjegyzés vagy ilyen mezőket bekapcsoló opció.

## Blokkok és alapértékek

| Blokk | Alapérték | Jelentés |
| --- | --- | --- |
| Fő partnermutatók | Be | Nyilvántartott/forgalmas partnerfajták és négy forgalmi irány |
| Partnerrangsorok (Top 10) | Be | Külön külső bevételezési és kiadási rangsor |
| Időszaki partnerforgalom | Ki | Négy külön kapcsolható sorozat, diagram és pontos értéktábla |
| Partnerhez nem rendelt mozgások | Ki | Meglévő lefedettség és strukturált partner nélküli forgalom |
| Részletes partnerforgalmi lista | Ki | Teljes szűrt és rendezett partnereredmény, minden listalap |

Az időszaki blokk gyermekei a két külső és a két visszáruirány. Alapból a külső bevétel/kiadás kijelölt. A `ReportPdfOptions::dependencies()` közös térképe rendezi, behúzza és kikapcsolt szülő mellett szerveroldalon hatástalanítja ezeket. A kliensválasztás megmarad, de nem önálló tartalom. Minden fő blokk nélkül nincs iframe vagy működő letöltési/külön lap link; a közvetlen kérés 422-t ad.

A közös előnézet cím, álló/fekvő A4, automatikus frissítés, összecsukható sidebar, külön lap, letöltés, reset, fókusz/görgetés és késői iframe-válasz kezelése megmarad. A képernyő/lista preferenciáit a PDF nem írja át.

## Szűrések és üzleti fogalmak

A nyilvántartott partnerszám a közös partnertörzs felső partner-/típusszűrő szerinti része, archiváltakkal együtt; a dátum, termék és raktár nem szűkíti a katalógusszámot. A forgalmi mutatók, diagram és rangsor ezzel szemben csak a jelzett időszak, jogosult raktár, kategóriaág és termék strukturált könyvelt mozgásait követik. A részletes névkeresés, listatípus és aktivitás ezután szűr: a fő összesítőket nem számítja újra.

A PDF feltünteti a kiválasztott partnert/típust, időszakot (Europe/Budapest), raktári kört, terméket és kategóriaágat. A részletes blokk külön közli a keresést, aktivitást és kétszintű rendezést. NULL értékek hátul, holtversenyben partnerazonosító, a képernyővel azonos sorrend; a lapozást nem exportlimitként alkalmazzuk.

A négy meglévő irány: külső bevételezés, külső kiadás, bejövő visszáru (vevői), kimenő visszáru (beszállítói). A visszáru külön mennyiség, nem vonjuk le a bruttó bevételből/kiadásból. A mozgás eredeti strukturált partnerét használjuk; a jelenlegi partnertípus nem írja át a múltat. Belső mozgatás és selejtezés/minősítés nem partnerforgalom. Szabad szöveges partnernévből nem találunk ki kapcsolatot. Nincs árbevétel, nyereség, árrés, történeti bekerülési vagy becsült pénzügyi érték: a meglévő partnerstatisztika sem számol ilyet.

Az archivált partner történeti forgalma megmarad és jelölést kap a részletes sorban. A both partner egyszer szerepel, mindkét forgalmi iránnyal. A nulla forgalom nem inaktív minősítés. A partner nélküli mozgások nem részei a partnerrangsornak/diagramnak. Partner-/típusszűrés mellett az ilyen hozzárendelés nem értelmezhető: NULL helyett nem állítunk nullát, magyarázat jelenik meg.

## Rangsor és diagram

A két Top 10 a képernyővel azonos pozitív mennyiség szerinti csökkenő sorrendet használja, holtversenyben id-vel. Nem töltjük fel nulla partnerekkel, nem állítunk százalékos megoszlást. Minden rangsor saját maximumához skálázott, pontos darabszámokkal. Üres rangsornál tájékoztatás szerepel.

A forgalmi PDF újrahasználja a termék-PDF SVG-vetítőjét és `pdf.product-flow` nyomtatási komponensét, új opcionális sorozatlistával/címmel. Napi/heti/havi időegységek a közös ProductAnalysisPresentation::timeline eredményéből, ismert nulla időegységekkel. 12 időegység/szakasz, a teljes kijelölt idősor közös skálája, jelmagyarázat és pontos értéktábla. Nincs adatcsonkolás. A feliratok és számok fekete-fehérben is értelmezhetők.

A partneroldal `partner-flow-changed`, a termékoldal `product-flow-changed` eseményt küld. A PDF-komponens a saját riportcsaládjához tartozót kezeli (`partner_report` prezentációs jelző, nem jogosultság). Nem olvasunk másik modulból sorozatpreferenciát, nincs új localStorage. A termék- és egyéb PDF-ek alapértelmezett nyomtatási viselkedése változatlan.

## Jogosultság és adatvédelem

Admin: meglévő teljes jogosult helyi kör. Manager: tagsági raktárak, a meglévő olvasási határral; nincs új hálózati partnerstatisztika, tagság nélkül tiltott. Worker: a partnerkatalógus olvasása nem ad elemzési vagy exportjogot, supervisor szereppel sem.

A BusinessReadContext és StockAnalysisScope új route-neve ugyanazt a partneres kaput használja, mint a képernyő. A scope=network manipuláció tiltott; idegen konkrét raktár 404. Egy közös partnerkatalógus-azonosító kiválasztása legfeljebb jogosult helyi forgalmat vagy annak nulláját adja, nem idegen mozgásadatot. A hibás partnerazonosító validációs hiba. A PDF-gomb csak az engedélyezett statisztikai oldalon jelenik meg.

A friss fiók-, session access_version- és tagságellenőrzés, private/no-store és Cookie Vary, JSON/HTML auth-konvenciók megmaradtak. Session-kezelést, APP_URL-t nem módosítottunk. A RoleReference egy leíró dokumentumsorral bővült (66 → 67, globális részletsorok 198 → 201), nem válik engedélyezési igazságforrássá.

## Nyomtatási ellenőrzés és korlátok

Közös fejléc, betűtípus, mutatókártyák, margók, oldalszám, lábléc. Álló/fekvő A4, hosszú ékezetes cím/partnernév, archivált partner, pozitív/üres diagram és többoldalas lista valódi PDF-bájtokkal vizsgált. Folytatóoldalon ismétlődő fejlécek, nincs merev oldaltörés vagy egész táblázat töréstiltása. Üres részletes lista táblázatfejlécek helyett mondatot mutat. A rövid magyarázat a megfelelő blokk előtt szerepel; az utolsó oldal természetes fehér része nem feltöltendő hiba.

A geometriai vizsgálat az első 25 generált PDF-fájl 46 oldalán nem talált kilógó szöveget. Az archivált partneres hosszú című álló összesítőt, a fekvő pozitív forgalmi oldalt és a hosszú neves részletes lista ismételt fejlécű utolsó oldalát, valamint nulla forgalmú és rövid összesítőt vizuálisan is átnéztük. Az ideiglenes képek/PDF-ek nem átadandó csomagok és a végén eltávolítva.

Szinkron Dompdf: nagy partnertörzs és hosszú, sok mozgásos időszak CPU-/memóriaigényes lehet. Egy oldalnál magasabb táblázatcella szétszedése nem garantált. Nincs csendes sorlimit, új queue, riportarchívum, függőség vagy migráció.

## Mérések

| Partner | Nap | Riport | SQL | Olvasás ms | Render ms | PHP-csúcs MiB | Oldal |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 6 | 3 | summary | 9 | 70.87 | 214.42 | 78 | 1 |
| 6 | 400 | summary | 9 | 4.96 | 149.8 | 84 | 1 |
| 6 | 3 | all | 10 | 7.42 | 237.45 | 92 | 3 |
| 6 | 400 | all | 10 | 5.45 | 238.05 | 94 | 4 |
| 80 | 3 | summary | 9 | 10.03 | 158.03 | 94 | 1 |
| 80 | 400 | summary | 9 | 7.17 | 152.23 | 98 | 1 |
| 80 | 3 | all | 10 | 9.27 | 625.81 | 100 | 7 |
| 80 | 400 | all | 10 | 8.64 | 724.43 | 104 | 8 |

Külön PHP-tesztfolyamatban, izolált SQLite-adatokkal, a végleges kódon mérve. A PHP-memória a tesztfolyamat teljes, mérésenként visszaállított csúcsa, nem csak a kérés növekménye. Az első render bemelegedést tartalmazhat; ezek helyi mérések, nem éles teljesítménygaranciák. Az all változat minden fő blokkot és az alapból kijelölt két külső sorozatot tartalmazza; a másik két visszárusorozat külön bekapcsolható.


## Végső ellenőrzések

| Végső ellenőrzés | Eredmény |
| --- | --- |
| Teljes Laravel | 1603 teszt, 21 392 assertion, 0 hiba/skip |
| Érintett Playwright, 27 teljes spec egybefüggően | 199/199 sikeres, 12,3 perc, 0 retry |
| Izolált MySQL-listázási/integrációs regresszió | 568 teszt, 9552 assertion, sikeres |
| Kapcsolódó teljes PDF-csomag | 148 teszt, 3801 assertion, sikeres |
| Üzleti konkurenciacsomag | 244 sikeres |
| A/B/C jogosultsági konkurencia | 10 / 6 / 9 sikeres |
| Készlet/PDF- és partnerpillanatkép-konkurencia | 9 sikeres |
| Külön teljesítménymérés | 1 teszt, 12 assertion, sikeres |
| Production build | Sikeres, 2,19 s |
| git diff --check | Sikeres |

A célzott kezdeti futás archiválási tesztadata fillable-listán kívüli mezőt próbált modell-update-tel módosítani. A tesztadat-előkészítés forceFill/save használatára javult; az alkalmazás archiválási folyamata nem változott. A szerepkörszámlálók a ténylegesen hozzáadott dokumentumművelet miatt nőttek. A tengelyfelirat geometriai korrekciója után a teljes Laravel-, MySQL-, PDF- és érintett Playwright-csomagot ismét lefuttattuk; ezek a táblázat végső eredményei. Nem lazítottunk jogosultsági vagy adatintegritási elvárást.

A végső geometriai ellenőrzés 47 generált PDF-fájl 99 oldalán sem talált kilógó szöveget. A nagyértékű (165 milliárd db) forgalmi oldal teljes tengelyfeliratát vizuálisan is ellenőriztük.


A csomagok átfednek, számaikat nem adjuk össze. Parancsok: teljes phpunit, a `storage/framework/testing/9d53-specs.json` teljes listája egybefüggő Playwright-futásban `--trace off --retries 0`, Concurrency/listings.php, run.php, business-writes.php, business-reads.php, leadership-catalog.php, metrics.php; teljes kapcsolódó PDF-filter, npm run build, git diff --check. Mindegyik PHP-futás saját view-cache-et használ, a MySQL-sémák véletlen nevű, eldobható tesztadatbázisok. A teljes alkalmazásszintű böngészős zárófuttatás továbbra is 9/D.5.5 feladat.

Az új partner-PDF teszt a képernyő/PDF analytics-adatparitást, négy tájolás/preview kombinációt, részleges visszárut, selejt elkülönítését, archivált partnert, privát kontaktmezők hiányát, minden önálló blokkot, child-only 422-t, üres listát, NULL-lefedettséget, 32 hosszú nevű sor minden lapját, manager/worker/idegen raktár/hálózati manipulációt és tagságvisszavonást ellenőriz. A meglévő PartnerAnalysisTest/PartnerCoverageTest továbbra is lefedi az idősáv-, nagy szám-, partnerfunkció-, visszáru- és holtverseny-szabályokat. A 9/D.5.2.1 sessionpróbák is a végső teljes csomag részei.

A valódi MySQL partner-pillanatképpróba közben másik kapcsolat 10 → 20 darabra módosít egy könyvelt mozgást. A PDF összesítője, idővonala és részletes sora egyaránt 10-et ad, miközben a végén a friss tárolt mennyiség már 20. A renderelés nincs az olvasási tranzakcióba zárva.

## E fázis érintett fájljai

- `app/Http/Controllers/PartnerAnalysisController.php`
- `app/Http/Controllers/ReportPdfController.php`
- `app/Http/Middleware/BusinessReadContext.php`
- `app/Queries/PartnerAnalytics.php`
- `app/Support/ReportPdfOptions.php`
- `app/Support/RoleReference.php`
- `app/Support/StockAnalysisScope.php`
- `docs/jogosultsagi-rendszer-olvasasi-jogok.md`
- `docs/partnerstatisztika.md`
- `docs/pdf-es-riportok.md`
- `docs/szerepkorok-es-jogosultsagi-matrix.md`
- `resources/views/components/pdf-preview.blade.php`
- `resources/views/components/report-pdf.blade.php`
- `resources/views/partners/statistics.blade.php`
- `resources/views/products/flow-chart.blade.php`
- `routes/web.php`
- `tests/Browser/user-module-usability.spec.js`
- `tests/Concurrency/listings.php`
- `tests/Concurrency/metrics.php`
- `tests/Feature/LeadershipCatalogAuthorizationTest.php`
- `tests/Feature/NavigationPdfPresentationTest.php`
- `tests/Feature/UserModulePresentationTest.php`
- `app/Support/ProductPdfPresentation.php`
- `docs/partnerstatisztika-pdf.md`
- `resources/views/pdf/partner-statistics.blade.php`
- `resources/views/pdf/product-flow.blade.php`
- `tests/Browser/partner-analysis-pdf.spec.js`
- `tests/Feature/PartnerAnalysisPdfTest.php`

A korábbi módosítások megmaradtak; nincs commit, push, merge, ágváltás vagy helyi üzleti adatbázisba írás. A 9/D.5.4 fejlesztését nem kezdtük el.

A nagy darabszámú forgalmi próba miatt a közös SVG-időtengely bal margója a számfelirat hosszához igazodik. Így a 165 356 240 819 db-os időegység teljes tengelyfelirata is a képen belül marad. Ez kizárólag rajzi módosítás, a skála/összeg és üzleti számítás változatlan. Az aktív terhelési adatok partnerenként külön bevételi/kiadási sorokat tartalmaznak, nem csak üres katalógust. E célzott korrekció után a teljes Laravel-, MySQL-, PDF- és érintett Playwright-csomag ismét sikeresen lefutott; a fenti végső táblázat csak a végleges eredményeket tartalmazza.
