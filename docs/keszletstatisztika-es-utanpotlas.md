# Készletstatisztika és utánpótlás – 9/D.1

> 9/D.5.1: a három elemzési oldalhoz fejlécből elérhető [testreszabható PDF-riportok](keszletstatisztika-es-utanpotlas-pdf.md) készültek. Az alap készletszámítások változatlanok.

> 9/D.4.8/B: az alábbi korábbi fejlesztési beszámolók szerepkörös állításai történeti állapotot rögzítenek. A készletfogalmak és könyvelési szabályok változatlanok. A jelenlegi rekord- és mezőhatókör elsődleges leírása az [olvasási jogosultságok dokumentációja](jogosultsagi-rendszer-olvasasi-jogok.md).


## Modul és útvonalak

A bal oldali Készlet menüpont megmaradt. A közös felső modulnavigáció három nézete:

| Nézet | Útvonal | Cél |
|---|---|---|
| Készletlista | `GET /stock` (`stock.index`) | A meglévő közös készletlista, változatlan könyvjelzőkkel és műveletekkel |
| Statisztika | `GET /stock/statistics` (`stock.statistics`) | Aktuális készlet elemzése, egységes elemzési hatókörrel |
| Készlethiányok | `GET /stock/shortages` (`stock.shortages`) | Külön helyi és globális minimumproblémák, kifogyás és ismeretlen állapot |
| Utánpótlás áttekintése | `GET /stock/shortages/{stock}` (`stock.replenishment`) | Egy meglévő helyi készletsor pótlásának részletei |

A statisztikai útvonal `lookup=products&search=…` paraméterrel legfeljebb 12 szerveroldali termékválasztási találatot ad. A hiánylista a közös `suggestions=1` JSON-szerződést használja: nyolc javaslat és egy további találatot jelző adat. A termékkeresés név/SKU, a hiánylista név/SKU/közvetlen kategória és helyi nézetben raktárnév alapján működik, minden keresőszót ÉS kapcsolattal és literális `%`, `_`, `!` karakterekkel kezelve. Az ékezetkezelés a közös `ListingText` megoldása.

A felső navigáció a készletlista titkosított `StockListContext` állapotát megtartja. Az utánpótlási adatlap saját titkosított visszatérési kontextusa megőrzi a hiánylista keresését, szűrését, két rendezési szintjét, lapméretét és oldalát. Nincs szabadon megadható külső visszatérési URL.

## Hatókör és hozzáférés

Az új elemzőnézetek tudatosan szűkebbek a korábbi, dokumentáltan közös készletlistánál. A régi lista, törzsadatok és közös PDF-ek jogosultsági jelentése változatlan.

| Felhasználó | Új elemzési hozzáférés |
|---|---|
| Központi adminisztrátor | Minden raktár; globális termékminimumok; teljes hálózati készlet |
| Aktív raktáros vagy raktárvezető, helyi tagsággal | A tagság szerinti raktárak és az ezekben készletsorral rendelkező termékek; helyi hiányok |
| Tagság nélküli raktáros vagy raktárvezető | A régi közös készletlista továbbra is elérhető; az új elemzőfülek nem jelennek meg, közvetlen elemzési kérés 403 |
| Vendég, inaktív vagy kötelező jelszócserére váró fiók | A meglévő hitelesítési és munkamenet-védelem tiltja az új felületeket is |

Az új olvasási raktárkör a meglévő `request` képességgel rendelkező tagságokra épül: igénylő, kitároló, átvevő, felügyelő. A részletes utánpótlási munkafolyamat megtekintéséhez a célraktárban `receive` képesség vagy adminisztrátori jog kell. A csak helyi készletolvasás nem ad automatikusan átvételi, fuvar- vagy igénykezelési jogot. A helyi lista a nem teljesen látható utánpótlást nem állítja nullának; hozzáférési magyarázatot mutat.

A globális termékminimum összehasonlítását csak adminisztrátor kapja. Egy vezetői globális szerepkör önmagában nem szélesíti ki az új elemzés helyi raktárkörét. A manipulált raktár-/termékazonosító, a globális mód közvetlen megnyitása és a keresési javaslat ugyanazt a raktárhatárt ellenőrzi. Az új oldal nem sorol fel idegen raktári forrásajánlást. A kategóriatörzs nevei a meglévő közös katalógus metaadatai; a kategóriák mennyiségi adatai viszont a jogosult hatókörből származnak.

A meglévő készletkezelő szerepkörök már látják a jelenlegi egységárat; nincs külön árrejtési policy. Az új készletérték ezt a szabályt követi, de kizárólag a jogosult készletkörből számol. Minden új HTML-/JSON-válasz `private, no-store`. A megőrzött oldal visszatérése friss szerveroldali olvasást indít. Egy korábban jogszerűen megjelenített információ emberi ismerete ettől nem vonható vissza.

## Közös adatforrás és pillanatkép

`StockAnalysisScope` → `InventoryMetrics::stockRows()` → `WarehouseStockAvailability::listingRows()`.

Az egész oldal adatai `InventoryReadSnapshot::run()` alatt készülnek. Nincs új készlet-, foglalási vagy tranzitnyilvántartás, tárolt aggregátum vagy új író szolgáltatás. A megtekintés nem indít üzleti állapotváltozást. A mutatók a [9/C fogalmi referencia](keszletmutatok.md) szerinti értékek:

- Fizikai, kitárolható, közvetlenül kiadható, elhelyezett, inaktív tárhelyen lévő, foglalt, elkülönített, aktívan összekészített és betárolásra váró mennyiség a közös vetületből.
- A fizikai készletérték pontos decimális `StockValue`-összeg, aktuális egységáron, a fizikai állomány egészére; nem bevétel vagy történeti bekerülési érték.
- A tényleges tranzit a régi függő átmozgatások és az új, még át nem vett `ShipmentTransitItem.remaining_quantity` uniója. Jóváhagyott igény és foglalás nem tranzit.
- A fizikai állomány és a tranzit összege csak adminisztrátor minden raktárat lefedő hatókörében kapja a „Hálózati készlet” nevet. Kategória-/termékszűrés ebben a körben megengedett.
- Egy raktárnál külön szerepel a beérkező és kimenő, megtekinthető tranzit. Több jogosult raktárnál egy tranzitsor a tranzitfőösszegben egyszer számít; ugyanaz a sor az irányonkénti be- és kimenő részadatban is szerepelhet. Ezeket nem adjuk össze hálózati mutatóként.

Nem adminisztrátornál a tranzit a meglévő `ShipmentPolicy` forrásoldali kitárolási vagy céloldali átvételi láthatóságát követi. A felirat külön jelzi, hogy ez jogosultság szerinti részhalmaz.

## Statisztika és diagramok

Raktár, kategóriaág és opcionálisan pontos termék szűrhető. A kategóriaág tartalmazza a közvetlen és leszármazott termékeket, minden készletsort egyszer számolva. A szűrők minden felső mutatót és diagramot egységesen módosítanak. A termékválasztó nem tölti le a teljes terméktörzset; a késői válaszokat sorszám és megszakítás védi. Üres készletsorhalmaz és létező nullás állomány külön jelzést kap; az ismeretlen elérhetőség nem lesz nulla.

A fizikai összetétel a meglévő gyűrűdiagram: tárhelyen + szabadon álló, nem elkülönített + elkülönített + összekészített + betárolásra váró. A foglalás részhalmaz, nem külön szelet; a tranzit kívül marad. Az elérhetőségi blokk ezzel szemben szándékosan átfedő fogalmakat sorol fel, ezért nem gyűrűdiagram.

A sávdiagram raktár vagy kategória szerint csoportosít; fizikai, kitárolható, közvetlenül kiadható készlet vagy fizikai készletérték választható. A rendezés a kiválasztott mutató pontos értéke alapján csökkenő, ismeretlenekkel a végén, stabil név/azonosító holtversennyel. A legnagyobb ismert csoport 100%-os sávot kap; ez relatív skála, nem a teljes készletből vett százalék. Az összes csoport elérhető, a hosszú lista görgethető.

A kategóriabontás a `CategoryStatistics::rollUp()` és `CategoryAnalytics::slices()` meglévő aggregációját használja. A hézagos azonosítók kezelése megmarad. Egy kiválasztott ág közvetlen termékei és közvetlen gyermekágai külön, egymást kizáró csoportok; kategória nélküli termékhez szükség esetén külön csoport tartozik. Hibás hierarchiánál nincs kitalált kategóriaeloszlás. A közös `StockStatisticsCharts` és `StatisticsPresentation` kezeli a nulla, nagyon kis pozitív és ismeretlen megjelenítést. Nincs történeti adatokból nem igazolható idősor.

## Helyi és globális készlethiány

`StockShortages` külön lekérdezési módokat ad:

- Helyi sor: meglévő termék–raktár készletsor, helyi `stocks.min_quantity` és ugyanennek kitárolható mennyisége. Nem épül mesterséges termék × raktár hiánymátrix.
- Globális sor: termékenként egyszer, a teljes globális kitárolható készlettel. Saját minimum, különben közvetlen kategória alapminimuma; nincs új ősöröklési szabály. Készletsor nélküli termék ismert nulla lehet.

A hiány `max(minimum − kitárolható, 0)`, csak ismert elérhetőség és beállított minimum esetén. Pontosan a minimum nem hiány; nulla minimum beállított érték, NULL nincs beállítva. Kifogyásként csak az ismert elérhetőségű, nulla fizikai mennyiség szerepel. A fizikailag meglévő, de nem kitárolható áru külön szűrhető; ismeretlen elérhetőséget nem nevezünk kifogyottnak vagy megfelelőnek.

A helyi és globális hiányszám nem közös összeg. Raktárszűrés nem hasonlítja a helyi készletet globális termékminimumhoz; globális nézetben raktárszűrés nem alkalmazható. A kategóriaág minimuma továbbra is a Kategóriastatisztika feladata, arra külön hivatkozás vezet.

A felső számlálók a teljes keresett és szűrt hatókörből készülnek, állapotszűrőtől és oldalszámtól függetlenül. A közös listakomponensek biztosítják a kereső → Szűrők → Rendezés sorrendet, két rendezési szintet, stabil teljes szerveroldali sorrendet, fejlécből rendezést, lapozást és táblázat/kártya nézetet. Az oszlopválasztó a fejléc jobb végén, a kártyás Mezők gomb a nézetváltó előtt van. A termék és kritikus állapot, illetve a hiány nem rejthető el. A műveletek a közös hárompontos menüben vannak. A megjelenítési preferenciák fiókonként, a helyi és globális hiánynézethez külön kulccsal tárolódnak.

## Utánpótlás és igény-előkészítés

A meglévő `ReplenishmentSuggestions::query()` változatlan alapképlete: helyi minimum − kitárolható készlet − tényleges beérkező tranzit. A hiánylistán az aktuális hiány ettől külön marad. A „További utánpótlásra szorul” szűrő ugyanennek a pozitív nettó igénynek felel meg, így adminisztrátornál azonos hatókörben egyezik a dashboard javaslatszámával.

Az összes megengedett forrást felsoroló `donors()` ugyanazt a közös forrásszabályt hívja, mint a dashboard legjobb forrása: `min(közvetlenül kiadható, kitárolható − forrás helyi minimum)`. A foglalás, elkülönítés, összekészítés, betárolási védelem és inaktív rekesz a közös elérhetőség részeként csökkenti a forrást. Az ajánlat független javaslat, nem több sor együttes készletígérete.

A részletek külön mutatják az aktív, még fel nem adott igényt, annak foglalását/összekészítését és a tényleges tranzitot. A részátvételnél csak a maradék tranzit. A lezárt, betárolt igény nem jelenik meg folyamatban lévőként; a még betárolásra váró átvétel releváns marad. A foglalás és picking nem egy második beérkező mennyiség. Meglévő feladás előtti igénynél először annak ellenőrzését kérjük, és nem kínálunk újabb előkitöltő gombot.

Az „Igény előkészítése” a meglévő `transfer-intent-pages.create` űrlapot nyitja `product_id`, `from_warehouse_id`, `to_warehouse_id`, `quantity` adatokkal. A mennyiség a nettó szükséglet és a donor többlete közül a kisebb. Az adatlap megtekintése és az előkitöltés semmit nem hoz létre. A tényleges igény benyújtása explicit felhasználói művelet a meglévő UUID-védett szolgáltatásban. Az eredeti bizonytalan beküldés helyreállítása elsőbbséget élvez az új előkitöltéssel szemben.

Az igénylétrehozás a korábbi folyamat szerint igényt rögzít, nem foglal készletet. Nem vezettünk be új készletígéretet a benyújtáskor: a meglévő jogosultsági és mezőellenőrzések futnak, a foglalás és végrehajtás később friss, zárolt állapotból ellenőriz. Egy korábban látott ajánlás nem garantált készlet. A forrás és cél szerkeszthető a meglévő szabályok szerint.

A dashboard elrendezése és beállításai megmaradtak. Az adminisztrátori termékhiány-fejléc a globális hiánylistára, az utánpótlási fejléc az új nettó helyi nézetre, a jogosult céloldali sorhivatkozás konkrét utánpótlási részletekre vezet. A korábban közös dashboard és az új helyi tagság szerint korlátozott lista hatóköre nem adminisztrátornál eltérhet; ezt nem hozzuk mesterségesen azonos számra.

## Ellenőrzések és helyi referenciák

Az új `StockAnalysisTest` a közös mutatókkal való egyezést, decimális értéket, helyi/globális határt, hézagos kategóriaazonosítókat, diszjunkt csoportokat, nulla/NULL/pontos minimumot, hiányzó helyi sort, ismeretlen elérhetőséget, inaktív rekeszt, valódi részleges pickinget és új/régi tranzitot, részátvételt, donorvédelmet, igények átfedésmentes megjelenítését, keresést, rendezést, lapozásfüggetlen számokat és hozzáférés-visszavonást ellenőrzi. A lekérdezésszám 60 további termék/készletsor mellett is változatlan; a korábbi nagy kategória-/készletregressziók is megmaradnak. Ez nem éles teljesítménygarancia.

Az új nyolc Playwright-eset a tényleges navigációt, szerveroldali termékválasztást, késői választ, lefúrást, hatókört, hiánytípusokat, védett oszlopokat, előkitöltött igény explicit benyújtását, szerepkört, rendezést, böngészős visszatérést, lapozást, valamint a 320/375/768/1024/1440/1920/2048 px szélességet, alacsony ablakot és nagy betűméretet vizsgálja. Nem csak DOM-elemek létét ellenőrzi. Képcsomag vagy ZIP nem készül.

2026. december 1-jén az új lekérdezések külön READ ONLY / REPEATABLE READ tranzakcióban igazolt helyi eredményei:

| Mutató | Érték |
|---|---:|
| Fizikai / kitárolható / közvetlenül kiadható | 3610 / 3216 / 2422 db |
| Tárhelyen / szabadon álló / elkülönített | 794 / 2432 / 63 db |
| Összekészített / betárolásra váró / foglalt | 320 / 1 / 10 db |
| Inaktív tárhelyen / ismeretlen sor | 0 db / 0 sor |
| Tényleges tranzit / hálózati készlet | 366 / 3976 db |
| Fizikai készletérték | 27 659 550,00 Ft |
| Helyi / globális minimum alatt | 28 készletsor / 7 termék |
| Kifogyott helyi / globális | 3 készletsor / 1 termék |

Ezek megfigyelt adatok, nem beégetett értékek. Az ellenőrzés előtti és a végső futások utáni 47 üzleti tábla tartalmi összevetése is változatlan. Az összes megfigyelt készletmutató egyezik a kiindulási állapottal.

| Futás | Eredmény |
|---|---|
| Célzott Laravel (készlet, kategória, navigáció, dashboard, igények, foglalás, feladás/átvétel, jogosultság, riport) | 255 sikeres, 3489 állítás |
| Új böngészős készlet, a végleges build után ismételve | 8/8 sikeres, 22,4 s; újrapróbálás nélkül |
| Végleges kapcsolódó Playwright-regresszió | 98/98 sikeres, 0 hibás / kihagyott / újrapróbált; 5,2 perc |
| Izolált MySQL-listák, készletmutatók és riportok | 315 sikeres, 3186 állítás |
| Teljes izolált MySQL-konkurencia | 244 sikeres versenyellenőrzés |
| Külön régi tranzit–utánpótlás | 4 sikeres versenyellenőrzés |
| Production build | Sikeres |
| `git diff --check` | Sikeres |

A MySQL-futtatók saját véletlen nevű sémát hoznak létre és törölnek. A böngészős futtató saját ideiglenes SQLite-állományt és tárolókönyvtárat használ. A helyi Laragon-adatbázist nem migrálják, nem seedezik és nem állítják vissza. A végleges alkalmazáskódról ellenőrzőösszeg készült, hogy az eredmények ugyanahhoz az állapothoz tartozzanak.

A kész build utáni külön nyolcesetes ellenőrzés egyik indítása még a tesztek előtt, a helyi tesztkiszolgáló készenléti ellenőrzésénél megállt. Másik szabad helyi porton a teljes nyolcas készlet sikeres; ez az indulási kísérlet nem alkalmazásteszt-eredmény.

A fejlesztés közben javított hibák: az új táblázat szűk műveleti oszlopának túlcsordulása (közös hárompontos menüvel javítva), a MySQL-ben foglalt `out` oszlopálnév (egyértelmű `out_count` névre cserélve), valamint az oszlopdefiníció kezdeti hibás bekötése. A globális minimum súgója a termékminimumot, a helyi nézeté a helyi minimumot magyarázza. Az első kapcsolódó böngészős futás 97 sikeres és egy elavult raktáros navigációs elvárás miatt hibás esetet adott; a tesztben az adminisztrátori és raktáros célútvonalat külön ellenőrizzük, a hozzáférési szabály nem lazult. A tesztadatok és a meglévő felső navigációt ellenőrző elvárások a tényleges modellhez/felülethez igazodnak; a mennyiségi és biztonsági elvárások nem gyengültek.

## Futtatási parancsok

- `php artisan test --compact --filter='StockAnalysisTest|CategoryAnalyticsTest|InventoryMetricsTest|AppNavigationTest|StockListTest|StockListingTest|DashboardOverviewTest|TransferIntentPagesTest|ContextHelpAndChartsTest|CategoryStatisticsTest|WarehouseCapacityTest|ReplenishmentTest|TransferStockReservationTest|ShipmentReceivingTest|ShipmentDispatchTest|UserAccessTest|PrivacyAuditTest|ReportPdfTest'`
- `npm run test:browser -- tests/Browser/stock-analysis.spec.js tests/Browser/stock.spec.js tests/Browser/stock-views.spec.js tests/Browser/inventory-metrics.spec.js tests/Browser/category-statistics.spec.js tests/Browser/context-help.spec.js tests/Browser/warehouse-statistics.spec.js tests/Browser/listing-standard.spec.js tests/Browser/compact-layout.spec.js tests/Browser/dashboard.spec.js tests/Browser/dashboard-replenishment.spec.js tests/Browser/transfer-intents.spec.js --trace off --retries 0 --output storage/framework/testing/9d1-browser-verified` (a végleges kapcsolódó futás portja 8024, `INVENTORY_BROWSER_PORT`).
- `php tests/Concurrency/listings.php`, `php tests/Concurrency/run.php`, `php tests/Concurrency/metrics.php`.
- `npm run build`, `git diff --check`.

## Fő implementációs fájlok

- `app/Support/StockAnalysisScope.php`: közös raktári/termék-/kategóriahatár, jogosult raktárak és tranzit.
- `app/Queries/StockAnalytics.php`: elemzési összesítők és diszjunkt csoportok; `StockShortages.php`: külön helyi/globális hiánylista és teljes halmazból számított összesítők.
- `app/Http/Controllers/StockAnalysisController.php`: a csak olvasó oldalak, keresés és utánpótlási áttekintés.
- `resources/views/components/stock-layout.blade.php`, `resources/views/stock/statistics.blade.php`, `shortages.blade.php`, `shortage-table.blade.php`, `shortage-field.blade.php`, `replenishment.blade.php`: új nézetek a közös komponensekkel.
- `resources/js/components/stock-analysis-filters.js`: a szerveroldali termékválasztás késleltetése és régi válaszok kizárása.
- `TransferIntentPageController`, `transfer-intents/create.blade.php`, `transfer-intent-create.js`: a meglévő igényűrlap opcionális, validált előkitöltése.
- `CategoryAnalytics`, `CategoryStatistics`, `StockStatisticsCharts`, `stock-distribution.blade.php`, `InventoryHelp`, `ListingText`, `ListingColumns`, `AppNavigation`: a közös megoldások célzott újrafelhasználása/bővítése.
- `StockAnalysisTest` (20 új Laravel-eset), `stock-analysis.spec.js` (8 új böngészős eset), `stock-analysis-fixture.php`: izolált regressziók; a kapcsolódó régi tesztek megmaradtak.

## Határok

Nincs új migráció, konfiguráció vagy függőség. Az új szűrők és előkitöltés validációs hibaüzenetei is magyarul jelennek meg. A szokásos frontend build szükséges. Nincs új PDF-export, ABC-elemzés, történeti készletpillanatkép, automatikus beszerzés/átmozgatás vagy megváltozott minimumszabály. A teljes alkalmazásszintű Laravel- és Playwright-zárófuttatás a 9/D.5 feladata; a mostani célzott eredmények nem helyettesítik azt. A 9/D.1 végén a fejlesztés megáll; nincs automatikus commit, push, merge vagy ágváltás. Az ág változatlanul `feature/keszlet-elemzes-es-utanpotlas`, HEAD: `1d08752f10f8ee5b51af14dcca12325b3d8651d6`. A munkakönyvtár 43 szándékosan módosított vagy új fejlesztési/dokumentációs fájlt tartalmaz. Nincs bekerülő konfiguráció, titok, helyi adatbázis vagy generált képcsomag. Az ideiglenes olvasási segédszkript és a futások saját kép-/PDF-/ZIP-állományai eltávolítva. Nyitott funkcionális regresszió az elvégzett ellenőrzésekben nem maradt.


## 9/D.1.1 – Célzott UX-finomítás

A felső szűrők csak a raktár/kategória/termék hatókörét adják meg. A mutató és csoportosítás a Készletmegoszlás kártyájában van; a mezők ugyanahhoz a GET-űrlaphoz tartoznak a `form` attribútummal, ezért kölcsönösen megtartják az URL hatókörét és beállításait. A kiválasztott mutató/csoportosítás az alcímben is látszik, a szerveroldali csökkenő sorrend és közös skála megmaradt. A fő kártyák készletértékét itt nem ismételjük meg. A közös diagram korábbi fogyasztóinak alapbeállításai változatlanok.

A Készletelérhetőség három, fizikai készlethez viszonyított összehasonlító sávot mutat pontos darabszámmal, közös százalékformázással és súgóval. A sávok nem összeadandók. Nulla fizikai készletnél nincs arány/sáv; ismeretlen vagy a `0 ≤ közvetlen ≤ kitárolható ≤ fizikai` sorrendet sértő állapotnál nem rajzolunk normál sávot, nem korlátozzuk mesterségesen 100%-ra az értéket. A további öt átfedő állapot külön kompakt blokk. Új készletszámítás nem készült; ez a már kiszámított mutatók megjelenítési ellenőrzése.

A nézetek felirata Helyi készlethiányok / Globális készlethiányok. Az aktív összesítő jelölt és billentyűzetes fókuszt kap. A fizikai kifogyás a pozitív minimumhiánnyal együtt is felismerhető. A helyi oszlop neve Raktár, változatlan `warehouse` mezőkulccsal. Globális módban a minden sorban azonos raktármező nem jelenik meg; a nézetenkénti preferenciák és a rendezési szerződés megmaradnak. A globális fejléc elmagyarázza az eloszlás és hálózati hiány különbségét, automatikus beszerzési következtetés nélkül.

A jogosult helyi sorok Utánpótlási lehetőségek hivatkozása a progresszió oszlopból és kártyáról közvetlenül elérhető. A hárompontos menü is megmarad. Nincs soronkénti új adatlekérés; ugyanaz a céloldali jogosultság és utánpótlási adatlap marad. A feliratok úton lévő utánpótlást, illetve jóváhagyásra váró vagy előkészítés alatt álló igényt különböztetnek meg; nem ígérnek biztos feladást. A hiány, a várható fedezet és a további pótlás lehetősége továbbra is külön állapot.

Érintett: `stock/statistics.blade.php`, új `stock/availability-analysis.blade.php`, a közös `stock-distribution.blade.php`, `stock/shortages.blade.php`, `shortage-table.blade.php`, `shortage-field.blade.php`, `replenishment.blade.php`, `ListingColumns`, valamint a célzott Laravel/Playwright tesztek. Készlet-, minimum-, utánpótlási, tranzakciós és jogosultsági szolgáltatás nem változott, migráció vagy új függőség nincs. A korábbi referenciaadatokat nem módosítottuk; a százalékpróba 3610/3216/2422 értékből 100,0%/89,1%/67,1%-ot igazol, ezek tesztbemenetek, nem alkalmazáskonstansok.

Ellenőrzés: célzott Laravel 114 sikeres teszt, 866 állítás. Kapcsolódó Playwright: 32/32 sikeres, 0 hibás / kihagyott / újrapróbált (1,8 perc). Izolált MySQL-listák és riportok: 316 sikeres teszt, 3198 állítás; saját adatbázisa eltávolítva. Production build és git diff --check sikeres. A képernyőgeometriai próbák mind a hét szélességet lefedik. Új konkurenciafuttatás nem szükséges: üzleti szolgáltatás és tranzakció nem változott. A helyi üzleti adatbázisba írás nem történt, kizárólag izolált tesztadatbázisok módosultak. Az ág változatlan, commit/push/merge/ágváltás nem történt. Az ideiglenes tesztképek eltávolítva. Teljes alkalmazásszintű zárófuttatás továbbra is 9/D.5.

### 9/D.5 – PDF-finomítási feljegyzés

A készletkimutatásnál vizsgálandó a megfelelő alapértelmezett tájolás, a kompaktabb álló elrendezés, az értelmes oszlopszélességek, további választható PDF-mezők, következetes hiányjelzés, és a tényleges PDF-oldalak vizuális ellenőrzése hosszú fejlécekkel/kategórianevekkel. A 9/D.1.1 nem alakítja át a PDF-rendszert.

## Aktuális adathatókör – 9/D.4.8/B

A korábbi fejlesztési beszámolók szerepkör- és tesztadatai a készítéskori állapotot mutatják. A jelenlegi olvasási szabályok elsődleges leírása az [olvasási jogosultságok](jogosultsagi-rendszer-olvasasi-jogok.md). Worker számára nincs ár, érték vagy ABC. A közös operatív listák helyi tagságra, a részletes termék-/kategóriaelemzések worker esetén helyi supervise raktárakra szűrtek. A manager külön hálózati összesítést választhat, idegen raktári lefúrás nélkül. Partnerforgalom csak admin vagy helyi tagsággal rendelkező manager számára érhető el. A meglévő PDF ugyanazt a rekord- és mezőhatókört követi, mint a képernyő. A mennyiségi és könyvelési igazságforrások nem változtak.
