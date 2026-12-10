# 9/D.4.9 – Teljes alkalmazásszintű záróellenőrzés

Ellenőrzés: 2026. december 10. Ág: `feature/keszlet-elemzes-es-utanpotlas`. Kiindulási HEAD: `1d08752f10f8ee5b51af14dcca12325b3d8651d6`.

## Hatókör és megőrzött munka

A 9/D.4 a felhasználói modul használhatóságát, a szerepkörök közös leírását, a friss tranzakciós írásvédelmet, a helyi/hálózati olvasási hatókört és mezőprojekciót, a vezetői/jármű-/munkatársi határokat, valamint a PDF-előnézetet és felső modulnavigációt rendezte. A D.1 a fejléc szélességi regresszióját és a közös aláírások fizikai méreteit javította. Ez a jelentés ezek együttes záróellenőrzése; nem új fejlesztési fázis.

A kezdeti munkafa már jelentős korábbi, nem commitolt változtatásokat tartalmazott. A kezdő fájltartalmak külön, figyelmen kívül hagyott összehasonlítási alapként megmaradtak. A teljes ágdifferenciát és a mostani audit saját változtatásait külön kezeljük. Nem történt commit, push, merge vagy ágváltás. A helyi Laragon üzleti adatbázison nem futott migráció, seeder, törlés vagy üzleti tesztírás.

## Végleges jogosultsági modell

- Minden üzleti hozzáférés aktív, saját jelszavát már beállított fiókot és érvényes hozzáférési verziót igényel. A munkamenet-visszavonás, a jelszóbeállító token és a megjegyzett belépés kezelése közös. A saját profil nem szerepkörszerkesztő; fizikai fióktörléshez nincs HTTP-művelet.
- Az admin minden raktárhoz hozzáfér helyi tagság nélkül. Ez nem kerüli meg az állapot-, készlet-, kapacitás-, verzió- vagy idempotenciavédelmet. Az utolsó használható admin védett a párhuzamos módosítással szemben is.
- A globális manager közös törzsadatot és járműtörzset kezelhet. Egy adott raktár konfigurálásához manager **és** az adott raktárban supervise szükséges. A worker helyi supervisor ettől még nem lesz törzsadat- vagy fizikai konfigurációs szerkesztő.
- A négy helyi szerep a kanonikus tagságban egyesül: requester → request; dispatch_operator → request/pick/operate; receiving_operator → request/receive/operate; supervisor → az összes helyi képesség. Másik raktár szerepei nem egyesülnek az aktuális raktár szerepeivel.
- A helyi készlet-, mozgás-, alaprajz-, tárhely- és raktári leltáradatok tagsági raktárra szűrtek. Tagság nélküli worker minimális katalógust kap, kitalált nulla készlet nélkül. Workernek a pénzérték és partnerkontakt a szerveroldali projekcióból is hiányzik; a pénzügyi rendezés sem közvetett kivétel.
- A manager/admin hálózati összesítése elkülönül a helyi rekordlistáktól. Idegen raktár azonosítójával nem lehet hálózati összesítésből jogosulatlan részletre lefúrni. Worker részletes termék-/kategóriaelemzése csak saját supervise raktárban mennyiségi; ABC és partnerforgalmi elemzés vezetői nézet.
- A minősítési lista/PDF operatív (pick vagy receive) raktárhoz kötött; az általános helyi olvasási requester jog nem elegendő. A minősítés írása supervise. A kézi IN és vevői visszáru receive, a kézi OUT és beszállítói visszáru pick.
- Az igényelérhetőség célhoz kötött kivétel: saját request-képes raktár megadásával más raktár neve és az adott termék igényelhető darabszáma is elérhető. Ez nem ad készletsor-, rekesz-, foglalás-, mozgás- vagy általános raktári olvasási jogot. A `TransferIntentAvailabilityController` pontos DTO-ja és manipulált paramétereinek tiltása külön tesztelt.
- A fuvar forrásoldali tervezése/feladása source supervise; a céloldali átvétel/betárolás destination receive. A helyi munkatárslista admin vagy manager + helyi supervise, személyes fiókadatok és szerkesztés nélkül. A rendszerlétszám és a helyi létszám eltérő, dokumentált halmaz.
- A `RoleReference` **61 leíró műveletet** tartalmaz. A döntéseket továbbra is middleware, policy és tranzakciós szolgáltatás hozza. A katalógus nem külön RBAC-rendszer. A minősítési PDF hibás forráshivatkozása javítva; a tényleges szerveroldali szabály helyes volt.

## A 92 pont bizonyítékjegyzéke

A következő táblázat minden sora forráskód- és regressziós ellenőrzéshez van rendelve. Az „Implementálva” és „Változatlan” az A/B/C szerinti eredetet jelzi; **mindkettő újraellenőrzött**, egyik sem függő feladat. A 92 üzleti pont és a 61 csoportosított katalógusművelet nem egy-egy megfeleltetés. A tesztcsaládok a teljes Laravel-futás részei; a megnevezett konkurenciapróbák külön futások.

| Bizonyíték | Forrás és tényleges határ | Automatizált ellenőrzés |
| --- | --- | --- |
| E01 | `EnsureActiveSession`, `ProfileUpdateRequest`, `UserAccess`, `routes/auth.php`: friss aktor, saját profil/jelszó, visszavonás | `Auth/*Test`, `ProfileTest`, `UserAccessTest`, `UserManagementTest` |
| E02 | `UserController`, `UserAccess`, `AccessOverview`, admin route-ok: adminisztráció, utolsó admin, kanonikus tagság | `UserManagementTest`, `WarehouseMembershipRolesTest`, `AccessOverviewTest`; `run.php`, A/B/C barrierpróbák |
| E03 | `BusinessReadAccess`, `BusinessReadContext`, `BusinessReadProjection`, `AppNavigation`, `RoleReference`, `RoleHelpController` | `BusinessReadAuthorizationTest`, `LeadershipCatalogAuthorizationTest`, `RoleOverviewTest`, `AppNavigationTest`; böngészős jogosultság/visszanavigálás |
| E04 | `ProductController`, `ProductListing`, `GuardBusinessWrites`, `BusinessWritePolicy`, `MasterDataEditor`: vezetői írás, árprojekció, csomagolás | `ProductListingTest`, `ProductPackagingTest`, `ProductListBehaviorTest`, `BusinessWriteAuthorizationTest` |
| E05 | `PartnerController`, `PartnerListing`, közös írás-/olvasásvédelem: név/típus vs kontakt, archívum | `PartnerManagementTest`, `PartnerContactEdgeCasesTest`, `PartnerArchiveAndDuplicatesTest`, `PartnerMovementIntegrationTest` |
| E06 | `CategoryController`, `CategoryListing`, `CategoryTree`, közös írásvédelem: ár-/minimummentes worker katalógus, vezetői hierarchiaírás | `CategoryManagementTest`, `CategoryHierarchyTest`, `CategoryQuickAccessTest`, `LeadershipCatalogAuthorizationTest` |
| E07 | `WarehouseController`, `WarehouseListing`, `WarehouseStockListing`, közös policy: helyi olvasás, manager + supervise konfiguráció | `WarehouseManagementTest`, `WarehouseDetailTest`, `BusinessWriteAuthorizationTest`, `BusinessReadAuthorizationTest` |
| E08 | `WarehouseFloorPlanController`, `WarehouseStorageSystemController`, `WarehouseLocationController`, `WarehouseCapacity`: hierarchia, foglalt rekeszvédelem | `WarehouseCapacityTest`, `WarehouseFloorPlanTest`, `WarehouseStorageDesignerTest`; kapacitásversenyek `run.php` |
| E09 | `WarehouseLoadVerificationPolicy`, `WarehouseLoadVerificationService`: operate olvasás, supervise írás, dokumentált eltérés | `WarehouseLoadVerificationTest`, `WarehouseLoadVerificationPageTest`; terhelési versenyek `run.php` |
| E10 | `InventoryMetrics`, `StockListing`, `WarehouseStockAvailability`, `InventoryReadSnapshot`: P/D/F/Q, foglalás, staging, pending, tranzit | `InventoryMetricsTest`, `WarehouseStockAvailabilityTest`, `StockListingTest`; `metrics.php`, `run.php` |
| E11 | `InventoryService::receiveManual`, többforrásos kiadás, `ManualReceiptPutawayService`: friss raktári jog és zárolt véglegesítés | `ManualReceiptTest`, `ManualIssueTest`, `MovementSafetyTest`, `BusinessWriteAuthorizationTest`; A és üzleti konkurencia |
| E12 | `MovementReturnController`, `ReturnQualityController`, `ReturnQualityListing`, `InventoryService`: eredeti mozgás raktára, visszáru- és minősítési korlát | `MovementReturnTest`, `ReturnQualityTest`, `ReturnQualityConfirmationTest`, `ReturnQualityQueueTest`; A barrierpróbák |
| E13 | `SmartPutaway`, `WarehouseCapacity`, `ManualReceiptPutawayService`, `ShipmentReceiptPutawayService`: ajánlás nem foglalás, commit újraellenőriz | `SmartPutawayTest`, `ManualReceiptTest`, `ShipmentReceiptPutawayTest`, `ShipmentReceiptStockProtectionTest`; `run.php` |
| E14 | `WarehouseRelocationPolicy`, `WarehouseRelocationService`, `WarehouseRelocationSources`: helyi operate, változatlan összkészlet, UUID/verzió | `WarehouseRelocationTest`; belső áthelyezési versenyek `run.php` |
| E15 | `TransferIntentPolicy`, `TransferIntentService`, `TransferWorkflowOperations`: saját/forrás/cél szerinti láthatóság és állapotfüggő műveletek | `TransferIntentWorkflowTest`, `TransferIntentPagesTest`, `WarehouseMembershipRolesTest` |
| E16 | `TransferStockReservationService`, `WarehouseTransferTaskService`, `WarehouseStockAvailability`: source supervise/pick, védett staging | `TransferStockReservationTest`, `WarehouseTransferTaskTest`; foglalás-/kitárolásversenyek `run.php` |
| E17 | `ShipmentPlanningService`, `ShipmentCargoPreparation`, `ShipmentPlanReadiness`: készletsemleges tervezés, külön jármű- és rakománykorlát | `ShipmentPlanningTest`, `ShipmentPlanningPagesTest`, `ShipmentCargoPreparationTest`; terv-/rakományversenyek `run.php` |
| E18 | `ShipmentDispatchService`, `ShipmentReceiving`, `InventoryService::bookShipmentDispatch/bookShipmentReceipt`, `ShipmentPolicy`: egyetlen könyvelés és forrás/cél szétválasztás | `ShipmentDispatchTest`, `ShipmentReceivingTest`, `ShipmentReceiptPutawayTest`; feladás-/átvételversenyek `run.php` |
| E19 | `InventoryTransferPolicy`, `ShipmentPolicy`, `ShipmentService`, régi transfer route-ok: rekordhoz kötött olvasás és állapotvédelem | `LegacyTransferAccessTest`, `InventoryWorkflowTest`, `ShipmentWorkflowTest`, `TransferPickingTest`, `TransferPutawayTest` |
| E20 | `VehicleRegistry`, `VehicleController`, `BusinessReadAccess`: admin/manager írás, worker forrásoldali pick olvasás, inaktív jármű nem választható | `VehicleRegistryLifecycleTest`, `LeadershipCatalogAuthorizationTest`; C és üzleti konkurencia |
| E21 | `StockAnalysisScope`, `ProductAnalytics`, `CategoryStatistics`, `CategoryAnalytics`, `WarehouseStatistics`, `StockDistribution`: helyi/hálózati hatókör, ismeretlen érték és unió | `StockAnalysisTest`, `ProductAnalysisTest`, `CategoryStatisticsTest`, `CategoryAnalyticsTest`, `PartnerAnalysisTest`, `BusinessReadAuthorizationTest` |
| E22 | `ReportPdfController`, `ExportController`, `PdfDocument`, közös `pdf-preview`: azonos scope, kapcsolók, teljes szűrt export | `ExportPdfTest`, `ReportPdfTest`, `WorksheetPdfTest`, `PdfConfigurationTest`, `PdfPrintLayoutTest`, `PdfSignatureLayoutTest`, `WarehouseInventoryPdfTest`; tényleges PDF-renderelés |
| E23 | `AppNavigation`, `WarehouseOpenTaskCounts`, `WarehouseTaskCountsController`, közös modulnavigáció | `WarehouseTaskCountsTest`, `NavigationPdfPresentationTest`, `AppNavigationTest`; közös navigációs/tooltip/lista Playwright-regressziók |

**Újraellenőrzött végállapot: 49 implementált, 43 változatlan, 0 függő auditpont.**

| # | Auditpont | Végső státusz | Újraellenőrzött szabály | Bizonyíték |
| --- | --- | --- | --- | --- |
| 01 | Vezérlőpult, globális készletmutatók és mozgásdiagram | Ellenőrizve · implementálva | Helyi tagság vagy külön vezetői hálózati összesítés; workernek nincs pénzérték. | E03/E10/E21 |
| 02 | Vezérlőpult személyes elrendezésének mentése | Ellenőrizve · változatlan | Kizárólag saját elrendezés, optimista verzió és érvényes munkamenet. | E01 |
| 03 | Gyorskereső oldalak és termékek | Ellenőrizve · implementálva | Katalógus és engedélyezett helyi találatok; nincs idegen készlet/kontakt/ár. | E03 |
| 04 | Saját profil megtekintése és szerkesztése | Ellenőrizve · változatlan | Saját név/e-mail; címváltáshoz aktuális jelszó, nincs szerepkör- vagy tagságírás. | E01 |
| 05 | Jelszó, első jelszóbeállítás, kijelentkezés | Ellenőrizve · változatlan | Saját jelszó, első beállítás és CSRF-védett kijelentkezés; visszavont session tiltott. | E01 |
| 06 | Fióklista, adatlap, e-mail, hozzáférési előzmények | Ellenőrizve · változatlan | Admin-only fióklista, adatlap és személyes előzmény. | E02 |
| 07 | Fióklétrehozás és szerkesztés | Ellenőrizve · változatlan | Friss admin, zárolt célfiók/verzió, audit és rollback. | E02 |
| 08 | Globális szerepkör és helyi tagság módosítása | Ellenőrizve · változatlan | Admin-only, kanonikus szerepkörhalmaz; access_version és tokenvisszavonás. | E02 |
| 09 | Inaktiválás és újraaktiválás | Ellenőrizve · változatlan | Admin; saját fiók és utolsó használható admin védett. | E02 |
| 10 | Jelszóbeállító link adminisztratív küldése | Ellenőrizve · változatlan | Admin, érvényes célverzió, kézbesítési feltétel; token nem kerül felületi adatként vissza. | E02 |
| 11 | Fiók fizikai törlése HTTP-n | Ellenőrizve · változatlan | Nincs fizikai fióktörlő HTTP-route; üzleti előzmények megmaradnak. | E01/E02 |
| 12 | Hozzáférési összesítők és raktári névsor JSON/HTML | Ellenőrizve · változatlan | Admin-only számlálók; helyi COUNT(DISTINCT user_id), admin nem helyi létszám. | E02 |
| 13 | Saját raktári munkatársak és helyi szerepkörök olvasása | Ellenőrizve · implementálva | Admin vagy manager + helyi supervise; worker supervisor sem olvashatja a névsort. | E03/E07 |
| 14 | Általános szerepkör-súgó megnyitása | Ellenőrizve · implementálva | Aktív közös súgó, saját tagságok; nincs adminlétszám vagy jogosultságírás. | E03 |
| 15 | Termékkatalógus listája, adatlapja, keresési JSON | Ellenőrizve · implementálva | Közös katalógus; workernek ármentes, készlet csak jogosult raktárból. | E03/E04 |
| 16 | Termék létrehozása | Ellenőrizve · implementálva | Admin vagy manager, friss tranzakciós írásvédelem; verzió és történeti/készletkapcsolat megmarad. | E04 |
| 17 | Terméknév, SKU, kategória szerkesztése | Ellenőrizve · implementálva | Admin vagy manager, friss tranzakciós írásvédelem; verzió és történeti/készletkapcsolat megmarad. | E04 |
| 18 | Egységár megtekintése | Ellenőrizve · implementálva | Csak admin/manager; worker DOM/JSON/rendezési metadata/PDF sem közvetíti. | E03/E04 |
| 19 | Egységár módosítása | Ellenőrizve · implementálva | Admin vagy manager, friss tranzakciós írásvédelem; verzió és történeti/készletkapcsolat megmarad. | E04 |
| 20 | Termékminimum felülírása | Ellenőrizve · implementálva | Admin vagy manager, friss tranzakciós írásvédelem; verzió és történeti/készletkapcsolat megmarad. | E04 |
| 21 | Termékcsomagolás létrehozása, módosítása, eltávolítása | Ellenőrizve · implementálva | Admin vagy manager, friss tranzakciós írásvédelem; verzió és történeti/készletkapcsolat megmarad. | E04 |
| 22 | Termék törlése | Ellenőrizve · implementálva | Admin vagy manager, friss tranzakciós írásvédelem; verzió és történeti/készletkapcsolat megmarad. | E04 |
| 23 | Partnerlista, kereső és duplikációkeresés | Ellenőrizve · implementálva | Worker minimális név/típus; kontakt és duplikáció vezetői. | E03/E05 |
| 24 | Partner létrehozása | Ellenőrizve · implementálva | Admin vagy manager; verzió, archiválás, hivatkozott előzmény és törlésvédelem. | E05 |
| 25 | Partner szerkesztése | Ellenőrizve · implementálva | Admin vagy manager; verzió, archiválás, hivatkozott előzmény és törlésvédelem. | E05 |
| 26 | Partner archiválása, visszaállítása | Ellenőrizve · implementálva | Admin vagy manager; verzió, archiválás, hivatkozott előzmény és törlésvédelem. | E05 |
| 27 | Partner törlése | Ellenőrizve · implementálva | Admin vagy manager; verzió, archiválás, hivatkozott előzmény és törlésvédelem. | E05 |
| 28 | Kategórialista és hierarchia megtekintése | Ellenőrizve · implementálva | Workernek is közös hierarchikus katalógus, globális minimum és írás nélkül. | E03/E06 |
| 29 | Kategória létrehozása és szerkesztése | Ellenőrizve · implementálva | Admin vagy manager; rendezett hierarchiazár, ciklus- és hivatkozásvédelem. | E06 |
| 30 | Kategória törlése | Ellenőrizve · implementálva | Admin vagy manager; rendezett hierarchiazár, ciklus- és hivatkozásvédelem. | E06 |
| 31 | Raktárlista és adatlap, helyi készlet megtekintése | Ellenőrizve · implementálva | Admin minden raktár; manager/worker kizárólag kanonikus tagsági rekordok. | E03/E07 |
| 32 | Raktár létrehozása | Ellenőrizve · implementálva | Admin vagy manager, automatikus helyi tagság nélkül. | E07 |
| 33 | Raktáradatok szerkesztése | Ellenőrizve · implementálva | Admin vagy manager + helyi supervise; hivatkozott készlet/előzmény védi a törlést. | E07 |
| 34 | Raktár törlése | Ellenőrizve · implementálva | Admin vagy manager + helyi supervise; hivatkozott készlet/előzmény védi a törlést. | E07 |
| 35 | Alaprajz, állvány, rekesz és kapacitás olvasása | Ellenőrizve · implementálva | Saját tagsági raktár; szülő/rekesz/állvány összetartozás ellenőrzött. | E03/E08 |
| 36 | Alaprajz és fizikai rendszer létrehozása/szerkesztése | Ellenőrizve · implementálva | Admin vagy manager + helyi supervise; foglalt tárhely, szerkezet, pozíció/verzió és kapacitás védi. | E07/E08 |
| 37 | Rekeszparaméterek, terhelési határ szerkesztése | Ellenőrizve · implementálva | Admin vagy manager + helyi supervise; foglalt tárhely, szerkezet, pozíció/verzió és kapacitás védi. | E07/E08 |
| 38 | Tárhelyhez rendelés és felszabadítás | Ellenőrizve · változatlan | Helyi operate, friss készlet- és hierarchikus kapacitás; ajánlás nem véglegesítés. | E08 |
| 39 | Terhelési eltérések olvasása, előnézete | Ellenőrizve · változatlan | Helyi operate; idegen raktár és hibás rekordkapcsolat tiltott. | E09 |
| 40 | Terhelésellenőrzés és felügyelői rendezés rögzítése | Ellenőrizve · változatlan | Helyi supervise; verzió, megerősítés, eltérésindok, idempotens audit. | E09 |
| 41 | Közös készletlista, keresési találatok és összegek | Ellenőrizve · implementálva | Helyi tagsági készletsorok; P/D/F/Q elkülönített, worker érték nélkül. | E03/E10 |
| 42 | Helyi minimum módosítása | Ellenőrizve · implementálva | Admin vagy manager + helyi supervise; a globális termékminimum ettől külön. | E07/E10 |
| 43 | Mozgáslista, adatlap, kiadási forrástörténet | Ellenőrizve · implementálva | Helyi tagsági napló; workernek nincs ár/partnerkontakt. | E03/E10 |
| 44 | Készletegyenleg és részletes elérhetőség JSON | Ellenőrizve · implementálva | Friss helyi elérhetőség; elkülönítés/staging/pending/foglalás nem szabad áru. | E03/E10 |
| 45 | Manuális bevételezés és fizikai készletkönyvelés | Ellenőrizve · implementálva | Célraktári receive, védett bevételezési batch és egyszeri készletkönyvelés. | E11 |
| 46 | Manuális többforrásos kiadás, előnézet és Smart Picking | Ellenőrizve · változatlan | Forrásraktári pick, teljes többforrásos bontás, friss zárolt kiadhatóság. | E11 |
| 47 | Vevői visszáru rögzítése | Ellenőrizve · implementálva | Eredeti kiadási raktár receive; visszahozható mennyiség és minősítési védelem. | E12 |
| 48 | Beszállítói visszáru rögzítése | Ellenőrizve · implementálva | Eredeti bevételi raktár pick; szabad készlet és visszaküldhető mennyiség. | E12 |
| 49 | Visszáru minősítési munkalista olvasása | Ellenőrizve · implementálva | Operatív helyi raktárak, nem minden olvasási tagság. | E03/E12 |
| 50 | Elkülönített visszáru felszabadítása | Ellenőrizve · implementálva | Supervise az eredeti raktárban; csak hátralévő elkülönített mennyiség. | E12 |
| 51 | Visszáru selejtezése | Ellenőrizve · implementálva | Supervise, megerősített indok és készletcsökkentés; nincs dupla selejt. | E12 |
| 52 | Kézi bevételezés betárolási batch olvasása | Ellenőrizve · változatlan | A batch célraktárában receive; történeti tétel/termék/raktár összetartozás. | E11/E13 |
| 53 | Kézi/fuvaros betárolási ajánlás, célkeresés és előnézet | Ellenőrizve · változatlan | Céloldali receive; közös kapacitás/kompatibilitás, ismeretlen adat feltételes. | E13 |
| 54 | Kézi/fuvaros betárolás véglegesítése | Ellenőrizve · változatlan | Céloldali receive, friss zárolt kapacitás és batchverzió, UUID-replay. | E13 |
| 55 | Belső áthelyezés listája, forrásai és célajánlása | Ellenőrizve · változatlan | Ugyanazon raktár operate; forrás és cél szerveroldali ellenőrzés. | E14 |
| 56 | Belső áthelyezés ellenőrzése és végleges könyvelése | Ellenőrizve · változatlan | Operate, ellenőrzött forrás/célverzió; raktári fizikai összkészlet változása 0. | E14 |
| 57 | Átmozgatási igénylista, adatlap és események | Ellenőrizve · változatlan | Saját igény vagy source pick vagy destination receive; látható rekordhalmaz. | E15 |
| 58 | Igény létrehozása | Ellenőrizve · változatlan | Source vagy destination request; legitim két raktár, mennyiség és UUID. | E15 |
| 59 | Igény jóváhagyása és elutasítása | Ellenőrizve · változatlan | Source supervise; jóváhagyható/elutasítható aktuális állapot. | E15 |
| 60 | Igény visszavonása | Ellenőrizve · változatlan | Saját megengedett igény vagy source supervise; foglalás/fuvarállapot védi. | E15 |
| 61 | Forrásfoglalás olvasása/létrehozása/feloldása | Ellenőrizve · változatlan | Olvasás a meglévő policy szerint; reserve/release source supervise és zárolt kiadhatóság. | E16 |
| 62 | Kitárolási feladat létrehozása | Ellenőrizve · változatlan | Source supervise; aktív forrásfoglalás és egyetlen aktív kitárolási feladat. | E16 |
| 63 | Kitárolás olvasása, ajánlása és végrehajtása | Ellenőrizve · változatlan | Source pick; védett staging, részmennyiség, forrásbontás és idempotencia. | E16 |
| 64 | 2.0 fuvarlista és teljes fuvaradatlap | Ellenőrizve · változatlan | Source pick, nem általános destination receive; jogosult tervlista. | E17 |
| 65 | 2.0 fuvar létrehozása és tervmódosítás | Ellenőrizve · változatlan | Source supervise; jóváhagyott igények, készletsemleges hozzárendelés/sorrend. | E17 |
| 66 | Jármű választása, rakomány szerkesztése és megerősítése | Ellenőrizve · változatlan | Source supervise a fuvaron; aktív/verzióhelyes jármű, megerősített rakomány. | E17/E20 |
| 67 | Fuvarfeladás és tranzitba könyvelés | Ellenőrizve · változatlan | Source supervise; teljes staging, jármű- és rakománykorlát, egyetlen levonás. | E18 |
| 68 | Célraktári átvétellista, részlet és átvételtörténet | Ellenőrizve · változatlan | Destination receive az adott megállóban; másik cél és teljes forrásterv nem válik olvashatóvá. | E18 |
| 69 | Célraktári rész-/teljes átvétel könyvelése | Ellenőrizve · változatlan | Destination receive; friss tranzittétel és hátralévő mennyiség, UUID/rollback. | E18 |
| 70 | 2.0 teljes fuvar visszavonása | Ellenőrizve · változatlan | Nincs 2.0-s fuvar-visszavonási HTTP-művelet; az igényleválasztás külön művelet, nem fuvar-visszavonás. | E17/E18 |
| 71 | Régi önálló átmozgatás olvasása és PDF | Ellenőrizve · változatlan | Régi transfer source pick vagy destination receive; rekordhoz kötött dokumentum. | E19/E22 |
| 72 | Régi önálló átmozgatás indítása és visszavonása | Ellenőrizve · változatlan | Source supervise és megengedett állapot; kezelt fuvar tétele nem módosítható külön. | E19 |
| 73 | Régi önálló átmozgatás átvétele | Ellenőrizve · változatlan | Destination receive, egyszeri átvétel, friss kapacitás és készlet. | E19 |
| 74 | Régi többmegállós terv mentése, indítása, visszavonása | Ellenőrizve · változatlan | Régi szállítmány source supervise; állapot és összesített tételkorlát megmarad. | E19 |
| 75 | Régi többmegállós megálló átvétele | Ellenőrizve · változatlan | Destination receive, megállósorrend/állapot és idempotens átvétel. | E19 |
| 76 | Járműlista és kapcsolódó fuvarok JSON | Ellenőrizve · implementálva | Admin/manager vagy helyi pick; a járműadat nem ad idegen fuvarjogot. | E03/E20 |
| 77 | Járműtörzs létrehozása és szerkesztése | Ellenőrizve · implementálva | Admin vagy manager; friss aktor, verzió és idempotens járműtörzs-írás. | E20 |
| 78 | Jármű aktiválása/inaktiválása | Ellenőrizve · implementálva | Admin vagy manager; történet megmarad, inaktív jármű új fuvarhoz nem választható. | E20 |
| 79 | Készletstatisztika és helyi készlethiány | Ellenőrizve · implementálva | Saját tagsági raktár; helyi hiány F alapján és saját helyi minimumhoz. | E03/E10/E21 |
| 80 | Globális termékminimum és globális hiánylista | Ellenőrizve · implementálva | Globális termékminimum és hiány admin-only; manager hálózati összesítése nem helyi utánpótlás. | E03/E21 |
| 81 | Termékstatisztika és ABC | Ellenőrizve · implementálva | Részletes worker elemzés csak supervise, mennyiségi; ABC admin/manager. | E03/E21 |
| 82 | Partnerstatisztika és partnerforgalom | Ellenőrizve · implementálva | Vezető + helyi adatkör; nincs idegen partnerforgalmi részlet. | E03/E05/E21 |
| 83 | Kategóriastatisztika | Ellenőrizve · implementálva | Részfák/unió dupla összegzés nélkül; worker csak supervise és ármentes; hálózat külön. | E03/E06/E21 |
| 84 | Raktárstatisztika és kapacitásriport | Ellenőrizve · implementálva | Helyi/hálózati összesítés külön; súly és raklaphely külön, ismeretlen kapacitás nem nulla. | E03/E07/E21 |
| 85 | Termékleltárív, készlet- és mozgáskimutatás PDF | Ellenőrizve · implementálva | Képernyővel azonos helyi scope; workernek értékadat nélkül, teljes szűrt export. | E03/E22 |
| 86 | Minősítési munkalista PDF | Ellenőrizve · implementálva | Külön helyi operate; requester nem jogosult minősítési PDF-re. | E03/E12/E22 |
| 87 | Kategória-, raktárstatisztika PDF és raktári leltárív | Ellenőrizve · implementálva | Képernyős elemzési/raktári scope; hálózat nem idegen raktári leltár. | E03/E21/E22 |
| 88 | Igénylista PDF | Ellenőrizve · változatlan | TransferIntentPolicy látható igényhalmaza, szűrés és teljes export. | E15/E22 |
| 89 | Kitárolási munkalap PDF | Ellenőrizve · változatlan | Source pick; a kiválasztott korábbi task is ehhez az igényhez tartozzon. | E16/E22 |
| 90 | Átvételi és kézi/fuvaros betárolási munkalap PDF | Ellenőrizve · változatlan | Destination receive a konkrét stop/batch/item raktárában; kézi és fuvaros paritás. | E13/E18/E22 |
| 91 | Teljes rakodólista és manifest PDF | Ellenőrizve · változatlan | Source viewPlan; destination receive csak saját átvételi munkalaphoz elég. | E17/E19/E22 |
| 92 | Raktári feladatszámlálók és speciális alaprajz-hivatkozások | Ellenőrizve · változatlan | Policy szerinti feladattípusok és rekordok; jogosulatlan célalaprajz-link nincs. | E03/E23 |

## Feltárt hibák és célzott javítások

1. Az örökölt szállítólevél öt emoji-kódpontját nem támogatja a tényleges DejaVu Sans betűkészlet. Az új regresszió a Dompdf festési menetében a ténylegesen kiválasztott font Unicode-térképét vizsgálja; a javítás előtt elbukott. A három magyar állapotfelirat és két raktárfelirat mellől eltávolítottuk a piktogramot, a szöveg és elrendezés megmaradt. A nyomtatható nyíl megmaradt. Pending/completed/cancelled PDF-kérés is ellenőrzött.
2. A `RoleReference` általános helyi riportforrásai között tévesen szerepelt `reports.quality`. A minősítési PDF külön operate határa már helyes volt. Csak a leíró metaadat javult; az új HTTP-próba requesterrel tiltást, dispatch_operatorral engedélyt és változatlan 61 katalógussort ellenőriz.
3. A teljes böngészős csomag régi, közvetlenül látható felső füleket és worker pénzügyi mezőt feltételező teszteket is talált. A navigációs próbák a már létező közös Továbbiak-kezelőt használják; a fiókonkénti preferenciateszt egy mindkét fiók számára ténylegesen engedélyezett mezőt kapcsol, és külön ellenőrzi a worker ármezőjének hiányát. A saját admin inaktiválásának tiltása a teljes tesztadatkészlet további adminfiókjaitól függetlenül ellenőrzött; a valódi utolsó admin védelmének külön Laravel- és konkurenciatesztjei megmaradtak.

4. A termékleltár PDF-je még minden raktár összesítését állította, holott a lekérdezés helyesen a jogosult helyi raktárkört használta. A PDF felirata jogosult raktárakra pontosult; nincs készletszámítás- vagy jogosultságváltozás. A worker PDF-előnézet/letöltés szövegére új állítás épül. A termékkészlet súgója további vizsgálattal már helyesen, szerepkör/adatkör szerint működött, ezért annak meglévő logikája és adminszövege megmaradt; az új worker böngészős ellenőrzés a helyi minimumos magyarázatot is igazolja.
5. A hozzáférési mezőpreferencia-próba a teljes csomag sok korábbi raktára mellett már nem az első listalapon találta a saját rekordját. A fixture egyedi jelölőjére szűr; az elvárt létszám, mezőkapcsolás, visszaállítás és jogosultsági lefúrás változatlan.
6. A rakodólista geometriai tesztje a PDF betöltése közben, a helyet foglaló státuszsor mellett mért végleges előnézeti magasságot. Most a betöltési státuszsor eltűnésére és a tényleges, már nem foglalt iframe-re vár. A fejléc régi 60 px-es konstansa a közös 44 px érintési cél + 16 px térköz + 1 px szegély mellett elavult: a próba az egyetlen sorban középre rendezett, pontosan 44 px-es legnagyobb vezérlőt és a hozzá tartozó tényleges dobozgeometriát követeli meg. A nagy előnézeti magasság és a felszabaduló oldalsávszélesség szigorú követelménye megmaradt.

7. Egy időszakos Laravel-adatvédelmi teszthibát a véletlen CSRF-tokenben megjelenő „Ft” részlet okozott. Nem pénzügyi adatszivárgás történt. A teszt a teljes HTML attribútumaiban lévő token helyett a szöveges kimenetből tiltja a pénznemjelölést, miközben az egységár, pénzügyi metaadat és idegen raktár nyers HTML-beli tiltása megmarad. Szándékosan „Ft”-t tartalmazó teszttoken biztosítja a determinisztikus regressziót.

8. A kategóriaszűrő törlése helyes GET-kérést küldött, de növekvő tesztadathalmaz mellett túl lassan jelent meg az új oldal. Az alkalmazás közös view-projekciója minden részsablonnál újramásolta a teljes modell-/kollekcióstruktúrát adminisztrátornál is, pedig nála nincs mezőkorlátozás. A `BusinessReadProjection::data()` admin esetén most változatlanul továbbadja az értéket; a korlátozott szerepköröknél továbbra is másol és eltávolítja a tiltott mezőket. Ugyanazon elkülönített, 64 kategóriás HTTP-mintán 11,05 másodpercről 0,67 másodpercre csökkent a renderelés ideje. Ez egy célzott mérés, nem általános teljesítménygarancia. Az új regresszió admin → worker → admin sorrendben ugyanazokon a forrásmodelleken ellenőrzi az ár-, kontakt- és emailmezők szétválasztását és a forrásadatok sértetlenségét. A gyors raktárváltás és kategóriatörlés négy egymást követő, növekvő adathalmazú diagnosztikai ismétlése az eredeti időkorlátokkal sikeres.

9. A súgó átméretezési tesztje két külön böngészőhívással olvasta a láthatóságot és a geometriát. Közöttük a súgó szabályosan bezáródhatott, ezért a második olvasás null értéke teszthibát okozott. A nyitott állapotot és a változatlan, szigorú képernyőhatárokat most egyetlen DOM-olvasás ellenőrzi. Az eredeti hiba tíz ismétlésből háromszor jelentkezett; az atomi ellenőrzés tíz ismétlésből tízszer sikeres. Az alkalmazás súgókezelése nem változott.

A Chrome a régi BFCache-próbát `CacheControlNoStoreHTTPOnlyCookieModified` okkal elutasította: a helyes `no-store` és a Laravel titkosított HttpOnly munkamenetsütijének változása együtt kizárja a cache-t. Az alkalmazás fejléce és sütikezelése változatlan. Kizárólag az erre létrehozott böngészőkontextus listaválaszának tesztintercepciója teszi cache-elhetővé a mintát, az eredeti válasz `no-store` fejlécének kötelező ellenőrzése után. Így a valódi `pageshow.persisted` állítás és a korábbi in-memory rendezési vázlatot vizsgáló szigorú teszt megmaradt. A normál alkalmazás tényleges Vissza–Előre és jogvisszavonási próbái továbbra is az eredeti fejlécekkel futnak; nem állítjuk, hogy a termelési válasz minden Chrome-verzióban BFCache-be kerül.

## Teljes üzleti integráció és konkurencia

A `ShipmentDispatchTest::test_distinct_source_and_destination_users_complete_one_workflow_without_cross_warehouse_privileges` új, célzott ellenőrzés külön céloldali igénylővel, forrásoldali kitárolóval, forrásoldali manager supervisorral és céloldali átvevővel fut. A 12 darab 5 + 7-es kitárolása még nem vonja le a 20 darab fizikai készletet; a fuvarfeladás után a forrás 8 darab. A céloldali átvevő nem adhat fel, a forrásvezető és kitároló nem vehet át a célban. A részleges átvétel újraküldése nem könyvel kétszer. Az 5 + 7-es átvétel és betárolás után a célrekesz 12 darab, a hálózati fizikai és kitárolható készlet 20, tranzit 0. Az audit a tényleges végrehajtóhoz kötött. A célzott próba 22 ellenőrzése sikeres; a végleges teljes Laravel-csomag is tartalmazza.

A meglévő teljes csomag külön ellenőrzi a törzsadat-/csomagolás-/partnerarchívum-folyamatokat, a hierarchiát, IN/OUT/visszáru/minősítés/selejt korlátait, a részleges műveleteket, terhelési eltéréseket, változó kapacitást, legacy átmozgatásokat és fuvarokat. A `ShipmentDispatchTest::test_metrics_conserve_120_pieces_across_reservation_partial_picking_dispatch_receipt_and_putaway` a 120 darab fizikai + tranzit összegét minden lépésben megőrzi. Az adminisztrátori pozitív szerep sem kapcsolja ki a negatív készlet-/kapacitás-/állapotpróbákat.

A zárolási források, friss aktor/tagság, verziók, UUID-fingerprint és visszagördülési ágak ellenőrzöttek. A könyvelési zárolási sorrend termék → raktár → készletsor; több azonos típusú rekord rendezett azonosítóval záródik. Az olvasási jogosultság pillanatképe rövid, az üzleti írás zárolt friss ellenőrzése külön marad. A jogszerűen előbb véglegesített művelet későbbi jogvesztéskor nem törlődik. A determinisztikus próbák nem bizonyítanak minden elképzelhető terhelésre deadlock-mentességet; a meglévő tranzakciós újrapróbálás megmaradt.

A kezdeti 489 esetes Playwright-futás 473 sikeres és 16 hibás esetet adott. A későbbi, megszakított teljes futások csak diagnosztikai részeredmények; nem zöld zárófuttatások. A kategóriatörlés lassulásának és a súgóteszt versenyhelyzetének bizonyított okát a fenti 8–9. pont írja le. Az alkalmazás és a tesztek javítása után ismét teljes, szűrés nélküli futást végeztünk; annak eredménye alább szerepel.

A kezdeti 16 hibás eset konkrét felbontása:

| Esetek | Tesztfájlok | Bizonyított ok és javítás |
| --- | --- | --- |
| 1 | `category-statistics.spec.js` | Helyes kérés, túl lassú admin renderelés; közös projekció célzott gyorsítása, változatlan időkorlát. |
| 4 | `compact-layout.spec.js`, `manual-receipt.spec.js`, `warehouse-receiving-putaway.spec.js`, `warehouse-relocation.spec.js` | Az engedélyezett navigációs elem a Továbbiak menübe kerülhet. A közös navigációs segéd használata; az aktív állapot, feladatszámok, cél-URL és látható menü geometriája továbbra is kötelező. |
| 1 | `listing-standard.spec.js` | Worker számára szándékosan tiltott ármezőt kapcsolgatott. A preferencia elkülönítésének próbája közös engedélyezett mezővel és az ármező külön tiltásával fut. |
| 1 | `listing-views.spec.js` | A teljes adatállományban már több admin van. A saját fiók inaktiválásának tiltását a tényleges helyzethez tartozó két pontos magyar indok valamelyikével ellenőrzi. |
| 1 | `module-list-sorting.spec.js` | A Chrome a biztonságos termelési válasz BFCache-be kerülését kizárta. Külön tesztkontextusban kontrollált válasz, valódi `pageshow.persisted` megkövetelésével; az alkalmazás fejléce változatlan. |
| 6 | `role-overview.spec.js`, `user-module-polish.spec.js`, `user-module-usability.spec.js` (4 eset) | Más próbák adatainak lapozási hatása. Egyedi fixture-jelölő, illetve pontos email szerinti keresés; az eredeti adat-, késői válasz-, preferencia- és reszponzivitási állítások megmaradtak. |
| 1 | `shipments.spec.js` | Betöltés közbeni méretmérés és elavult fejlécmagasság-konstans; kész iframe és a közös érintési cél tényleges dobozgeometriájának ellenőrzése. |
| 1 | `workspace.spec.js` | A C szakasz két jogosult katalóguscélpontját még nem számolta. Mind a nyolc célpont és a tiltott felhasználómodul hiánya ellenőrzött. |

A későbbi súgóteszt-hiba és a CSRF-tokenes Laravel-hiba külön diagnózis; nem ezekhez a 16 esethez hozzáadott vagy elhallgatott záróeredmény.

## Automatizált futtatások

A végleges kódon, külön tesztadatbázisokkal futtatott ellenőrzések:

| Ellenőrzés | Tényleges parancs | Eredmény |
| --- | --- | --- |
| Teljes Laravel, szűrés nélkül | `php vendor/phpunit/phpunit/phpunit --colors=never --log-junit storage/framework/testing/9d49-closure-laravel.xml` | **1542 teszt, 19 804 assertion**, 0 hiba / 0 kihagyott, sikeres; 3:27 |
| Teljes Playwright, szűrés nélkül | PowerShell: `$env:INVENTORY_BROWSER_PORT='8024'`, majd `npm run test:browser -- --trace off --retries 0 --output storage/framework/testing/9d49-closure-browser-output` | **489/489 sikeres**, 0 hibás / 0 kihagyott / 0 retry; 31,7 perc |
| Teljes izolált MySQL-listázási/integrációs regresszió | `php tests/Concurrency/listings.php` | **514 teszt, 8020 assertion**, sikeres; 2:30 |
| Teljes MySQL üzleti konkurenciacsomag | `php tests/Concurrency/run.php` | **244 konkurenciaellenőrzés**, sikeres |
| A – írási jogosultsági versenyek | `php tests/Concurrency/business-writes.php` | **10 ellenőrzés**, sikeres; az eredeti hibát bizonyító pozitív kontrollal együtt |
| B – friss olvasási jogosultság régi MySQL-pillanatképnél | `php tests/Concurrency/business-reads.php` | **6 ellenőrzés**, sikeres |
| C – vezetői/jármű-/kiválasztási jogosultsági versenyek | `php tests/Concurrency/leadership-catalog.php` | **9 ellenőrzés**, sikeres |
| Külön készletmutató-konkurencia | `php tests/Concurrency/metrics.php` | **4 ellenőrzés**, sikeres |
| PDF-geometria, nyomtatás, tartalom és konfiguráció | Alábbi tíz tesztosztály együttes futtatása | **94 teszt, 2469 assertion**, sikeres; 0:47 |
| Production build | `npm run build` | Sikeres; Vite 3,08 s; az assetek a manifestben |
| Teljes munkafa whitespace-ellenőrzése | `git diff --check` | Sikeres, exit 0 |

A külön PDF-futtatás pontos parancsa:

```powershell
$env:INVENTORY_PDF_QA_DIR='pdf-qa-9c31-release'
php vendor/phpunit/phpunit/phpunit --colors=never --filter 'PdfSignatureLayoutTest|PdfPrintLayoutTest|ExportPdfTest|ReportPdfTest|WorksheetPdfTest|PdfConfigurationTest|WarehouseInventoryPdfTest|LoadingPlanPdfOptionsTest|ShipmentIntentLoadingPdfTest|NavigationPdfPresentationTest'
```

A PDF-osztályok a teljes Laravel-csomag részei is. A MySQL-listázási futtató a repository által kijelölt tesztosztályokat futtatja új, véletlen nevű MySQL-sémán; nem a teljes Laravel-csomag második neve. Az üzleti konkurenciacsomag nem indítja el automatikusan az A/B/C külön futtatókat, ezért azokat külön is végrehajtottuk. A készletmutató-próbák részben átfednek a fő konkurenciacsomaggal. **A táblázat számait nem adjuk össze.** Egyik meglévő tesztfuttató sem maradt ki.

A naplók figyelmen kívül hagyott helye `storage/framework/testing/9d49-closure-*.log`; a teljes Laravel-futás JUnit-eredménye külön XML. Nem kerültek verziókezelésbe. A korábbi futások eredményei történeti bizonyítékok, nem helyettesítik ezeket a záróeredményeket. A célzott diagnosztikai ismétlések nem a teljes böngészős csomag eredményei.

## Tényleges PDF- és böngészős hatókör

Az elkülönített `PdfPrintLayoutTest` 15 dokumentumtípus 62 PDF-változatát, összesen **229 oldalt** készített. Mindegyik oldal szövegkoordinátái a lapméreten belül maradtak. A kész PDF-vektorokból 15 ténylegesen aláírást tartalmazó dokumentum **31 vonala** külön mérve: 65 mm névleges szélesség, a keskeny háromoszlopos álló szállítólevélen 58,709 mm; 0,5 pt vonal és kb. 2,861 mm tényleges szövegtávolság. A kikapcsolt aláírásokat a renderelési tesztek külön ellenőrzik. Ez külön bizonyíték a CSS-forrás és Dompdf-dobozgeometria mellett.

Poppler-rendereléssel **23 reprezentatív oldalnézetet** néztünk át: mind a 15 dokumentumtípus első oldalát, továbbá 8 utolsó/fekvő/többoldalas/eltérő kapacitásállapotú oldalt. A hosszú, ismétlődő fejlécű kategóriariport utolsó oldala, a többoldalas leltár aláírása és az ismeretlen kapacitású megoszlás is szerepelt. Nem állítjuk, hogy a 229 oldalt mind egyenként vizuálisan átnéztük. A szöveges, jogosultsági, vakleltári, tájolási, teljes export- és adatintegritási ellenőrzések automatizáltak. A generált PDF-ek és renderképek ideiglenesek, nem átadandó csomag.

A teljes Playwright-konfiguráció telepített, headless Chrome-ot és egy workert használ, külön ideiglenes SQLite-adatbázissal, storage-dzsal és PHP-szerverrel. A közös komponensek meglévő méretpróbái 320–2560 px között, nagyított 24 px betűvel és a 320 × 256 px szélsőesetben is futnak. A tesztek érintést, billentyűzetet, fókuszt, első képkockát, mezőpreferenciát, szűrést/rendezést/lapozást, Vissza–Előre navigációt, késői választ és PDF-iframe-életciklust vizsgálnak. A natív PDF-olvasó belső kezelőszervei nem DOM-automatizáltak; az alkalmazás kerete, valódi PDF-bájtjai és letöltése igen. Teljes Firefox/Safari vagy valódi képernyőolvasós audit nem történt.

## Git, fájlok, migráció és konfiguráció

A 9/D.4.9 saját változtatása **37 fájl**: négy alkalmazás-/sablonfájl, négy Laravel-tesztfájl, tizenhat böngészős teszt/fixture és tizenhárom dokumentáció (a zárójelentéssel együtt). A lista a feladat eleji, normalizált munkapéldány-pillanatképhez viszonyított eltérés; a korábbi, ennél nagyobb változtatáskészlet külön megmaradt.

- `app/Support/BusinessReadProjection.php`
- `app/Support/RoleReference.php`
- `docs/9-d-4-zaroellenorzes.md`
- `docs/felhasznaloi-hozzaferes.md`
- `docs/hozzaferesi-attekintes.md`
- `docs/jogosultsagi-rendszer-irasi-jogok.md`
- `docs/jogosultsagi-rendszer-olvasasi-jogok.md`
- `docs/jogosultsagi-rendszer-uzleti-audit.md`
- `docs/jogosultsagi-rendszer-vezeto-es-katalogus.md`
- `docs/navigacio.md`
- `docs/pdf-alairas-es-felso-sav-regresszio.md`
- `docs/pdf-elonezet-es-modulnavigacio.md`
- `docs/pdf-es-riportok.md`
- `docs/raktarak.md`
- `docs/szerepkorok-es-jogosultsagi-matrix.md`
- `resources/views/pdf/inventory.blade.php`
- `resources/views/pdf/transfer.blade.php`
- `tests/Browser/access-overview-fixture.php`
- `tests/Browser/business-read-authorization.spec.js`
- `tests/Browser/category-statistics.spec.js`
- `tests/Browser/column-help-lifecycle.spec.js`
- `tests/Browser/compact-layout.spec.js`
- `tests/Browser/listing-standard.spec.js`
- `tests/Browser/listing-views.spec.js`
- `tests/Browser/manual-receipt.spec.js`
- `tests/Browser/module-list-sorting.spec.js`
- `tests/Browser/role-overview.spec.js`
- `tests/Browser/shipments.spec.js`
- `tests/Browser/user-module-polish.spec.js`
- `tests/Browser/user-module-usability.spec.js`
- `tests/Browser/warehouse-receiving-putaway.spec.js`
- `tests/Browser/warehouse-relocation.spec.js`
- `tests/Browser/workspace.spec.js`
- `tests/Feature/BusinessReadAuthorizationTest.php`
- `tests/Feature/ExportPdfTest.php`
- `tests/Feature/LeadershipCatalogAuthorizationTest.php`
- `tests/Feature/ShipmentDispatchTest.php`

Nem készült új adatbázis-migráció, függőség vagy konfigurációs változtatás. A meglévő migrációk friss tesztadatbázison a Laravel-, böngészős és MySQL-előkészítés során sikeresen végrehajtódtak. A helyi üzleti adatbázis migrációs állapotán nem változtattunk. A kizárólag olvasó `php artisan migrate:status --no-ansi` 51 lefutott és 0 függő migrációt jelzett. Új környezeti változó vagy termelési seeder nem szükséges ehhez a záróellenőrzéshez. A PHPUnit és Playwright konfiguráció, tesztkiválasztás, timeout és retry a hibák elfedésére nem változott.

A Git-ellenőrzés során nem volt staged fájl vagy törölt követett állomány. A kiindulási összehasonlítási alap egyetlen fájlja sem hiányzik. Nincs változtatás a `.env`-fájlokon, a konfigurációs vagy migrációs könyvtáron, a függőségfájlokon és a tesztfuttatási konfigurációkon. A korábban módosított `bootstrap/app.php` a megőrzött A/B jogosultsági middleware-regisztráció része, nem a mostani audit véletlen konfigurációs módosítása. A teljes megváltozott/verziókezelésre jelölt fájlkészleten futó privátkulcs-/AWS-/GitHub-/OpenAI-token-mintakeresés nem talált egyezést; ez mintakeresés, nem minden lehetséges titok felismerésének garanciája. Tesztnapló, tesztadatbázis, renderkép vagy buildtermék nem került a Git-diffbe. Az elkülönített teljesítménymérés ideiglenes tesztfájlját, a saját PDF-renderelési mappát és a jelen futások által generált böngészőképeket eltávolítottuk. A korábbi munkafájlok és régebbi tesztkimenetek megmaradtak. Nem készült átadandó képcsomag vagy ZIP.

## Korlátok, 9/D.5 és merge-ajánlás

**Merge-re kész az ellenőrzött hatókörben.** A végleges kódon minden kötelező zárócsomag sikeresen, teljes terjedelmében lefutott; nem maradt ismert, javítatlan kiadási akadály a vizsgált hatókörben. A 92 pontos forrás-/jogosultsági felülvizsgálat és a 61 műveletes katalógus egyeztetése elkészült. A merge, commit és push továbbra is kézi következő lépés; egyik sem történt meg.

Az ellenőrzés alkalmazásjogosultsági és integrációs audit, nem teljes GDPR-tanúsítás, penetrációs teszt vagy minden lehetséges versenyhelyzet bizonyítása. Korábban letöltött vagy megismert adat nem vonható vissza. Változatlan előtérben hagyott oldal nem távoli adattörlő: az új kérés és a háttérből/bfcache-ből visszatérés ellenőrzött. Az éles levelezés, infrastruktúra, biztonsági mentés és valódi nyomtató/Safari/Firefox/képernyőolvasó ellenőrzése külön környezeti munka.

A 9/D.5 nem indult el. Későbbi, külön jóváhagyandó feladat marad a még nem létező riportigények priorizálása (például termék-/ABC-, partner- vagy felhasználói export), az éles telepítési és adatkezelési dokumentáció véglegesítése, valamint a több böngészős és valós raktári felhasználói próba. Ezek nem létrehozott és nem automatikusan engedélyezett funkciók; nem szerepelnek meglévőként a 61 soros katalógusban.
