# Közös PDF-felülvizsgálat – 9/D.5.4

Állapot: 2026. december 12. Célzott PDF- és előnézeti felülvizsgálat; a 9/D.5.5 teljes alkalmazásszintű záróaudit nem kezdődött el. A korábbi fázisok eredményei történeti bizonyítékok.

## Leltár és számlálási szabály

A tényleges `routes/web.php` és a vezérlők alapján **21 olvasási PDF-végpont, 20 dokumentumcsalád, 19 belépő Blade-sablon** van. A kézi és fuvaros betárolás egy dokumentumcsalád két külön rekordtípusra épülő változata, ugyanazzal a `pdf.putaway` sablonnal. A termékstatisztika és az ABC külön dokumentum, de közös `pdf.product-analysis` sablont használ. A GET-hez társuló HEAD nem külön export. A `preview=1` ugyanannak a végpontnak inline válasza, nem új dokumentum vagy útvonal.

A 20 testreszabható végpont felülete a közös `components.pdf-preview` és `pdf-preview.js` előnézetet használja, közvetlenül vagy a `components.report-pdf` burkolón át. A régi átmozgatási dokumentum közvetlen letöltési link marad, nincs új beállítási felülete. A sablonmegosztás ettől független: a mátrix K/S jelölése a nyomtatási elrendezésre vonatkozik.

Nincs második, kompatibilitási PDF-útvonal. A régi átmozgatás PDF-je valódi, rekordhoz kötött dokumentum. A kategóriariport `show_charts` kapcsolója visszafelé kompatibilis opcióalias, nem külön riport. A kitárolási munkalap `task` paramétere korábbi feladatot választ ugyanazon igényen belül.

Az alábbi mátrixban **K** = közös `pdf.layout`, fejléc/stílus/összesítő/diagram/aláírás komponensek; **S** = saját, indokolt munkalap-elrendezés a közös stílus/aláírás újrahasználatával. **Á/F** = választható A4 álló/fekvő; a zárójel az alapértelmezés. Az egyéni cím 120 karakterig opcionális, nem helyettesíti a kötelező műveleti azonosítókat. Minden export friss szerveroldali jogosultságellenőrzéssel történik.

| Dokumentum | Tényleges végpont (GET; preview és letöltés) | Adatolvasó / ellenőrzés | Cím, tájolás; saját opciók | Megjelenítés |
| --- | --- | --- | --- | --- |
| Termékleltárív | `/export-inventory` (`export.inventory`) | `ExportController::inventoryPdf`, `ProductListing`; helyi olvasási scope, értékprojekció | Egyéni cím; Á/F (Á); SKU, kategória, raktárbontás, szűrők, ár, számolt oszlop, vakleltár, aláírás | S: `pdf.inventory` |
| Raktári leltárív | `/warehouses/{warehouse}/inventory.pdf` (`warehouses.inventory-pdf`) | `ExportController::warehouseInventoryPdf`, `WarehouseStockListing`; jogosult konkrét raktár | Fix cím; Á/F (Á); SKU, kategória, számolt/megjegyzési oszlop, szűrők, vakleltár, aláírás | S: `pdf.warehouse-inventory` |
| Készletkimutatás | `/riportok/keszlet.pdf` (`reports.stock`) | `ReportPdfController::stock`, `StockListing`; helyi készletolvasás | Egyéni cím; Á/F (F); kategória, összesítő, jogosult érték | K: `pdf.stock` |
| Készletstatisztika | `/riportok/keszletstatisztika.pdf` (`reports.stock-statistics`) | `StockAnalysisController::statisticsData`, `StockAnalysisScope`, közös metrikák; helyi/hálózati scope | Egyéni cím; Á/F (Á); fő mutatók, állapotok, összetétel, megoszlási mutató/csoport, részletek, jogosult érték | K: `pdf.stock-statistics` |
| Készlethiányok | `/riportok/keszlethianyok.pdf` (`reports.stock-shortages`) | `StockShortages`; jogosult helyi hiánylista | Egyéni cím; Á/F (F); összesítő, teljes lista, utánpótlás, üres megjegyzési oszlop | K: `pdf.stock-shortages` |
| Utánpótlási javaslat | `/riportok/utanpotlas/{stock}.pdf` (`reports.replenishment`) | `StockAnalysisController::replenishmentData`; jogosult célkészletsor, látható források és igények | Egyéni cím; Á/F (Á); cél, források, folyamatban lévő igények, megjegyzés | K: `pdf.replenishment` |
| Termékstatisztika | `/riportok/termekstatisztika.pdf` (`reports.product-statistics`) | `ProductAnalysisController::analysisData`, `ProductAnalytics`; mennyiségi elemzés, érték csak admin/manager | Egyéni cím; Á/F (Á); fő mutatók, érték, rangsor, hét forgalmi irány, ABC/részletei, részletes lista | K: `pdf.product-analysis` |
| ABC-elemzés | `/riportok/abc-elemzes.pdf` (`reports.product-abc`) | Azonos termékolvasó, `AbcClassification`; pénzügyi elemzési jogosultság | Egyéni cím; Á/F (Á); fizikai érték vagy külső kiadás aktuális áron; küszöbök, diagram, ABC- és termékrészletek | K: azonos terméksablon |
| Kategóriastatisztika | `/riportok/kategoriastatisztika.pdf` (`reports.category`) | `CategoryStatisticsListing`, `CategoryStatistics`, `CategoryAnalytics`; helyi/hálózati scope, helyi workernek globális hiány nélkül | Egyéni cím; Á/F (F); mutatók, összetétel, megoszlás, figyelmeztetések, minimumlista, részletek, tranzit | K: `pdf.category-statistics` |
| Raktári statisztika | `/warehouses/statistics.pdf` (`warehouses.statistics-pdf`) | `WarehouseStatistics`, `WarehouseStatisticsReport`, `StockDistribution`; vezetői/globális hatókör | Egyéni cím; Á/F (Á); mutatók, megoszlás, terhelés, raklap, készlet, számlálók, magyarázat | S: `pdf.warehouse-statistics` |
| Partnerstatisztika | `/riportok/partnerstatisztika.pdf` (`reports.partner-statistics`) | `PartnerAnalysisController::analysisData`, `PartnerAnalytics`, `PartnerCoverage`; admin/manager, helyi jogosult forgalom | Egyéni cím; Á/F (Á); mutatók, rangsorok, négy forgalmi irány, partner nélküli mennyiség, részletek | K: `pdf.partner-statistics` |
| Mozgásnapló | `/export-movements` (`export.movements`) | `MovementListing`; jogosult raktárak és személyesadat-projekció | Egyéni cím; Á/F (Á); raktár, hivatkozás, partner, végrehajtó, összesítő, aláírás | S: `pdf.movements` |
| Minősítési kimutatás | `/riportok/minosites.pdf` (`reports.quality`) | `ReturnQualityListing`; helyi operatív jogosultság (pick/receive), nem elegendő általános requester | Egyéni cím; Á/F (Á); döntésindoklás | K: `pdf.quality` |
| Igénykimutatás | `/riportok/igenyek.pdf` (`reports.intents`) | `TransferIntentPageController::reportRows`, `TransferIntentPolicy`; teljes jogosult szűrt halmaz | Egyéni cím; Á/F (F); igénymegjegyzések | K: `pdf.intents` |
| Kitárolási munkalap | `/riportok/kitarolas/{transferIntent}.pdf` (`reports.picking`) | `WarehouseTransferTaskService::status`; forrásraktári feladatjog | Egyéni cím; Á/F (Á); megjegyzési terület, aláírás; kötelező igény/feladat/forrásbontás | K: `pdf.picking` |
| Átvételi munkalap | `/riportok/atvetel/{shipment}/{stop}.pdf` (`reports.receiving`) | `ShipmentReceivingReader::show`; konkrét célmegálló joga | Egyéni cím; Á/F (Á); megjegyzési terület, aláírás; kötelező fuvar/megálló/tételek | K: `pdf.receiving` |
| Fuvaros betárolási munkalap | `/riportok/betarolas/{item}.pdf` (`reports.putaway`) | `ShipmentReceiptPutawayReader::show`; átvételi tétel célraktári joga | Egyéni cím; Á/F (Á); megjegyzési terület, aláírás; átvett/betárolt/hátralévő és célhelyek | K: `pdf.putaway` |
| Kézi betárolási változat | `/riportok/kezi-betarolas/{batch}.pdf` (`reports.manual-putaway`) | `ManualReceiptPutawayService::show`; kézi bevételezés célraktári joga | Azonos opciók; mozgásazonosító, nem fuvarazonosító | K: azonos betárolási sablon |
| Szállítmányjegyzék | `/riportok/szallitmany/{shipment}.pdf` (`reports.manifest`) | `ShipmentPlanningPolicy`, `ShipmentPlanningService::detail`, readiness/cargo; feladás után rögzített pillanatkép | Egyéni cím; Á/F (Á); megjegyzések, aláírás; kötelező fuvar, rakomány és állapot | K: `pdf.manifest` |
| Rakodási sorrendterv | `/shipments/{shipment}/loading-plan` (`shipments.pdf`) | `ShipmentPolicy::viewPlan`, `ShipmentLoadingPlanPdf::forShipment` | Fix fuvarszámot tartalmazó cím; Á/F (Á); útvonal, SKU, cím, megjegyzés, üres rakodási cella, aláírás | S: `pdf.loading-plan` |
| Régi átmozgatási dokumentum | `/transfers/{transfer}/pdf` (`export.transfer`) | `InventoryTransferPolicy::view`, konkrét rekord | Fix cím, azonosító; csak álló A4, nincs új beállítási felület | S: `pdf.transfer` |

## Közös UX és célzott változtatások

- A fejléc bal szélén **ugyanaz a DOM-gomb** kapcsolja a beállításokat, a cím előtt. Nincs második gomb az oldalsávon. Az `aria-expanded`, `aria-controls`, címke és tooltip a tényleges állapotot követi; kattintás/billentyű után a fókusz ugyanott marad.
- Az összecsukás csak `settingsOpen` értékét változtatja. Nem módosít exportopciót, nem hív `loadPreview`-t, nem cserél iframe-et, nem ad új URL-t. Mobilon magasság, asztalon szélesség szabadul fel. A natív PDF-olvasó saját belső nagyítási/újrarajzolási működését nem vezéreljük.
- A fejléc rácsos, hosszú cím ellipszissel rövidül; keskeny képernyőn a külön lap/letöltés/bezárás saját sorba kerül. A natív dialog fókuszcsapdája, Escape, visszafókuszálás és háttérgörgetés-zár megmaradt. A rejtett oldalsáv nem tabulálható.
- A beállítások rendje: cím (ahol támogatott), tájolás, fő tartalmi blokkok a hozzájuk tartozó gyermekopciókkal, visszaállítás, dokumentumspecifikus rövid súgó. A raktárstatisztikánál a fő mutatók és megoszlás megelőzik a kapacitásrészleteket.
- A `ReportPdfOptions::dependencies` maradt az elemző riportok közös függőségi leírása. A rejtett kliensválasztások megmaradnak, a szerver nem engedélyez tartalmat egy kikapcsolt szülő alapján. Csak gyerekkapcsolótól nem válik tartalmassá egy elemzés. A munkalap kötelező tartalma akkor is megmarad, ha minden opcionális mező kikapcsolt.
- A cím megjelenítéskor egyetlen szóközre normalizálja a tabulátorokat, sortöréseket és Unicode szóközöket; üresen a dokumentumtípust használja. A támogatott végpontok szerveroldali 120 karakteres korlátja megmaradt. A „0” cím korábban a rövid feltételes visszaesés miatt üresnek számított; az új ellenőrzés kizárólag az üres karakterláncot helyettesíti. A magyar cím a PDF metaadatába is bekerül. A fájlnév továbbra is fix, biztonságos típus/azonosító/dátum, nem a felhasználó által megadott útvonal.
- A termékriport fizikai készletértéke ugyanolyan összesítőkártya, mint a többi mutató. Hat kártya természetes 2 vagy 3 oszlopos rácsban fér el; páratlan számnál a legutolsó kitölti a sor hátralévő helyét. Tiltott értékadat helyén nincs kitalált nulla vagy pénzügyi kártya.
- A régi átmozgatási dokumentum ismétlődő belső nagy címét eltávolítottuk, és a metaadat címe a látható dokumentumtípushoz igazodott; a bizonylatszám, állapot, raktárak és aláírások megmaradtak.
- A termékriport bevezetőjéből kikerült az ismételt hatókör; a részletes lista szűrésének módszertani magyarázata a részletekhez került. Az ABC-, minimum-, tranzit-, készletátfedési és kapacitásfigyelmeztetések megmaradtak.
- Partnernél „Partnerhez rendelt mennyiség aránya” és „Könyvelési sorok / termékfajták” szerepel. A rangsor csak azonos nevű partnereknél ír számazonosítót, az alapul szolgáló stabil rendezés változatlan. A részletes rekordazonosítás megmaradt.
- A termék- és partnerforgalmi ábrákon valós `1/3. diagramszakasz` jelölés és a szakasz tényleges dátumtartománya szerepel. A nullás periódusok, közös skála, egység és teljes számtábla változatlan. A szakaszok száma az adatokból képződik.

## Megőrzött nyomtatási és biztonsági szabályok

A teljes szűrt eredmény exportálódik, nem csak az aktuális oldallap. A részletes hierarchikus kategóriasorok átfednek, ezért nem összeadandók; az úton lévő készlet nem helyi fizikai készlet, a foglalás nem önálló fizikai szelet. Az ABC aktuális árat használ, nem történeti beszerzési költséget vagy nyereséget. Ismeretlen érték nem nulla. Az elemzési halmaz és a részletes listaszükséglet külön marad.

A táblázatfejlécek ismétlődnek, a sorok és a címükhöz tartozó bevezetők együtt maradnak, ahol elférnek. Nem került be merev oldaltörés vagy általános betűkicsinyítés. A működő dokumentumspecifikus leltár-/szállítólevél-/rakodólap-elrendezéseket nem cseréltük egységes, de kevésbé használható sablonra. A hosszú elemzések tördelhetők.

A közös aláírásnál megmaradt a 65 mm cél-vonalszélesség (szűk cellában a rendelkezésre álló helyig, az örökölt háromaláírásos álló lapnál körülbelül 58,709 mm), 0,5 pt vonal, körülbelül 2,86 mm címketávolság és 13 mm előtte hagyott hely. Az üres számláló-, megjegyzési, átvételi és rakodási mezők kézzel kitölthetők. Az aláírások nem elektronikus vagy hitelesítő aláírások.

A szerveroldali scope, policy, személyes-/pénzügyiadat-projekció, vakleltári mennyiség- és árkizárás változatlan. Az export nem ír készletet, foglalást, rakományt vagy történetet. A HTML-rövidítés nem biztonsági határ. A már letöltött PDF utólag nem vonható vissza; ez a felülvizsgálat nem GDPR-tanúsítás.

## Ellenőrzési eredmények

| Végleges ellenőrzés | Eredmény |
| --- | --- |
| Teljes Laravel / SQLite | 1605 sikeres teszt, 21 431 assertion; nincs kihagyás |
| Érintett Playwright-specifikációk, egy futás, retry=0 | 255/255 sikeres, 36 fájl, egybefüggő futás, retry=0 (16,4 perc) |
| Izolált MySQL-lista- és PDF-regresszió | 570 sikeres teszt, 9591 assertion; saját adatbázis eltávolítva |
| Teljes kapcsolódó PDF-csomag, QA-kimenettel | 150 sikeres teszt, 4028 assertion |
| Meglévő üzleti konkurencia | 244 sikeres ellenőrzés |
| A/B/C jogosultsági konkurencia | 10 / 6 / 9 sikeres ellenőrzés |
| Készlet/PDF/partner-pillanatkép konkurencia | 9 sikeres ellenőrzés |
| Production build | Sikeres |
| git diff --check | Sikeres |

A PDF-csomag nem kizárólag sablonszöveget vizsgál: valódi HTTP-válaszból kapott PDF-bájtokat, szöveget, metaadatot, kötelező és tiltott adatokat, oldalméreteket, fejlécismétlést és aláírásgeometriát is ellenőriz. QA-kapcsolók mellett a kimeneti útvonalak és geometria miatt több assertion fut, mint ugyanazon 150 eset normál kimeneténél.

**141 végleges PDF-változat, 434 oldal** tartalmi ellenőrzése történt meg. Ezekben nincs nyers Blade-utasítás; a minden oldalra kiterjedő szövegkoordináta-vizsgálat nem talált a lap határán kívülre kerülő szöveget. Ez nem bizonyítja önmagában minden lehetséges adatkombináció tökéletes tördelését.

Vizuálisan **29 változat 32 oldalát** vizsgáltuk, továbbá négy szürkeárnyalatos mintát. A minták valamennyi jelenlegi dokumentumcsaládot, a kézi/fuvaros munkalapokat, normál/vakleltárt, álló/fekvő riportokat, hosszú neveket, folytatódó fejlécet, nagy értékeket, ABC-ábrát, hosszú idősort és a kézi aláírásokat is lefedik. Nem állítjuk, hogy mind a 434 oldalt egyenként vizuálisan átnéztük. A javított kettős cím után a régi dokumentumot újra rendereltük és megtekintettük. Általános betűkicsinyítést vagy adatcsonkítást igénylő tördelési hibát a mintákon nem találtunk.

Az új böngészős regresszió külön méri a kapcsoló DOM-azonosságát és pozícióját, az iframe azonosságát/URL-jét, a változatlan opciókat, a kapcsolás alatti nulla új PDF-kérést, a ténylegesen megnőtt előnézeti területet, fókuszt, rejtett panel tabulálását és fejlécütközés hiányát. Szélességek: 320, 375, 768, 1024, 1280, 1440, 1920 px; külön érintéses, alacsony és nagyított nézet. A többi érintett regresszió a korábbi betöltési/lejárati/újrapróbálási szerződést is ellenőrzi.

A kezdeti próbafutások nem végleges sikerként szerepelnek: az új metaadatteszt Windows CRLF-sorvégét és a partnerteszt mozgásánál tévesen szűk dátumtartományt javítottuk. Két régi rakodólista- és egy raktári teszt a kivezetett oldalsávgombot kereste; ezeket az új közös fejlécvezérlőhöz igazítottuk, a méret-/fókusz-/opcióelvárásokat megtartva. Az első egybefüggő 36 fájlos futás 254 sikeres és 1 hibás esetet adott: egy további régi rakodólista-teszt megnyitáskor még a korábbi első DOM-vezérlő, a Bezárás gomb fókuszát várta. Az új első vezérlő a fejléc beállításkapcsolója; ezt pontos elvárásként rögzítettük. A célzott 19 esetes újrafuttatás sikeres volt. Nem került be retry vagy lazább timeout. A korábbi részfutás helyett az összes érintett 36 fájl külön, egybefüggő végleges futást kapott.

## Korlátok és következő lépés

- A Dompdf egyetlen oldalnál magasabb táblázatcellát nem tud tetszőlegesen feldarabolni. A szélsőségesen hosszú szabad szövegek és hatalmas riportok esetén továbbra is érvényes a szinkron renderelés memória/időkorlátja; nem vezettünk be csonkítást, queue-t vagy új exportmotort.
- A beágyazott PDF-olvasó belső fókusza, eszköztára és megjelenítése böngészőfüggő; külön lap és közvetlen letöltés megmaradt.
- A korábbi munkamenet-/átirányítási incidens továbbra sem reprodukált és nem igazoltan javított. A meglévő regressziós ellenőrzések futása nem bizonyítja az eredeti incidens megszűnését. Nem változott APP_URL, hitelesítési vagy sessionkonfiguráció.
- Nincs új PDF-típus, migráció, csomag, üzleti könyvelési változás vagy helyi adatbázis-reset. A 9/D.5.5 teljes alkalmazásszintű záróellenőrzés megkezdhető, de külön feladat marad; ebben a fázisban nem indítottuk el. A 255 esetes böngészős eredmény az összes érintett 36 fájlra vonatkozik, nem a teljes alkalmazás minden Playwright-specifikációjára.


## Érintett fájlok ebben a fázisban

A felsorolás a 9/D.5.4 eleji munkafájl-állapothoz képest értendő, nem a sok korábbi, még nem commitolt fázis teljes Git-diffje.

- `app/Support/PdfPresentation.php`
- `app/Support/WarehouseStatisticsPdfOptions.php`
- `docs/pdf-es-riportok.md`
- `resources/js/components/pdf-preview.js`
- `resources/views/components/pdf-preview.blade.php`
- `resources/views/pdf/transfer.blade.php`
- `tests/Browser/shipments.spec.js`
- `tests/Browser/warehouse-pdf.spec.js`
- `tests/Feature/ExportPdfTest.php`
- `docs/pdf-riportok-egysegesitese.md`
- `resources/views/pdf/partner-statistics.blade.php`
- `resources/views/pdf/product-analysis.blade.php`
- `resources/views/pdf/product-flow.blade.php`
- `tests/Browser/pdf-preview-layout.spec.js`
- `tests/Feature/PartnerAnalysisPdfTest.php`
- `tests/Feature/ProductAnalysisPdfTest.php`

## Futtatási parancsok

PowerShell, a projekt gyökeréből. A PHPUnit a `phpunit.xml` szerinti elkülönített, memóriabeli SQLite-adatbázist használja. Minden párhuzamos PHP-teszthez külön `VIEW_COMPILED_PATH` tartozott; a MySQL- és böngészős futtatók saját, ellenőrzött tesztadatbázist hoznak létre és távolítanak el. A helyi Laragon üzleti adatbázison nem futott reset, seed vagy migráció.

```powershell
$env:VIEW_COMPILED_PATH = Join-Path (Get-Location) 'storage/framework/testing/9d54-views-laravel-complete'
New-Item -ItemType Directory -Force $env:VIEW_COMPILED_PATH | Out-Null
php vendor/phpunit/phpunit/phpunit --colors=never --log-junit storage/framework/testing/9d54-laravel-complete.xml

# Önálló futásoknál külön VIEW_COMPILED_PATH mappákkal:
php tests/Concurrency/listings.php
php tests/Concurrency/run.php
php tests/Concurrency/business-writes.php
php tests/Concurrency/business-reads.php
php tests/Concurrency/leadership-catalog.php
php tests/Concurrency/metrics.php

php vendor/phpunit/phpunit/phpunit --colors=never --filter 'PartnerAnalysisPdfTest|ProductAnalysisPdfTest|StockAnalysisPdfTest|PdfSignatureLayoutTest|PdfPrintLayoutTest|ExportPdfTest|ReportPdfTest|WorksheetPdfTest|PdfConfigurationTest|WarehouseInventoryPdfTest|LoadingPlanPdfOptionsTest|ShipmentIntentLoadingPdfTest|NavigationPdfPresentationTest'

npm run build
git diff --check
```

Az egybefüggő böngészős futás 36 fájlja:

```powershell
$env:INVENTORY_BROWSER_PORT = '8049'
$pdfSpecs = @(
    'tests/Browser/stock-analysis-pdf.spec.js',
    'tests/Browser/stock-analysis.spec.js',
    'tests/Browser/pdf-reports.spec.js',
    'tests/Browser/module-navigation-pdf.spec.js',
    'tests/Browser/category-statistics.spec.js',
    'tests/Browser/stock-views.spec.js',
    'tests/Browser/shipments.spec.js',
    'tests/Browser/manual-receipt.spec.js',
    'tests/Browser/warehouse-picking-pages.spec.js',
    'tests/Browser/warehouse-receiving-putaway.spec.js',
    'tests/Browser/quality-queue.spec.js',
    'tests/Browser/transfer-intents.spec.js',
    'tests/Browser/business-read-authorization.spec.js',
    'tests/Browser/leadership-catalog.spec.js',
    'tests/Browser/role-overview.spec.js',
    'tests/Browser/user-module-polish.spec.js',
    'tests/Browser/user-module-usability.spec.js',
    'tests/Browser/topbar-geometry.spec.js',
    'tests/Browser/product-analysis-pdf.spec.js',
    'tests/Browser/product-analysis.spec.js',
    'tests/Browser/auth-session.spec.js',
    'tests/Browser/user-access.spec.js',
    'tests/Browser/business-write-authorization.spec.js',
    'tests/Browser/access-overview.spec.js',
    'tests/Browser/session-restoration.spec.js',
    'tests/Browser/partner-analysis.spec.js',
    'tests/Browser/partner-analysis-pdf.spec.js',
    'tests/Browser/pdf-preview-layout.spec.js',
    'tests/Browser/dashboard-replenishment.spec.js',
    'tests/Browser/listing-views.spec.js',
    'tests/Browser/movement-returns.spec.js',
    'tests/Browser/partner-movements.spec.js',
    'tests/Browser/shipment-dispatch-workspace.spec.js',
    'tests/Browser/warehouse-pdf.spec.js',
    'tests/Browser/warehouse-statistics.spec.js',
    'tests/Browser/warehouse-workspace-ux.spec.js'
)
npm run test:browser -- --trace off --retries 0 --output storage/framework/testing/9d54-browser-complete-output @pdfSpecs
```

A PDF-nyomtatási vizsgálathoz használt tesztkapcsolók: `INVENTORY_PRODUCT_PDF_QA=1`, `INVENTORY_PARTNER_PDF_QA=1`, `INVENTORY_STOCK_PDF_QA=1`, `INVENTORY_PDF_QA_DIR=pdf-qa-9c31-review`. Csak az elkülönített tesztek mellett használtuk őket. Az ideiglenes PDF-ek/renderképek nem átadandó fájlok.


## Záróállapot

Az ideiglenes QA-PDF-eket, renderképeket, a futásban keletkezett automatikus tesztképeket és a saját tesztcache-/kimeneti mappákat eltávolítottuk. Nincs képernyőkép- vagy ZIP-csomag. Az ellenőrzés naplói és számlálói kizárólag a Git által figyelmen kívül hagyott tesztmappában maradtak.

A fázis eleji munkafájl-állapottal összevetve a felsorolt 16 fájl változott; a korábbi módosítások megmaradtak. Nem változott konfiguráció, `.env`, migráció vagy üzleti adat. Az ág `feature/pdf-riportok-velegesitese`, HEAD: `170525e294ae34f4da97f80e68dad1a92bf5f5f8`; nem történt commit, push, merge vagy ágváltás.
