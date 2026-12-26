# Felhasználói hozzáférés és átmozgatási jogosultságok

> [Saját munkamenetek és eszközök – 9/E.4.2](9-e-4-2-sajat-munkamenetek-es-eszkozok.md): minden használható fiók a saját profiljából kezelheti az egyéb munkameneteit. Ez nem adminisztrátori idegenmunkamenet-kezelés: a tulajdonosi határ az adminisztrátorra is vonatkozik. A jelenlegi azonosítót és a megtartandó munkamenetet kizárólag a szerver határozza meg.

> A [9/E.4.1 – Munkamenet-architektúra](9-e-4-1-munkamenet-architektura-es-visszavonas.md) a meglévő access-version és tranzakciós actor-ellenőrzésekre építve ad központi session-visszavonást. A szerepkör- és raktári tagságváltozások korábbi, szigorúbb újrabelépési követelménye megmaradt.

> 2026. december 10-i záróellenőrzés: [9/D.4.9 – integrációs audit](9-d-4-zaroellenorzes.md). A korábbi fázisok mátrixai és futási eredményei történeti bizonyítékok; az aktuális hatókört és korlátokat a zárójelentés rögzíti.

> Aktuális kiegészítés (2026. december 6.): [9/D.4.8/C – raktárvezetői és katalógus-jogosultságok](jogosultsagi-rendszer-vezeto-es-katalogus.md). A korábbi szakaszok tesztszámai történeti adatok.


A teljes HTTP-jogosultsági ellenőrzést, a személyesadat-leltárt és a megőrzési döntéseket az [adatvédelmi audit](adatvedelmi-audit.md) részletezi.

A nyilvános regisztráció megszűnt. A **Felhasználók** oldalt aktív adminisztrátor éri el a saját jelszava beállítása után. Az összesítők a teljes rendszer aktív, inaktív és összes fiókját, valamint az aktív, raktári tagság nélküli nem adminisztrátori fiókokat számolják. A mutatók a megfelelő listát nyitják meg. A név és e-mail alapján használható keresés globális szerepkörrel, állapottal és raktári tagsággal kombinálható. A rendezés a teljes szűrt listára vonatkozik.

Az adatlapon megtekinthető a fiók állapota, globális szerepköre, valamennyi raktári szerepköre és a jogosultsági előzmény. Szerkesztéskor a jelölőnégyzetekkel raktáranként egy vagy több helyi szerepkör választható. A tagság megszüntetéséhez az **Eltávolítás** művelet használható. A megerősítés külön mutatja az új és megszűnő tagságokat, a hozzáadott és eltávolított szerepköröket, valamint a tényleges jogosultságváltozást. Ütközéskor a rendszer megmutatja a friss adatokat, megőrzi a szerkesztett űrlapot és új megerősítést kér.

## Fiókkiadás és hozzáférés visszavonása

Az új fiók alapértelmezett szerepköre raktáros. Kézbesítő levelezőnél az adminisztrátor egyszer használható, alapbeállítás szerint 60 percig érvényes jelszóbeállító linket küldhet. A kézbesítés sikertelensége esetén a már létrehozott fiók adatlapjáról újra próbálható a küldés. A nyilvános jelszóemlékeztető minden szabályos e-mail-címre egységes visszajelzést ad, és csak aktív fiókra küld linket. Kézbesítés nélküli környezetben az adminisztrátor ideiglenes jelszót adhat, amelyet a felhasználó az első belépéskor köteles lecserélni. Az ideiglenes jelszót biztonságos csatornán kell átadni. A csere előtt csak a jelszóbeállító felület és a kijelentkezés érhető el.

Az inaktiválás, a szerepkör és a tagság módosítása, valamint az e-mail-cím helyesbítése visszavonja a korábbi munkameneteket, a megjegyzett belépést és a meglévő jelszó-visszaállító tokent. E-mail-cím módosításakor a régi címhez tartozó token és a cím korábbi hitelesítése is érvényét veszti. Saját profilban név és e-mail módosítható. Saját e-mail-helyesbítésnél az aktuális munkamenet új azonosítót és hozzáférési verziót kap. A már megnyitott megerősítés és az UUID-val ismételt üzleti kérés szerveroldali ellenőrzésen megy át. Az időben előbb, érvényes jogosultsággal lezárt művelet, a meglévő készlet, foglalás, fuvar, igény és audit megmarad. A visszavonás után új belépés szükséges. Sikeresen letöltött dokumentum példányát az alkalmazás nem tudja visszavonni.

Az adminisztrátorok állapot- és szerepkörváltása az aktív adminisztrátori fiókok azonos sorrendű zárolásával történik. A tranzakció a zárolt állapotból számolja a használható adminisztrátorokat. Ehhez aktív fiók, adminisztrátori szerepkör és lezárt első jelszóbeállítás kell. Az utolsó használható adminisztrátort nem lehet inaktiválni vagy lefokozni. A függő jelszóbeállítású fiók csak saját jelszava beállítása után számít használhatónak. Ekkor a fiók szerkesztési verziója is megváltozik. A saját fiókot másik adminisztrátor inaktiválhatja.

A helyesbítés törli az előző `email_verified_at` értéket. A jelenlegi `User` modellben a Laravel általános e-mail-hitelesítési kötelezettsége nincs bekapcsolva. A linkes fiókkiadás a fiókhoz rendelt postafiók elérését használja az első jelszó beállításához.

Az e-mail-cím módosításához a mentést végző felhasználó jelenlegi jelszava szükséges a saját profilon és az adminisztrátori űrlapon egyaránt. Az opcionális e-mail-hitelesítés naplózó levelezővel nem küld hivatkozást. A már kiküldött e-mail-hitelesítő link az aktuális címre ellenőriz.

## Jogosultsági mátrix

| Globális szerepkör | Közös jogosultságok |
| --- | --- |
| Raktáros (`worker`) | Ármentes termék-/csomagoláskatalógus és minimális partnernév-/típusadatok. Készlet-, mozgás-, alaprajz- és meglévő PDF-adatok csak érvényes tagsági raktárakban, pénzügyi mezők nélkül. Részletes termék-/kategóriaelemzés kizárólag helyi supervise raktárakban; ABC és partnerforgalmi elemzés tiltott. Tagság nélkül nincs általános raktári olvasás vagy hamis nulla készlet. Globális törzsadatot és fizikai konfigurációt helyi supervisorként sem írhat. A könyvelést és munkafolyamatokat a helyi képességek szűrik. |
| Raktárvezető (`manager`) | Értékadatok és közös kontaktcímtár olvasása; részletes készlet-/mozgás-/partnerforgalom a tagsági raktárakban. Külön hálózati készlet-/érték-/forgalmi-/kapacitás-/ABC-összesítés, idegen raktári lefúrás nélkül. Közös termék-, csomagolás-, partner-, kategória- és járműtörzs írása; raktár létrehozása automatikus tagság nélkül. Raktáradat, helyi minimum, alaprajz és tárolórendszer konfigurálása csak helyi supervise képességgel. A könyvelési és operatív műveletekhez megfelelő helyi tagság kell. A helyi raktárstatisztika és leltár PDF saját tagsági raktárra korlátozott; a külön hálózati statisztika nem nyit idegen raktári részleteket. |
| Adminisztrátor (`admin`) | Felhasználókezelés és hozzáférés minden raktárhoz. A raktári tagság nem szűkíti a globális hozzáférését. Új helyi szerepkör adminisztrátori fiókhoz ezért nem adható. |

A meglévő helyi tagságok előléptetéskor megőrizhetők. Lefokozáskor ezek a megtartott tagságok határozzák meg a helyi jogosultságot. A szerepkörváltás önmagában nem töröl vagy hoz létre tagságot.

Ugyanabban a raktárban a szerepkörök jogosultságai összeadódnak. A **Kitároló + Átvevő** jogosít igény benyújtására, kitárolásra, manuális kiadásra, forrásoldali fuvar megtekintésére, átvételre, betárolásra, belső áthelyezésre és a terhelésadatok megtekintésére. Az igényelbírálás, készletfoglalás, feladatkiadás, fuvartervezés, feladás és a terhelés rögzítése továbbra is felügyelői jog. A **Felügyelő + Kitároló** kombinációban a kitárolási jogosultság egyszer szerepel. A felület megőrzi a külön kiválasztott szerepköröket, ezért a felügyelői szerepkör későbbi levétele után a kitárolói feladatok megmaradnak. Másik raktár jogosultságai minden esetben külön érvényesülnek.

A felhasználómentés `memberships` listájában raktáranként egy `warehouse_id` és egy legalább egy szerepkörkódot tartalmazó `roles` lista adható meg. A teljes lista kifejezett beküldésekor a kihagyott tagságok megszűnnek. Az önálló név- vagy e-mail-módosítás a `memberships` mező elhagyásával megtartja az aktuális tagságokat. A böngészős űrlap a beküldés végén külön mezőt küld, így a kéréshatár miatt csonkolt űrlap nem távolíthat el jogosultságot.

A készlet- és mozgáslisták, az általános alaprajz és a kapacitásadatok olvasása adminisztrátori vagy érvényes helyi tagsági körre szűrt. Manuális bevételezéshez és vevői visszáruhoz receive, beszállítói visszáruhoz pick, minősítéshez és selejtezéshez supervise képesség kell az érintett raktárban. A közös katalógus ettől eltérő olvasási kör: a worker terméket/csomagolást és minimális partneradatot lát, árat és teljes kontaktcímtárat nem. A manager hálózati összesítése nem jogosít idegen raktári részletek olvasására. A részletes aktuális szabályokat az [olvasási jogosultságok](jogosultsagi-rendszer-olvasasi-jogok.md) tartalmazzák.

| Művelet | Helyi szerepkör |
| --- | --- |
| Új átmozgatási igény létrehozása | Igénylő (`requester`), kitároló, átvevő vagy felügyelő legalább az egyik érintett raktárban. A saját igény megtekinthető, függő állapotban visszavonható. |
| Más által indított igény megtekintése | Forrásoldali kitároló vagy felügyelő, illetve céloldali átvevő vagy felügyelő. |
| Jóváhagyás, elutasítás, készletfoglalás és -feloldás, kitárolási feladat kiadása | Forrásoldali felügyelő (`supervisor`). |
| Kitárolási feladat futtatása, manuális készletkiadás (OUT) | Forrásoldali kitároló (`dispatch_operator`) vagy felügyelő. |
| Új fuvar tervezése és feladása | Forrásoldali felügyelő. A kitároló a forrásoldali fuvaradatokhoz olvasási jogot kaphat. |
| Járműlista és járműtörzs | Adminisztrátor és manager tagság nélkül olvashatja és kezelheti a teljes flottát. Worker forrásoldali kitárolóként vagy felügyelőként csak aktív járműveket olvashat. A kapcsolódó fuvarok külön erőforrás-policy szerint szűrtek; a flottajog nem biztosít fuvartervezési vagy feladási jogot. |
| Fuvar átvétele és az átvett áru betárolása, illetve manuális bevétel betárolása | Céloldali átvevő (`receiving_operator`) vagy felügyelő. |
| Belső áthelyezés és közvetlen tárhelyre helyezés vagy levétel | Az érintett raktár kitárolója, átvevője vagy felügyelője. |
| Rekeszterhelés ellenőrzése | Az érintett üzemi raktári szerepkör megtekinthet. Az ellenőrzést a helyi felügyelő vagy az adminisztrátor könyvelheti. |

Raktári tagság nélküli raktáros vagy raktárvezető a globális felületeket és a saját korábbi igényeit elérheti. További tagság nélkül nem nyújthat be új igényt, nem kezelhet más által kiadott raktári feladatot és nem végezhet helyi szerepkörhöz kötött készletműveletet. A dokumentumok és közvetlen JSON-végpontok a megfelelő üzleti jogosultságot kérik.

## Az átmozgatási folyamatok

A régi önálló átmozgatás indításkor vonja le a forráskészletet. A régi többmegállós fuvar tervezete külön készül, a készlet a feladáskor csökken. A régi fuvar átvétele egy megálló teljes rakományát könyveli az útvonal sorrendjében. A visszavonás a még át nem vett mennyiséget a forrásra teszi vissza. Az új folyamat igényből indul, és külön kezeli a jóváhagyást, összekészítést, fuvarfeladást és akár a részleges átvételt.

| Régi művelet | Raktári jogosultság aktív felhasználóknál |
| --- | --- |
| Önálló átmozgatás indítása és visszavonása | A forrásraktár felügyelője vagy adminisztrátor |
| Forráshelyek lekérdezése (Smart Picking) | A forrásraktár kitárolója vagy felügyelője, illetve adminisztrátor |
| Önálló átmozgatás átvétele | A célraktár átvevője, felügyelője vagy adminisztrátor |
| Önálló adatlap, lista és szállítólevél | Forrásoldali kitároló vagy felügyelő, céloldali átvevő vagy felügyelő, illetve adminisztrátor |
| Régi fuvar tervezése, feladása és visszavonása | A forrásraktár felügyelője vagy adminisztrátor. A forrás átírásához mindkét forrásraktárban kell jogosultság. |
| Régi fuvar teljes adatlapja és rakodási PDF-je | A forrásraktár kitárolója vagy felügyelője, illetve adminisztrátor |
| Régi fuvar egy megállójának megtekintése és átvétele | A megálló célraktárának átvevője, felügyelője vagy adminisztrátor. A tisztán céloldali szerepkör csak a hozzá tartozó, már feladott megállókat látja. |

Az új igény- és fuvarfolyamat raktári szabályai továbbra is érvényesek. Az új fuvarok műveletei a hozzájuk tartozó végpontokon hajthatók végre. Az indításhoz tartozó korábbi célrekesz-foglalást és készletkönyvelést a már meglévő szolgáltatások végzik.

## Audit és személyes adatok

A jogosultsági napló a fiók és a műveletet végző felhasználó azonosítóját, a művelet idejét és típusát, raktáranként az előző és az új helyi szerepkörkészletet, illetve a helyesbített mezők nevét rögzíti. A korábbi egyetlen szerepkört tároló események változatlan adatokból olvashatók. A naplózott események a fiókkiadás, a szerkesztés, az inaktiválás, az újraaktiválás és az adminisztrátori jelszólink küldése. A jogosultságmentés és az auditbejegyzés közös tranzakcióban fut. A szerepkörök puszta átrendezése változatlan mentésnek számít. Az audit nem tárol jelszót, hasht, tokent, munkamenet-azonosítót, a helyesbítés régi vagy új személyes értékét, illetve teljes kérésadatokat. Felhasználói PDF-export nincs.

A név helyesbítése a felhasználói rekordot érinti. A korábban eltárolt névpillanatképek és letöltött bizonylatok megőrzik a korábbi értéket. A felhasználói azonosító alapján aktuális nevet betöltő nézetek a helyesbített nevet mutatják. A névpillanatképek kezelését, az anonimizálást, a megőrzési időket és az érintetti kérelmek folyamatát a 9/A.3 audit rendezi.

## Korábbi fiókok felülvizsgálata

A régi táblában és naplóban nem áll rendelkezésre megbízható jelző, hogy egy adott fiókot a korábbi nyilvános regisztrációban vagy más forrásból hoztak létre. Az új jogosultsági napló a bevezetéstől számítva használható. Élesítés előtt az üzemeltető az aktív lista, a globális szerepkör és a tagság szerinti szűrések segítségével egyeztesse a fiókokat a hiteles szervezeti névsorral és a raktári felelősökkel. A már szükségtelen fiók inaktiválható, a túl széles jogosultság pontosítható. A jelenlegi fiókok állapota automatikusan nem változik.

## Telepítés

A `warehouse_memberships` továbbra is egyedi (`user_id`, `warehouse_id`) tagságot tárol, változatlan azonosítóval és időbélyegekkel. A `warehouse_membership_roles` táblában a tagság idegen kulcsa mellett szerepel a négy engedélyezett szerepkör egyike. A `(warehouse_membership_id, role)` pár egyedi, a `(role, warehouse_membership_id)` index szerepkör szerinti keresést támogat. Tagság eltávolításakor a szerepkör-hozzárendelések is megszűnnek. A fiók- és raktárhivatkozások törlési védelme megmarad. A listák egzisztenciafeltételt használnak, ezért egy raktár vagy fiók több egyező szerepkör esetén is egyszer jelenik meg.

1. Készíts ellenőrzött mentést, futtasd a `php artisan migrate:status` parancsot, és jegyezd fel a tagságok számát. Az átállás idejére állítsd le a webes és háttérírásokat, valamint a régi kódot futtató folyamatokat.
2. Az új kiadásból futtasd a `php artisan migrate` parancsot. Éles automatizálásban a mentés és a migráció ellenőrzése után használd a `--force` kapcsolót. A 9/A.4 migráció elkezdi az új táblát feltölteni az eredeti szerepkörökkel, majd eltávolítja a korábbi `role` oszlopot. A telepítéshez a korábbi 9/A migrációk is kellenek. A jelenlegi fiókok és üzleti rekordok megmaradnak.
3. Az első többes hozzárendelés előtt ellenőrizd, hogy a tagságok száma változatlan, és minden migrált tagsághoz az eredeti egyetlen szerepkör tartozik. Próbálj ki egy raktári szerepkörrel védett oldalt és adminisztrátori szerkesztést. Sikeres ellenőrzés után indíthatók az új kódot futtató folyamatok és újranyitható az alkalmazás.
4. MySQL alatt az egyes sémamódosítások külön véglegesedhetnek. Megszakadás esetén az üzemeltető a mentés és a tényleges séma ellenőrzése után ugyanazzal a kiadással folytathatja a migrációt. A visszagörgetés csak akkor engedélyezett, ha minden tagsághoz pontosan egy szerepkör tartozik. Ha a 9/A.4 a legutóbb alkalmazott migráció, ez a `php artisan migrate:rollback --step=1` paranccsal végezhető el. Többszerepkörös adaton a régi séma nem tudja megőrizni az összes hozzárendelést, ezért a migráció leáll. Ilyenkor előre javítás vagy a mentésből végzett ellenőrzött visszaállítás alkalmazható a közben keletkezett adatok figyelembevételével.

A linkes fiókkiadáshoz állíts be ténylegesen kézbesítő levelezőt és publikus, HTTPS-es alkalmazáscímet. A helyi `log` levelezővel az ideiglenes jelszavas út érhető el. A korábban nyilvános bemutatójelszavakkal telepített környezetben tekintsd át az érintett fiókokat és jelszavakat.

A 9/A.4 migrációs próba az eredeti négy szerepkör mindegyikénél ellenőrzi a tagsági azonosítót, időbélyegeket és a pontosan egy hozzárendelést SQLite és MySQL alatt. A konkurenciateszt két azonos verzióból indított szerkesztésnél egyetlen mentést és auditbejegyzést enged. A jogosultság részleges visszavonása után a már elindított, de még könyveletlen kiadás, kitárolás, fuvarfeladás vagy átvétel elévült jogosultsággal elutasítást kap. A megmaradt szerepkör a következő belépéskor használható. [SQLite adatmegőrzési próba](../tests/Feature/WarehouseMembershipMigrationTest.php) · [MySQL konkurenciatesztek](../tests/Concurrency/run.php)

Új telepítésen az első adminisztrátort a szerveren az `inventory:create-admin` paranccsal hozd létre. A parancs akkor is használható, ha csak függő jelszóbeállítású vagy inaktív adminisztrátori fiókok maradtak. A bemutató-seeder helyi és tesztkörnyezethez tartozik.

A fióklétrehozásnál az e-mail-cím egyedi. Megszakadt kapcsolat után ugyanazzal a címmel végzett ismételt beküldés esetén keresd meg a már létrejött fiókot a listán. Levelezési hiba után az adatlapon kérhetsz új küldést. A sikeres újraküldés lecseréli a korábbi tokent. Az újraküldésre a jelszó-visszaállítási várakozási idő vonatkozik.


## Készletelemzés és utánpótlás – 9/D.1

A Készlet modul új statisztikai és hiánykezelési aloldalainak hatóköre, a helyi/globális minimumok, a meglévő utánpótlási szabályok újrafelhasználása és a külön raktári hozzáférési határok a [készletstatisztikai dokumentációban](keszletstatisztika-es-utanpotlas.md) szerepelnek. A korábbi közös készletlista és üzleti szolgáltatások jogosultsági jelentése megmarad.

## Hozzáférési áttekintés – 9/D.4

A Felhasználólista mellett adminisztrátori Hozzáférések nézet érhető el. A tárolt tagság, aktív fiók és használható helyi képesség külön mutató, a globális adminisztrátor nem helyi létszám. A [részletes megvalósítás és ellenőrzés](hozzaferesi-attekintes.md) rögzíti a számlálókat, figyelmeztetéseket, raktári lefúrást és adatminimalizálást. A 9/A írási, auditálási, megőrzési és utolsó-admin szabályai változatlanok.
# Felhasználói modul bővítése – 9/D.4.3–9/D.4.4

A három felső nézet és a kizárólag olvasási célú szerepkör-mátrix leírását, a globális és helyi szerepkörök elhatárolását, a számlálókat és a megfelelőségi teszteket a [szerepkör-dokumentáció](szerepkorok-es-jogosultsagi-matrix.md) tartalmazza. A meglévő jelszó-, audit-, visszavonási és utolsó-admin védelem változatlan.

## 9/D.4.5 – A három felhasználói nézet használata

- **Felhasználólista:** fiókok kezelése a meglévő összesítőkkel, kereséssel, szűrőkkel, rendezéssel, nézet- és mezőválasztással. Egy használható munkatárs egyetlen raktára közvetlenül látható, több raktár kompakt összesítésből nyitható. Inaktív vagy saját jelszóbeállításra váró fióknál a megőrzött tagság tárolt adatként jelenik meg, nem használható hozzáférésként. Az adminisztrátori globális hozzáférés és a tagság nélküli munkatárs állapota külön jelölést kap. A tárolt nevek, köztük zárójeles névrészek, nem változnak.
- **Hozzáférések:** a raktárakhoz tartozó munkatársak és műveleti képességek gyakorlati áttekintése. A részletekből az adatlap és a meglévő hozzárendelésszerkesztő is elérhető; üres raktárhoz meglévő munkatárs is hozzáadható. A megnyitás és előkészítés nem ad jogot: csak a meglévő ellenőrzőablakon jóváhagyott mentés ír tagságot és auditot. A régi diagramok az oldal végén, nyitható statisztikai részben maradtak.
- **Szerepkörök:** globális/helyi katalógus; a szerepkör kiválasztása megmutatja a hozzá tartozó megengedett, feltételes és nem megengedett feladatokat. A teljes összehasonlítás külön nyitható meg. Ez olvasási súgó, nem dinamikus szerepkörszerkesztő.

A részletes megjelenítési, preferencia-, adatvédelmi és tesztleírás a [hozzáférési áttekintés](hozzaferesi-attekintes.md#9d45--raktárközpontú-használati-nézet) és a [szerepkör-katalógus](szerepkorok-es-jogosultsagi-matrix.md#9d45--szerepkör-katalógus-és-opcionális-összehasonlítás) dokumentációjában található. A tényleges jogosultsági, audit-, munkamenet-visszavonási, jelszó- és utolsó-admin szabályok változatlanok. A helyi üzleti adatbázist a fejlesztés és a tesztek nem módosítják.

## 9/D.4.6 – Végső használhatósági finomítások

A fiók hárompontos menüjében az **Inaktiválás** külön elválasztó alatt, piros felirattal és saját fókuszjelzéssel jelenik meg. Az újraaktiválás normál művelet marad. A megerősítő párbeszédablak, a saját fiók és az utolsó használható adminisztrátor védelme változatlan.

Ha a Hozzáférések oldalon a korábbi részletes mezők láthatók, az **Egyéni mezőbeállítások** jelzés melletti gombbal kérhető vissza a kompakt alapnézet. A rendszer önállóan nem törli a választást, és a bekapcsolt nullás mezőket sem rejti el.

A Szerepkörök oldal felső részéről nyitható a teljes összehasonlítás. A kiválasztott globális szerepkör fejlécénél találhatók a kapcsolódó felhasználók hivatkozásai, alatta a fő feladatok és korlátozások rövid összefoglalója. A funkciórészletek szerepkör- vagy hatókörváltáskor összecsukódnak. Az ikonok jelentését közös jelmagyarázat és képernyőolvasóval is elérhető megnevezés adja; a helyi szerepkörből hiányzó képességet másik hozzárendelt szerepkör biztosíthatja.

A részletes változás- és tesztbeszámoló a [szerepkör-dokumentációban](szerepkorok-es-jogosultsagi-matrix.md#9d46--végső-megjelenítési-finomítások) található. Új jogosultság, fiókmentési szabály, statisztika vagy PDF nem készült.

## 9/D.4.8/A – Írási határok és friss jogosultság

A közös termék/csomagolás/partner írása admin/manager feladat. A raktári konfigurációhoz és helyi minimumhoz admin vagy manager+helyi supervise kell. Manuális bevételezés és vevői visszáru receive, beszállítói visszáru pick, minősítés/selejtezés supervise képességgel végezhető az érintett raktárban. A worker supervisor operatív jogai megmaradnak, konfigurációs vagy globális törzsadatírási jogot nem kap. Az írás és a replay friss tranzakciós actor-/tagságellenőrzéssel védett.

A RoleReference jelenleg 52 funkciót ír le; a korábbi 48 soros tesztszámok történeti adatok. A későbbi olvasási projekciók, vezetői járműtörzs, helyi névsor és közös szerepkör-súgó nem készült el ebben a fázisban. A részletes megvalósítás, a tesztelvárás-változások és a 92 auditpont státusza az [írási jogosultságok dokumentációjában](jogosultsagi-rendszer-irasi-jogok.md) olvasható. A teljes jogosultsági rendszer és a fejlesztési ág még nem tekinthető lezártnak.


## 9/D.4.8/C – Aktuális jogosultsági kiegészítés

A közös járműtörzset admin és manager tagság nélkül is kezelheti; ez nem biztosít helyi fuvarjogot. A helyi névsor csak admin vagy manager + helyi supervise számára olvasható, felhasználószerkesztés nélkül.

A profilmenü **Szerepkörök és jogosultságok** pontja minden használható fióknak közös súgót és saját hozzáférési összefoglalót ad, más fiókok számlálói és adatai nélkül. Worker a kategóriakatalógust tagság nélkül is olvashatja, de nem írhatja; helyi raktári részleteket csak saját tagsági raktárból kap.

Részletes szabályok és futási bizonyíték: [C jelentés](jogosultsagi-rendszer-vezeto-es-katalogus.md).

## 9/E.2 – Aktiválás és jelszóbiztonság (2026-12-15)

A korábbi e-mail- és jelszóleírásokat az [új fiókéletciklus](9-e-2-fiokaktivalas-es-jelszobiztonsag.md) pontosítja: célhoz/fiókhoz kötött aktiváló link, kötelező e-mail-policy, külön segítségnyújtási link és force-reset. E-mail-cserénél a régi cím az új igazolásáig megmarad. Az új jelszó 15–1024 karakter, Argon2id; a korábbi bcrypt-hashek ellenőrizhetők maradnak. Három additív migráció szükséges, ezeket a helyi üzleti adatbázison a fejlesztés nem alkalmazta. A log transport nem használható authlevelekhez. A bevezetés és rollback pontos sorrendjét az új dokumentum tartalmazza.
