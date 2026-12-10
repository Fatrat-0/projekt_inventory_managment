# Készletmutatók – 9/C.1–9/C.2 műszaki referencia

> 9/D.4.8/B: az alábbi korábbi fejlesztési beszámolók szerepkörös állításai történeti állapotot rögzítenek. A készletfogalmak és könyvelési szabályok változatlanok. A jelenlegi rekord- és mezőhatókör elsődleges leírása az [olvasási jogosultságok dokumentációja](jogosultsagi-rendszer-olvasasi-jogok.md).


## Adatforrás és hatókör

Az elsődleges raktári darabszám a `stocks.quantity` (termék–raktár pár, nulla sor is megengedett). A `WarehousePlacement` fizikai elhelyezést tartalmaz, nem külön készletet. A munkafolyamatok tételeit ezért nem szabad automatikusan hozzáadni a `stocks` egyenlegéhez.

A közös, **csak olvasó** réteg az `App\Queries\InventoryMetrics`. A `stockRows()` a már meglévő `WarehouseStockAvailability::listingRows()` vetületét használja. A régi `Stock.available_quantity` részleges `P−Q−B` segédérték belső kompatibilitási célra megmarad, új összesítő nem épül rá. A kézi elhelyezés választója is a közös `loose_quantity` vetületből kapja az elhelyezhető darabszámot. Ugyanazt az alkalmassági és konzisztenciaellenőrzést kapja, mint a műveleti `snapshot()` / zárolt `snapshotForUpdate()`. A mentéskori ellenőrzést az olvasási vetület nem helyettesíti.

Az aggregáció SQL-ben történik, csoportosítható termék, raktár vagy közvetlen kategória szerint. A hívó a saját szűrését a sorokra alkalmazza. A készletlista teljes szűrt halmazt összesít; a terméklista lábléce szándékosan **oldalösszesítő**. A terméklista raktárszűrője továbbra is a termék jelenlétét szűri, a termék összesített darabszáma globális marad.

## Fogalmak és képletek

Jelölések egy készletsorra: `P` fizikai, `Q` elkülönített, `A` elhelyezett, `I` inaktív rekeszben tárolt, `S` aktívan összekészített, `B` betárolásra váró, `R` aktív forrásfoglalás fennmaradó része.

| Felirat / fogalom | Jelentés és képlet | Elsődleges adatforrás |
| --- | --- | --- |
| Fizikai készlet | `P`; a raktárban nyilvántartott teljes mennyiség, védett tételekkel együtt | `stocks.quantity` |
| Tárhelyen | `A`; aktív **és inaktív** rekeszben elhelyezett áru | `warehouse_placements.quantity`, készletsor szerint összegezve |
| Inaktív rekeszben | `I ⊆ A`; fizikailag megvan, nem kitárolható | placement + azonos raktárhoz tartozó `warehouse_locations.active = false` |
| Tárhely nélküli fizikai készlet | `P − A`; minden rekeszen kívüli áru, tehát az elkülönített, összekészített és betárolásra váró mennyiséget is tartalmazza | közös `physical − assigned`, `stocks` és elhelyezések |
| Szabadon álló, nem elkülönített | `L = P − Q − A − S − B`; nincs rekeszben, összekészítve vagy betárolási védelem alatt; forrásfoglalás még vonatkozhat rá | közös vetület `loose_quantity` |
| Lefoglalt készlet | `R`; még ki nem tárolt, aktív igényfoglalás | `transfer_stock_reservations`, `status=active`, `remaining_quantity` |
| Összekészítve | `S`; aktív picking feladat már kivett, még fel nem adott mennyisége | `warehouse_transfer_tasks`, `type=picking`, `status∈{in_progress,picked}`, `dispatched_at IS NULL`, `staged_quantity` |
| Betárolásra vár | `B`; már átvett fizikai készlet, újabb felhasználás ellen védve | pozitív `shipment_receipt_items.pending_putaway_quantity` + `manual_receipt_batches.pending_putaway_quantity`, termék–célraktár szerint |
| Elkülönítve | `Q`; minősítésre váró visszáru, a fizikai készlet része | `stocks.quarantined_quantity`; történet: `ReturnQualityAction` |
| Kitárolható összesen / Kiadható készlet | `F = L + (A − I) − R`; a tárhelyekről is kivéve felhasználható mennyiség | közös `pickable_quantity` / aggregált `available` |
| Közvetlenül kiadható | `D = min(L, F)`; rekeszes kivétel nélkül biztonságosan felhasználható mennyiség | közös `direct_issue_quantity` |
| Úton lévő | `T`; ténylegesen feladott, még át nem vett mennyiség | régi `inventory_transfers.status=pending` mennyiség + új `shipment_transit_items.status=in_transit`, pozitív `remaining_quantity` |
| Várható beérkező | a tényleges `T` célraktár és termék szerinti összege; nem szállítási ígéret | `InventoryMetrics::transitRows()` |
| Teljes hálózati készlet | `ΣP + ΣT`; egy tranzittétel rendszerszinten egyszer számít | `InventoryMetrics::networkTotals()` egyetlen SQL-utasításban |
| Üzletileg elérhető készlet | ebben a verzióban `ΣF`, nem a teljes nem elkülönített fizikai állomány | közös aggregáció |
| Fizikai készletérték | `Σ(P × termék aktuális egységára)`; nem történeti bekerülési vagy számviteli érték | `Product.price` (`DECIMAL(10,2)`), `StockValue` |

A darabszámok összegezhetők raktár, termék vagy teljes rendszer szerint. A hálózati tranzitnak külön forrása és célja van: mindkét raktár munkalistáján szerepelhet, de ettől még hálózati összegben csak egyszer adható hozzá. A `networkTotals()` globális vagy termékszintű mutató, nem két raktár tranzitszámlálóinak összege.

A műveleti `WarehouseStockAvailability::snapshot().unassigned_quantity` ettől eltérő, régi belső forrásnézeti mező: `P−A−S−B`. Ebben az összekészített és betárolásra váró tételeket már külön kezeli a forrásválasztó, az elkülönített rész még benne van. Nem használjuk a teljes, rekeszen kívüli fizikai mennyiség szinonimájaként. Az elhelyezhető szabadon álló mennyiség `L`, a közvetlenül kiadható mennyiség `D`.

### Átfedések és ismeretlen adatok

- Az érvényes fizikai tárolási bontás: `P = A + L + Q + S + B`. A foglalás **nem** hatodik tárolási szelet: a rekeszben vagy szabadon álló áru részhalmaza.
- A rekesz foglaltsága és a rendelkezésre állás két dimenzió. Egy foglalt áru továbbra is lehet rekeszben. `R` nem vonható le ismét a fizikai készletből.
- Picking közben a maradék foglalás csökken, az összekészített mennyiség nő. A `WarehouseTransferAllocation` a kivétel auditja, nem új egyenleg. Feladás után a feladat történeti `staged_quantity` értéke megmarad, de `dispatched_at` miatt már nem aktív összekészített készlet.
- A valódi nulla ismert adat. A hiányzó minimum `NULL`, nem nulla. Ismeretlen elérhetőség esetén `NULL` marad a teljes érintett aggregáció is, akkor is, ha a többi sor számítható. A felület „Nem állapítható meg” állapotot mutat.
- Hibás tárolási/foglalási összefüggésből nem készül kitalált nulla vagy megtévesztő összetételdiagram. A fizikai darabszám ettől még ismert lehet.
- A tömeg és a raklapigény hiányát ez a réteg nem alakítja nullává. A kilogramm, raklaphely és darabszám külön dimenzió.

## Tranzit és mennyiségmegmaradás

Régi folyamat: `InventoryService::startTransfer()` a forrásból ténylegesen kivonja az árut, és `pending` átmozgatást hoz létre. `finalizeTransfer()` átvételnél a célhoz, visszavonásnál a forráshoz adja vissza; a lezárt rekord már nem tranzit.

Új folyamat: `TransferIntent` létrehozása/jóváhagyása és a fuvarterv készletsemleges. A forrásfoglalás és picking a `P` részeit védi. `ShipmentDispatchService` + `InventoryService::bookShipmentDispatch()` atomikusan csökkenti a forrás fizikai készletét és létrehozza a `ShipmentTransitItem` tételeket. `ShipmentReceiving` + `bookShipmentReceipt()` a tényleges átvett mennyiséggel növeli a célt és csökkenti a tranzit maradékát. A `ShipmentReceiptItem` ezután fizikai készletbe már beleszámító betárolási védelem. A betárolás elhelyezést és védelmi állapotot változtat, `P` értékét nem növeli újra.

Az új, párhuzamos utánpótlás–átvétel teszt régi külső tranzakció mellett igazolt holtpontot talált: az átvétel tranzittétel → termék, az utánpótlás termék → tranzittétel sorrendben zárolt. A célzott javítás után az átvétel a zárolt fuvarmegálló aktuális hozzárendeléseiből zárolt olvasással állapítja meg az érintett termékeket, és rendezett termékzárakat vesz fel a tranzitsorok előtt. Ez nem változtatja meg a könyvelt darabszámot vagy az ismétlésvédelmet. A konkurenciapróba rendes és korábban megnyitott külső tranzakcióval is ellenőrzi mindkét művelet sikerét és a hálózati mennyiség megmaradását.

A két folyamat külön rekordokat kezel; az új feladás nem hoz létre tükrözött régi `InventoryTransfer` készletet. A tranzitlekérdezés a két, ténylegesen feladott adatforrás uniója, nem az igények vagy a feladott eredeti mennyiségek összege. Részátvételnél kizárólag a maradék számít, megállónként és termékenként.

Külső mozgás vagy veszteség nélkül `ΣP + ΣT` állandó. Automatizált folyamatpróba: `100+20` → feladás után `70+20+30` → részátvétel után `70+30+20` → teljes átvétel után `70+50+0`. Az ismételt azonosítójú átvétel és a további betárolás ezt nem változtatja meg.

## Minimumok és utánpótlás

- Termék globális minimuma: saját `min_stock_override`, különben a **közvetlen kategória** `default_item_min_stock` értéke. A jelenlegi rendszer nem örököl automatikusan távolabbi szülőkategóriából. Ez a szabály változatlan; a szülő megjelenítése önmagában nem öröklési szabály.
- A termék globális minimuma `ΣF` értékével vethető össze. A készletsor nélküli termék itt ismert nulla; beállított pozitív minimum esetén releváns hiány.
- Helyi minimum: `stocks.min_quantity`, ugyanazon sor `F` mennyiségéhez. Nem készül automatikus termék × raktár hiány-mátrix.
- Kategória minimuma: `aggregate_min_stock`, a **teljes kategóriarészfa globális kitárolható készletéhez**. Ez a 9/C.2 szándékos változása a korábbi közvetlen termékszámításhoz képest; a tárolt küszöbök változatlanok. A statisztika raktárszűrője nem módosítja a globális hiányjelzés hatókörét.
- Hiány: szigorúan `< minimum`; a pontos határ nem hiány. Nulla minimum érvényes kikapcsolás; `NULL` nincs beállítva. Nulla kitárolható mennyiség külön állapot, nem bizonyít nulla fizikai készletet. Ismeretlen elérhetőség nem minősül kifogyottnak vagy megfelelőnek.
- Utánpótlási igény: `helyi minimum − F − tényleges beérkező tranzit`, pozitív eredmény esetén. A forrásjavaslat korlátja `min(D, F − forrás helyi minimum)`. A javaslat önálló, nem kombinált beszerzési vagy foglalási terv. A betárolási védelem alatt álló készlet továbbra sem kitárolható; ettől a fizikai állomány nem hiányzik.
- Az utánpótlás véglegesítésének zárolt újraellenőrzése ugyanezt a jelentést használja, a régi és új tényleges tranzit friss olvasásával.

A korábbi termék- és dashboardminimum a `P−Q−B` mennyiséget használta, miközben a helyi lista már `F` alapján jelzett. A javítás ezt az igazolt jelentésbeli eltérést szünteti meg; a tárolt küszöbértékek, nulla/NULL értékek és öröklési határok nem változnak.

## Helyi eltérés felmérése

2026. november 29-én, kizárólag olvasási MySQL-tranzakcióban: `P=3610`, `A=794`, `Q=63`, `S=320`, `B=1`, `R=10`, `I=0`; közvetlenül kiadható `2422`, teljesen kitárolható `3216`.

A régi diagram szabadnak nevezett `2433` értéke nem vonta le az 1 db betárolási védelmet, és kiadhatónak nevezett egy tárolási szeletet, amelyen belül további 10 db forrásfoglalás volt. Ez magyarázza az adott pillanat 11 db-os eltérését. A régi dashboard `3546=3610−63−1` értéke az összekészített 320 és lefoglalt 10 darabot is tartalmazta: `3546−320−10=3216`.

A javított tárolási bontás: `794 + 2432 + 63 + 320 + 1 = 3610`; a `2432` nem feltétlenül közvetlenül kiadható. A tranzit 202 db régi + 164 db új, összesen 366 db; hálózati mennyiség 3976 db. Az aktuális egységárakon számított fizikai készletérték 27 659 550,00 Ft. A helyi minimum alatt 28 készletsor, a globális termékminimum alatt 7 termék volt: ezek külön szintű küszöbök, ezért a két darabszám nem azonos fogalom. Ezek megfigyelt tesztadatok, nem beégetett elvárások, és későbbi adatállapotra nem vonatkoznak automatikusan.

## Fogyasztók, konzisztencia és jogosultságok

Érintett: `StockListing`, `ProductListing`, `WarehouseListing`, `WarehouseStockListing`, `WarehouseStatistics`, `DashboardOverview`, `ReplenishmentSuggestions`, termékadatlap, raktári adatlap, meglévő termék-/raktárleltár- és statisztikai PDF-ek. A globális kereső nem állít elő külön készletszámot: a közös termékadatlapra mutat.

A dashboard és a listák kapcsolódó lekérdezéseit `InventoryReadSnapshot::run()` fogja össze. Új MySQL-tranzakciónál REPEATABLE READ, SQLite alatt olvasási tranzakció biztosít közös adatnézetet. Egy már megnyitott tranzakció izolációját nem írja át; annak megfelelő izolációja a hívó felelőssége. Az összesítő egyes mezői önmagukban is egy SQL-pillanatképből származnak. Az olvasás nem használ készletíró zárakat.

A korábban szándékosan közös készletnézetek közös hatóköre megmarad. A korlátozott tranzitösszesítők az adott felhasználó forrásoldali picking vagy céloldali átvételi jogosultságait alkalmazzák, a meglévő `ShipmentPolicy` tagsági lekérdezéseivel. A régi átmozgatási előnézetek saját, egyértelműen jelzett munkafolyamatot és saját darabszámot mutatnak; a felső tranzitösszesítő mindkét folyamatot tartalmazza. A hálózati globális mutatót nem adjuk össze jogosultság szerint részleges tranzittal. A middleware, inaktivitás- és munkamenet-védelem, PDF-jogosultságok és cache-védelmek változatlanok.

## Értékszámítás és ellenőrzések

A `StockValue` a meglévő `brick/math` decimális aritmetikáját használja, nem bináris lebegőpontos szorzást vagy összeadást. A termék ára két tizedesjegyű decimális érték; a fizikai érték az elkülönített, összekészített és betárolásra váró árut is tartalmazza, a tranzitot nem. A PDF és a terméklista ugyanazt az értéket és pénzformázást használja. A lábléc összege szintén decimális. Készletérték szerinti rendezéskor MySQL alatt a natív DECIMAL-szorzás működik; SQLite alatt egy kapcsolaton regisztrált, decimális aritmetikából előállított, fix szélességű rendezési kulcs kerüli el a lebegőpontos szorzást. Külön regresszió ellenőrzi a nagy értékek közötti egyetlen fillérnyi eltérést is.

Tesztfedezet:

- `InventoryMetricsTest`: nulla/üres, részben elhelyezett és inaktív készlet, ismeretlen állapot, manuális átvételi védelem, régi átmozgatás és visszavonás, jogosultsági tranzitszűrés, minimumok, teljes szűrt összeg és N+1-védelem, pontos pénzérték, utánpótlás, visszáru/minősítés/ismétlés/visszagörgetés.
- `ShipmentDispatchTest`: teljes 120 darabos mennyiségmegmaradási folyamat valódi műveletekkel, foglalásfeloldással és részleges pickinggel.
- `ShipmentReceivingTest`: külön célmegállók mennyiségeinek fizikai–tranzit megmaradása.
- `ManualReceiptTest`: a közös aggregáció és a műveleti elérhetőség egyezése betárolás közben.
- `inventory-metrics.spec.js`: tényleges számbeli egyezés készlet-, termék- és raktári felületen, mobilon és asztali nézetben, tárolási diagram és decimális érték.
- `php tests/Concurrency/listings.php`: csak saját, véletlen nevű MySQL-sémán, a lista- és készletmutató-regressziókkal.
- `php tests/Concurrency/run.php`: teljes üzleti konkurenciacsomag és külön, READ COMMITTED munkamenetből indított repeatable-read összesítő egy közben ténylegesen commitoló készletíró mellett.

Az elvárások két dokumentált módosítása: a régi termékadatlap-teszt korábbi `P−Q−B` elvárása helyett a független `WarehouseStockAvailability::snapshot()` kitárolható eredményét használja; a statisztika böngészős tesztje a tárolási szelet pontosított feliratát várja. Ezek nem küszöbérték-, készletkönyvelési vagy tesztgyengítési változtatások.

`php tests/Concurrency/metrics.php`: külön, saját sémás gyors regresszió a régi átmozgatás átvételére és visszavonására párhuzamos utánpótlás mellett, normál és régi külső tranzakcióval. A meglévő teljes futtató munkafolyamatait használja; a mennyiségmegmaradást is ellenőrzi. A régi lezárás termék → raktár → átmozgatás zárolási sorrendje változatlanul megmaradt.

A célzott lekérdezésszám-regresszió igazolja, hogy több készletsor nem okoz soronként ismétlődő lekérdezést. Nagy, éles adatmennyiséget szimuláló terheléses benchmark nem része ennek a fázisnak.

Nem szükséges migráció vagy új konfiguráció. Nem jött létre új készlet-, foglalási vagy tárolt aggregátumtábla. Új értékelési módszer, dashboardblokk vagy PDF-típus nem része a 9/C.1–9/C.2 fázisnak.

## Hierarchikus kategóriastatisztika – 9/C.2

A `CategoryStatistics` az `InventoryMetrics` közvetlen kategória szerinti SQL-összegeit a `CategoryTree` kapcsolatai mentén, levelektől a szülők felé összegzi. A termékkatalógus, készlet és látható tranzit közös `InventoryReadSnapshot` alatt olvasható. Minden kategóriának külön `direct_metrics`, helyi/globális `metrics` és `global_metrics` vetülete van. A globális minimumállapotot a dashboard is ebből kapja. Az ismeretlen rész nem válik ismert részösszeggé; a régi ciklus érintett részfaértékei ismeretlenek.

A fejléc a találatok részfáinak unióján közvetlen értékeket ad össze. A szülő és gyermek aggregátuma sosem adódik egymáshoz újra. A globális termékszám katalógusazonosítókat számlál, készletsor nélkül is; helyi szűrésnél az adott raktárban készletsorral rendelkező egyedi termékeket. A minimum alatti termékek száma globális, a közvetlen kategória termékminimum-szabálya változatlan.

Raktárszűrésnél a fizikai/kitárolható/védett készlet és érték helyi, a beérkező tényleges tranzit célraktár szerint szűrt és jogosultságfüggő; a globális kategóriaminimumhoz külön globális készletérték tartozik. A raktári statisztika tárolási bontása azonos közös készletmutatókkal egyezik. A tömeg- és raklapkapacitás változatlan.

A `StockValue::sumSql()` natív MySQL DECIMAL-összeget, SQLite alatt kapcsolaton regisztrált decimális aggregátumot használ. Így a kategóriaérték összeadása és szerveroldali rendezése sem veszít fillért nagy összegeknél.

Globálisan 4, raktárszűrés mellett 6 adatlekérdezés van (middleware/validáció/raktárválasztó nélkül), nem kategóriánként vagy termékenként ismétlődő olvasás. Ezt 150 további mélységű fával, illetve 1200 termékkel és 2400 készletsorral izolált SQLite és MySQL teszt ellenőrzi. A teljes kategóriafa metaadatai és aggregátumai memóriában maradnak, a készlet- és terméksorok nem.

A 2026. november 30-i helyi, csak olvasó MySQL-pillanatkép szerint a közvetlen minimumszabály 6, az új részfaszabály 3 kategóriánál jelez hiányt. Három szülő állapota változik: Elektromos gépek (36 → 180 db, minimum 60), Kéziszerszámok (75 → 337 db, minimum 80), Munkavédelmi felszerelések (0 → 325 db, minimum 100). A változás a dashboardriasztásra is érvényes. Küszöbértéket és készletet nem módosítunk. Teljes hatásfelmérés, felület, jogosultságok és tesztek: [Kategóriakezelés](kategoriak.md).

A 9/C.3-ra marad az új PDF-exportok kialakítása és hatókörük egységes dokumentálása. A 9/C zárásakor teljes alkalmazásszintű regresszió szükséges; a 9/C.2 csak célzott olvasási/UI-regressziókat igényel.


## Elemzési megjelenítés – 9/C.2.1

A kategóriastatisztika felső Raktár/Kategória elemzési hatóköre elkülönül a részletes táblázat saját keresésétől, pontos `detail_category_id` választásától és állapotszűrésétől. Az elemzési összesítés a kiválasztott ág közvetlen kategóriaértékeinek uniója, a részletes eredmények részösszege külön látszik. Az elemzési rész nem számítja újra a készletképleteket: a `CategoryAnalytics` a `CategoryStatistics` eredményét használja. A globális minimum és a leszármazotti figyelmeztetés külön információ, raktárszűrés mellett sem helyi küszöb.

A kategóriaeloszlás vagy gyökérágakat, vagy a kiválasztott kategória közvetlen termékeit és közvetlen gyermekeinek teljes részfáit mutatja. Így nincs átfedő szülő/gyermek szelet. A közvetlen készlet nem vész el. A lefúrás natív GET-link, navigálható útvonallal. A raktári bontás ugyanennek a készletkörnek raktár szerinti csoportosítása a `StockDistribution` rétegen át. A fizikai/kitárolható/aktuális érték kapcsolható; az ismeretlen adat nem hamis nulla és nem megtévesztő részösszeg. Az érték pontos marad, csak a rajzolási arány kerekített. A meglévő SVG gyűrű adja az A/L/Q/S/B összetételt, kizárólag P-vel egyező és ismert szeletekből. A foglalás és a tranzit továbbra sem külön fizikai szelet.

Új adatbázisbeli aggregátum nincs. A `StockDistribution` egyetlen új csoportosított SQL-utasítása miatt a kategóriaelemzés 4/6-ról **5/7 adatlekérdezésre** bővül. A teljes elemzési kérés közös `InventoryReadSnapshot` alatt fut; a raktári statisztika is így olvassa a korábbi kapacitásadatokat és az új készletmutatókat. A raktári oldalon egy további készletcsoportosítás van, a meglévő terhelési-eltéréshez tartozó kapacitásellenőrző olvasások nem változtak. A `StockStatisticsCharts` csak megjelenítési adapter, nem új készlet- vagy kapacitásszámítás.

A kereshető szűrő és a diagramok natív oldalnavigációt használnak; nincs régi AJAX-válasszal felülírható kliensoldali adatállapot. A törzsadat- és statisztikai megjelenítési preferenciák a meglévő fiók/lista szerint elkülönített tárhelyen maradnak. A tranzit már szűrt adataiból csak a jogosult mennyiség jut a HTML-be. A 9/C.3 PDF-fejlesztése továbbra is külön feladat.


## Kontextusfüggő fogalomsúgó és százalékok – 9/C.2.2

Az `InventoryHelp` a rövid magyar fogalommagyarázatok közös forrása. Elkülöníti P/F/D, elhelyezett és tárhely nélküli fizikai készlet, L, foglalás, elkülönítés, összekészítés, betárolási védelem, tényleges úton lévő és hálózati készlet, aktuális fizikai készletérték, minimumok, kapacitások, előkészítés és szerepkörök jelentését. A fogalmak nem új számítások. A termékfajták magyarázata kontextusfüggő: raktárlistán pozitív P, globális kategóriaelemzésben teljes katalógus, raktárra szűrt kategóriaelemzésben helyi készletsorral rendelkező egyedi termékek, nulla sorral is. A közvetlen kategóriakapcsolat nem teljes részfa.

A készletlista `available` mezőválasztó-felirata most Közvetlenül kiadható, összhangban az oszloppal és a D vetülettel. Az `available` belső kulcs és a rendezés nem módosul. A kategóriastatisztikai `transit` felirata Úton lévő készlet; raktárszűréskor beérkező, a kiválasztott célba tartó és jogosultság szerint látható tételeket jelent. Nincs új tranzit-, jogosultsági vagy készletlogika.

A diagramok százalékai a `StatisticsPresentation::percentage()` megjelenítési segédből jönnek, decimális aritmetikával, magyar vesszővel. Általában egy tizedesjegy, 0,1% alatti pozitív értéknél két tizedesjegy szerepel; a kerekítve is eltűnő, nagyon kis pozitív érték `<0,01%`. Valódi nulla `0%`, hiányzó vagy nulla nevező nem osztódik, és nem készül kitalált arány. A szeleteket nem módosítjuk azért, hogy a kerekített százalékok összege 100 legyen. A kapacitás százalékai a saját kilogramm-/raklapdimenziójukra vonatkoznak. A minimumteljesülés továbbra is globális F / kategóriaág-minimum.

A képernyős diagram megjelenítési állapota külön réteg. A készletgyűrű csak nem negatív, ismert és P-vel egyező bontásból rajzolható. Kapacitásnál a report a meglévő számított értékek mellé csak megjelenítési metaadatot ad: megadott kapacitás, adatlefedettség, már ismert korlátozás és raktári túllépés. Hiányos vagy korlátozott adatokból nincs normál gyűrű; ismert túlterhelésnél a tényleges 100% feletti arány és szöveges figyelmeztetés jelenik meg. Más raktár szabad helye nem rejti el egy raktár túllépését. A korábbi `parts`, `total`, könyvelési és használható-kapacitásértékek változatlanok; nincs új lekérdezés vagy védelmi szabály.

A régi statisztikai PDF adatforrása és megjelenítése ebben a fázisban nem változik. A képernyős százalékok és új figyelmeztető megjelenítés exportba átvezetése a 9/C.3 része.


## Teljes záróellenőrzés – 9/C.4

A teljes ág regressziója, a helyi csak olvasó mennyiségi ellenőrzés és a tranzit–utánpótlás versenypróbák végleges eredménye külön zárójelentésbe kerül. A futási parancsok, hibajavítások, pontos eredmények és merge-állásfoglalás a [9/C.4 zárójelentésben](9c4-regresszios-zaroellenorzes.md) szerepelnek.


## Készletelemzés és utánpótlás – 9/D.1

A Készlet modul új statisztikai és hiánykezelési aloldalainak hatóköre, a helyi/globális minimumok, a meglévő utánpótlási szabályok újrafelhasználása és a külön raktári hozzáférési határok a [készletstatisztikai dokumentációban](keszletstatisztika-es-utanpotlas.md) szerepelnek. A korábbi közös készletlista és üzleti szolgáltatások jogosultsági jelentése megmarad.

## Termékstatisztika és ABC – 9/D.2

Az aktuális termékérték, időszaki könyvelt külső/belső forgalom, helyi és globális minimumok, valamint a teljes hatókörű, decimális ABC-besorolás szabályait a [termékelemzési dokumentáció](termekstatisztika-es-abc-elemzes.md) rögzíti. A külső kiadás aktuális áras becslése nem történeti érték vagy árbevétel.

## Aktuális adathatókör – 9/D.4.8/B

A korábbi fejlesztési beszámolók szerepkör- és tesztadatai a készítéskori állapotot mutatják. A jelenlegi olvasási szabályok elsődleges leírása az [olvasási jogosultságok](jogosultsagi-rendszer-olvasasi-jogok.md). Worker számára nincs ár, érték vagy ABC. A közös operatív listák helyi tagságra, a részletes termék-/kategóriaelemzések worker esetén helyi supervise raktárakra szűrtek. A manager külön hálózati összesítést választhat, idegen raktári lefúrás nélkül. Partnerforgalom csak admin vagy helyi tagsággal rendelkező manager számára érhető el. A meglévő PDF ugyanazt a rekord- és mezőhatókört követi, mint a képernyő. A mennyiségi és könyvelési igazságforrások nem változtak.
