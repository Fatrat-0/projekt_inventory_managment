# Felhasználói UX és szerepkör-áttekintés – 9/D.4.3–9/D.4.6

> 9/D.5.1: a három új PDF-művelet a katalógust 64 sorra bővíti. Az új exportok [jogosultsági határai](keszletstatisztika-es-utanpotlas-pdf.md) külön dokumentáltak; a korábbi fázisok elemszámai történeti eredmények.

> 2026. december 10-i záróellenőrzés: [9/D.4.9 – integrációs audit](9-d-4-zaroellenorzes.md). A korábbi fázisok mátrixai és futási eredményei történeti bizonyítékok; az aktuális hatókört és korlátokat a zárójelentés rögzíti.

> Aktuális kiegészítés (2026. december 6.): [9/D.4.8/C – raktárvezetői és katalógus-jogosultságok](jogosultsagi-rendszer-vezeto-es-katalogus.md). A korábbi szakaszok tesztszámai történeti adatok.


> 9/D.4.8/B: az alábbi korábbi fejlesztési beszámolók szerepkörös állításai történeti állapotot rögzítenek. A készletfogalmak és könyvelési szabályok változatlanok. A jelenlegi rekord- és mezőhatókör elsődleges leírása az [olvasási jogosultságok dokumentációja](jogosultsagi-rendszer-olvasasi-jogok.md).


## Hatókör és architektúra

A Felhasználók modul három felső nézete: Felhasználólista, Hozzáférések, Szerepkörök. A harmadik oldal a `/users/roles` GET-útvonalon, a dinamikus felhasználói útvonalak előtt szerepel. Kizárólag használható adminisztrátori fiók olvashatja. A `RoleOverviewController` a middleware mellett az adatbázisból is újra ellenőrzi az adminisztrátori szerepkört, az aktív állapotot, az első jelszóbeállítást és az `access_version` egyezését. A válasz `private, no-store`; a visszaállított böngészőoldal újra betöltődik.

A modul nem vezet be új jogosultsági rendszert. A `RoleReference` megjelenítési és dokumentációs adatforrás; sem policy, sem middleware, sem írási szolgáltatás nem hívja engedélyezési döntéshez. A megjelenítési állapotok: Engedélyezett, Feltételes jogosultság, Nem engedélyezett. Az engedélyezett jelölés mellett is teljesülniük kell az erőforrás-, állapot-, készlet-, kapacitás-, idempotencia- és tranzakciós feltételeknek.

## Globális szerepkörök

Az igazságforrás az `app/Models/User.php` `ROLES` és `ROLE_DESCRIPTIONS` definíciója:

| Kód | Megnevezés | Jelentés |
| --- | --- | --- |
| admin | Adminisztrátor | Felhasználókezelés, valamint globális raktári hozzáférés és a helyi képességellenőrzések adminisztrátori felülbírálása. Az üzleti állapotvédelmeket nem írja felül. |
| manager | Raktárvezető | Közös termék-, partner-, kategória- és járműtörzs kezelése. Raktári konfigurációhoz és helyi minimumhoz manager és helyi supervise együttesen szükséges. |
| worker | Raktáros | Közös termék-, partner- és kategóriakatalógus; tagsági raktárak készlet- és mozgásfelületei. A tagsághoz kötött elemzések és helyi műveletek külön helyi jogosultságot igényelnek. |

A globális raktárvezető nem automatikusan felügyelő minden raktárban. A tagság nélküli fiók sem automatikusan teljesen tiltott, sem teljes raktári hozzáférésű. A közös nézetek és a tagságfüggő elemzések/műveletek elkülönülnek. A felhasználó nevében lévő `(Admin)` vagy más kiegészítés nem jogosultsági adat; meglévő neveket nem módosítunk.

## Helyi szerepkörök és képességek

Az igazságforrás az `app/Models/WarehouseMembership.php` `ROLES`, `ROLE_DESCRIPTIONS` és `CAPABILITIES`, valamint a `User::hasWarehouseCapability()` lekérdezése. Egy tagsághoz több helyi szerepkör rendelhető; képességeik egyesülnek.

| Helyi szerepkör | request | pick | receive | operate | supervise |
| --- | --- | --- | --- | --- | --- |
| Igénylő (`requester`) | igen | nem | nem | nem | nem |
| Kitároló (`dispatch_operator`) | igen | igen | nem | igen | nem |
| Átvevő (`receiving_operator`) | igen | nem | igen | igen | nem |
| Felügyelő (`supervisor`) | igen | igen | igen | igen | igen |

- `request`: igény benyújtása a forrás- vagy célraktári hatókör szerint.
- `pick`: kitárolás, manuális kiadás, forrásoldali fuvarmegtekintés.
- `receive`: átvétel és betárolás a célraktárban.
- `operate`: belső áthelyezés és terhelési adatok olvasása.
- `supervise`: igényelbírálás, foglalás/feloldás, feladatkiadás, fuvartervezés/feladás és terhelésellenőrzés rögzítése.

A tagság tárolása és a ténylegesen használható hozzáférés külön fogalom. Inaktív vagy első jelszóra váró fióknál a tárolt tagság nem használható munkavégzési hozzáférés. A globális adminisztrátor nem kerül automatikusan minden raktár helyi létszámába; megtartott tagsága sem növeli a helyi munkatársak számlálóit.

## A mátrix tartalma és forrásai

A hat funkciócsoport: Rendszeradminisztráció; Törzsadatok; Készletkezelés; Raktári feladatok; Átmozgatások és fuvarok; Elemzések és dokumentumok. A 61 sor a tényleges funkciókat csoportosítja, a közös és helyi műveleteket elkülönítve. Nincs külön, nem létező készletkorrekciós művelet vagy 2.0-s fuvar-visszavonási funkció kitalálva.

A központi definíció minden sorához fejlesztői forrásmetaadat tartozik. A 9/D.4.5 katalógus és összehasonlítás ezeket nem jeleníti meg a felhasználói felületen. A központi definícióból visszakereshető fontos fájlok:

- `routes/web.php`, `app/Http/Middleware/RoleMiddleware.php`: közös és admin/manager route-határok.
- `app/Http/Middleware/EnsureActiveSession.php`: inaktivitás, munkamenet-visszavonás, első jelszóbeállítás.
- `app/Services/UserAccess.php`: fiók-, tagság-, jelszólink- és auditfolyamat, friss adminellenőrzés és utolsó használható admin védelme.
- `app/Policies/TransferIntentPolicy.php`: saját igény / forrásoldali kitárolás / céloldali átvétel szerinti láthatóság; igénylés; forrásoldali jóváhagyás, foglalás és feladatkiadás; kitárolás; állapotfüggő visszavonás.
- `app/Policies/ShipmentPolicy.php`: forrásraktári tervmegtekintés, felügyelethez kötött tervezés és feladás, célraktári átvétel/betárolás.
- `app/Policies/InventoryTransferPolicy.php`: régi önálló átmozgatások külön olvasási, indítási és átvételi határai.
- `app/Policies/WarehouseRelocationPolicy.php`, `WarehouseLoadVerificationPolicy.php`: operátori olvasás/áthelyezés, felügyelői terhelésrögzítés.
- `app/Services/VehicleRegistry.php`: adminisztrátori és globális raktárvezetői járműtörzs-kezelés; helyi fuvarjogot nem ad.
- `app/Services/InventoryService.php`, `app/Http/Controllers/MovementReturnController.php`, `ReturnQualityController.php`: a közös bevételezés, visszáru és minősítés tényleges szabályai. A vevői visszáru receive, a beszállítói visszáru pick, a felszabadítás/selejtezés supervise jogot igényel az eredeti mozgás raktárában.
- `app/Support/StockAnalysisScope.php`, `app/Queries/StockShortages.php`: tagság szerinti elemzési hatókör és csak adminisztrátornak elérhető globális termékminimumok.
- `app/Http/Controllers/ReportPdfController.php`, `ExportController.php`: meglévő dokumentumok jogosultságai; PDF-előállítás ebben a fázisban nem változik.

### Karbantartás

Ha route-, policy-, képesség- vagy szolgáltatásoldali jogosultság változik, az érintett `RoleReference`-sor leírását és forráshivatkozását is ellenőrizni kell. Az operatív szabályt nem szabad a mátrix kedvéért megváltoztatni. A mátrix nem következtet route- vagy szerepkörnevekből; kézzel felmért, központi dokumentációs definíciókat használ. A helyi mátrix közvetlenül a meglévő képességdefinícióból készül.

A megfelelőségi tesztek tényleges HTTP-engedélyezéseket és policy-döntéseket vizsgálnak: admin/manager/worker közös és védett route-okon; worker és manager tagság nélkül, rossz raktárban, mind a négy helyi szerepkörrel és kombinált operátori tagsággal; igénylés, kitárolás, átvétel, belső áthelyezés, jóváhagyás, tervezés, feladás és terhelésellenőrzés. A korábbi jogosultsági tesztek a további életciklus- és visszavonási feltételeket is ellenőrzik. Ez több, mint a megjelenítési definíció önmagával való összehasonlítása, ugyanakkor nem teljes biztonsági tanúsítás.

## Számlálók

A szerepkörkártyák egyetlen szerepkör szerinti SQL-csoportosítást használnak. Összes: minden hozzárendelt fiók; aktív: `deactivated_at IS NULL`; inaktív: ennek ellentéte; első jelszóra váró: aktív és `password_change_required = 1`. A függő fiók aktív lehet, de ebből nem következik használható hozzáférés. A nulla fiókos szerepkör is megjelenik. A kártyák szerepkör- és állapotparaméteres hivatkozásai a meglévő védett felhasználólistára vezetnek.

A hozzáférési számlálók továbbra is az `AccessOverview` eredeti, képességenként egyedi `COUNT(DISTINCT user_id)` vetületéből származnak. A csoportosított cellák nem újraszámolnak és nem összegeznek: külön jelenítik meg ugyanazokat az aktív/inaktív, használható és műveleti képességértékeket. Egy személy több képességnél is megjelenhet.

A diagramok fiókköre csak a két diagramot szűri. A globális szerepkördiagram adminisztrátorokat is tartalmaz; a tárolt tagságmegoszlás csak nem adminisztrátor munkatársakat. A rendszerösszesítők, figyelmeztetések és raktári részletek változatlan alaphalmazon maradnak. A szerepkörök színei a kártyákon, címkéken és diagramon egyeznek.

## Felületi változások

- A felhasználólista összesítői megmaradtak. A kiválasztott tiszta összesítőszűrés háttérrel/kerettel is jelölt; a pozitív tagság nélküli érték visszafogott figyelmeztetés.
- Közös szerepkörcímke a táblázatban, kártyán és adatlapon; a név az elsődleges. A kártyán a szerepkör és státusz után következik az elrejthető e-mail-cím. Több raktár esetén a rövid összegzés kibontható; adminisztrátornál a globális hozzáférés elkülönül a tárolt tagságoktól.
- Az űrlap szakaszai: Fiókadatok, Globális szerepkör, Raktári tagságok, Első bejelentkezés / szerkesztéskor Jelszókezelés. A szerepkör magyarázata dinamikus. A részletes szerepkörhivatkozás `target="_blank" rel="noopener"`, előre jelzett új lappal; a mentetlen mezők nem vesznek el. A levélküldés és jelszókiadás folyamata változatlan.
- A Hozzáférések hét összesítője két logikus csoportban szerepel. A figyelmeztetések ikonból, címből, tényleges számból, magyarázatból és pontos szűrt hivatkozásból állnak. Nem összegeznek átfedő állapotokat; figyelmeztetés nélkül valódi üres állapot jelenik meg.
- A diagramkör-választó a diagramok közös részéhez tartozik, külön nagy kártya helyett.
- Az új alapértelmezett hozzáférési oszlopok: Raktár; Helyi munkatársak; Használható helyi hozzáférések; Műveleti jogosultságok; Hozzáférési állapot. Az eredeti egyedi mezők, rendezések és pontos, akár nulla találatú lefúrások megmaradtak. A kártyákon a műveleti bontás teljes szélességű, kéthasábos rész.
- A közös mezőpreferencia-kezelő új, általános `standaloneFields` jelölése megőrzi a korábban elmentett egyedi választásokat. Régi preferenciánál az új csoportos alternatíva alapból rejtett; visszaállítással az új kompakt nézet kérhető. Más listák nem kapnak ilyen jelölést, működésük változatlan.
- A mátrix kereshető, csoport szerint szűrhető és kibontással kezelhető. A keresés megnyitja a találati csoportokat, törlése visszaadja a korábbi kézi állapotot. Minden csoport saját, billentyűzettel is görgethető táblázatot kap; nincs szerkeszthető jogosultságkapcsoló.

## Biztonság és adatvédelem

A szerepkör-oldal csak összegeket mutat. Nincs felhasználói névsor, jelszó/hash, token, IP-cím, munkamenetadat, aktivitásranglista vagy dolgozói teljesítményértékelés. A saját fiókmenü normál alkalmazáskeretbeli adatai természetesen megmaradnak. A konkrét fiókok a meglévő adminisztrátori listán érhetők el. Nem keletkezik megtekintéshez kötött üzleti vagy jogosultságmódosítás.

A helyi üzleti adatbázisból kizárólag `SET TRANSACTION READ ONLY` tranzakcióban, majd visszagörgetéssel történt összesített olvasás. Az ellenőrzött állapot: admin 1 aktív, manager 1 aktív, worker 4 aktív; inaktív és aktív első jelszóra váró fiók 0; raktár 12; aktív, tagság nélküli munkatárs 3; tárolt tagság 2. Személyes adatokat ez az ellenőrzés nem listázott. A tesztadatok elkülönített SQLite- és eldobható MySQL-adatbázisba kerülnek, a Laragon üzleti adatbázis újraseedelése/migrálása nélkül.

## Új és közvetlenül módosított fájlok

Új: `app/Support/RoleReference.php`, `app/Http/Controllers/RoleOverviewController.php`, `resources/js/components/role-matrix.js`, `resources/views/users/roles.blade.php`, `role-badge.blade.php`, `access-summaries.blade.php`, `access-warnings.blade.php`, `tests/Feature/RoleOverviewTest.php`, `tests/Browser/role-overview.spec.js` és ez a dokumentáció.

Módosított: `routes/web.php`; `app/Support/AppNavigation.php`, `ListingColumns.php`; `app/Http/Controllers/AccessOverviewController.php` (feliratok); `resources/js/app.js`, `resources/js/components/listing-view.js`; `resources/views/components/user-layout.blade.php`, `icon.blade.php`; `resources/views/users/index.blade.php`, `cards.blade.php`, `warehouse-summary.blade.php`, `create.blade.php`, `show.blade.php`, `access-overview.blade.php`, `access-ring.blade.php`, `access-details.blade.php`, `access-field.blade.php`; a kapcsolódó felhasználói dokumentációk; `tests/Browser/access-overview.spec.js`; `tests/Feature/UserManagementTest.php`; `tests/Concurrency/listings.php`.

## Fejlesztés közben javított hibák és tesztpontosítások

- A csoportosított cella első változatánál az inline `@php(...)` és a későbbi blokkos `@php … @endphp` együttes használata hibás Blade-fordítást eredményezett. A mezősablon egységes blokkos formára váltott; a nyers direktívák hiányát és a pontos számokat regresszió ellenőrzi.
- A hárommenüs navigációhoz a régi, két menüpontot váró tesztet pontosítottuk; a kontextus- és aktív menüpontellenőrzés megmaradt. Az eredeti képesség-lefúrás a kompakt csoporton belüli azonos, valós számlálót célozza.
- A kibővített MySQL-futtatás egy audit-teszt beszúrási kulcssorrendhez kötött feltételezését tárta fel. A MySQL natív JSON-objektuma `after,before` sorrendben adta vissza a helyes értékeket. A teszt most kulcsrendezés után ugyanúgy szigorúan ellenőrzi az összes kulcsot és értéket. Auditálási kód vagy jogosultsági szabály nem változott.

Nincs új migráció, konfiguráció vagy függőség. Írási szolgáltatás, policy, gate és jogosultsági middleware nem módosult. Az új oldal nem általános egyéni szerepkörszerkesztő, és nem ad PDF-exportot. A teljes alkalmazásszintű 9/D.5-zárás és PDF-fejlesztés nem része ennek a munkának.

## A 9/D.4.3–9/D.4.4 korábbi ellenőrzési eredményei

- **Laravel: 181 sikeres teszt, 2695 ellenőrzés**, az utolsó űrlap/adatlap-változás után újrafuttatva. A készlet: `RoleOverviewTest`, `AccessOverviewTest`, `UserManagementTest`, `UserAccessTest`, `WarehouseMembershipRolesTest`, `LegacyTransferAccessTest`, `TransferIntentWorkflowTest`, `ShipmentPlanningTest`, `WarehouseRelocationTest`, `WarehouseLoadVerificationTest`, `StockAnalysisTest`, `AppNavigationTest`, `MasterListUxTest`, `ContextHelpAndChartsTest`, `ProductAnalysisRenderingTest`.
- **Playwright: 101/101 sikeres, 6,1 perc**, egyben futtatva, `--trace off --retries 0`. Tartalmazza a szerepkör- és hozzáférési nézeteket, fiókszerkesztést, visszavonást, a teljes kapcsolódó közös lista-/nézet-/navigációs készletet, a 24 útvonalas mátrixot, első képkockát, tooltip-életciklust és az alacsony ablakos regressziót.
- **Izolált MySQL: 372 sikeres teszt, 4044 ellenőrzés**. Az eldobható `inventory_listing_test_*` adatbázist a futtató a végén eltávolította. Az új szerepkörtesztek és a felhasználókezelés jogosultsági tesztjei is a készlet részei. A SQLite-specifikus audit-triggerhiba tesztje kizárólag a Laravel/SQLite-készletben futott; a működési és auditérték-ellenőrzések MySQL-en is sikeresek.
- Production build és `git diff --check`: sikeres.
- A magyar adminisztrátori hibaüzenetek végső pontosítása után az új `RoleOverviewTest` ismét **6/6 sikeres, 317 ellenőrzéssel**. Ez a fenti 181 tesztes készlet részhalmaza, nem további hat külön teszteset.

A teljesítménypróbák 150 új fióknál a szerepköroldal lekérdezésszámát a kiindulóhoz képest legfeljebb egy többletre korlátozzák; 80 további raktár és tagság mellett a hozzáférési áttekintés lekérdezésszáma változatlan. Ezek célzott N+1-regressziók, nem általános futásidő- vagy terhelhetőségi benchmarkok.

Az ellenőrzött hatókörben nem maradt ismert regressziós hiba. A globális mátrix karbantartandó leíró nézet, nem egy tetszőleges konkrét személy minden üzleti állapotára kiterjedő engedélyszámító. A MySQL-készlet soros jogosultsági és listaregresszió; teljes új párhuzamos konkurenciafuttatás nem történt, mivel a zároló/írási jogosultsági szolgáltatások változatlanok. A teljes alkalmazásszintű zárófuttatás a 9/D.5 része marad.

A helyi összesítők záró olvasása ugyanazt az állapotot adta, mint a kezdő ellenőrzés. A Git-ág `feature/keszlet-elemzes-es-utanpotlas`, a HEAD `1d08752f10f8ee5b51af14dcca12325b3d8651d6` maradt; nincs staging, commit, push, merge vagy ágváltás. A korábbi módosítások megmaradtak. A közös tesztek automatikus, ideiglenes képeit a futás után eltávolítottuk; átadandó képernyőkép vagy ZIP nincs.

## 9/D.4.5 – Szerepkör-katalógus és opcionális összehasonlítás

A Szerepkörök oldal alapnézete választható katalógus. A **Globális szerepkörök** módban a három meglévő szerepkör színes ikonnal, leírással és adatbázisból származó teljes/aktív/inaktív fiókszámmal jelenik meg. A kiválasztott kártya alatti részlet a meglévő `RoleReference` 48 műveletét engedélyezett, feltételes és nem engedélyezett csoportokba rendezi. Az üzleti csoportok részletei alapból zártak, a feltételek szövege megmarad. A megfelelő szerepkörű fiókok szűrt listája a kiválasztott szerepkör részletéből nyitható meg.

A **Helyi szerepkörök** módban a négy központi raktári szerepkör választható. A kiválasztott szerepkörnél mind az öt meglévő helyi képesség megjelenik, külön engedélyezett/nem engedélyezett jelöléssel. A forrás változatlanul `WarehouseMembership::ROLES` és `CAPABILITIES`; nem jött létre második szerepkör- vagy engedélyrendszer. A hozzárendelt munkatársak a meglévő felhasználólista új `local_role` szűrőjével kereshetők. A globális adminisztrátor nem jelenik meg tárolt helyi szerepkörű munkatársként.

A **Teljes jogosultsági összehasonlítás** külön kapcsolható részlet, alapból rejtett. Globális módban megmarad mind a 48 régi művelet, keresővel, üzleti csoportszűrővel, egyedi és összes kibontással. Helyi módban az eredeti öt képesség/négyszerepkör-mátrix érhető el. Az ismétlődő feltételmagyarázat műveletenként egyszer szerepel. A felület nem ír ki osztályneveket, metódusokat, route-azonosítókat, forrásfájlokat vagy „Szabály forrása” blokkot. A műveletdefiníciók fejlesztői forrásmetaadatai a központi leírásban és a dokumentációban megmaradtak, így az ellenőrzés és karbantartás továbbra is lehetséges.

A kiválasztott hatókör, szerepkör és összehasonlítás `scope`, `selected`, `compare` URL-paraméterekben követhető. A váltás nem ír üzleti adatot; frissítéskor és visszanavigáláskor a nézet visszaáll. A két fül nyílbillentyűvel, Home/End billentyűvel is kezelhető, a kártyák natív gombok. A katalógus nem szerepkörszerkesztő és nem számítja ki egy adott felhasználó összes konkrét üzleti állapotára vonatkozó engedélyét.

Új megjelenítési komponensek: `role-catalog.js`, `users/roles-comparison.blade.php`, `users/roles-local-comparison.blade.php`. A `RoleOverviewController` kizárólag olvasási URL-állapotot validál; a jogosultsági ellenőrzés és a központi szabályleírás nem változott. A felhasználóbarát katalógus és a részletes összehasonlítás ugyanazokat a definíciókat használja.

## 9/D.4.6 – Végső megjelenítési finomítások

A globális/helyi választó és a meglévő szerepkörkártyák megmaradtak. A **Szerepkörök összehasonlítása** kapcsoló a választó mellé került, a megnyíló összehasonlítás közvetlenül ez alatt található. Eléréséhez nem kell végiggörgetni a szerepkör részleteit. Paraméter nélküli megnyitásnál zárt, az explicit `compare=1` URL-állapotot továbbra is tiszteletben tartja. A meglévő kereső, csoportszűrő, csoportbontás és visszanavigálás megmaradt.

A kiválasztott globális szerepkör neve közelébe kerültek a teljes/aktív/inaktív kapcsolódó felhasználói listák hivatkozásai. A rövid összefoglaló a tényleges definíciók alapján különíti el a fő feladatokat, a helyi jogosultságot igénylő műveleteket és a fontos korlátokat. Az adminisztrátor helyi tagság nélkül is hozzáfér a raktárakhoz, de nem kerüli meg az üzleti védelmeket; a raktárvezető nem automatikusan helyi felügyelő. A raktáros és raktárvezető nem kezelhet fiókot vagy járműtörzset. A részletes 48 művelet változatlan forrásból és megnevezéssel elérhető, a natív funkciócsoportok alapból zártak. Szerepkör- és hatókörváltás, valamint visszaállított URL-állapot összecsukja a korábban nyitott funkciócsoportokat.

A globális és helyi összehasonlítás azonos ikonkomponenst használ: zöld pipa, borostyán információs jel, semleges szürke kereszt. A cellák középre, a sorcímkék balra igazodnak. Az ismétlődő látható cellaszöveg helyett közös jelmagyarázat, minden ikonon szöveges cím és `sr-only` megnevezés szerepel. A helyi „Nem biztosítja” jelölés csak az adott szerepkörre vonatkozik. A képességek egyesülésének magyarázata a részleteknél és az összehasonlításnál is megmarad. A helyi összehasonlítás rövid sorcímkéihez a teljes központi képességleírás a közös, billentyűzettel és érintéssel is használható súgóval nyitható meg. A feltételes globális műveletek pontos feltételei továbbra is a sorban olvashatók.

Nem változott `RoleReference`, globális vagy helyi szerepkör-definíció, policy, middleware, tranzakciós szolgáltatás, audit, munkamenet-visszavonás, fiók-/tagságmentés vagy készletszámítás. Az összefoglaló csak megjelenítési szöveg, nem új engedélyezési mechanizmus.

### Érintett fájlok ebben a fázisban

- `resources/views/users/actions.blade.php`: az Inaktiválás elválasztója és szemantikus színezése.
- `resources/views/users/access-details.blade.php`: egyéni preferencia jelzése és kifejezett alapnézet-visszaállítás.
- `resources/views/users/roles.blade.php`, `roles-comparison.blade.php`, `roles-local-comparison.blade.php`: kapcsoló és hivatkozások helye, kompakt jelölések, közös jelmagyarázat.
- Új `resources/views/users/role-summary.blade.php`: közérthető, kizárólag megjelenítési összefoglaló.
- Új `resources/views/components/permission-mark.blade.php` és `permission-legend.blade.php`: következetes ikon és akadálymentes szöveg. Jelenleg kizárólag a felhasználói modul használja őket.
- `resources/js/components/role-catalog.js`: nyitott funkciórészletek lezárása váltáskor és URL-visszaállításkor.
- `tests/Feature/UserModulePresentationTest.php`: az összes globális/helyi cella központi állapotának és szövegének ellenőrzése, pontos ötmezős alapdefiníció, összefoglaló fontos jogosultsági határai, Inaktiválás jelölése és meglévő védelem.
- Új `tests/Browser/user-module-polish.spec.js`: preferencia- és szerepkör-UX, ikonok, nézetváltás és megerősítés regressziói.
- `tests/Browser/role-overview.spec.js`: a változatlan túlcsordulási elvárás további diagnosztikai információval bővült.
- `docs/felhasznaloi-hozzaferes.md`, `docs/hozzaferesi-attekintes.md`, jelen dokumentáció.

### Talált és javított szélső eset

Az új ikonok képernyőolvasó-szövege egy görgethető összehasonlító táblázatban a külső pozicionálási környezethez kapcsolódott, és 320 px-nél 511 px-re növelte az oldal görgethető szélességét. Az ikon saját `relative` pozicionálási környezete oldotta meg az okot; az oldal túlcsordulásának elfedése vagy a szélességi teszt gyengítése nem történt. Az összehasonlítás kapcsolója nagy betűvel is törhető, a táblázat saját görgethető területe megmarad. A Laravel HTML-vizsgálatnál a HTML4-es libxml értelmező nem kezeli helyesen az Alpine eseményattribútumain belüli nyílfüggvényt; a teszt ezeket a vizsgálat előtt eltávolítja, a böngészős teszt pedig a valódi, változatlan eseménykezelőt és pontos gombfeliratot ellenőrzi.

### 9/D.4.6 – Végleges ellenőrzés

- **Kapcsolódó Laravel: 191 sikeres teszt, 3435 ellenőrzés**, a végleges sablonokon is újrafuttatva. A 9/D.4.5-höz képest három megjelenítési regresszióval bővült a `UserModulePresentationTest`. A teljes készlet a korábban felsorolt felhasználó-, tagság-, igény-, fuvar-, belső áthelyezési, terhelési, statisztikai, navigációs és listateszteket is tartalmazza.
- **Kapcsolódó Playwright: 111/111 sikeres, 5,9 perc**, egyben futtatva, `--trace off --retries 0`. A négy új próba mellett az összes korábbi kapcsolódó felhasználói, súgó-, első képkockás mezőválasztó-, közös lista-, navigációs és alacsony ablakos regresszió megmaradt.
- **Izolált MySQL: 382 sikeres teszt, 4784 ellenőrzés**. A futtató az eldobható `inventory_listing_test_*` adatbázist a végén eltávolította. Ez soros jogosultsági és listaregresszió, nem a teljes párhuzamos konkurenciakészlet újrafuttatása. A SQLite-specifikus audit-trigger teszt továbbra is a Laravel-készletben fut.
- **Production frontend build és `git diff --check`: sikeres.**

Külön ellenőrzött esetek: mindkét hozzáférési nézet; preferencia nélküli és régi egyedi/csoportosított/ütköző választások; a mentett érték megőrzése és kifejezett visszaállítása; bekapcsolt nulla érték láthatósága; üres raktár pontos részletei és hozzárendelési útja; több munkatárs lapozott névsora; késői és jogosulatlan válaszok; szerepkör- és hatókörváltás; frissítés és valódi böngészős Vissza; a funkciórészletek bezárása; az összes globális/helyi cella központi definícióval való egyezése; a feltételmagyarázat és akadálymentes szöveg; billentyűzetes összehasonlítás és helyi súgó; meglévő érintéses próbák; 320, 375, 640, 768, 1024, 1440, 1920 px, valamint 320 × 256 px / 24 px, a megnyitott helyi összehasonlításnál is.

Az ellenőrzött hatókörben nem maradt ismert hiba. A leíró katalógus karbantartandó súgó, nem egy konkrét személy minden üzleti állapotát kiértékelő engedélyszámító. A PDF-fejlesztés és a teljes alkalmazásszintű zárófuttatás továbbra is a 9/D.5 része. A helyi üzleti adatbázishoz nem nyúltunk: a Laravel- és böngészős tesztek elkülönített SQLite-adatbázist, a MySQL-próbák külön eldobható adatbázist használtak. Új függőség, konfiguráció vagy migráció nem készült.

A Git-ág és a HEAD változatlan: `feature/keszlet-elemzes-es-utanpotlas`, `1d08752f10f8ee5b51af14dcca12325b3d8651d6`. Nincs staging, commit, push, merge vagy ágváltás; a korábbi módosítások megmaradtak. A közös régi böngészős tesztek tizenkét ideiglenes képfájlja eltávolítva, átadandó képernyőkép vagy ZIP nincs.

## 9/D.4.8/A – Írási határok és friss jogosultság

A közös termék/csomagolás/partner írása admin/manager feladat. A raktári konfigurációhoz és helyi minimumhoz admin vagy manager+helyi supervise kell. Manuális bevételezés és vevői visszáru receive, beszállítói visszáru pick, minősítés/selejtezés supervise képességgel végezhető az érintett raktárban. A worker supervisor operatív jogai megmaradnak, konfigurációs vagy globális törzsadatírási jogot nem kap. Az írás és a replay friss tranzakciós actor-/tagságellenőrzéssel védett.

A RoleReference jelenleg 52 funkciót ír le; a korábbi 48 soros tesztszámok történeti adatok. A későbbi olvasási projekciók, vezetői járműtörzs, helyi névsor és közös szerepkör-súgó nem készült el ebben a fázisban. A részletes megvalósítás, a tesztelvárás-változások és a 92 auditpont státusza az [írási jogosultságok dokumentációjában](jogosultsagi-rendszer-irasi-jogok.md) olvasható. A teljes jogosultsági rendszer és a fejlesztési ág még nem tekinthető lezártnak.

## Aktuális adathatókör – 9/D.4.8/B

A korábbi fejlesztési beszámolók szerepkör- és tesztadatai a készítéskori állapotot mutatják. A jelenlegi olvasási szabályok elsődleges leírása az [olvasási jogosultságok](jogosultsagi-rendszer-olvasasi-jogok.md). Worker számára nincs ár, érték vagy ABC. A közös operatív listák helyi tagságra, a részletes termék-/kategóriaelemzések worker esetén helyi supervise raktárakra szűrtek. A manager külön hálózati összesítést választhat, idegen raktári lefúrás nélkül. Partnerforgalom csak admin vagy helyi tagsággal rendelkező manager számára érhető el. A meglévő PDF ugyanazt a rekord- és mezőhatókört követi, mint a képernyő. A mennyiségi és könyvelési igazságforrások nem változtak.


## 9/D.4.8/C – Aktuális jogosultsági kiegészítés

A RoleReference aktuálisan **61 műveletet** ír le: külön kategóriaolvasás és -írás, helyi munkatársi névsor és közös szerepkör-súgó. A járműtörzs teljes olvasása/írása admin és manager számára globális; a fuvarozás továbbra is raktári erőforrás-policyhoz kötött.

A profilmenüből nyíló `/szerepkor-sugo` ugyanazokat a közös szerepkör-kártyákat és összehasonlítót használja, adminszámlálók, fióklistahivatkozások, technikai források és adminisztratív kontextus nélkül. A saját hozzáférés csak az aktuális fiók tényleges tagságait mutatja, adminnak nem gyárt helyi tagságot. A `/users/roles` továbbra is admin-only. A leíró referencia nem engedélyezési igazságforrás.

Részletes szabályok és futási bizonyíték: [C jelentés](jogosultsagi-rendszer-vezeto-es-katalogus.md).


## 9/D.5.2 – Termékstatisztikai és ABC PDF-export

A Statisztika és az önálló ABC-oldal fejlécéből közös, testreszabható riport nyitható. A `reports.product-statistics` ugyanazt a supervise/vezetői elemzési határt, a `reports.product-abc` a meglévő vezetői értékjogot követi. Hálózati módban csak termékösszegek; workernek nincs ár, érték, értékrangsor vagy ABC. A termékleltárív változatlan. Közös adatolvasó: `ProductAnalysisController::analysisData()`, változatlan `ProductAnalytics`/`AbcClassification` számításokkal és `InventoryReadSnapshot` olvasással. A két új dokumentumművelet a leíró szerepkör-katalógusban is szerepel. [Tartalom, függőségek, jogosultság, mérés és tényleges teszteredmények](termekstatisztika-es-abc-pdf.md).


## 9/D.5.3 – Partnerstatisztika PDF

A Statisztika fejlécéből testreszabható partnerforgalmi PDF nyitható (`reports.partner-statistics`). Közös adatolvasó: PartnerAnalysisController::analysisData, változatlan PartnerAnalytics/MovementFlow szabályok és InventoryReadSnapshot. Kizárólag admin és helyi jogosult manager; workernek és hálózati partnerforgalomra nincs exportjog. Nincs kontaktcímtár vagy pénzügyi érték az exportban. [Tartalom, függőségek, jogosultság, mérés és tényleges teszteredmények](partnerstatisztika-pdf.md).

## 9/E.2 – Hitelesítési előfeltételek

A globális és raktári szerepkörök jelentése változatlan. Az üzleti hozzáféréshez a közös fiókéletciklusnak is teljesülnie kell; ez a friss tranzakciós aktorellenőrzésben is érvényesül. Az új, külön adminisztrátori force-reset művelet friss jelszómegerősítést, indokot és verziót kér, és védi az utolsó használható admint. A szerepkör-katalógus ezért 68 szabályt tartalmaz (korábban 67), nem új üzleti szerepkört. Részletek: [9/E.2](9-e-2-fiokaktivalas-es-jelszobiztonsag.md).
