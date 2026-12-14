# Olvasási jogosultságok és adathatókörök – 9/D.4.8/B

> 9/D.5.1: a készletstatisztikai, hiány- és utánpótlási PDF-ek a meglévő olvasási határokat követik; az idegen forráselérhetőségi kivétel exportját nem bővítik. [Részletes mátrix](keszletstatisztika-es-utanpotlas-pdf.md).

> 2026. december 10-i záróellenőrzés: [9/D.4.9 – integrációs audit](9-d-4-zaroellenorzes.md). A korábbi fázisok mátrixai és futási eredményei történeti bizonyítékok; az aktuális hatókört és korlátokat a zárójelentés rögzíti.

Dátum: 2026. december 5. Ág: `feature/keszlet-elemzes-es-utanpotlas`. A korábbi, nem commitolt 9/D és A változtatások megmaradtak. Az ág **nem kiadásra kész**. Nincs commit, push, merge, ágváltás, új függőség vagy migráció. A Laragon üzleti adatbázisa nem kapott írást, seedet vagy resetet. A tesztfutások memóriabeli SQLite-ot vagy saját, véletlen nevű eldobható tesztadatbázist használnak.

## 1. Megvalósított döntések és szerepkörök

D1: közös katalógus, helyi operatív olvasás, konkrét folyamat-policy és minimális igénylési kivétel elkülönítése. D3: mennyiség, érték és jóváhagyott hálózati összesítés elkülönítése. Az A szakasz BusinessWritePolicy, GuardBusinessWrites és kritikus tranzakciós ellenőrzései megmaradtak.

| Adatkör | Admin | Manager | Worker |
| --- | --- | --- | --- |
| Termék és csomagolás katalógusa | teljes | teljes | operatív mezők, ár nélkül |
| Partnerek | teljes | teljes | azonosító, név, típus, archivált státusz; nincs kontaktcímtár |
| Helyi készlet, mozgás, alaprajz, rekesz, kapacitás | minden raktár | érvényes tagsági raktárak | érvényes tagsági raktárak |
| Helyi alap készletstatisztika és hiány | teljes | tagsági raktárak | tagsági raktárak, mennyiségi |
| Részletes termék-/kategóriaelemzés | teljes | tagsági vagy hálózati | kizárólag supervise raktárak, mennyiségi |
| Ár, érték, értékrangsor, ABC | igen | helyi vagy hálózati | nem |
| Partnerforgalom | teljes | tagsági raktárak | nem |
| Hálózati összesítés | igen | külön mód | nem |
| Minősítési munkalista olvasása | igen | helyi operate | helyi operate |
| Felhasználó-adminisztráció | igen | nem | nem |

A négy helyi szerep és öt képesség változatlan. A manager nem automatikusan supervisor. Az admin globális hatóköre nem hoz létre tagsági rekordot. Tagság nélkül a worker minimális katalógust, saját profilt és a korábban jogosult saját igényeit láthatja; nem kap hamis nulla készletet. A manager tagság nélkül is használhat közös törzsadatot és hálózati összesítést, helyi műveletet nem.

## 2. Központi olvasási határ

`BusinessReadContext` a webes kérés elején, az inventory-pillanatkép előtt meghívja a `BusinessReadAccess::capture()` műveletet. A meglévő `TransferWorkflowOperations::currentActor()` friss shared/current felhasználóolvasása és a rendezett canonical warehouse_membership_roles olvasása ellenőrzi a fiókot, hozzáférési verziót, globális szerepet és tényleges helyi szerepkészletet. Az ismeretlen bejövő szerepkörcímke is elutasított. A rövid tranzakció véget ér az adatlekérdezések előtt: nincs minden riport idejére fogott jogosultsági zár.

A kérés egyetlen engedélyezési pillanatképet használ. Egy ezután véglegesülő visszavonás nem vonja vissza a már beengedett választ; a visszavonás után induló új kérés friss ellenőrzést kap. A már letöltött vagy másolt adatpéldány nem hívható vissza. Közvetlen szolgáltatáshívásnál az átadott actor másik kérés kontextusával nem helyettesíthető. A megbízható konzolos aggregálás és az HTTP-hatókör nem globális Eloquent scope-pal van összekeverve.

`EnsureActiveSession` a tárolt fiókállapotot is frissen olvassa. Lejárt verziónál/inaktiválásnál kijelentkeztet, első jelszónál a meglévő beállítási folyamatra irányít. A kritikus írások továbbra is az A szakasz saját zárolt ellenőrzését végzik.

## 3. Rekordok, mezők és alternatív csatornák

| Család | Rekordhatár és mezők | Közös adatforrás |
| --- | --- | --- |
| products.index/show/suggestions és export.inventory | közös katalógus, helyi készlet; worker ár és érték szerint nem rendezhet | ProductListing, InventoryMetrics |
| stock.index és reports.stock | tagsági készletsorok, helyi warehouse_id; worker ármentes | StockListing |
| movements.index/show/out.history/stock és export.movements | tagsági mozgások/forrásrészletek; a másik felhasználóból szükséges név/azonosító | MovementListing, BusinessReadContext |
| quality-returns.index és reports.quality | operate raktárak | ReturnQualityListing |
| partners.index/suggestions | teljes közös névkatalógus, worker kontaktmező és kontakt szerinti keresési oldalsáv nélkül | PartnerListing, BusinessReadProjection |
| warehouses.index/show/locations/floor-plan/storage-systems és raktári leltár | általános olvasáshoz tagság; tiltott/idegen konkrét rekord 404 | WarehouseListing, WarehouseStockListing, BusinessReadContext |
| helyi raktári munkalapok, átmozgatások, saját igények, manifest | a meglévő cél-/forrás-/saját rekord policy | korábbi TransferIntentPolicy, ShipmentPolicy, InventoryTransferPolicy |

A `BusinessReadProjection` a megjelenítésre adott modellek másolatából, kapcsolataikból, tömbökből és lapozókból is eltávolítja a tiltott pénzügyi/kontaktmezőket. Nem módosít üzleti modelleket és nem fut mentési eseményt. A JSON-válasz ugyanezt a kimeneti vetítést kapja. Az elemzések már a lekérdezés és számítás során is mellőzik a worker értékadatait; a projekció külön végső védelem. A ProductListing worker SELECT-listája nem tartalmaz árat. Az ABC-osztály, értékarány és pénzügyi rendezés sem közvetett kerülőút. Korábbi mezőválasztó-preferencia nem adhat vissza tiltott oszlopot. A `show_prices`, `show_value`, `columns`, `sort_by`, `then_by`, `metric` és kapcsolódó paraméterek nem bővítik a mezőkört.

A korábbi készlet-, kapacitás-, tranzit-, UUID-, foglalási és naplózási igazságforrások megmaradtak. A raktári jogosultsághiány nem azonos az üres találattal. A szintaktikai validáció 422, a nem elérhető konkrét raktári rekord 404, a tiltott teljes művelet 403. Bejelentkezési és első jelszóállapotban a meglévő redirect/401/403 konvenció érvényes.

## 4. Helyi és hálózati elemzések

A `StockAnalysisScope` a `scope=local` és `scope=network` módot kezeli. Helyi módban a választó kizárólag jogosult raktárakat tartalmaz; konkrét saját raktár kiválasztható. Hálózati módban önkényes warehouse_id nem adható meg. A címke: „Teljes raktárhálózat – összesített nézet”. Tagság nélküli manager alapértelmezésben hálózati nézetet kap. A helyi utánpótlási készletsor-adatlap hálózati paraméterrel sem nyitható meg.

A hálózati kör fizikai készletet és értéket, globális termékminimumot, termék-/kategóriaág-összegeket, forgalmat, kapacitást és ABC-t tartalmazhat. Idegen raktári készletsorok, rekeszek, mozgások, dolgozói névsorok és teljes idegen fuvarrakományok nem adhatók át. A raktárankénti diagram helyett hálózati módban egyetlen összesített adat jelenik meg. Partnerforgalmi hálózati nézet nincs.

Az ABC az egész megfelelő elemzési halmazon osztályoz; a részletes keresés/lapozás nem számol új besorolást. A küszöb-, holtverseny-, nulla-, kumulációs és diagramalgoritmus nem változott. A lokális kategóriaelemzés nem minősíti a globális kategóriaminimumot helyi adatok alapján; a globális hiányjelzés admin/hálózati körben marad. A helyi termékminimum és a helyi készletsor minimuma nem keveredik a globális termékminimumhoz.

A jóváhagyott hálózati összesítésből bizonyos részösszegekre következtetés lehetséges. Ez üzletileg engedélyezett összesítés, nem formális statisztikai anonimitás.

## 5. Raktárközi igénylés minimális kivétele

`GET transfer-intents/availability`: termék és egy saját, request-képes horgony-raktár szükséges. A válasz kizárólag warehouse_id, warehouse_name és requestable_quantity mezőket ad át a közös WarehouseStockAvailability számításból. Nem ad fizikai készlet-/rekesz-/foglalásbontást, értéket, mozgást vagy névsort. További általános warehouse_id/columns paraméter nem használható készletlekérdezőnek. Az ismeretlen mennyiség null marad. A tájékoztatás nem készletfoglalás és nem garantált teljesítés. A saját igény és a későbbi jóváhagyás/kiadás korábbi policyja megmarad. Nincs párhuzamos készletnyilvántartás.

## 6. Vezérlőpult, navigáció és munkamenet

A blokkok sorrendje és láthatósági preferenciája megmarad. A jogosulatlan blokk helyén rövid jogosultsági állapot jelenik meg, nem hamis nulla; a mentett elrendezés nem törlődik. A helyi diagramok és számlálók a jogosult raktárkört használják. A hálózati nézetben a helyi feladatlista, friss mozgás, raktári bontás és utánpótlási részletek nem keverednek az összesített mutatókkal. A tranzitot a korábbi InventoryMetrics vetíti, nincs új könyvelés vagy megállónkénti duplázás.

A menü, mezőválasztó, rendezések, kontaktkeresés és PDF-kapcsolók az elérhető adatokhoz igazodnak. Tagság nélküli katalógusban nincs használhatatlan helyi készlet-/mozgáslink. A worker supervise kategóriastatisztikájához vezető navigáció megjelenik; az általános kategóriatörzs külön C feladat marad.

A válaszok private, no-store és Cookie Vary fejlécet, valamint kérésenkénti olvasási ujjlenyomatot kapnak. A read-access végpont nem ad tagságlistát. Visszaállított bfcache-oldal és háttérből visszatérő lap előbb elrejti a teljes korábbi alkalmazásfelületet, a személyes fejlécet is, és friss ujjlenyomatot kér. Változatlan jogosultságnál a piszkozat megmarad; változásnál újratölt. Hálózati hibánál elrejtve marad, magyar újrapróbálással. Kérésazonosító és megszakítás védi az új ellenőrzést a késői régi választól. A meglévő keresők saját késői válaszvédelme nem lett kikerülve. Az önmagában nyitva hagyott, előtérben változatlan oldal nem kap időzített távoli adattörlést; az új adatkérés friss jogosultságot használ.

## 7. Meglévő PDF-ek és paritás

A termékleltár, készletkimutatás, mozgásnapló, minősítési lista, kategória-/raktárstatisztika és raktári leltár ugyanazt a scope-ot és mezőjogot használja, mint a képernyő. A letöltési és előnézeti ág egyaránt védett. Az új regresszió valódi PDF-bájtokat generál és szöveget olvas ki, nem csak HTTP-státuszt vagy HTML-CSS rejtést ellenőriz. Nincs új PDF-riport. Céloldali receive nem jelent teljes forrásoldali manifest-hozzáférést.

## 8. Bizonyított hibák és tesztelvárás-változások

- A régi közös listák nem szűrtek helyi tagságra; az új közös lekérdezések igen.
- A worker ár/contact mezőit nem elég CSS-ben elrejteni: mezőprojekció és közvetett rendezési korlátozás készült.
- Üres admin-adatkör jogos üres nézet, nem tagsághiány.
- A CategoryStatistics explicit actorát nem helyettesítheti egy másik HTTP-kérés aktora.
- Hálózati paraméterrel sem lehet idegen utánpótlási készletsorhoz jutni; a helyi számláló nem számolhat hálózati rekordokat.
- Tagság nélküli manager raktárlétrehozása és az űrlap Mégse gombja a jogosult hálózati statisztikára tér vissza, nem tiltott helyi listára. Nem keletkezik automatikus tagság.
- A session middleware régi modellje helyett az inaktiválás és első jelszó friss tárolt állapota is számít.
- A korábbi globális pénzügyi rendezés/PDF pozitív tesztek megfelelő admin olvasót használnak. Helyi listák pozitív szereplői explicit raktári tagságot kapnak. A worker ármentességet és negatív hozzáférést külön paraméterezett mátrix vizsgálja.
- Idegen raktár / utánpótlási lefúrás 404/403 szerződésre igazodott; tagság nélküli manager engedélyezett hálózati nézete nem várt 403 többé. Worker partnerstatisztika és részletes Q/P/R termékelemzés nem tekinthető jogos pozitív esetnek.
- A SQL lekérdezésszám konstans marad; a friss actor és tagság két állandó jogosultsági olvasása hozzáadódik az elemzési próbához. Nincs termékenként növekvő olvasás.

## 9. Ellenőrzések

A megvalósítás 2026. december 5-én, a beszámoló véglegesítése és a fennmaradó célzott visszaellenőrzés december 6-án történt. A diagnosztikai próbákat nem számítjuk sikeres végső futásnak.

| Ellenőrzés | Tényleges eredmény | Napló a storage/framework/testing mappában |
| --- | --- | --- |
| Teljes Laravel-csomag | 1496 sikeres, 17 886 ellenőrzés; 0 hiba, 0 kihagyás | 9d48b-final-state-laravel.xml |
| Izolált MySQL-regresszió | 438 sikeres, 5956 ellenőrzés | 9d48b-final-state-mysql.txt |
| Meglévő készlet-/munkafolyamat-konkurencia | 244 sikeres MySQL-próba | 9d48b-concurrency.txt |
| A szakasz tranzakciós írásvédelme | 10 sikeres kontroll-/visszavonási próba | 9d48b-write-concurrency.txt |
| B szakasz determinisztikus visszavonása | 6 sikeres próba régi MySQL-pillanatképpel | 9d48b-read-concurrency-final.txt |
| Érintett Playwright-csomag, 189 eset | 188 sikeres, 1 elavult tesztelvárás hibás | 9d48b-verified-browser.txt |
| Javítás utáni érintett Playwright-fájlok | 44/44 sikeres; a korábbi hibás esetet is tartalmazza | 9d48b-browser-recheck.txt |
| Végleges frontend: cache, késői válasz, valódi Vissza–Előre | 5/5 sikeres | 9d48b-cache-final.txt |
| December 6-i célzott visszaellenőrzés | 3/3 sikeres: a javított worker blokk és a két cache-/Vissza–Előre eset | 9d48b-resume-browser.txt |
| Production build | sikeres, 116 modul | 9d48b-final-build.txt |
| git diff --check | sikeres, nincs whitespace-hiba | 9d48b-diffcheck.txt |

A 189-es futás egyetlen hibája a raktáros kategóriablokkjának régi, „Terméklista” hivatkozást váró elvárása volt. A globális minimum nem értékelhető a worker helyi adatköréből, ezért a felület jogosultsági tájékoztatást mutat, nem hamis nulla kategóriahiányt. A javított teszt ezt, a hivatkozás hiányát és a félrevezető „0 kategóriahiány” szöveg hiányát is ellenőrzi. Ez az eset a 44/44 sikeres újrafuttatás része.

**Nincs egységes, ismételt 189/189-es zöld futás; a 188/189 és 44/44 eredményeket külön közöljük.** A teljes alkalmazás Playwright-készletét ebben a fázisban nem futtattuk: az alkalmazásszintű kiadási zárás továbbra is 9/D.4.9. Az érintett esetekben nincs ismert, javítatlan alkalmazáshiba. Egy köztes böngészős indítás a tesztszerver készre állási ideje miatt nem indított tesztet; a következő, működő porton indított friss környezet lefutott. Ezt az indítási próbát nem számoljuk teszteredménynek.

A valódi PDF-próbák az előnézetet és a letöltést is végrehajtják, a generált dokumentumból szöveget olvasnak vissza, és egyedi tiltott raktár-/mozgás-/kontakt-/árjelölők hiányát vizsgálják. A vegyes helyi szerepkörös próba három raktárból különíti el az általános mennyiségi olvasást és a supervise elemzést. A read-versenypróba határa: végleges visszavonás után induló friss actor-/tagságellenőrzés régi MySQL-snapshot mellett. Nem egy már jogszerűen kiszolgált adatpéldány visszahívása.

Az A szakasz BusinessWritePolicy, GuardBusinessWrites, InventoryService és MasterDataEditor forrása a B kezdetén rögzített példányhoz képest változatlan. Egyetlen korábban meglévő forrásfájl sem tűnt el. A HEAD és az ág változatlan; nincs módosított .env, függőség, PHPUnit-konfiguráció vagy adatbázis-migráció. A bootstrap/app.php szükséges változása a közös olvasási middleware regisztrálása.

## 10. Konfiguráció és hátralévő munka

Nincs adatbázis- vagy függőségmigráció. A frontend build szükséges. A C szakasz továbbra is hátralévő: D7 járműtörzs/járműkatalógus üzleti rendezése, D8 saját raktári munkatársi névsor, D9 általános szerepkör-súgó, valamint D10 általános operatív katalógus/navigáció további rendezése. A meglévő jármű-, useradmin- és fuvarpolicy nem lett ezek helyett újraírva. Új PDF-ek: 9/D.5. Teljes alkalmazásszintű UX- és Playwright-kiadási zárás: 9/D.4.9. Az ismert böngésző-/PDF-másolatok nem visszavonhatók; általános statisztikai anonimitást és örök deadlock-mentességet nem ígérünk.

## 11. Mind a 92 auditpont állapota A+B után

Összesen: 43 implementált, 43 változatlan és 6 következő szakaszra váró pont.

Az eredeti audit A mátrixa és az írási dokumentáció A eredménye változatlan történeti kiinduló állapot. „Implementálva” az adott üzleti szabály meglétét jelöli, nem a teljes ág kiadásra készségét.

| # | Auditpont | A+B állapot | Magyarázat |
| --- | --- | --- | --- |
| 01 | Vezérlőpult, globális készletmutatók és mozgásdiagram | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 02 | Vezérlőpult személyes elrendezésének mentése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 03 | Gyorskereső oldalak és termékek | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 04 | Saját profil megtekintése és szerkesztése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 05 | Jelszó, első jelszóbeállítás, kijelentkezés | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 06 | Fióklista, adatlap, e-mail, hozzáférési előzmények | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 07 | Fióklétrehozás és szerkesztés | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 08 | Globális szerepkör és helyi tagság módosítása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 09 | Inaktiválás és újraaktiválás | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 10 | Jelszóbeállító link adminisztratív küldése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 11 | Fiók fizikai törlése HTTP-n | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 12 | Hozzáférési összesítők és raktári névsor JSON/HTML | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 13 | Saját raktári munkatársak és helyi szerepkörök olvasása | Következő szakaszra vár | 9/D.4.8/C: D8. |
| 14 | Általános szerepkör-súgó megnyitása | Következő szakaszra vár | 9/D.4.8/C: D9. |
| 15 | Termékkatalógus listája, adatlapja, keresési JSON | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 16 | Termék létrehozása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 17 | Terméknév, SKU, kategória szerkesztése | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 18 | Egységár megtekintése | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 19 | Egységár módosítása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 20 | Termékminimum felülírása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 21 | Termékcsomagolás létrehozása, módosítása, eltávolítása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 22 | Termék törlése | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 23 | Partnerlista, kereső és duplikációkeresés | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 24 | Partner létrehozása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 25 | Partner szerkesztése | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 26 | Partner archiválása, visszaállítása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 27 | Partner törlése | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 28 | Kategórialista és hierarchia megtekintése | Következő szakaszra vár | D10/C: az önálló, általános worker kategóriakatalógus nem készült el; supervise mennyiségi statisztika már olvasható. |
| 29 | Kategória létrehozása és szerkesztése | Implementálva | D11: friss tranzakciós ellenőrzés; az üzleti szerepkör változatlan. |
| 30 | Kategória törlése | Implementálva | D11: friss tranzakciós ellenőrzés; az üzleti szerepkör változatlan. |
| 31 | Raktárlista és adatlap, helyi készlet megtekintése | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 32 | Raktár létrehozása | Implementálva | D11: friss tranzakciós ellenőrzés; az üzleti szerepkör változatlan. |
| 33 | Raktáradatok szerkesztése | Implementálva | D4 + D11: a fenti írási szabály és tranzakciós védelem. |
| 34 | Raktár törlése | Implementálva | D4 + D11: a fenti írási szabály és tranzakciós védelem. |
| 35 | Alaprajz, állvány, rekesz és kapacitás olvasása | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 36 | Alaprajz és fizikai rendszer létrehozása/szerkesztése | Implementálva | D4 + D11: a fenti írási szabály és tranzakciós védelem. |
| 37 | Rekeszparaméterek, terhelési határ szerkesztése | Implementálva | D4 + D11: a fenti írási szabály és tranzakciós védelem. |
| 38 | Tárhelyhez rendelés és felszabadítás | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 39 | Terhelési eltérések olvasása, előnézete | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 40 | Terhelésellenőrzés és felügyelői rendezés rögzítése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 41 | Közös készletlista, keresési találatok és összegek | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 42 | Helyi minimum módosítása | Implementálva | D4 + D11: a fenti írási szabály és tranzakciós védelem. |
| 43 | Mozgáslista, adatlap, kiadási forrástörténet | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 44 | Készletegyenleg és részletes elérhetőség JSON | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 45 | Manuális bevételezés és fizikai készletkönyvelés | Implementálva | D5 + D11: a fenti írási szabály és tranzakciós védelem. |
| 46 | Manuális többforrásos kiadás, előnézet és Smart Picking | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 47 | Vevői visszáru rögzítése | Implementálva | D6 + D11: a fenti írási szabály és tranzakciós védelem. |
| 48 | Beszállítói visszáru rögzítése | Implementálva | D6 + D11: a fenti írási szabály és tranzakciós védelem. |
| 49 | Visszáru minősítési munkalista olvasása | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 50 | Elkülönített visszáru felszabadítása | Implementálva | D6 + D11: a fenti írási szabály és tranzakciós védelem. |
| 51 | Visszáru selejtezése | Implementálva | D6 + D11: a fenti írási szabály és tranzakciós védelem. |
| 52 | Kézi bevételezés betárolási batch olvasása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 53 | Kézi/fuvaros betárolási ajánlás, célkeresés és előnézet | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 54 | Kézi/fuvaros betárolás véglegesítése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 55 | Belső áthelyezés listája, forrásai és célajánlása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 56 | Belső áthelyezés ellenőrzése és végleges könyvelése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 57 | Átmozgatási igénylista, adatlap és események | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 58 | Igény létrehozása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 59 | Igény jóváhagyása és elutasítása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 60 | Igény visszavonása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 61 | Forrásfoglalás olvasása/létrehozása/feloldása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 62 | Kitárolási feladat létrehozása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 63 | Kitárolás olvasása, ajánlása és végrehajtása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 64 | 2.0 fuvarlista és teljes fuvaradatlap | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 65 | 2.0 fuvar létrehozása és tervmódosítás | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 66 | Jármű választása, rakomány szerkesztése és megerősítése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 67 | Fuvarfeladás és tranzitba könyvelés | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 68 | Célraktári átvétellista, részlet és átvételtörténet | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 69 | Célraktári rész-/teljes átvétel könyvelése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 70 | 2.0 teljes fuvar visszavonása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 71 | Régi önálló átmozgatás olvasása és PDF | Változatlan | Legacy folyamat; kivezetése nem része A/B/C-nek. |
| 72 | Régi önálló átmozgatás indítása és visszavonása | Változatlan | Legacy folyamat; kivezetése nem része A/B/C-nek. |
| 73 | Régi önálló átmozgatás átvétele | Változatlan | Legacy folyamat; kivezetése nem része A/B/C-nek. |
| 74 | Régi többmegállós terv mentése, indítása, visszavonása | Változatlan | Legacy folyamat; kivezetése nem része A/B/C-nek. |
| 75 | Régi többmegállós megálló átvétele | Változatlan | Legacy folyamat; kivezetése nem része A/B/C-nek. |
| 76 | Járműlista és kapcsolódó fuvarok JSON | Következő szakaszra vár | 9/D.4.8/C: D7. |
| 77 | Járműtörzs létrehozása és szerkesztése | Következő szakaszra vár | 9/D.4.8/C: D7. |
| 78 | Jármű aktiválása/inaktiválása | Következő szakaszra vár | 9/D.4.8/C: D7. |
| 79 | Készletstatisztika és helyi készlethiány | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 80 | Globális termékminimum és globális hiánylista | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 81 | Termékstatisztika és ABC | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 82 | Partnerstatisztika és partnerforgalom | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 83 | Kategóriastatisztika | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 84 | Raktárstatisztika és kapacitásriport | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 85 | Termékleltárív, készlet- és mozgáskimutatás PDF | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 86 | Minősítési munkalista PDF | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 87 | Kategória-, raktárstatisztika PDF és raktári leltárív | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 88 | Igénylista PDF | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 89 | Kitárolási munkalap PDF | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 90 | Átvételi és kézi/fuvaros betárolási munkalap PDF | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 91 | Teljes rakodólista és manifest PDF | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 92 | Raktári feladatszámlálók és speciális alaprajz-hivatkozások | Változatlan | A meglévő üzleti/policy-határ megmaradt. |

## 12. Érintett fájlok ebben a B szakaszban

A felsorolás az A utáni, a B kezdetén rögzített forrásállapothoz viszonyít. A teljes git diff ennél több korábbi, még nem commitolt munkát is tartalmaz.

- `app/Http/Controllers/CategoryController.php`
- `app/Http/Controllers/DashboardController.php`
- `app/Http/Controllers/ExportController.php`
- `app/Http/Controllers/InventoryMovementController.php`
- `app/Http/Controllers/InventoryTransferController.php`
- `app/Http/Controllers/PartnerController.php`
- `app/Http/Controllers/ProductAnalysisController.php`
- `app/Http/Controllers/ProductController.php`
- `app/Http/Controllers/ReportPdfController.php`
- `app/Http/Controllers/ReturnQualityQueueController.php`
- `app/Http/Controllers/StockController.php`
- `app/Http/Controllers/TransferIntentAvailabilityController.php`
- `app/Http/Controllers/WarehouseController.php`
- `app/Http/Middleware/BusinessReadContext.php`
- `app/Http/Middleware/EnsureActiveSession.php`
- `app/Models/User.php`
- `app/Models/WarehouseLocation.php`
- `app/Providers/AppServiceProvider.php`
- `app/Queries/CategoryAnalytics.php`
- `app/Queries/CategoryStatistics.php`
- `app/Queries/CategoryStatisticsListing.php`
- `app/Queries/DashboardOverview.php`
- `app/Queries/InventoryMetrics.php`
- `app/Queries/MovementListing.php`
- `app/Queries/PartnerListing.php`
- `app/Queries/ProductAnalytics.php`
- `app/Queries/ProductListing.php`
- `app/Queries/ReplenishmentSuggestions.php`
- `app/Queries/ReturnQualityListing.php`
- `app/Queries/StockAnalytics.php`
- `app/Queries/StockDistribution.php`
- `app/Queries/StockListing.php`
- `app/Queries/StockShortages.php`
- `app/Queries/WarehouseListing.php`
- `app/Queries/WarehouseStatistics.php`
- `app/Queries/WarehouseStockListing.php`
- `app/Support/AppNavigation.php`
- `app/Support/BusinessReadAccess.php`
- `app/Support/BusinessReadProjection.php`
- `app/Support/InventoryHelp.php`
- `app/Support/ListingColumns.php`
- `app/Support/ReportPdfOptions.php`
- `app/Support/RoleReference.php`
- `app/Support/StockAnalysisScope.php`
- `app/Support/StockStatisticsCharts.php`
- `app/Support/WarehouseStatisticsPdfOptions.php`
- `bootstrap/app.php`
- `docs/adatvedelmi-audit.md`
- `docs/felhasznaloi-hozzaferes.md`
- `docs/hozzaferesi-attekintes.md`
- `docs/jogosultsagi-rendszer-irasi-jogok.md`
- `docs/jogosultsagi-rendszer-olvasasi-jogok.md`
- `docs/jogosultsagi-rendszer-uzleti-audit.md`
- `docs/keszletmutatok.md`
- `docs/keszletstatisztika-es-utanpotlas.md`
- `docs/partnerek.md`
- `docs/partnerstatisztika.md`
- `docs/szerepkorok-es-jogosultsagi-matrix.md`
- `docs/termekstatisztika-es-abc-elemzes.md`
- `docs/vezerlopult.md`
- `resources/css/app.css`
- `resources/js/app.js`
- `resources/js/components/read-access.js`
- `resources/js/components/transfer-intent-create.js`
- `resources/views/categories/analytics.blade.php`
- `resources/views/categories/statistics-details.blade.php`
- `resources/views/categories/statistics.blade.php`
- `resources/views/components/category-layout.blade.php`
- `resources/views/components/listing-toolbar.blade.php`
- `resources/views/components/partner-layout.blade.php`
- `resources/views/components/pdf-preview.blade.php`
- `resources/views/components/product-layout.blade.php`
- `resources/views/components/read-scope-switch.blade.php`
- `resources/views/components/stock-distribution.blade.php`
- `resources/views/components/stock-layout.blade.php`
- `resources/views/dashboard.blade.php`
- `resources/views/dashboard/product-alerts.blade.php`
- `resources/views/dashboard/tasks.blade.php`
- `resources/views/layouts/app.blade.php`
- `resources/views/partners/index.blade.php`
- `resources/views/pdf/category-details.blade.php`
- `resources/views/pdf/category-statistics.blade.php`
- `resources/views/pdf/inventory.blade.php`
- `resources/views/pdf/stock.blade.php`
- `resources/views/pdf/warehouse-statistics.blade.php`
- `resources/views/products/analysis-details.blade.php`
- `resources/views/products/analysis-filters.blade.php`
- `resources/views/products/index.blade.php`
- `resources/views/products/show.blade.php`
- `resources/views/products/statistics.blade.php`
- `resources/views/stock/shortage-field.blade.php`
- `resources/views/stock/shortages.blade.php`
- `resources/views/stock/statistics.blade.php`
- `resources/views/transfer-intents/create.blade.php`
- `resources/views/warehouses/index.blade.php`
- `resources/views/warehouses/statistics.blade.php`
- `routes/web.php`
- `tests/Browser/business-read-authorization.spec.js`
- `tests/Browser/business-read-fixture.php`
- `tests/Browser/business-write-fixture.php`
- `tests/Browser/dashboard.spec.js`
- `tests/Browser/navigation.spec.js`
- `tests/Browser/partner-analysis-fixture.php`
- `tests/Browser/partner-analysis.spec.js`
- `tests/Browser/product-analysis.spec.js`
- `tests/Browser/stock-analysis-fixture.php`
- `tests/Browser/stock-analysis.spec.js`
- `tests/Browser/stock.spec.js`
- `tests/Browser/warehouse-picking-pages.spec.js`
- `tests/Concurrency/business-reads.php`
- `tests/Concurrency/listings.php`
- `tests/Feature/AccessOverviewTest.php`
- `tests/Feature/AppNavigationTest.php`
- `tests/Feature/AppWorkspaceTest.php`
- `tests/Feature/BusinessReadAuthorizationTest.php`
- `tests/Feature/BusinessWriteAuthorizationTest.php`
- `tests/Feature/CategoryAnalyticsTest.php`
- `tests/Feature/CategoryStatisticsTest.php`
- `tests/Feature/DashboardAlertTest.php`
- `tests/Feature/DashboardLayoutTest.php`
- `tests/Feature/DashboardOverviewTest.php`
- `tests/Feature/DashboardReplenishmentTest.php`
- `tests/Feature/ExportPdfTest.php`
- `tests/Feature/MovementAuditSeederTest.php`
- `tests/Feature/MovementListingTest.php`
- `tests/Feature/PartnerAnalysisTest.php`
- `tests/Feature/PdfConfigurationTest.php`
- `tests/Feature/PrivacyAuditTest.php`
- `tests/Feature/ProductAnalysisTest.php`
- `tests/Feature/ProductListBehaviorTest.php`
- `tests/Feature/ProductListingTest.php`
- `tests/Feature/ReportPdfTest.php`
- `tests/Feature/ReturnQualityQueueTest.php`
- `tests/Feature/ReturnQualitySeederTest.php`
- `tests/Feature/ShipmentReceiptPutawayTest.php`
- `tests/Feature/ShipmentReceiptStockProtectionTest.php`
- `tests/Feature/ShipmentWorkflowTest.php`
- `tests/Feature/StockAnalysisTest.php`
- `tests/Feature/StockListingTest.php`
- `tests/Feature/TransferPickingTest.php`
- `tests/Feature/TransferPutawayTest.php`
- `tests/Feature/UserModulePresentationTest.php`
- `tests/Feature/WarehouseCapacityTest.php`
- `tests/Feature/WarehouseDetailTest.php`
- `tests/Feature/WarehouseFloorPlanTest.php`
- `tests/Feature/WarehouseInventoryPdfTest.php`
- `tests/Feature/WarehouseLoadVerificationPageTest.php`
- `tests/Feature/WarehouseManagementTest.php`
- `tests/Feature/WarehouseRelocationTest.php`
- `tests/Feature/WarehouseStockAvailabilityTest.php`
- `tests/Feature/WarehouseStockLinksTest.php`
- `tests/Feature/WarehouseWorkspaceUxTest.php`


## 2026. december 6. – Kapcsolódó C szakasz

A fenti audit/futtatási eredmény történeti állapot. A D7–D10 megvalósítása és mind a 92 pont aktuális A+B+C státusza a [raktárvezetői és katalógus-jogosultságok jelentésében](jogosultsagi-rendszer-vezeto-es-katalogus.md) található. A hat hátralévő pont implementálva, az aktuális referencia 61 műveletet tartalmaz. Ez nem teljes kiadási vagy biztonsági tanúsítás; a 9/D.4.9 zárás külön feladat.


## 9/D.5.2 – Termékstatisztikai és ABC PDF-export

A Statisztika és az önálló ABC-oldal fejlécéből közös, testreszabható riport nyitható. A `reports.product-statistics` ugyanazt a supervise/vezetői elemzési határt, a `reports.product-abc` a meglévő vezetői értékjogot követi. Hálózati módban csak termékösszegek; workernek nincs ár, érték, értékrangsor vagy ABC. A termékleltárív változatlan. Közös adatolvasó: `ProductAnalysisController::analysisData()`, változatlan `ProductAnalytics`/`AbcClassification` számításokkal és `InventoryReadSnapshot` olvasással. A két új dokumentumművelet a leíró szerepkör-katalógusban is szerepel. [Tartalom, függőségek, jogosultság, mérés és tényleges teszteredmények](termekstatisztika-es-abc-pdf.md).


## 9/D.5.3 – Partnerstatisztika PDF

A Statisztika fejlécéből testreszabható partnerforgalmi PDF nyitható (`reports.partner-statistics`). Közös adatolvasó: PartnerAnalysisController::analysisData, változatlan PartnerAnalytics/MovementFlow szabályok és InventoryReadSnapshot. Kizárólag admin és helyi jogosult manager; workernek és hálózati partnerforgalomra nincs exportjog. Nincs kontaktcímtár vagy pénzügyi érték az exportban. [Tartalom, függőségek, jogosultság, mérés és tényleges teszteredmények](partnerstatisztika-pdf.md).
