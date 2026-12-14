# 9/D.5.5 – Teljes alkalmazásszintű integrációs záróellenőrzés

Dátum: 2026. december 14. Ez a PDF-fejlesztési ág elsődleges zárójelentése. A korábbi fázisok eredményei történeti bizonyítékok; az alábbi futások új ellenőrzések.

## Git és hatókör

Ág: `feature/pdf-riportok-velegesitese`. HEAD, helyi mainnel közös ős és a reflog szerinti ágkezdés: `170525e294ae34f4da97f80e68dad1a92bf5f5f8` (PR #61 merge-je). Az ágon nincs új commit; a fejlesztés teljes vizsgált tartalma 69 módosított/új munkafájl. A csak commitokra vett main...HEAD diff ezért üres lenne és kihagyná a fejlesztést. Az ellenőrzés a HEAD-hez mért teljes munkafájl-diffet és az összes untracked forrásfájlt is tartalmazta, nem csupán a 9/D.5.4 16 fájlját. Nincs staged változtatás.

## A teljes ág eredménye

- 9/D.5.1–5.1.1: készletstatisztika, hiány és konkrét utánpótlási javaslat exportja, függő opciók, teljes szűrt export, helyi/hálózati scope, üres tartalom védelme és nyomtatási finomítások.
- 9/D.5.2: termékstatisztika és ABC PDF, közös képernyős adatolvasó, osztályozást nem módosító részletes szűrés, közös rangsor és nyomtatási SVG-geometria. A `ProductAnalytics`/`PartnerAnalytics` opcionális idővonal-olvasása teljesítmény-optimalizálás; az összesítéseket nem módosítja.
- Munkamenet-regresszió: új izolált tesztek és titokmentes HTTP-láncok; nincs találgatáson alapuló éles auth/session/APP_URL módosítás.
- 9/D.5.3: partnerstatisztikai export, helyi vezetői hatókör, partner nélküli és visszárumozgások külön kezelése, kontaktcímtár nélkül.
- 9/D.5.4: egyetlen stabil fejléc-kapcsoló, reszponzív PDF-fejléc, címnormalizálás, egységes értékkártya, pontosabb partnerfeliratok és diagramszakaszok, a régi dokumentum kettős címének eltávolítása.

Nem változott domainmodell, migráció, készletíró szolgáltatás, policy, foglalási rendszer vagy könyvelési algoritmus. A módosított controller-adatolvasók és scope-kódok a képernyő és a PDF közös olvasását szolgálják. `InventoryReadSnapshot` változatlan: MySQL-en repeatable-read olvasás, meglévő tranzakcióban nem módosítja a hívó tranzakcióját. A PDF-renderelés adatgyűjtés után történik.

## Adat- és jogosultsági egyezőség

A `StockAnalysisController::statisticsData/replenishmentData`, `ProductAnalysisController::analysisData`, `PartnerAnalysisController::analysisData` közös a képernyő és a PDF között. Készletjelentés: `InventoryMetrics`, `StockAnalytics`, `StockShortages`, `ReplenishmentSuggestions`; termék: `ProductAnalytics`, `AbcClassification`; partner: `PartnerAnalytics`, `MovementFlow`, `PartnerCoverage`. Nincs JavaScriptben párhuzamos üzleti készletszámítás.

A PDF-tesztek ugyanazon szűrés és változatlan tesztadat mellett összevetik a képernyős adatokat az export bemenetével, illetve a tényleges PDF-bájtokat. Vizsgálják a teljes lapozatlan eredményt, a részletes szűréstől független ABC-t, nulla/ismeretlen értéket, kategóriaátfedést, tranzitot, staginget, elkülönítést, aktuális áras értéket, visszárut, partner nélküli mozgást és különálló utánpótlási alternatívákat. Exportkérés nem ír készletet, foglalást vagy feladatot; pillanatkép-konkurenciatesztek is ellenőrzik az olvasási konzisztenciát.

A `BusinessReadContext` és `StockAnalysisScope` új exportútvonalai ugyanazokra a vezetői/mennyiségi/helyi határokra épülnek. Workernek nincs érték vagy ABC; a hálózati manager nézete nem ad idegen helyi készletsor-exportot; partnerforgalom csak helyi jogosult admin/manager számára elérhető. A betárolási/átvételi munkalap nem ad teljes forrástervjogot. A `ReportPdfOptions` szerveroldali tartalom- és értékvédelme paramétermanipuláció mellett is megmarad. A RoleReference 67 leíró szabályt tartalmaz; nem önálló RBAC-rendszer. A hat új dokumentumművelet hozzáadása nem változtatja az üzleti szerepkör-döntéseket.

## PDF-leltár és közös előnézet

A friss útvonaljegyzékben 21 olvasási PDF-végpont van, 20 dokumentumcsaláddal és 19 belépő sablonnal. 20 végpont felülete a közös testreszabható előnézetet használja, a régi átmozgatás közvetlen letöltés. Kézi/fuvaros betárolás közös `pdf.putaway`; termék/ABC közös `pdf.product-analysis`. A preview paraméter nem külön végpont, a kategória show_charts opcióalias nem külön dokumentum.

| Útvonalnév | GET/HEAD útvonal | Tényleges belépő |
| --- | --- | --- |
| `export.inventory` | `/export-inventory` | `ExportController@inventoryPdf` |
| `export.movements` | `/export-movements` | `ExportController@movementsPdf` |
| `reports.product-abc` | `/riportok/abc-elemzes.pdf` | `ReportPdfController@productAbc` |
| `reports.receiving` | `/riportok/atvetel/{shipment}/{stop}.pdf` | `ReportPdfController@receiving` |
| `reports.putaway` | `/riportok/betarolas/{item}.pdf` | `ReportPdfController@putaway` |
| `reports.intents` | `/riportok/igenyek.pdf` | `ReportPdfController@intents` |
| `reports.category` | `/riportok/kategoriastatisztika.pdf` | `ReportPdfController@category` |
| `reports.stock` | `/riportok/keszlet.pdf` | `ReportPdfController@stock` |
| `reports.stock-shortages` | `/riportok/keszlethianyok.pdf` | `ReportPdfController@stockShortages` |
| `reports.stock-statistics` | `/riportok/keszletstatisztika.pdf` | `ReportPdfController@stockStatistics` |
| `reports.manual-putaway` | `/riportok/kezi-betarolas/{batch}.pdf` | `ReportPdfController@manualPutaway` |
| `reports.picking` | `/riportok/kitarolas/{transferIntent}.pdf` | `ReportPdfController@picking` |
| `reports.quality` | `/riportok/minosites.pdf` | `ReportPdfController@quality` |
| `reports.partner-statistics` | `/riportok/partnerstatisztika.pdf` | `ReportPdfController@partnerStatistics` |
| `reports.manifest` | `/riportok/szallitmany/{shipment}.pdf` | `ReportPdfController@manifest` |
| `reports.product-statistics` | `/riportok/termekstatisztika.pdf` | `ReportPdfController@productStatistics` |
| `reports.replenishment` | `/riportok/utanpotlas/{stock}.pdf` | `ReportPdfController@replenishment` |
| `shipments.pdf` | `/shipments/{shipment}/loading-plan` | `ShipmentController@pdf` |
| `export.transfer` | `/transfers/{transfer}/pdf` | `ExportController@transferPdf` |
| `warehouses.statistics-pdf` | `/warehouses/statistics.pdf` | `ExportController@warehouseStatisticsPdf` |
| `warehouses.inventory-pdf` | `/warehouses/{warehouse}/inventory.pdf` | `ExportController@warehouseInventoryPdf` |

Mind a 21 végpont jogosultsági bizonyítékait a `BusinessReadAuthorizationTest`, `LeadershipCatalogAuthorizationTest`, `LegacyTransferAccessTest`, `ReportPdfTest`, `WorksheetPdfTest`, `ExportPdfTest`, `WarehouseInventoryPdfTest`, `LoadingPlanPdfOptionsTest` és a három új `StockAnalysisPdfTest` / `ProductAnalysisPdfTest` / `PartnerAnalysisPdfTest` adják; ezek részei a jelenlegi teljes Laravel-, illetve a releváns MySQL-csomagnak. A részletes típus/opció/olvasó mátrix változatlanul a [PDF-egységesítési jelentésben](pdf-riportok-egysegesitese.md) található.

A fejléc bal oldalán ugyanaz a DOM-kapcsoló működik, dinamikus magyar címkével, aria-expanded/controls kapcsolattal. Összecsukáskor nincs új generálás, URL vagy iframe; az opciók és fókusz megmaradnak. A függő beállítások, reset, külön lap, letöltés, üres tartalom, lejárt/hibás válasz, újrapróbálás, késői események és listaállapot megtartása a közös regressziók része. Nem változott nyomtatási sablon vagy közös stílus ebben a fázisban, ezért nem gyártottunk új vizuális csomagot. Az új PDF-tesztfutás valódi bájtokat, szöveget, oldalméretet, fejléceket és aláírásgeometriát ellenőriz; a korábbi 141 változat/434 oldal nem új mérés.

## A korábbi 92 auditpont regressziós követése

Ez a korábbi, jóváhagyott döntések regressziós vizsgálata, nem új szerepkör-tervezés vagy teljes biztonsági tanúsítás. Az E01–E23 bizonyítékcsoportok forrásai és tesztosztályai a [9/D.4.9 jelentésben](9-d-4-zaroellenorzes.md) szerepelnek. A közös írási policy-k/szolgáltatások változatlanok az ágdiffben; a teljes aktuális tesztcsomag és a konkurenciapróbák újrafuttatása az új bizonyíték. Az érintett elemzési/exportpontoknál a fenti új exporttesztek kiegészítik az E21/E22 csoportot.

| Pont | Korábbi ellenőrzött terület | Bizonyítékcsoport | Aktuális regressziós eredmény |
| --- | --- | --- | --- |
| 01 | Vezérlőpult, globális készletmutatók és mozgásdiagram | E03/E10/E21 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 02 | Vezérlőpult személyes elrendezésének mentése | E01 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 03 | Gyorskereső oldalak és termékek | E03 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 04 | Saját profil megtekintése és szerkesztése | E01 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 05 | Jelszó, első jelszóbeállítás, kijelentkezés | E01 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 06 | Fióklista, adatlap, e-mail, hozzáférési előzmények | E02 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 07 | Fióklétrehozás és szerkesztés | E02 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 08 | Globális szerepkör és helyi tagság módosítása | E02 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 09 | Inaktiválás és újraaktiválás | E02 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 10 | Jelszóbeállító link adminisztratív küldése | E02 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 11 | Fiók fizikai törlése HTTP-n | E01/E02 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 12 | Hozzáférési összesítők és raktári névsor JSON/HTML | E02 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 13 | Saját raktári munkatársak és helyi szerepkörök olvasása | E03/E07 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 14 | Általános szerepkör-súgó megnyitása | E03 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 15 | Termékkatalógus listája, adatlapja, keresési JSON | E03/E04 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 16 | Termék létrehozása | E04 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 17 | Terméknév, SKU, kategória szerkesztése | E04 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 18 | Egységár megtekintése | E03/E04 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 19 | Egységár módosítása | E04 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 20 | Termékminimum felülírása | E04 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 21 | Termékcsomagolás létrehozása, módosítása, eltávolítása | E04 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 22 | Termék törlése | E04 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 23 | Partnerlista, kereső és duplikációkeresés | E03/E05 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 24 | Partner létrehozása | E05 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 25 | Partner szerkesztése | E05 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 26 | Partner archiválása, visszaállítása | E05 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 27 | Partner törlése | E05 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 28 | Kategórialista és hierarchia megtekintése | E03/E06 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 29 | Kategória létrehozása és szerkesztése | E06 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 30 | Kategória törlése | E06 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 31 | Raktárlista és adatlap, helyi készlet megtekintése | E03/E07 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 32 | Raktár létrehozása | E07 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 33 | Raktáradatok szerkesztése | E07 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 34 | Raktár törlése | E07 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 35 | Alaprajz, állvány, rekesz és kapacitás olvasása | E03/E08 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 36 | Alaprajz és fizikai rendszer létrehozása/szerkesztése | E07/E08 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 37 | Rekeszparaméterek, terhelési határ szerkesztése | E07/E08 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 38 | Tárhelyhez rendelés és felszabadítás | E08 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 39 | Terhelési eltérések olvasása, előnézete | E09 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 40 | Terhelésellenőrzés és felügyelői rendezés rögzítése | E09 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 41 | Közös készletlista, keresési találatok és összegek | E03/E10 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 42 | Helyi minimum módosítása | E07/E10 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 43 | Mozgáslista, adatlap, kiadási forrástörténet | E03/E10 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 44 | Készletegyenleg és részletes elérhetőség JSON | E03/E10 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 45 | Manuális bevételezés és fizikai készletkönyvelés | E11 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 46 | Manuális többforrásos kiadás, előnézet és Smart Picking | E11 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 47 | Vevői visszáru rögzítése | E12 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 48 | Beszállítói visszáru rögzítése | E12 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 49 | Visszáru minősítési munkalista olvasása | E03/E12 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 50 | Elkülönített visszáru felszabadítása | E12 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 51 | Visszáru selejtezése | E12 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 52 | Kézi bevételezés betárolási batch olvasása | E11/E13 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 53 | Kézi/fuvaros betárolási ajánlás, célkeresés és előnézet | E13 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 54 | Kézi/fuvaros betárolás véglegesítése | E13 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 55 | Belső áthelyezés listája, forrásai és célajánlása | E14 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 56 | Belső áthelyezés ellenőrzése és végleges könyvelése | E14 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 57 | Átmozgatási igénylista, adatlap és események | E15 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 58 | Igény létrehozása | E15 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 59 | Igény jóváhagyása és elutasítása | E15 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 60 | Igény visszavonása | E15 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 61 | Forrásfoglalás olvasása/létrehozása/feloldása | E16 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 62 | Kitárolási feladat létrehozása | E16 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 63 | Kitárolás olvasása, ajánlása és végrehajtása | E16 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 64 | 2.0 fuvarlista és teljes fuvaradatlap | E17 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 65 | 2.0 fuvar létrehozása és tervmódosítás | E17 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 66 | Jármű választása, rakomány szerkesztése és megerősítése | E17/E20 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 67 | Fuvarfeladás és tranzitba könyvelés | E18 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 68 | Célraktári átvétellista, részlet és átvételtörténet | E18 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 69 | Célraktári rész-/teljes átvétel könyvelése | E18 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 70 | 2.0 teljes fuvar visszavonása | E17/E18 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 71 | Régi önálló átmozgatás olvasása és PDF | E19/E22 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 72 | Régi önálló átmozgatás indítása és visszavonása | E19 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 73 | Régi önálló átmozgatás átvétele | E19 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 74 | Régi többmegállós terv mentése, indítása, visszavonása | E19 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 75 | Régi többmegállós megálló átvétele | E19 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 76 | Járműlista és kapcsolódó fuvarok JSON | E03/E20 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 77 | Járműtörzs létrehozása és szerkesztése | E20 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 78 | Jármű aktiválása/inaktiválása | E20 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 79 | Készletstatisztika és helyi készlethiány | E03/E10/E21 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 80 | Globális termékminimum és globális hiánylista | E03/E21 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 81 | Termékstatisztika és ABC | E03/E21 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 82 | Partnerstatisztika és partnerforgalom | E03/E05/E21 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 83 | Kategóriastatisztika | E03/E06/E21 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 84 | Raktárstatisztika és kapacitásriport | E03/E07/E21 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 85 | Termékleltárív, készlet- és mozgáskimutatás PDF | E03/E22 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 86 | Minősítési munkalista PDF | E03/E12/E22 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 87 | Kategória-, raktárstatisztika PDF és raktári leltárív | E03/E21/E22 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 88 | Igénylista PDF | E15/E22 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 89 | Kitárolási munkalap PDF | E16/E22 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 90 | Átvételi és kézi/fuvaros betárolási munkalap PDF | E13/E18/E22 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 91 | Teljes rakodólista és manifest PDF | E17/E19/E22 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |
| 92 | Raktári feladatszámlálók és speciális alaprajz-hivatkozások | E03/E23 | Nincs kimutatott ág okozta regresszió; teljes aktuális csomag sikeres |

## Feltárt problémák és módosítások ebben a fázisban

Az első teljes Playwright-próbát nem minősítettük sikeresnek. A kategóriaszülő-választó teszt 500-as oldalt kapott; az elkülönített szerver naplójában bizonyított ok: `Vite manifest not found`. Az ezzel párhuzamos production build éppen újraépítette a public/build mappát. Ez a záróellenőrzés futtatási ütemezési hibája, nem bizonyított kategória- vagy sessionhiba. Az első böngészős próbát megszakítottuk, a build befejezése után az összes teszt új, egybefüggő futást kapott. Nincs timeout-emelés, automatikus retry, törölt teszt vagy gyengített állítás.

A végleges teljes futásokban nem találtunk további reprodukálható alkalmazáshibát, jogosultsági vagy adatintegritási regressziót. Ebben a fázisban nem módosult alkalmazáskód vagy tesztelvárás. A két dokumentációs változás: ez az új zárójelentés, valamint a `docs/pdf-es-riportok.md` elsődleges zárójelentésre mutató hivatkozása.

## Friss zárófuttatások

| Csomag | Új futás eredménye |
| --- | --- |
| Teljes Laravel | 1605 sikeres, 21 431 assertion, 0 hiba / kihagyás; 6:16,220 |
| Teljes Playwright | 531 sikeres / 0 hibás / 0 kihagyott, 76 fájl; egybefüggő futás retry=0; 37,5 perc |
| Izolált MySQL-listázás/integráció | 570 sikeres, 9591 assertion; 4:57,593; saját adatbázis eltávolítva |
| Teljes kapcsolódó PDF-regresszió | 150 sikeres, 3840 assertion; 2:26,184 |
| Üzleti konkurencia | 244 sikeres ellenőrzés |
| A/B/C jogosultsági konkurencia | 10 / 6 / 9 sikeres ellenőrzés |
| Készlet/PDF/partner-pillanatkép konkurencia | 9 sikeres ellenőrzés |
| Production build | Sikeres; a végleges böngészőfutás előtt befejezve |
| git diff --check | Sikeres; a végén ismét ellenőrizve |

A PDF-csomag ebben a fázisban QA-mentési kapcsolók nélkül futott. A 150 eset 3840 assertionje ezért nem a korábbi QA-kimenetes 4028 állítás számának megismétlése; a korábbi méréseket nem nevezzük át új eredménnyé. A tényleges PDF-renderelés a tesztek része, de nem mentettünk új 141 dokumentumos vizuális csomagot.

A teljes böngészős futás minden felfedezett specifikációt használ: nincs fájlszűrő, grep, projektkizárás vagy automatikus retry. A csomag 76 specfájlból 531 esetet fedezett fel. A modulok valamennyi jelenlegi fő munkafolyamatát a teljes meglévő készlet vizsgálja, nem csak a korábbi 36 PDF-specifikációt.

## Parancsok és környezet

Projektgyökérből, PowerShellben. Minden PHP-futáshoz külön `storage/framework/testing/9d55-views-*` mappát használtunk a Windows Blade-cache ütközésének kizárására; a PHPUnit SQLite-memóriaadatbázist, a MySQL-futtatók saját véletlen nevű adatbázist használnak. A Playwright runner saját SQLite-adatbázist, storage/session/cache területet és PHP-tesztszervert hoz létre, majd eltávolítja. A buildet a végleges böngészőfutás ELŐTT kell befejezni.

```powershell
npm run build
$env:INVENTORY_BROWSER_PORT='8056'
npm run test:browser -- --trace off --retries 0 --output storage/framework/testing/9d55-browser-final-output
# Külön VIEW_COMPILED_PATH minden PHP-folyamathoz:
php vendor/phpunit/phpunit/phpunit --colors=never --log-junit storage/framework/testing/9d55-laravel.xml
php tests/Concurrency/listings.php
php tests/Concurrency/run.php
php tests/Concurrency/business-writes.php
php tests/Concurrency/business-reads.php
php tests/Concurrency/leadership-catalog.php
php tests/Concurrency/metrics.php
php vendor/phpunit/phpunit/phpunit --colors=never --filter 'PartnerAnalysisPdfTest|ProductAnalysisPdfTest|StockAnalysisPdfTest|PdfSignatureLayoutTest|PdfPrintLayoutTest|ExportPdfTest|ReportPdfTest|WorksheetPdfTest|PdfConfigurationTest|WarehouseInventoryPdfTest|LoadingPlanPdfOptionsTest|ShipmentIntentLoadingPdfTest|NavigationPdfPresentationTest'
git diff --check
```

## Ismert korlátok és merge előtti teendők

A korábbi ERR_TOO_MANY_REDIRECTS oka továbbra sem bizonyított. A jelenlegi véges HTTP-láncok és sikeres sessiontesztek nem bizonyítják az eredeti incidens megszűnését. Nem változott .env, APP_URL, session-, cookie- vagy authkonfiguráció.

A Dompdf az egyetlen oldalnál magasabb táblázatcellát nem tudja tetszőlegesen feldarabolni; a nagy riportok szinkron renderelésének van memória/időkorlátja. A natív PDF-olvasó böngészőfüggő. A letöltött dokumentum nem vonható vissza; a tesztfutás nem teljes hibamentességi vagy GDPR-/biztonsági tanúsítvány.

Új migráció, függőség, környezeti konfiguráció vagy helyi seed nem szükséges. A production build szükséges. A helyi üzleti adatbázison nem futott reset, seed, migráció vagy munkafolyamat. Merge előtt a felhasználó tekintse át és commitolja a teljes, jelenleg munkafájlokban lévő fejlesztést; az untracked források és tesztek is részei. A merge-ről a felhasználó dönt. Nincs automatikus commit/push/merge/ágváltás.

**Merge-érett az ellenőrzött hatókörben: igen.** Nincs ismert, javítatlan kiadási akadály vagy igazolt jogosultsági/adatintegritási regresszió. Ez a tesztelt munkafájlállapot minősítése, nem még el nem készített commité. A tényleges Git-összevonás előtt a felhasználónak a teljes fejlesztést – az új fájlokat is – át kell néznie és commitolnia kell. A merge nincs végrehajtva. Új fejlesztési szakasz nem kezdődött.

## A teljes ág vizsgált munkafájljai

- `app/Http/Controllers/PartnerAnalysisController.php`
- `app/Http/Controllers/ProductAnalysisController.php`
- `app/Http/Controllers/ReportPdfController.php`
- `app/Http/Controllers/StockAnalysisController.php`
- `app/Http/Middleware/BusinessReadContext.php`
- `app/Queries/PartnerAnalytics.php`
- `app/Queries/ProductAnalytics.php`
- `app/Queries/StockShortages.php`
- `app/Support/PdfPresentation.php`
- `app/Support/ProductAnalysisPresentation.php`
- `app/Support/ReportPdfOptions.php`
- `app/Support/RoleReference.php`
- `app/Support/StockAnalysisScope.php`
- `app/Support/WarehouseStatisticsPdfOptions.php`
- `docs/jogosultsagi-rendszer-olvasasi-jogok.md`
- `docs/keszletstatisztika-es-utanpotlas.md`
- `docs/partnerstatisztika.md`
- `docs/pdf-es-riportok.md`
- `docs/szerepkorok-es-jogosultsagi-matrix.md`
- `docs/termekstatisztika-es-abc-elemzes.md`
- `resources/js/components/pdf-preview.js`
- `resources/views/components/pdf-preview.blade.php`
- `resources/views/components/report-pdf.blade.php`
- `resources/views/partners/statistics.blade.php`
- `resources/views/pdf/distribution.blade.php`
- `resources/views/pdf/transfer.blade.php`
- `resources/views/products/abc.blade.php`
- `resources/views/products/flow-chart.blade.php`
- `resources/views/products/statistics.blade.php`
- `resources/views/stock/replenishment.blade.php`
- `resources/views/stock/shortage-field.blade.php`
- `resources/views/stock/shortages.blade.php`
- `resources/views/stock/statistics.blade.php`
- `routes/web.php`
- `tests/Browser/shipments.spec.js`
- `tests/Browser/user-module-usability.spec.js`
- `tests/Browser/warehouse-pdf.spec.js`
- `tests/Concurrency/listings.php`
- `tests/Concurrency/metrics.php`
- `tests/Feature/ExportPdfTest.php`
- `tests/Feature/LeadershipCatalogAuthorizationTest.php`
- `tests/Feature/NavigationPdfPresentationTest.php`
- `tests/Feature/StockAnalysisTest.php`
- `tests/Feature/UserModulePresentationTest.php`
- `app/Support/ProductPdfPresentation.php`
- `docs/keszletstatisztika-es-utanpotlas-pdf.md`
- `docs/munkamenet-es-atiranyitasi-regresszio.md`
- `docs/partnerstatisztika-pdf.md`
- `docs/pdf-riportok-egysegesitese.md`
- `docs/termekstatisztika-es-abc-pdf.md`
- `resources/views/pdf/partner-statistics.blade.php`
- `resources/views/pdf/product-analysis.blade.php`
- `resources/views/pdf/product-details.blade.php`
- `resources/views/pdf/product-flow.blade.php`
- `resources/views/pdf/replenishment.blade.php`
- `resources/views/pdf/stock-analysis-filters.blade.php`
- `resources/views/pdf/stock-shortages.blade.php`
- `resources/views/pdf/stock-statistics.blade.php`
- `tests/Browser/partner-analysis-pdf.spec.js`
- `tests/Browser/pdf-preview-layout.spec.js`
- `tests/Browser/product-analysis-pdf-fixture.php`
- `tests/Browser/product-analysis-pdf.spec.js`
- `tests/Browser/session-restoration-fixture.php`
- `tests/Browser/session-restoration.spec.js`
- `tests/Browser/stock-analysis-pdf.spec.js`
- `tests/Feature/Auth/SessionRestorationTest.php`
- `tests/Feature/PartnerAnalysisPdfTest.php`
- `tests/Feature/ProductAnalysisPdfTest.php`
- `tests/Feature/StockAnalysisPdfTest.php`

A 9/D.5.5 új dokumentuma: `docs/9-d-5-zaroellenorzes.md`; a korábbi forrásmódosítások nem ebben a záróauditban készültek. A saját ideiglenes tesztcache- és böngészős kimeneti mappákat, valamint az ebben a fázisban keletkezett automatikus tesztképeket eltávolítottuk. Nincs átadandó PDF/PNG/ZIP-csomag. Az elkülönített MySQL-futtatók saját adatbázisaikat eltávolították; a Playwright runner saját ideiglenes adatbázisát, storage-át és webszerverét is lezárta. A naplók a Git által figyelmen kívül hagyott `storage/framework/testing` mappában maradnak; a szükséges production build megmarad. A 69 korábbi munkafájl közül egyetlen forrás sem veszett el vagy lett visszaállítva.
