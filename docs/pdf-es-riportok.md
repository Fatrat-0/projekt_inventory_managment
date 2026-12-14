# PDF-exportok és raktári riportok – 9/C.3

> Az egész PDF-fejlesztési ág aktuális integrációs zárójelentése: [9/D.5.5 – teljes alkalmazásszintű ellenőrzés](9-d-5-zaroellenorzes.md). A korábbi fejezetek futási számai történetiek.

> Aktuális 9/D.5.4 PDF-leltár és közös UX: [21 végpont, 20 dokumentumcsalád, 19 belépő sablon; ellenőrzések és korlátok](pdf-riportok-egysegesitese.md). Az alábbi korábbi mátrix és fáziseredmények történetiek.

> 9/D.5.1: három új készlet-/hiány-/utánpótlási PDF és a meglévő közös előnézet: [üzleti rendeltetés, jogosultságok és ellenőrzések](keszletstatisztika-es-utanpotlas-pdf.md).

> 2026. december 10-i záróellenőrzés: [9/D.4.9 – integrációs audit](9-d-4-zaroellenorzes.md). A korábbi fázisok mátrixai és futási eredményei történeti bizonyítékok; az aktuális hatókört és korlátokat a zárójelentés rögzíti.

## Elérhető dokumentumok

Minden dokumentum hitelesített, olvasási célú GET-végpont. A `preview=1` beágyazható PDF-et, nélküle ugyanazokból az adatokból letölthető mellékletet ad. Az adatállapot minden kéréskor frissen készül; két kérés közötti üzleti változás új pillanatképet eredményez.

| Dokumentum | Felületi elérés | Végpont / útvonalnév | Rendeltetés |
| --- | --- | --- | --- |
| Termékleltárív | Termékek fejléc → PDF-leltárív | `/export-inventory`, `export.inventory` | A szűrt termékek jogosult raktárkörből összesített fizikai készletének megszámlálása. |
| Egy raktár leltáríve | Raktár adatlap → PDF-leltárív | `/warehouses/{warehouse}/inventory.pdf`, `warehouses.inventory-pdf` | Kizárólag az adott raktár szűrt készletsorai, nulla mennyiségű sorokkal is. |
| Készletkimutatás | Készlet fejléc → Készletkimutatás PDF | `/riportok/keszlet.pdf`, `reports.stock` | Fizikai, közvetlenül kiadható, kitárolható, elkülönített készlet, helyi minimum és állapot; nem számlálólap. |
| Kategóriastatisztika | Kategóriák → Statisztika → Statisztika PDF | `/riportok/kategoriastatisztika.pdf`, `reports.category` | Elemzési mutatók, diagramok, minimumteljesülés és részletes kategóriaelemzés. |
| Raktári statisztika | Raktárak → Statisztika → Statisztika PDF | `/warehouses/statistics.pdf`, `warehouses.statistics-pdf` | Készletmutatók, készletmegoszlás, tárolási és kapacitásbontás, lefedettség, korlátozások. |
| Mozgásnapló | Készletmozgások → Napló (PDF) | `/export-movements`, `export.movements` | Szűrt készletkönyvelési események, bizonylatok és opcionális partner/végrehajtó. |
| Minősítési kimutatás | Minősítés fejléc → Minősítési PDF | `/riportok/minosites.pdf`, `reports.quality` | Eredeti elkülönített, elbírált és hátralévő mennyiség, valóban rögzített felszabadítás/selejtezés és opcionális indoklás. |
| Igénykimutatás | Átmozgatási igények fejléc → Igénykimutatás PDF | `/riportok/igenyek.pdf`, `reports.intents` | A teljes jogosult, szűrt és rendezett igényhalmaz. |
| Kitárolási munkalap | Konkrét kitárolási feladat → Munkalap PDF | `/riportok/kitarolas/{transferIntent}.pdf`, `reports.picking` | Kért, kitárolt, hátralévő és aktívan összekészített mennyiség, végrehajtott forrásbontás. A `task` paraméterrel az adott igény korábbi feladata is kiválasztható. |
| Átvételi munkalap | Konkrét fuvarmegálló átvétele → Munkalap PDF | `/riportok/atvetel/{shipment}/{stop}.pdf`, `reports.receiving` | Csak a jogosult célmegálló: feladott, átvett és még átvehető tételek, üres tényleges átvételi mező. |
| Fuvaros betárolási munkalap | Konkrét fuvaros betárolás → Munkalap PDF | `/riportok/betarolas/{item}.pdf`, `reports.putaway` | Átvett, betárolt és még betárolandó mennyiség, végrehajtott célrekeszek. |
| Kézi betárolási munkalap | Konkrét kézi bevételezés betárolása → Munkalap PDF | `/riportok/kezi-betarolas/{batch}.pdf`, `reports.manual-putaway` | Ugyanaz a munkalap kézi bevételezéshez, a mozgás azonosítójával. |
| Szállítmányjegyzék | Konkrét 2.0-s fuvar adatlapja → Szállítmányjegyzék PDF | `/riportok/szallitmany/{shipment}.pdf`, `reports.manifest` | Megállósorrend, termékek, rakomány, járműkapacitás, tervezett/tényleges indulás, előkészítés és átvételi állapot. |
| Rakodási sorrendterv | Meglévő fuvaradatlap → Rakodólista | `/shipments/{shipment}/loading-plan`, `shipments.pdf` | A megállók fordított felrakodási sorrendje; a meglévő beállítások megmaradtak. |
| Korábbi átmozgatás dokumentuma | Meglévő egyedi átmozgatási művelet | `/transfers/{transfer}/pdf`, `export.transfer` | A régebbi konkrét átmozgatás bizonylata, a meglévő megtekintési jogosultsággal. |

A szállítmányjegyzék belső munkadokumentum, nem hivatalos fuvarlevél vagy jogszabály szerinti bizonylat. A tervezetet, feladott, részben átvett, teljesített és visszavont állapotot külön jelöli. Feladás után a név-, útvonal-, jármű- és rakományadatokhoz a feladáskor elmentett pillanatképet használja; a jelenlegi átvételi mennyiségek a tranzittételekből származnak. Hiányzó tömeg vagy raklapigény nem válik nullává.

## Közös beállítások és megjelenítés

Az új riportok és a meglévő termékleltárív/mozgásnapló ugyanazt a `components/pdf-preview.blade.php` és `resources/js/components/pdf-preview.js` előnézetet használják, mint a raktári leltárív, statisztika és rakodólista. A termékleltárív és a mozgásnapló korábbi, másolt beállítóablaka kivezetésre került; az összes korábbi kapcsoló megmaradt.

- Natív párbeszédablak, fókusz-visszaadás, Escape, mobilon görgethető és összecsukható beállítások.
- Dokumentumikonos másodlagos gomb az oldalfejlécben vagy a konkrét adatlap műveletei között.
- A4 álló/fekvő tájolás; az új elemző kimutatások alapértelmezésben fekvők.
- Az új riportoknál, a termékleltárívnél, mozgásnaplónál és raktári statisztikánál opcionális, legfeljebb 120 karakteres egyéni cím.
- Készletkimutatás: kategória, összesítő és fizikai készletérték kapcsolható.
- Kategóriariport: a fő mutatók, fizikai készletösszetétel, készletmegoszlás, figyelmeztetések, teljes minimumlista és részletes elemzés külön kapcsolható. A teljes minimumlista és a részletes úton lévő készlet alapértelmezésben kikapcsolt. A készletmegoszlás mutatója és csoportosítása csak a blokk bekapcsolásakor, az úton lévő készlet kapcsolója csak a részletes elemzés mellett látszik; a rejtett választások megmaradnak. A képernyős diagram kiválasztását is átveszi.
- Raktári statisztika: készletmutatók, raktári megoszlás, terhelési, raklap- és készletdiagram, számlálók, magyarázat kapcsolható. Biztonsági állapotok és az adatlefedettség a megjelenített kapacitásblokkból nem rejthetők el a magyarázatkapcsolóval.
- Munkalapok: megjegyzési terület és üres aláírások kapcsolhatók. Igénykimutatás/minősítés: a megjegyzések/indoklások kapcsolhatók. A kötelező művelet-, termék- és mennyiségadatok mindig megmaradnak.
- A meglévő leltárív-, vakleltár- és rakodólista-beállítások megmaradtak. Vakleltárban a számolt mennyiség oszlopa kötelező, az árak és számított értékek nem jelennek meg.

Az előnézet nem töltődik be zárt ablakban; a beállításváltás késleltetett, a korábbi iframe megszűnik. Betöltésjelzés, a beolvasható HTML-hibaválaszok felismerése, 60 másodperces várakozási jelzés, újrapróbálás, külön lap és közvetlen letöltés áll rendelkezésre. A natív PDF-olvasó belső dokumentuma böngészőtől függően nem vizsgálható, ilyenkor a külön lap/letöltés a tartalék lehetőség. Ismételt megnyitás nem hoz létre további párbeszédablakot; a késleltetett visszahívások záráskor/új kéréskor érvényüket vesztik.

A PDF-opciók saját Alpine-állapotot kapnak, nem írják a táblázat/kártya oszloppreferenciáit. A normál listák oszlopválasztójának helye és működése változatlan.

A közös `pdf/layout`, `shared-header`, `shared-style`, `signatures`, `chart` és `distribution` sablonok helyi DejaVu Sans betűtípust, magyar ékezeteket, ismétlődő táblázatfejlécet, oldalszámot és készítési időpontot biztosítanak. A szöveges értékek és állapotok fekete-fehér nyomtatásban is értelmezhetők. A konfiguráció nem tartalmaz külön szervezeti törzsadatot: nem került be kitalált cégnév vagy logó, illetve új szervezeti konfiguráció.

## Adatok, szűrések és számítások

- A PDF-ek nem az aktuális lapozó oldalát exportálják: a teljes szűrt halmazt kérik le a meglévő listázókból.
- `StockListing`: fizikai P, közvetlenül kiadható D, kitárolható F, elkülönített Q és helyi minimum. A minimumjelzés F-hez viszonyít, nem D-hez.
- `ProductListing` és `WarehouseStockListing`: a leltáríven a megszámlálandó mennyiség fizikai készlet. A termékoldali raktárszűrés a termékek körét szűkíti; az exportált mennyiség továbbra is az összes raktár összege. Ez a dokumentumon kötelező hatókörszövegként szerepel.
- `CategoryStatisticsListing`, `CategoryStatistics` és `CategoryAnalytics`: a fő elemzés raktár/kategóriaág hatóköre elkülönül a részletes kereséstől, részletes kategória- és állapotszűréstől. A részletes PDF a teljes `outline` vagy `allRows` halmazt használja, nem a paginator aktuális elemeit.
- A kategóriaág részletes szülő- és gyermeksorai átfednek: a dokumentum nem adja össze ezeket. Az elemzési fő mutató a közvetlen kategóriamennyiségeket egyszer számolja. A részletes összegzés a találatok részfáinak uniója. A hiányok nem közös, összeadható hálózati hiánymennyiségek.
- A kategóriaág minimuma raktárszűréskor is globális; az ismeretlen részfamutató és a hibás körkörös hierarchia külön jelzést kap.
- `StockDistribution`, `StockStatisticsCharts` és `StatisticsPresentation`: a PDF ugyanazt az összetételt, százalékot és kapacitásállapotot használja, mint a képernyő. A megoszlás minden csoportot tartalmaz, nem csak a görgethető rész látható elemeit.
- A foglalás nem önálló fizikai készletszelet. Az összekészített és betárolásra váró áru fizikai készlet; a ténylegesen úton lévő áru nem az.
- A készletérték `StockValue` pontos decimális számítása: fizikai mennyiség × jelenlegi egységár. Nem történeti bekerülési vagy számviteli érték.
- `WarehouseStatistics` és `WarehouseStatisticsReport`: az alap kapacitásszámítás nem változott. A PDF a képernyőhöz hasonlóan jelzi az ismeretlen/részleges lefedettséget, korlátozást és a 100% feletti túlterhelést. Más raktár szabad helye nem rejti el a helyi túlterhelést; ilyenkor nincs normál állapotot sugalló gyűrű.
- A mozgásnapló IN/OUT összegzése könyvelési irányokat jelent. A belső fuvaros feladás/átvétel külön is megjelenik; a riport nem nevezi ezeket külső beszerzésnek/értékesítésnek.
- Az igénykimutatás a képernyővel közös szűrési, rendezési és `visibleTo()` jogosultsági lekérdezést használja; a PDF szigorúan validálja a paramétereket.

Minden összetett dokumentum az `InventoryReadSnapshot` egyszeri olvasási pillanatképében gyűjti az adatokat, beleértve a kapcsolódó modelleket és összesítőket. Az SQL-tranzakció a `Pdf::loadView()` előtt véget ér. A PDF-renderelés nem tartja nyitva a jelentés olvasási tranzakcióját, és nem indít üzleti írási műveletet.

A konkrét munkalapok adatforrásai: `WarehouseTransferTaskService::status`, `ShipmentReceivingReader::show`, `ShipmentReceiptPutawayReader::show`, `ManualReceiptBatch::state` és a végrehajtott betárolási események. A munkalap nem kér le Smart Putaway-ajánlást és nem foglal célhelyet. A kitárolási forrásbontás végrehajtott történet; a betárolási célhelyek szintén történeti műveletek, nem feltétlenül a jelenlegi rekeszkészlet állapotai.

## Jogosultság és adatvédelem

- A belépés, az aktív fiók, a munkamenet-verzió és a kötelező első jelszócsere közös middleware-ellenőrzése minden exportnál érvényes.
- Készlet, termékleltár és mozgásnapló: a képernyős listával közös helyi olvasási hatókör, workernek ár- és értékadat nélkül. Minősítés: külön operatív (pick vagy receive) jogosultságú raktárak; a puszta requester tagság nem elegendő.
- Raktári leltár és helyi statisztika: saját tagsági raktár; admin minden raktár. Részletes kategóriastatisztika: workernek csak helyi supervise raktárak, pénzügyi adatok nélkül. Manager hálózati összesítése nem enged idegen raktári lefúrást.
- Igénykimutatás: csak a `TransferIntentPolicy::visibleTo()` által látható igények. Egy átadott idegen raktárazonosítóból nem kérjük le jogosulatlanul a raktár nevét.
- Kitárolás: `viewPickingTask`; a `task` azonosítónak az adott igényhez kell tartoznia.
- Átvétel: az adott fuvarhoz tartozó célmegálló és `receiveStop` ellenőrzés.
- Kézi/fuvaros betárolás: a meglévő célraktári betárolási jogosultság. A visszavont tagságot a következő PDF-kérés ismét ellenőrzi.
- Szállítmányjegyzék és rakodólista: `viewPlan`. A csak célraktári átvevő nem kap teljes fuvarjegyzéket, a saját megállójához használhat munkalapot.
- Az előnézet és letöltés `private, no-store` védelmet kap. A PDF-beállítások és címek validáltak, a feliratok és szabad szövegek Blade-escape-en mennek át.
- Vakleltárban nincsenek fizikai mennyiségek, pénzértékek vagy mennyiségi összesítők. A mennyiséget eláruló készletállapot-szűrő felirata rejtett; a szűrt/részleges hatókör viszont továbbra is egyértelmű.
- Elrejtett végrehajtó/partner nem kerül vissza a mozgásnapló szűrő-összesítőjéből. Felhasználói, partner- és járműtörzslistához nem készült általános PDF-export.

## Technika, ellenőrzés és korlátok

Maradt a meglévő `barryvdh/laravel-dompdf` infrastruktúra. Nem került be új Composer/npm függőség, migráció vagy külső képszolgáltatás. A gyűrűk helyben előállított SVG-k; a sávok szerveroldali HTML/CSS-elemek. A PDF nem igényli a böngésző JavaScript-kódjának utólagos lefutását. A tényleges értékek és arányok szövegesen is szerepelnek. Nulla/nehezen meghatározható eloszlás és kis pozitív százalék nem kap félrevezető normál diagramot vagy kitalált nullát.

Az új `ReportPdfTest` és `WorksheetPdfTest` a valódi PDF-bájtsorozatot és a belőle kinyert szöveget ellenőrzi. A szövegkinyeréshez fejlesztési/CI-környezetben Poppler vagy Xpdf `pdftotext` szükséges; a termelési exportnak erre nincs szüksége. A köztes teszt-PDF-ek automatikusan törlődnek. Ellenőrzött többek között a lapozástól független export, a többoldalas ismétlődő fejléc, a magyar ékezet, a tájolás, a pontos készletérték, az előnézet/letöltés tartalmi azonossága, a vakleltár, a foglalás/összekészítés/betárolási védelem, a részleges átvétel, az ismeretlen adatok, a hibás hierarchia, a korlátozott/túlterhelt kapacitás és a készlet/feladatállapot változatlansága.

A böngészős tesztek a konfigurációt, közös leltárívet/mozgásnaplót, diagramválasztás átvételét, konkrét munkalapokat, hibát és újrapróbálást, ismételt megnyitást, fókuszt és mobilos helyhasználatot ellenőrzik. Egy korábbi súgótesztet pontosítottunk: eltérő szélességű adatoknál a maximális vízszintes görgetés nem mindig takarja ki ugyanazt a fejlécet; a teszt most a ténylegesen takarást okozó szélre görget, és továbbra is megköveteli a súgó bezárását.

### A 9/C.3 ellenőrzési eredményei

- Érintett Laravel-regressziók: **139 sikeres teszt, 1736 állítás**.
- Izolált MySQL-listázási és riportregressziók (`php tests/Concurrency/listings.php`): **283 sikeres teszt, 2622 állítás**; a külön tesztadatbázis törölve.
- Végleges, együttes Playwright-regresszió: **38/38 sikeres teszt**; a kiválasztott készlet: `pdf-reports`, `warehouse-pdf`, `warehouse-statistics`, `partner-movements`, `category-statistics`, `context-help`.
- Production build és `git diff --check`: sikeres.

Képernyőkép, PNG és ZIP nem készült. A PDF-eket tartalmi és szerkezeti ellenőrzéssel vizsgáltuk; rasterizált vizuális nyomdai ellenőrzés nem történt. A teljes alkalmazás Laravel-, Playwright- és MySQL-konkurenciacsomagja a 9/C.4 feladata, nem ennek a futásnak az eredménye.

Nagyon nagy eredményhalmaznál a szinkron Dompdf-renderelés memória- és időigénye korlát marad; nincs csendes sorlevágás. A natív beágyazott PDF-nézet böngészőfüggő. Az exportok nem archivált, változtathatatlan dokumentumtárat jelentenek. Általános vezérlőpult-exportot nem készítettünk; ez opcionális későbbi feladat.

A helyi Laragon-adatbázist nem módosítottuk. Nincs migrációs vagy konfigurációs teendő. A frontend-változásokhoz a szokásos `npm run build` szükséges. A korábbi 9/C.1–9/C.2.2 munkafájlok megmaradtak; az ág és a HEAD nem változott, commit/push/merge nem történt.

## Érintett komponensek ebben a fázisban

- Backend: `app/Http/Controllers/ExportController.php`, `ReportPdfController.php`, `ShipmentController.php`, `TransferIntentPageController.php`; `app/Queries/CategoryStatisticsListing.php` teljes találati gyűjteménye; `routes/web.php`.
- Beállítások és válasz: `app/Support/ReportPdfOptions.php`, `PdfDocument.php`, `WarehouseStatisticsPdfOptions.php`, `InventoryHelp.php`.
- Közös előnézet: `resources/js/components/pdf-preview.js`, `resources/views/components/pdf-preview.blade.php`, `report-pdf.blade.php`; a képernyős diagram kiválasztási eseménye a `stock-distribution.blade.php` komponensben.
- PDF-sablonok a `resources/views/pdf` alatt: `layout`, `shared-header`, `shared-style`, `signatures`, `chart`, `distribution`, `stock`, `category-statistics`, `intents`, `quality`, `picking`, `receiving`, `putaway`, `manifest`; meglévő `inventory`, `warehouse-inventory`, `warehouse-statistics`, `movements`, `loading-plan`, `transfer` sablonok.
- Elérési gombok: termék-, készlet-, minősítési és igénylista; kategória- és raktári statisztika; kitárolási, átvételi, betárolási feladat és fuvar adatlapja. A `resources/views/movements/pdf-options.blade.php` a közös előnézetet használja.
- Tesztek: `tests/Feature/ReportPdfTest.php`, `WorksheetPdfTest.php`, `tests/Browser/pdf-reports.spec.js`; a közös előnézethez igazított `partner-movements.spec.js`, a tényleges takarást ellenőrző `context-help.spec.js`, valamint `tests/Concurrency/listings.php` riportteszt-kiegészítése.


## 9/C.3.1 – Vizuális és nyomtatási finomítások

A korábbi 9/C.3 eredményei fent az akkori futást dokumentálják. Az alábbi ellenőrzés már a tényleges PDF-oldalak helyi, Poppler-alapú raszterizálását és megtekintését is tartalmazza. Új dokumentumtípus, függőség, migráció vagy készletszámítás nem került be.

### Javított megjelenítés és tördelés

- Kompakt közös fejléc, visszafogott szegélyek, világos mutatókártyák: álló tájolásban két, fekvőben három oszlop. A hosszú egyéni cím törhet, alatta az eredeti dokumentumtípus megmarad. A HTML/PDF metaadat címe és a rövidített lábléc ugyanazt a megadott címet használja.
- A gyűrű és az értékeket, százalékokat, azonos színeket tartalmazó jelmagyarázat egymás mellett és együtt marad. A középső érték a már létező helyi SVG-be kerül; a hosszú szám a kör belsejéhez igazított betűméretet kap, pontos értéke a jelmagyarázatban is szerepel. Az abszolút HTML-pozicionálás Dompdf alatt hibás függőleges eltolást okozott, ezért nem használjuk.
- A raktári terhelési és raklapkapacitás fekvő tájolásban egymás mellett jelenhet meg. A részleges lefedettség, ismeretlen szabad kapacitás, helyi túlterhelés és korlátozás kötelező szövege megmarad; túlterheléshez nem készül normál állapotot sugalló gyűrű.
- A megoszlási sávok visszafogott indigószínűek. Minden csoport szerepel, a közös skála az összes exportált csoport legnagyobb értéke. Az adatforrás meglévő sorrendjét tartjuk meg, nem rendezünk újra a PDF kedvéért. A technikai belső azonosító és a redundáns névismétlés eltűnt, a valódi szülőútvonal megmarad. A diagram címe, mutatója, csoportosítása és skálamagyarázata a folytatáson ismétlődik.
- A figyelmeztető lista a minimum alatti, ismeretlen vagy hiányos leszármazottal rendelkező kategóriákat tartalmazza: globális kitárolható készlet/minimum, hiány, százalék, szöveges állapot. Az átfedő ágak hiányát nem összegezzük. A teljes minimumlista külön kérhető.
- A részletes kategóriatáblázat névoszlopa szélesebb; a kategórianév és a szülőútvonal együtt a teljes hierarchikus helyet azonosítja. Álló nézetben a fizikai, kitárolható és opcionális úton lévő érték egy közös, feliratozott készletoszlopban szerepel, jelentésváltozás nélkül. Fekvő nézetben külön oszlopok maradnak. A termékfajták darabszámának rövid fejléce „Fajták”. A nulla hiányos-leszármazott jelzés nem ismétlődik; a pozitív/ismeretlen állapot megmarad.
- Dompdf alatt a több oszlopot átfogó, többsoros fejléc nem érvényesítette megbízhatóan az oszlopszélességeket, egy folytatóoldalon pedig a teteje levágódott. A végleges kategóriatáblák egyszerű, egysoros oszlopfejlécet használnak; a szakaszcím és szűrőösszegzés külön, az első sorhoz kötött bevezető. Ez megőrzi a szélességeket, és a folytatáson az oszlopfejléc ismétlődik. A hosszú táblát nem tartjuk egyetlen blokkban.
- A vizuális szélsőeset-vizsgálat egyetlen, ismeretlen értékű diagramsornál külön oldalra szakadó címet talált. A `report-table` fejlécsorain a `page-break-after: avoid` együtt tartja a címet az első adatsorral, miközben a teljes hosszú táblázat szabadon törhet. A valódi raktári PDF-esetet és a többoldalas megoszlást automatizált teszt védi.
- A készletkimutatás oszlopszélességei a hosszú termék- és raktárnevekhez igazodnak. A működő munkalapok kitöltési és aláírási helyeit nem zsugorítottuk össze.

### Minimum és konfiguráció

A minimummezőben `NULL` → **Nincs beállítva**, beállított nulla → **0 db**. A készlet vagy minimumteljesülés ismeretlensége továbbra is **Nem állapítható meg**. Az állapotfeliratok a képernyővel közös kategóriaállapotokat használják; a be nem állított minimum állapotneve „Nincs minimum”.

A kategóriariport külön kapcsolói: `show_summary`, `show_composition`, `show_distribution`, `show_alerts`, `show_minimums`, `show_details`, `show_transit`. A korábbi `show_charts` URL-paraméter kompatibilitásként a két diagramkapcsolóra fordul, ha az új értékek nincsenek külön megadva. Az új kezelőfelület ezt a régi kapcsolót már nem küldi.

A kategória- és raktári statisztikában legalább egy valódi tartalmi blokk kötelező, kliens- és szerveroldalon is. A részletes tranzitoszlop vagy magyarázat önmagában nem tartalom. Üres választáskor nincs iframe-kérés vagy letöltési hivatkozás; a felület megmondja, mit kell bekapcsolni, a közvetlen hibás kérés 422-es validációs választ kap. A rejtett függő opciók nem jelenítik meg a kikapcsolt szülőblokkot. Az előnézet saját állapota továbbra sem írja a listák mezőpreferenciáit.

### Leltár hatóköre

Valódi PDF-ből is ellenőrizve: a termékoldali raktárszűrés a termékhalmazt szűkíti, de a leltáríven a kiválasztott termékek jogosult raktárkörből összesített fizikai készlete szerepel. Adminnál ez minden raktár; más fióknál csak a saját tagsági raktárak. A próbában az egyik raktár 100 és a másik 23 darabja **123 db**-ként került a termékleltárra; az önálló helyi leltár **100 db**-ot tartalmazott.

A konfiguráció ezért már megnyitáskor kimondja: **Leltár hatóköre: jogosult raktárak.** Raktárszűréskor az arra jogosult adminisztrátor/raktárvezető külön hivatkozással érheti el az adott raktár meglévő leltár-előnézetét. Ez a raktár saját teljes helyi listája és saját szűrői, nem a termékoldal szűrőinek csendes átértelmezése. Csak az olvasásra jogosult raktár hivatkozása jelenik meg. A vakleltár mennyiség- és árrejtése változatlan.

### Ellenőrzési módszer és korlátok

A `PdfConfigurationTest` az opciókombinációkat, valódi PDF-ből kiolvasott tartalmat, előnézet/letöltés egyezését, NULL/0/ismeretlen minimumot, jogosultságot és hatókört ellenőrzi. A `PdfPrintLayoutTest` a 15 meglévő típushoz tényleges HTTP-PDF-eket készít izolált tesztadatbázisból; külön tartalmaz hosszú ékezetes neveket, 120 karakterhez közeli címet, 2 milliárdos mennyiséget, nagy pontos készletértéket, üres, ismeretlen és túlterhelt állapotot. A hosszú próbaadatok az adatbázis valódi 100 karakteres név- és DECIMAL(10,2) árhatárán belül maradnak.

Belső vizuális ellenőrzésre csak az `INVENTORY_PDF_QA_DIR=pdf-qa-9c31-...` kifejezetten megadott tesztkapcsoló ment PDF-et, kizárólag a `storage/framework/testing` ellenőrzött alkönyvtárába. Normál tesztfutáskor nincs megőrzött PDF. A tesztadatbázison előkészített feladás/átvétel/bevételezés a dokumentumállapotok előállítását szolgálja; a PDF-kérések olvasási műveletek, a készlet/feladat változatlanságát az új és meglévő tesztek ellenőrzik. A helyi Laragon-adatbázishoz nem nyúltunk.

A teljes alkalmazásszintű Laravel-, Playwright- és konkurenciacsomag a 9/C.4 feladata marad. A jelen vizsgálat célzott PDF-, listázási, készletmutató- és jogosultsági regresszió. Fizikai nyomtatón nem készült próba; a fekete-fehér ellenőrzés a tényleges PDF szürkeárnyalatos Poppler-renderelése. A nagyon nagy eredményhalmaz szinkron Dompdf-renderelésének memória- és időkorlátja továbbra is fennáll. A korábbi egyedi átmozgatási dokumentum meglévő, álló tájolású kialakítását nem írtuk át.


### Összehasonlítható oldalszámok

Az összevetés ugyanazon izolált `DatabaseSeeder`-állapoton készült: fizikai készlet **3722 db**, kitárolható **3070 db**, úton lévő **202 db**, fizikai készletérték **28 957 050 Ft**. A felhasználó saját adatbázisának aktuális állapota ettől eltérhet. Nem állítottunk mesterséges oldalszámkorlátot.

| Statisztikai változat | Előtte álló / fekvő | Utána álló / fekvő |
|---|---:|---:|
| Kategóriariport alapbeállítás | 5 / 7 | **4 / 4** |
| Kategóriariport teljes minimumlistával és úton lévő oszloppal | 5 / 7 | **5 / 6** |
| Raktári statisztika minden blokkal | 2 / 3 | **2 / 3** |

Az alapbeállítás rövidüléséhez a teljes minimumlista külön, alapértelmezetten kikapcsolt opcióvá alakítása is hozzájárul. A teljes minimumlista most a be nem állított minimumú kategóriákat is tartalmazza; az adatok elhagyása nem tömörítési eszköz. A raktári statisztika oldalszáma megmaradt: az oszlopos összesítő és páros kapacitásblokkok mellett az összetartott diagramok és a teljes megoszlás továbbra is helyet igényelnek.

### Ténylegesen megtekintett PDF-oldalak

Az alábbi változatok **első és utolsó oldalát** helyi Poppler-PNG-ről vizuálisan ellenőriztük; egyoldalas dokumentumnál ugyanaz az egy oldal értendő. A képek belső ellenőrzési segédletek voltak, nem átadandó fájlok. A munkalapok és a jegyzék ténylegesen előkészített, részben átvett tesztfuvarból készültek; az alternatív tájolású általános riportok egy része is ebből az állapotból származik, ezért ezek nem külön tömörítési összehasonlítások.

| Dokumentumtípus | Álló: vizsgált oldalak | Fekvő: vizsgált oldalak |
|---|---|---|
| Termékleltárív, rendes és vakleltár | 1, 7 | 1, 8 |
| Egyedi raktári leltárív | 1 | 1 |
| Készletkimutatás | 1, 11 | 1, 11 |
| Kategóriastatisztika, alap | 1, 4; külön 2 | 1, 4 |
| Kategóriastatisztika, teljes minimum és tranzit | 1, 5; külön 4 | 1, 6 |
| Raktári statisztika | 1, 2 | 1, 3; külön 2 |
| Mozgásnapló | 1, 6 | 1, 8 |
| Minősítési kimutatás | 1 | 1 |
| Átmozgatási igénykimutatás | 1 | 1 |
| Kitárolási munkalap | 1 | 1 |
| Átvételi munkalap | 1 | 1 |
| Fuvaros betárolási munkalap | 1 | 1 |
| Kézi betárolási munkalap | 1 | 1 |
| Szállítmányjegyzék | tervezet: 1; részben átvett: 1 | részben átvett: 1, 2 |
| Rakodási sorrendterv | 1 | 1 |
| Korábbi egyedi átmozgatás dokumentuma | 1 | meglévő rögzített álló formátum |

További szélsőesetek: hosszú cím/nevek és nagy értékek **1, 15** (álló), **1, 20** (fekvő); ezek első részletes táblázatoldala **10**, illetve **14**, álló teljes minimumlista kezdete **5**. Önálló, többoldalas megoszlás **1, 5**, külön **3**. Üres kategória- és raktári riport: **1, 2**. Túlterhelt raktár mindkét tájolásban: **1, 2**. Ismeretlen készletű kategória: **1, 10** (álló), **1, 13** (fekvő); ismeretlen készletű raktár mindkét tájolásban: **1, 2**. Csak fő mutatókat tartalmazó PDF: **1**. A kategóriariport első oldalának szürkeárnyalatos változatát is megtekintettük.

Ez **46 PDF-változat 72 első/utolsó oldalnézete**, további **7 köztes oldal**, valamint egy szürkeárnyalatos ellenőrzés. A további köztes oldalakat tartalmi automatizált tesztek is ellenőrzik, de nem állítjuk, hogy a teljes, minden kombinációból keletkező oldalhalmazt egyenként vizuálisan átnéztük.

### A 9/C.3.1 érintett fájljai

- Formázási segéd: `app/Support/PdfPresentation.php`.
- Beállítások: `app/Support/ReportPdfOptions.php`, `WarehouseStatisticsPdfOptions.php`.
- PDF-sablonok: `resources/views/pdf/shared-style.blade.php`, `shared-header.blade.php`, `layout.blade.php`, `summary.blade.php`, `ring.blade.php`, `chart.blade.php`, `chart-legend.blade.php`, `distribution.blade.php`, `category-statistics.blade.php`, `category-minimums.blade.php`, `category-details.blade.php`, `warehouse-statistics.blade.php`, `stock.blade.php`, `inventory.blade.php`, `movements.blade.php`.
- Előnézet és konfiguráció: `resources/js/components/pdf-preview.js`, `resources/views/components/pdf-preview.blade.php`, `report-pdf.blade.php`, `resources/views/categories/statistics.blade.php`, `resources/views/warehouses/statistics.blade.php`, `resources/views/products/index.blade.php`.
- Tesztek: `tests/Feature/PdfConfigurationTest.php`, `PdfPrintLayoutTest.php`, `ReportPdfTest.php`, `tests/Browser/pdf-reports.spec.js`, `tests/Concurrency/listings.php`.
- Dokumentáció: `docs/pdf-es-riportok.md`.

A korábbi fázisok többi munkafájlja megmaradt. Ezek felsorolása nem jelenti azt, hogy az ág teljes, korábbi diffje kizárólag a 9/C.3.1 változtatásaiból áll.


### Végleges regressziós eredmények és Git-állapot

- Célzott Laravel-regresszió: **119 sikeres teszt, 1547 állítás**. A végleges futás a `PdfConfigurationTest`, `PdfPrintLayoutTest`, `ReportPdfTest`, `WorksheetPdfTest`, `ExportPdfTest`, `WarehouseInventoryPdfTest`, `LoadingPlanPdfOptionsTest`, `ShipmentIntentLoadingPdfTest`, `PrivacyAuditTest`, `UserAccessTest`, `InventoryMetricsTest`, `CategoryStatisticsTest`, `CategoryAnalyticsTest`, `ContextHelpAndChartsTest` osztályokat fogta össze. A külön QA-mentési kapcsoló nélküli futás nem számolja a könyvtárbiztonsági többletállításokat.
- Playwright: **40/40 sikeres**, a `pdf-reports`, `warehouse-pdf`, `warehouse-statistics`, `partner-movements`, `category-statistics`, `context-help` készletekkel. A futás `--trace off` kapcsolóval készült, átadandó képernyőkép vagy ZIP nélkül.
- Izolált MySQL-listázási és riportregresszió: **292 sikeres teszt, 2983 állítás**; a futtató külön tesztadatbázisa törölve. Ez olvasási/listázási/PDF-regresszió, nem a teljes alkalmazás konkurenciacsomagjának futási eredménye.
- `npm run build`: sikeres. `git diff --check`: sikeres; a korábbi fájlok meglévő CRLF/LF figyelmeztetései nem whitespace-hibák.
- Az ellenőrzés közben talált MySQL-próbaadat-hosszhiba javítva, a korábbi sikertelen futást a végleges teljes érintett csomag újrafuttatása követte. A PDF-tördelési hibákat is a javítás utáni valódi rendereléssel ellenőriztük.
- Minden ideiglenes QA-PDF, PNG és montázs, valamint a belső renderelő segédszkript törölve. Nincs képcsomag vagy ZIP, új függőség, migráció vagy konfigurációs teendő.
- Az ág változatlanul **feature/keszletmutatok-egysegesitese**, a HEAD **3cfd6ec5f664e2a121efe4a95ad441753cf0a852**. Commit, push, merge és ágváltás nem történt. A korábbi, még nem commitolt 9/C.1–9/C.3 fájlok megmaradtak.


## Teljes záróellenőrzés – 9/C.4

A pozitív minimum-alatti kategóriaszám visszafogott piros kiemelést kap; a nulla/ismeretlen nem kritikus. A figyelmeztető táblázat külön magyarázza a saját minimum, hiányos leszármazott és ismeretlen állapot együttes adatkörét. A `show_notes=0` az opcionális raktári diagramalcímet is kikapcsolja, a biztonsági szövegeket nem. A futási parancsok, hibajavítások, pontos eredmények és merge-állásfoglalás a [9/C.4 zárójelentésben](9c4-regresszios-zaroellenorzes.md) szerepelnek.


## 9/D.4.8/D – Közös előnézet és belépési pontok

A meglévő `pdf-preview` Blade- és Alpine-komponens maradt a közös, natív böngészős PDF-előnézet. A termékleltár, készletriport, mozgásnapló, minősítési lista, igénylista, raktári munkalapok, szállítmányjegyzék, rakodólista, kategória- és raktárstatisztika már ezt használta. A raktári leltárív ugyanebbe a modális mintába került; közvetlen teljes oldalas előnézete megmaradt. Az örökölt egyedi átmozgatási dokumentum meglévő közvetlen letöltése rekordművelet marad.

A termékstatisztika/ABC, készletstatisztika/hiánylista, partnerstatisztika és felhasználómodul számára ebben a fázisban nem készül új PDF. Az összes belépési pont és kapcsolódó komponens a [D jelentés](pdf-elonezet-es-modulnavigacio.md) táblázatában szerepel.

A közös előnézet dokumentumcímét opcionális kontextus egészíti ki. A testreszabás saját paneljében összecsukható, a PDF a felszabaduló helyet felveszi. A natív dialog inaktívvá teszi a hátteret, megőrzi a forrásoldalt és bezáráskor visszaállítja a fókuszt/görgetést. Mindig látható bezárógomb, külön lap és letöltés van. A natív PDF-olvasó saját fókuszából az Escape kezelése böngészőfüggő; a fejléc bezárógombja biztos kilépés.

Minden opcióváltás azonnal érvényteleníti a korábbi iframe-et, majd a rövid összevonási késleltetés után új előnézet indul. A keret a létrehozásakor kapott kérésverziót tárolja; leválasztott vagy elavult keret load/error eseménye nem módosíthatja az új előnézet állapotát. Bezárás és komponensmegsemmisítés megszakítja az időzítőket. Az iframe-hiba, HTML-hibaválasz vagy időtúllépés mellett a külön lap és letöltés megmarad.

A generátorok, adathatókörök, validátorok, vakleltári védelem és friss szerveroldali jogosultságellenőrzés változatlanok. Nincs kliensoldali PDF-olvasó, új függőség, migráció vagy helyi üzletiadat-módosítás.

## 9/D.4.8/D.1 – Fizikai méretű közös aláírások

A termékleltár, raktári leltár, mozgáskimutatás, rakodólista, munkalapok és örökölt szállítólevél aláírásai a közös `pdf.signatures` résznézetet használják, a korábbi felirataikkal. A vonal 65 mm, 0,5 pt, a cellában középre igazítva. Szűk cellában legfeljebb a rendelkezésre álló helyig rövidül; a három aláírásos álló mintán 58,709 mm. A felirat saját vonala alatt középre kerül, a kész PDF szövegkoordinátáival mérve 2,861 mm távolságra. A megelőző tartalomdoboz és vonal között 13 mm marad. A vonal és felirat együtt törik oldalra, a kapcsolók és adatvédelmi szabályok megmaradtak.

A Dompdf betűmetrikája miatt a felirat CSS-dobozának margója 1 mm; ez adja a ténylegesen festett szöveg 2–3 mm-es távolságát. A regressziók a renderelési menet PDF-pontjait, valódi HTTP-PDF-eket és a kész dokumentum vektorait is ellenőrzik. Nem kizárólag sablonszöveg alapján történt az ellenőrzés. A pontos méretek, ellenőrzött dokumentumok és eredmények: [D.1 jelentés](pdf-alairas-es-felso-sav-regresszio.md).


## 9/D.5.2 – Termékstatisztikai és ABC PDF-export

A Statisztika és az önálló ABC-oldal fejlécéből közös, testreszabható riport nyitható. A `reports.product-statistics` ugyanazt a supervise/vezetői elemzési határt, a `reports.product-abc` a meglévő vezetői értékjogot követi. Hálózati módban csak termékösszegek; workernek nincs ár, érték, értékrangsor vagy ABC. A termékleltárív változatlan. Közös adatolvasó: `ProductAnalysisController::analysisData()`, változatlan `ProductAnalytics`/`AbcClassification` számításokkal és `InventoryReadSnapshot` olvasással. A két új dokumentumművelet a leíró szerepkör-katalógusban is szerepel. [Tartalom, függőségek, jogosultság, mérés és tényleges teszteredmények](termekstatisztika-es-abc-pdf.md).


## 9/D.5.3 – Partnerstatisztika PDF

A Statisztika fejlécéből testreszabható partnerforgalmi PDF nyitható (`reports.partner-statistics`). Közös adatolvasó: PartnerAnalysisController::analysisData, változatlan PartnerAnalytics/MovementFlow szabályok és InventoryReadSnapshot. Kizárólag admin és helyi jogosult manager; workernek és hálózati partnerforgalomra nincs exportjog. Nincs kontaktcímtár vagy pénzügyi érték az exportban. [Tartalom, függőségek, jogosultság, mérés és tényleges teszteredmények](partnerstatisztika-pdf.md).


## 9/D.5.4 – Aktuális teljes PDF-leltár és előnézet

21 végpont, 20 dokumentumcsalád, 19 belépő sablon. A két betárolási változat közös munkalap; a termékstatisztika és az ABC külön dokumentum, közös elemzési sablonból. A preview paraméter nem külön végpont, a kategória show_charts paramétere csak kompatibilitási kapcsoló. A részletes jogosultság-, adatolvasó-, opció- és sablonmátrix: [PDF-egységesítési jelentés](pdf-riportok-egysegesitese.md).

| Dokumentum | Végpont és útvonalnév |
| --- | --- |
| Termékleltárív | `/export-inventory` (`export.inventory`) |
| Raktári leltárív | `/warehouses/{warehouse}/inventory.pdf` (`warehouses.inventory-pdf`) |
| Készletkimutatás | `/riportok/keszlet.pdf` (`reports.stock`) |
| Készletstatisztika | `/riportok/keszletstatisztika.pdf` (`reports.stock-statistics`) |
| Készlethiányok | `/riportok/keszlethianyok.pdf` (`reports.stock-shortages`) |
| Utánpótlási javaslat | `/riportok/utanpotlas/{stock}.pdf` (`reports.replenishment`) |
| Termékstatisztika | `/riportok/termekstatisztika.pdf` (`reports.product-statistics`) |
| ABC-elemzés | `/riportok/abc-elemzes.pdf` (`reports.product-abc`) |
| Kategóriastatisztika | `/riportok/kategoriastatisztika.pdf` (`reports.category`) |
| Raktári statisztika | `/warehouses/statistics.pdf` (`warehouses.statistics-pdf`) |
| Partnerstatisztika | `/riportok/partnerstatisztika.pdf` (`reports.partner-statistics`) |
| Mozgásnapló | `/export-movements` (`export.movements`) |
| Minősítési kimutatás | `/riportok/minosites.pdf` (`reports.quality`) |
| Igénykimutatás | `/riportok/igenyek.pdf` (`reports.intents`) |
| Kitárolási munkalap | `/riportok/kitarolas/{transferIntent}.pdf` (`reports.picking`) |
| Átvételi munkalap | `/riportok/atvetel/{shipment}/{stop}.pdf` (`reports.receiving`) |
| Fuvaros betárolási munkalap | `/riportok/betarolas/{item}.pdf` (`reports.putaway`) |
| Kézi betárolási változat | `/riportok/kezi-betarolas/{batch}.pdf` (`reports.manual-putaway`) |
| Szállítmányjegyzék | `/riportok/szallitmany/{shipment}.pdf` (`reports.manifest`) |
| Rakodási sorrendterv | `/shipments/{shipment}/loading-plan` (`shipments.pdf`) |
| Régi átmozgatási dokumentum | `/transfers/{transfer}/pdf` (`export.transfer`) |

A közös előnézetben a beállítások kapcsolója egyetlen, mindkét állapotban a fejléc bal oldalán maradó ikon. Az oldalsávon nincs második kapcsoló. Az összecsukás felszabadítja a területét, az opciók, iframe és dokumentum-URL megőrzésével; nem indít új PDF-generálást. A cím és a fejlécműveletek mobilon külön sorba rendeződnek. A natív fókuszkezelés és bezárás megmaradt.

A termékriport készletértéke összesítőkártya lett; a raktári statisztika kapcsolói a fő mutatókkal kezdődnek. A cím Unicode szóközei normalizálódnak, a „0” cím is érvényes. A régi átmozgatási dokumentumból kikerült az ismétlődő nagy cím, a metadata címe egyezik a látható típussal. A partneri lefedettség felirata „Partnerhez rendelt mennyiség aránya”, a forgalmi ábrák szakaszszámot és valódi dátumtartományt mutatnak. A számítások és jogosultsági szabályok változatlanok. A korábbi fejezetek futási számai történetiek; a 9/D.5.4 végleges mérései a fenti jelentésben vannak.
