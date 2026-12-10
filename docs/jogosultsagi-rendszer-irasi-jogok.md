# Írási jogosultságok és tranzakcióbiztonság – 9/D.4.8/A

> 2026. december 10-i záróellenőrzés: [9/D.4.9 – integrációs audit](9-d-4-zaroellenorzes.md). A korábbi fázisok mátrixai és futási eredményei történeti bizonyítékok; az aktuális hatókört és korlátokat a zárójelentés rögzíti.

Dátum: 2026. december 5. Ág: `feature/keszlet-elemzes-es-utanpotlas`. Kiinduló HEAD: `1d08752f10f8ee5b51af14dcca12325b3d8651d6`. A korábbi, még nem commitolt 9/D módosítások megmaradtak. Ez a D2, D4, D5, D6 és D11 részleges megvalósítása; nem a teljes jogosultsági rendszer lezárása. A történeti kiindulópont a [9/D.4.7 audit A mátrixa](jogosultsagi-rendszer-uzleti-audit.md).

## Megvalósított üzleti szabályok

| Művelet | Admin | Manager | Worker |
| --- | --- | --- | --- |
| Termék, ár, globális termékminimum, csomagolás írása/törlése | igen* | igen* | nem |
| Partner létrehozása, szerkesztése, archiválása, visszaállítása, törlése | igen* | igen* | nem |
| Kategóriatörzs írása | igen* | igen* | nem |
| Raktár létrehozása | igen | igen, automatikus helyi tagság nélkül | nem |
| Raktáradat, alaprajz, fizikai tárolórendszer, rekeszparaméter és helyi minimum írása | igen* | csak az érintett raktárban supervise képességgel | nem, helyi supervisorként sem |
| Manuális IN és vevői visszáru | igen* | receive az érintett raktárban | receive az érintett raktárban |
| Beszállítói visszáru | igen* | pick az érintett raktárban | pick az érintett raktárban |
| Elkülönített visszáru felszabadítása, selejtezése | igen* | supervise az érintett raktárban | supervise az érintett raktárban |

`*`: a meglévő üzleti, készlet-, kapacitás-, kapcsolati, verzió-, megerősítési és idempotenciakorlátok továbbra is kötelezők. A manager globális szerepe nem ad helyi receive/pick/supervise jogot. A helyi supervisor worker operatív képességei megmaradtak, de ettől nem szerkeszthet globális törzsadatot vagy fizikai konfigurációt. A négy helyi szerep és öt képesség változatlan, több szerep képességei egyesülnek.

Az olvasási körök, a közös katalógus, a meglévő termék/csomagolás/partner kiválasztása nem lett általánosan szűkítve. Az ár-, kontakt-, elemzési és dokumentumprojekciók rendezése a B szakasz feladata. A járműtörzs, a vezetői helyi névsor és az általánosan elérhető szerepkör-súgó bővítése a C szakaszra maradt.

## Végpontok és felületek

A `GuardBusinessWrites` a meglévő hitelesített route-csoportban, név szerint védi a következő családokat. Nem globális adatbáziszár és nem új RBAC-rendszer:

- Termék/partner/kategória `create`, `edit`, `store`, `update`, `destroy`; partner `archive`, `restore`; raktár `create`, `store`. A termékűrlappal együtt írt ár, globális minimum és csomagolás ugyanazon védett íráshoz tartozik.
- Raktár `edit`, `update`, `destroy`; alaprajz `update`, fizikai rendszer `store/update`, rekesz `update`, tárhely `store/update`, `stock.minimum`. Az operatív placement/release, belső áthelyezés és terhelésrögzítés a meglévő saját policyján marad.
- Manuális `movements.store` IN ág; visszáru `create/store`; minősítés `store`, a selejtezés előnézetét és véglegesítését is beleértve.

A hárompontos menük, létrehozási/szerkesztési hivatkozások, helyi minimumok és konfigurációs szerkesztők a közös Gate-szabályokat használják. A worker olvasható partnerhivatkozása helyén megmarad a partner neve. A hiányzó termék/csomagolás/partner pótlásához vezetői jogosultságot kérő rövid tájékoztatás jelenik meg. A manager új raktár létrehozása után értesül arról, hogy a további konfigurációhoz adminisztrátori helyi hozzárendelés szükséges; automatikus tagság nem keletkezik.

Az IN raktárválasztó csak a receive-képes raktárakat kínálja. IN/OUT váltáskor az érvénytelen korábbi cél törlődik, az OUT meglévő kétirányú kiadhatósági szűrése és késői válaszvédelme megmarad. A közvetlenül küldött idegen raktár nem könyvelhető. A védett manuális receipt batch, a részleges betárolás és az UUID-kezelés nem kapott új modellt.

A visszáru raktárát az eredeti mozgás határozza meg, nem a kérés szabad `warehouse_id` mezője. A beszállítói visszáru továbbra is a meglévő közvetlen kiadási forrásvédelmen keresztül megy: foglalt, összekészített, elkülönített, tárhelyre kiosztott és betárolásra váró mennyiség nem válik szabadon kiadhatóvá. Nem készült új többforrásos supplier-return folyamat. Az indok, részleges/végleges mennyiség, megerősítő token, mozgásnapló és rollback megmaradt.

## Tranzakciós határ, zárolás és replay

1. A route azonosítja a műveletet és a szerveroldali raktárt/eredeti mozgást.
2. A middleware a teljes vezérlőműveletet külső `DB::transaction(..., 3)` határba teszi. A `TransferWorkflowOperations::currentActor()` a felhasználósoron shared/current olvasást végez, ellenőrzi az aktív állapotot és az eredeti actor `access_version` egyezését.
3. A `BusinessWritePolicy` ellenőrzi az első jelszóbeállítást és a friss globális szerepet. Helyi jog esetén a meglévő `hasWarehouseCapability(..., true)` a tagság és szerephozzárendelés current/shared lekérdezését használja, raktár/hozzárendelés szerinti rendezéssel.
4. Ezután jönnek a meglévő üzleti rekord-, termék-, raktár-, készlet- és foglalászárak a saját szolgáltatások sorrendjében. A beágyazott tranzakció nem engedi el a külső actor-/tagságzárat.
5. A jogosultságváltoztatásnak az actor/fiók vagy tagság írásához kizárólagos zár kell. Ha előbb véglegesült, a művelet már az új jogosultságot látja és elutasít; ha a jogszerű üzleti művelet előbb véglegesült, annak történetét a későbbi visszavonás nem törli.

A `MasterDataEditor::update()` hitelesített hívásnál saját tranzakciójában is friss actort és megfelelő üzleti jogot vizsgál, a törzsadatsor kizárólagos zárja előtt. Az `InventoryService` receive/return/quality interaktív műveletei a kritikus és az egyedikulcs-ütközés utáni replay ágban is ellenőriznek. A controller a bejelentkezett actort adja át, a kérés `user_id` mezőjével nem lehet más felhasználót választani. A jogosulatlan replay nem adja vissza a korábban jogszerűen létrejött eredményt sem.

A meglévő megbízható konzolos import/bemutató-előzmény hívások actor nélkül megmaradtak, a `recordMovement` eddigi konvenciójához hasonlóan. Ez nem HTTP-felmentés: a visszáru/minősítés szolgáltatás actor nélküli webes hívást elutasít, mindkét interaktív controller átadja az actort. Új HTTP-hívó köteles ugyanezt tenni. Ezt a kivételt nem szabad felhasználói könyvelési végpontként használni.

A konfiguráció megjelenítési ellenőrzése kérésenként egyszer tárolhatja a felügyelhető raktárak listáját a listanézet N+1 lekérdezéseinek elkerülésére. A kritikus írások **mindig** `locked=true` ágat használnak; a megjelenítési gyorsítótár nem engedélyezési bizonyíték.

### Deadlock és bizonyítás

A sorrend: saját actor shared → szükséges helyi hozzárendelés shared → meglévő üzleti zárak. A UserAccess meglévő admin-/célfiók-zárolási sorrendje nem változott, és nem került az új middleware szabályai közé. Az adminmódosítás az aktív adminokat ID szerint, majd a célfiókot és rendezett helyi hozzárendeléseket zárja. Nincs új globális üzleti zár. Összetett párhuzamos munkákban MySQL deadlock továbbra is lehetséges, ezért a meglévő legfeljebb három tranzakciós újrapróbálás megmarad; általános deadlock-mentességet nem állítunk.

A `tests/Concurrency/business-writes.php` külön PHP-folyamatokkal és fájlbarrierrel tartja meg a régi User példányt, majd a kritikus ellenőrzés előtt véglegesíti a jogváltozást. A kontrolleset az előző MasterDataEditor-határ másolatával igazolja, hogy a puszta rekord-/verziózár engedi a már lefokozott manager írását. Ugyanez a javított határon tiltott. A kontrollkód csak az eldobható tesztadatbázisban fut.

További determinisztikus próbák: inaktiválás; helyi S visszavonás alaprajznál; R visszavonás IN-nél; P visszavonás supplier returnnél; S visszavonás selejtezésnél; több szerepből csak R elvesztése P megtartásával; UUID-replay jogvesztés után; jogszerű korábbi commit megőrzése későbbi lefokozáskor. A tiltás után ár, alaprajzverzió, teljes készletsor, mozgás- és minősítésszám változatlanságát is ellenőrzi.

## Szerepkör-katalógus

A RoleReference 48 helyett 52 funkciót ír le, 156 globális szerepkör/állapot-részlettel. Külön sor a termék olvasása/írása, partner olvasása/írása, raktári konfiguráció, vevői/beszállítói visszáru. Az IN receive, a minősítés supervise, a helyi konfiguráció/minimum manager+supervise feltételt kapott. A szerepkörök rövid összefoglalója ugyanezt követi. A jövőbeli B/C engedélyek nem jelennek meg már működő jogként. A katalógus továbbra is csak leíró nézet, a policy/middleware/szolgáltatás nem hívja engedélyezési döntéshez.

## Módosított tesztelvárások és tesztadatok

- PartnerManagement, PartnerArchiveAndDuplicates, PartnerContactEdgeCases: az engedélyezett törzsadatírás managerrel fut; a worker szerepkörös próbák most olvasás mellett tiltott írást és változatlan adatbázist ellenőriznek.
- PartnerMovementIntegration, DatabaseSeederRepeat: a teszten belüli partnerlétrehozó/archiváló actor manager. A seederek és a helyi adatbázis nem változtak. A pozitív mozgásfixture külön P/R helyi jogot kapott.
- MovementReturn, ReturnQuality, ReturnQualityConfirmation, ReturnQualityQueue: a jogosult operátorok kifejezett R/P/S tagságot kapnak. A manager helyi S nélkül nem használhatja más selejtezési tokenjét. A token lejárata, idempotencia, limit és készletelvárás változatlan.
- MovementListing, MovementSafety: pozitív IN fixture receive-képes, a több mozgástípusos ütközéspróba P+R. A UUID- és készletellenőrzések nem lettek lazítva.
- WarehouseManagement: a szerepkörös pozitív próba korábban csak a betöltött User példány szerepét állította át, miközben az adatbázisban admin maradt. Most a valódi tárolt manager szerepkörrel fut, új raktárnál igazolja az automatikus tagság hiányát és a konfiguráció tiltását, majd külön helyi S hozzárendelés után a sikeres módosítást. A helyi tagság meglévő idegenkulcs-védelme a törlést továbbra is megakadályozza; ezt a teszt kifejezetten ellenőrzi, nem kapcsolja ki.
- WarehouseFloorPlan, WarehouseStorageDesigner, WarehouseCapacity, StockListing, DashboardReplenishment: a konfiguráló manager csak az érintett raktárban kap S-t. Idegen konfiguráció 403; a worker terméktörlése/szerkesztőhivatkozása tiltott. A fizikai készlet-, foglalás-, kapacitás- és szerkezeti elvárások megmaradtak.
- PrivacyAudit, AppWorkspace, PartnerAnalysis: megszűnik a worker szerkesztési engedélyének régi elvárása. A globális/idegen adatok olvasásának rendezését nem csempésztük ebbe a fázisba. A pozitív elemzés+partnerírás manager+Q-val fut, a helyi adathatókör-elvárás változatlan.
- RoleOverview, UserModulePresentation és a szerepkörös böngészős teszt: a megváltozott, ténylegesen létező 52/156 sor és a pontos feltételes állapotok elvárása. Nem az új katalógus alapján engedélyezünk.
- A Playwright tesztelőkészítés külön `business-manager` (manager+S két tesztraktárban) és `business-operator` (worker+S ugyanott) fiókot hoz létre. Az eredeti kevésjogú `browser`/`manual-issue` felhasználók nem kaptak általános többletjogot. A partneres tesztek managerrel, az operatív mozgás/minősítés tesztek worker supervisorral futnak. A törzsadatot is előkészítő három eset külön managerrel indul.

Az új `BusinessWriteAuthorizationTest` admin, manager/worker tagság nélkül, mind a négy helyi szereppel és P+R kombinációval, idegen raktárral, inaktív/első jelszóra váró/elavult actorral vizsgálja a határokat. Tiltásnál adatbázisállapotot is ellenőriz. A csak olvasható partnernevekhez külön pontos DOM-szöveges teszt készült a táblázat, a mobilkártya, a mozgáslista és a mozgásadatlap megjelenítésére; nem elegendő a név valahol az oldalon történő előfordulása. A rosszul képzett fallback sablonrészletek javítva. Az új böngészős teszt a látható/hiányzó műveleteket, a közvetlen tiltott URL-eket, az IN raktárszűrését és az egyszeri könyvelést ellenőrzi.

## Ellenőrzések

| Ellenőrzés | Végső eredmény |
| --- | --- |
| Teljes Laravel (`php artisan test`) | 1471 sikeres teszt, 17524 assertion |
| Új jogosultsági/pontos szöveges regresszió külön futtatva | 31 sikeres teszt, 751 assertion |
| Megerősített raktárkezelési regresszió külön futtatva | 44 sikeres teszt, 260 assertion |
| Kapcsolódó Playwright főcsomag | 92/92 sikeres |
| IN/OUT és raktári operatív Playwright-csomag | 60/60 sikeres |
| Kiegészített worker/manager/receive Playwright-próba ismétlése | 3/3 sikeres; a 92-es csomag három esetének erősített ismétlése, nem három új külön eset |
| Izolált MySQL-regresszió (`php tests/Concurrency/listings.php`) | 413 sikeres teszt, 5582 assertion |
| Teljes meglévő MySQL-konkurenciacsomag (`php tests/Concurrency/run.php`) | 244 sikeres ellenőrzés |
| Új MySQL-jogosultsági barrierpróbák (`php tests/Concurrency/business-writes.php`) | 10/10 sikeres forgatókönyv, a régi hibát reprodukáló kontrollal együtt |
| Production build (`npm run build`) | sikeres |
| `git diff --check` | 0 kilépési kód, whitespace-hiba nélkül; a munkafa korábbi CRLF/LF figyelmeztetései megmaradtak |

A két kapcsolódó böngészős csomag összesen **152 külön tesztet** futtatott sikeresen. Ez nem a teljes alkalmazás Playwright-készlete: annak zárása a 9/D.4.9 feladata. A főcsomag a partner-, mozgás-, visszáru-, minősítési, alaprajz-, kapacitás-, törzsadat-konkurencia- és szerepkörös nézeteket ellenőrizte. Az operatív csomag a manuális IN/OUT, raktárlista/adatlap/munkafelület, terhelésellenőrzés, belső áthelyezés és fuvaros átvétel/betárolás folyamatait vizsgálta.

A korábbi sikertelen futások oka részben az új szabályokkal ellentétes régi pozitív tesztactor volt. Ezeket a fenti, külön dokumentált jogosultságú fixture-ek váltották ki. A nyers fallback sablonrészlet tényleges megjelenítési hibáját javítottuk és pontos szöveggel teszteljük. A végső csomagokban nem maradt hibás eset. A tesztfutások által létrehozott 30 ideiglenes PNG eltávolítva; átadandó képcsomag vagy ZIP nem készült.

Az eredményeket a helyi, figyelmen kívül hagyott `storage/framework/testing/9d48a-closure-laravel.txt`, `9d48a-verified-mysql.txt`, `9d48a-browser-verified.txt`, `9d48a-browser-operations.txt`, `9d48a-readonly-browser.txt`, `9d48a-full-concurrency.txt`, `9d48a-final-write-races.txt` és `9d48a-verified-build.txt` naplók rögzítik.

## Érintett források és telepítés

Új: `app/Policies/BusinessWritePolicy.php`, `app/Http/Middleware/GuardBusinessWrites.php`, `tests/Feature/BusinessWriteAuthorizationTest.php`, `tests/Concurrency/business-writes.php`, `tests/Browser/business-write-authorization.spec.js`, `tests/Browser/business-write-fixture.php` és ez a dokumentum.

Módosult: `routes/web.php`; `AppServiceProvider`; `User::ROLE_DESCRIPTIONS`; `InventoryService`; `MasterDataEditor`; InventoryMovement/MovementReturn/ReturnQuality/Warehouse/WarehouseFloorPlan/WarehouseLocation/WarehouseStorageSystem controllerek; `manual-movement-form.js`; termék-, partner-, raktár-, minimum-, visszáru- és minősítési Blade-nézetek, a hozzájuk vezető dashboard/igény/mozgás hivatkozások; RoleReference/role-summary; a fent felsorolt tesztfixture-ek és regressziók; a MySQL listings regresszió szűrője; kapcsolódó jogosultsági dokumentumok. A munkafában lévő további 9/D elemzési és UX-fájlok korábbi, megőrzött fejlesztések, nem ennek a szakasznak új funkciói.

A raktár törlését a meglévő helyi tagság is megakadályozhatja, készlet nélkül is. A mostani jogosultság nem írja felül ezt a kapcsolati korlátot: szükség esetén adminisztrátori tagságrendezés és törlés kell. A régi általános törlési hibaüzenet nem sorol fel minden lehetséges kapcsolattípust; ennek külön UX-pontosítása később indokolt.

Nincs új migráció, konfiguráció, `.env`, dependency vagy kötelező helyi adatjavítás. A tesztfuttatók kizárólag memóriabeli/eldobható SQLite- és véletlen nevű, saját MySQL-adatbázisokat használnak. A MySQL tesztek végén a saját adatbázisuk törlődik; a Laragon üzleti adatbázisa nem kapott migrációt, seedet vagy módosítást. Nem történt commit/push/merge/ágváltás.

## Fennmaradó feladatok és korlátok

- **9/D.4.8/B:** D1/D3 olvasási hatókörök és projekciók: worker operatív nézet ár/érték nélkül; manager közös ár és jóváhagyott hálózati összesítők, automatikus idegen raktári részletjog nélkül; helyi mennyiségi és vezetői értékelemzés különválasztása; minimális több-raktáras igénylési elérhetőség; kapcsolódó JSON, előnézet, minősítési munkalista és PDF ugyanazon hatókörrel. A kategória olvasásának D10 rendezése is itt egyeztetendő, nem írási felmentés.
- **9/D.4.8/C:** D7 manager közös járműtörzs; D8 manager+helyi S minimális helyi munkatárslista adminadatok nélkül; D9 általános szerepkör-súgó minden használható fióknak, adminisztratív adatok nélkül. Az adminfelületek ettől nem válnak szabadon elérhetővé.
- **Külön későbbi feladat:** D12 legacy kivezetés és D13 e-mail-hitelesítés. Ebben a szakaszban nem történt egyik sem.
- **9/D.4.9:** a teljes B/C célállapot utáni alkalmazásszintű jogosultsági/Playwright-zárófuttatás és merge-előkészítés. A fejlesztési ág addig nem minősül kiadásra késznek.

## Auditpontonkénti állapot a 9/D.4.8/A után

Az alábbi 92 sor az eredeti A mátrix ID-it követi. Az „Implementálva” csak a most megvalósított írási/technikai határt jelenti; nem állítja az olvasási projekciók jövőbeli lezárását. A „Változatlan” a korábbi szabály tudatos megtartása. A „Következő szakaszra vár” nem már működő engedély.

| ID | Auditpont | Állapot | Indok / következő lépés |
| --- | --- | --- | --- |
| 01 | Vezérlőpult, globális készletmutatók és mozgásdiagram | Következő szakaszra vár | 9/D.4.8/B: D1, olvasás/projekció egységesítése. |
| 02 | Vezérlőpult személyes elrendezésének mentése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 03 | Gyorskereső oldalak és termékek | Következő szakaszra vár | 9/D.4.8/B: D1, olvasás/projekció egységesítése. |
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
| 15 | Termékkatalógus listája, adatlapja, keresési JSON | Következő szakaszra vár | 9/D.4.8/B: D1, olvasás/projekció egységesítése. |
| 16 | Termék létrehozása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 17 | Terméknév, SKU, kategória szerkesztése | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 18 | Egységár megtekintése | Következő szakaszra vár | 9/D.4.8/B: D3, olvasás/projekció egységesítése. |
| 19 | Egységár módosítása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 20 | Termékminimum felülírása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 21 | Termékcsomagolás létrehozása, módosítása, eltávolítása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 22 | Termék törlése | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 23 | Partnerlista, kereső és duplikációkeresés | Következő szakaszra vár | 9/D.4.8/B: D1, olvasás/projekció egységesítése. |
| 24 | Partner létrehozása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 25 | Partner szerkesztése | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 26 | Partner archiválása, visszaállítása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 27 | Partner törlése | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 28 | Kategórialista és hierarchia megtekintése | Következő szakaszra vár | 9/D.4.8/B: D10, olvasás/projekció egységesítése. |
| 29 | Kategória létrehozása és szerkesztése | Implementálva | D11: friss tranzakciós ellenőrzés; az üzleti szerepkör változatlan. |
| 30 | Kategória törlése | Implementálva | D11: friss tranzakciós ellenőrzés; az üzleti szerepkör változatlan. |
| 31 | Raktárlista és adatlap, helyi készlet megtekintése | Következő szakaszra vár | 9/D.4.8/B: D1, olvasás/projekció egységesítése. |
| 32 | Raktár létrehozása | Implementálva | D11: friss tranzakciós ellenőrzés; az üzleti szerepkör változatlan. |
| 33 | Raktáradatok szerkesztése | Implementálva | D4 + D11: a fenti írási szabály és tranzakciós védelem. |
| 34 | Raktár törlése | Implementálva | D4 + D11: a fenti írási szabály és tranzakciós védelem. |
| 35 | Alaprajz, állvány, rekesz és kapacitás olvasása | Következő szakaszra vár | 9/D.4.8/B: D1, olvasás/projekció egységesítése. |
| 36 | Alaprajz és fizikai rendszer létrehozása/szerkesztése | Implementálva | D4 + D11: a fenti írási szabály és tranzakciós védelem. |
| 37 | Rekeszparaméterek, terhelési határ szerkesztése | Implementálva | D4 + D11: a fenti írási szabály és tranzakciós védelem. |
| 38 | Tárhelyhez rendelés és felszabadítás | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 39 | Terhelési eltérések olvasása, előnézete | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 40 | Terhelésellenőrzés és felügyelői rendezés rögzítése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 41 | Közös készletlista, keresési találatok és összegek | Következő szakaszra vár | 9/D.4.8/B: D1, olvasás/projekció egységesítése. |
| 42 | Helyi minimum módosítása | Implementálva | D4 + D11: a fenti írási szabály és tranzakciós védelem. |
| 43 | Mozgáslista, adatlap, kiadási forrástörténet | Következő szakaszra vár | 9/D.4.8/B: D1, olvasás/projekció egységesítése. |
| 44 | Készletegyenleg és részletes elérhetőség JSON | Következő szakaszra vár | 9/D.4.8/B: D1, olvasás/projekció egységesítése. |
| 45 | Manuális bevételezés és fizikai készletkönyvelés | Implementálva | D5 + D11: a fenti írási szabály és tranzakciós védelem. |
| 46 | Manuális többforrásos kiadás, előnézet és Smart Picking | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 47 | Vevői visszáru rögzítése | Implementálva | D6 + D11: a fenti írási szabály és tranzakciós védelem. |
| 48 | Beszállítói visszáru rögzítése | Implementálva | D6 + D11: a fenti írási szabály és tranzakciós védelem. |
| 49 | Visszáru minősítési munkalista olvasása | Következő szakaszra vár | 9/D.4.8/B: D1, olvasás/projekció egységesítése. |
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
| 79 | Készletstatisztika és helyi készlethiány | Következő szakaszra vár | 9/D.4.8/B: D3, olvasás/projekció egységesítése. |
| 80 | Globális termékminimum és globális hiánylista | Következő szakaszra vár | 9/D.4.8/B: D3, olvasás/projekció egységesítése. |
| 81 | Termékstatisztika és ABC | Következő szakaszra vár | 9/D.4.8/B: D3, olvasás/projekció egységesítése. |
| 82 | Partnerstatisztika és partnerforgalom | Következő szakaszra vár | 9/D.4.8/B: D3, olvasás/projekció egységesítése. |
| 83 | Kategóriastatisztika | Következő szakaszra vár | 9/D.4.8/B: D3, olvasás/projekció egységesítése. |
| 84 | Raktárstatisztika és kapacitásriport | Következő szakaszra vár | 9/D.4.8/B: D3, olvasás/projekció egységesítése. |
| 85 | Termékleltárív, készlet- és mozgáskimutatás PDF | Következő szakaszra vár | 9/D.4.8/B: D1, olvasás/projekció egységesítése. |
| 86 | Minősítési munkalista PDF | Következő szakaszra vár | 9/D.4.8/B: D1, olvasás/projekció egységesítése. |
| 87 | Kategória-, raktárstatisztika PDF és raktári leltárív | Következő szakaszra vár | 9/D.4.8/B: D3, olvasás/projekció egységesítése. |
| 88 | Igénylista PDF | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 89 | Kitárolási munkalap PDF | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 90 | Átvételi és kézi/fuvaros betárolási munkalap PDF | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 91 | Teljes rakodólista és manifest PDF | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 92 | Raktári feladatszámlálók és speciális alaprajz-hivatkozások | Változatlan | A meglévő üzleti/policy-határ megmaradt. |

## 9/D.4.8/B – Aktuális olvasási szabályok

A fenti felmérés és mérési eredmény történeti állapot. Az olvasási hatókörök, a mezőprojekciók és mind a 92 pont következő állapota az [olvasási jogosultságok dokumentációjában](jogosultsagi-rendszer-olvasasi-jogok.md) található. Az A szakasz írási védelmei megmaradnak; C és a teljes 9/D.4.9 zárás külön munka.


## 2026. december 6. – Kapcsolódó C szakasz

A fenti audit/futtatási eredmény történeti állapot. A D7–D10 megvalósítása és mind a 92 pont aktuális A+B+C státusza a [raktárvezetői és katalógus-jogosultságok jelentésében](jogosultsagi-rendszer-vezeto-es-katalogus.md) található. A hat hátralévő pont implementálva, az aktuális referencia 61 műveletet tartalmaz. Ez nem teljes kiadási vagy biztonsági tanúsítás; a 9/D.4.9 zárás külön feladat.
