# Hozzáférési áttekintés – 9/D.4

> 2026. december 10-i záróellenőrzés: [9/D.4.9 – integrációs audit](9-d-4-zaroellenorzes.md). A korábbi fázisok mátrixai és futási eredményei történeti bizonyítékok; az aktuális hatókört és korlátokat a zárójelentés rögzíti.

> Aktuális kiegészítés (2026. december 6.): [9/D.4.8/C – raktárvezetői és katalógus-jogosultságok](jogosultsagi-rendszer-vezeto-es-katalogus.md). A korábbi szakaszok tesztszámai történeti adatok.


> 9/D.4.8/B: az alábbi korábbi fejlesztési beszámolók szerepkörös állításai történeti állapotot rögzítenek. A készletfogalmak és könyvelési szabályok változatlanok. A jelenlegi rekord- és mezőhatókör elsődleges leírása az [olvasási jogosultságok dokumentációja](jogosultsagi-rendszer-olvasasi-jogok.md).


## Rendeltetés és meglévő alapok

A Felhasználók felső menüje három nézetet kínál: Felhasználólista, Hozzáférések (`GET /users/access-overview`) és Szerepkörök. Az áttekintés kizárólag adminisztratív olvasási felület. Nem RBAC-csere, nem munkavállalói értékelés, aktivitásfigyelés, profilozás vagy automatikus jogosultságmódosítás.

A globális szerepeket a `User::ROLES` adja: adminisztrátor, raktárvezető, raktáros. A helyi szerepköröket és képességeket a `WarehouseMembership::ROLES` és `CAPABILITIES`, a tényleges döntéseket a meglévő policy-k határozzák meg. A képességcsoportosítás ugyanazokat a kanonikus szerepkörhalmazokat használja; a globális „raktárvezető” névből nem vezet le helyi felügyelői képességet. A kitároló + átvevő nem felügyelő, több engedélyező szerepkör pedig ugyanazt a képességet egy fióknál egyszer eredményezi.

A 9/A `UserAccess` szolgáltatása, optimista szerkesztési verziója, azonos sorrendű adminzárolása, jelszókiadása, auditja és session/token-visszavonása változatlan. Az utolsó használható adminisztrátor védelméhez nem nyúltunk. Az első jelszóbeállításra váró aktív adminisztrátor nem helyettesít egy használható adminfiókot. Új szerepkör, jogosultsági kategória, migráció vagy függőség nem készült.

A raktár modellben **nincs aktív/inaktív állapot**. Az `active` a tárolóhelyek mezője; nem vetítjük rá a raktárra. Emiatt az áttekintés minden nyilvántartott raktárt mutat, nem állítja, hogy ezek aktív üzemi raktárak, és nem vezet be indokolatlan adatmodell-változást. Egy jövőbeli raktári életciklus külön üzleti döntés.

## Navigáció és megőrzött listák

Létrehozáskor, szerkesztéskor és az adatlapon a Felhasználólista aktív. A meglévő `ListingReturnContext` megőrzi a keresést, összetett szűrést, mindkét rendezési szintet és lapozást. A létrehozási link, az űrlap visszatérése és a sikeres létrehozás utáni visszairányítás is átviszi ezt a kontextust. A fiók létrehozási/payload/audit szabályai ettől nem változnak.

A Felhasználólista négy korábbi összesítője, mezőválasztója, kártyás és táblázatos nézete és `users` preferenciája megmarad. A hozzáférési raktárlista külön `access-overview` preferenciát használ, az adatlap/szerkesztő nem duplikálódik. Az új lefúrásokhoz csak olvasási listaszűrők készültek: aktív tárolt tagságú munkatárs, aktív tárolt tagságú, de használható helyi jog nélküli munkatárs, inaktív megőrzött tagságú fiók, használható adminfiók és inaktív nem adminisztrátor munkatárs. Ezek nem új fiókállapotok vagy szerepkörök.

A Felhasználólista opcionális képességszűrője ugyanabban a raktárban keresi a megfelelő helyi szerepet, ha raktárszűrő is aktív. Nem engedi, hogy az A raktári tagság és a B raktári felügyelői képesség együtt téves találat legyen. A képességszűrő aktív, első jelszóbeállítást lezárt, nem adminisztrátor fiókokra szűr; a raktári áttekintés számlálóinak lefúrása ezért pontosan egyezik a céloldallal. Az eredeti, képességszűrő nélküli tagságlistázás jelentése megmarad.

## Számlálók

Minden fiókösszesítő egyedi felhasználóazonosítóból számol. A rendszerösszesítők függetlenek a diagramok és a részletes raktárlista szűrésétől.

| Mutató | Szabály |
|---|---|
| Összes fiók | Minden nyilvántartott fiók |
| Aktív | `deactivated_at IS NULL` |
| Inaktív | `deactivated_at IS NOT NULL` |
| Aktív adminisztrátor | A meglévő `UserAccess::activeAdmins()` |
| Használható adminfiók | A meglévő `UserAccess::usableAdmins()`: aktív admin, lezárt első jelszóbeállítás |
| Aktív, tárolt tagságú munkatárs | Aktív `worker`/`manager`, legalább egy tagságrekorddal |
| Aktív, tagság nélküli munkatárs | Aktív `worker`/`manager`, tagságrekord nélkül |
| Tárolt tagság, használható helyi jog nélkül | Az előző tagságú munkatársak közül nincs befejezett jelszóbeállítás vagy egyetlen tagságnál sincs az igénylési képesség valamely meglévő szerepköre |
| Inaktív fiók megőrzött tagsággal | Inaktív fiók, legalább egy tárolt tagság; ez szándékosan adminfiókot is tartalmazhat mint megőrzött adat |

A helyi számlálók **kizárják a globális adminisztrátorokat**, akkor is, ha korábbi tagságuk megmaradt. Az adminisztrátor hozzáférése globális; az ő elérhetőségét a használható adminok rendszerösszesítője jelzi.

Raktáranként:

- Aktív helyi tag: egyedi nem adminisztrátor fiók aktív állapottal és tárolt tagsággal; lehet még jelszóbeállításra váró.
- Inaktív tagság: egyedi inaktív nem adminisztrátor fiók megőrzött tagsága.
- Használható helyi jog: aktív nem adminisztrátor, `password_change_required = false`, legalább egy meglévő igénylési képességet biztosító helyi szerepkörrel.
- Igénylés, kitárolás, átvétel, belső áthelyezés, felügyelő: ugyanaz a használhatósági alap és az adott kanonikus `CAPABILITIES` szerepkörhalmaz. `COUNT(DISTINCT user_id)` védi a több helyi szerep miatti többszörözést.

A képességek számai egymással átfedhetnek, nem adhatók össze létszámként. Az igénylésre jogosító helyi szerep nem feltétlenül ad más műveleti képességet. A megőrzött, szerepkör nélküli tagság is elkülönül a használható jogtól, bár a normál mentési szolgáltatás legalább egy szerepkört követel; importált vagy kézzel módosított adatot az áttekintés nem javít automatikusan.

## Diagramok, figyelmeztetések és részletes nézet

A globális szerepkörgyűrű alapértelmezésben aktív fiókokat mutat. A második gyűrű ugyanazon diagramkör nem adminisztrátorainak tárolt tagságszámát osztja három diszjunkt csoportba: nincs, egy, több raktár. A globális adminisztrátor egyik helyi tagságcsoportba sem kerül. Az aktív/inaktív/összes diagramválasztó csak a két gyűrűt módosítja, a rendszerösszesítőket és a részletes szűrési állapotot nem. Nulla összegnél üres állapot és szöveges pontos számok, nem hamis gyűrű jelenik meg. A meglévő közös SVG-gyűrű és százalékformázás használatos, színes és szöveges jelmagyarázattal.

A figyelmeztetések borostyánszínűek: egyetlen használható admin; tagság nélküli aktív munkatárs; tárolt tagság, de nem használható helyi jog; helyi tag vagy használható helyi felügyelő nélküli raktár. Ezek nem automatikusan hibás vagy veszélyes állapotok. A globális admin a helyi ellátatlanságot kezelheti, a tagság nélküli fiók lehet szándékos. Az inaktív fiók megőrzött tagsága semleges tájékoztatás. Nulla használható admin a lekérdezési vetületben kritikus állapot, de ilyen fiókkörrel normál adminisztrátori kérés nem szolgálható ki.

A raktárlista kereshető, állapot és valódi helyi képesség szerint szűrhető, kétszintűen rendezhető és lapozható. Kártya/táblázat, külön mezőpreferencia és súgók működnek. A raktárnév az eredeti raktáradatlapra vezet; a számlálók a megfelelő szűrt Felhasználólistára. Nem készült felhasználó × raktár mátrix vagy új jogosultságszerkesztő.

## Biztonság és adatvédelem

A végpont a meglévő adminisztrátori route-csoportban, a dinamikus felhasználóútvonalak előtt van. A meglévő `EnsureActiveSession` ellenőrzi az inaktiválást, hozzáférési verziót és kötelező első jelszóbeállítást, a `RoleMiddleware` a globális adminszerepet. A kontroller ezen túl a konzisztens olvasási pillanatképen belül, a `UserAccess::usableAdmins()` feltételével ismét ellenőrzi az adatbázis aktuális szerepét, állapotát és a hitelesített objektum egész számú hozzáférési verzióját. Ez az elavult hitelesített modellből érkező közvetlen hívást is kizárja; a központi szabály nem lett gyengébb vagy másként értelmezett.

A HTML és a keresőválasz `private, no-store`. A visszaállított Hozzáférések oldal `pageshow.persisted` esetén friss kérést indít. A teszt másik adminnal ténylegesen visszavonja a munkamenetet, majd böngészős Vissza után is belépési oldalt vár. Már megtekintett vagy külön elmentett adatpéldány visszavonását ez nem állítja.

A vetület csoportosított fiók- és helyi jogosultságszámokat, raktárneveket ad át. Új listában nincs munkatársi név/e-mail-névjegyzék, jelszóhash, remember token, munkamenet-azonosító, IP, bejelentkezési gyakoriság, egyéni teljesítmény vagy kockázati pontszám. Az új olvasás nem hoz létre jogosultsági auditeseményt. Az eredeti fiók- és auditoldalak, a kötelező jelszóváltás, az utolsó használható adminzárolás, a naplóvédelmek és a megőrzési döntések változatlanok. Ez műszaki megvalósítási leírás, nem teljes GDPR-megfelelőségi állítás.

## Partnerstatisztikai finomítások

- A típusszeletekkel egyező színes jelölő és pontos szám/százalék szerepel a közös statisztikai mintát követő jelmagyarázatban.
- A partnerhez nem rendelt mozgások meglévő blokkjában irányonként partnerkapcsolati lefedettség jelenik meg: partneres darabszám / (partneres + partner nélküli darabszám). Nem sorarány. A `PartnerCoverage` pontos decimális összeget és meglévő százalékformázást használ. Nulla nevezőnél „Nem alkalmazható”, hiányzó adatnál „Nem állapítható meg”; konkrét partner-/típusszűrőnél nincs teljes lefedettségi arány. A partner megadása opcionális, ezért a partnerhiány nem hiba.
- A fő forgalmi mutatók címkéje jelzi a partnerhez rendelt hatókört. A négysorozatos diagram magyarázata nem említ itt nem szereplő belső mozgást. Egynapos tooltipben egyszer szerepel a dátum; többnapos részidőszak továbbra is intervallum.
- Az azonos nevű partnereket a statisztikai listában, rangsorban és keresőben stabil `#azonosító` különbözteti meg, kontaktadat nélkül. Az archiválás jelzése kártyán és táblázatban is megmarad.
- A Partnerlista vevő/beszállító szűrője a kettős típust is tartalmazza; a statisztika három kizárólagos típuscsoportot használ. A felirat ezt elmagyarázza, a régi szűrés nem változik.
- A partner szerkesztési lap korábbi globális, közvetlen partnerazonosítós számlálója helyett a **számláló és link ugyanazt a meglévő `MovementListing` partnerstatisztikai módot** használja. Jogosult raktárkör, külső és visszárusorok, strukturált eredeti partneröröklés, időszaki szűkítés nélkül. A szöveg világosan könyvelési sorokat mond, nem darabszámot. Tagság nélküli nem admin szerkesztheti a közös partnertörzset, de ez a raktári widget nem ad ki összesítést. Az űrlap olvasási pillanatképet és `private, no-store` választ kapott. Partner-, készlet- vagy mozgásadatot nem írtunk át; a normál napló korábbi hozzáférési szabálya megmaradt.

## Lekérdezések és ismert korlátok

Az `AccessOverview` csoportosított tagság/képesség-aggregációt és csoportosított szerepköreloszlást használ. A szerepkörök létezésvizsgálatai egyetlen raktáranként csoportosított SQL-ben vannak, nincs raktárankénti vagy fiókonkénti HTTP/SQL-kérés. A helyi képességeket a kanonikus térkép adja, nem kliensoldali teljes tagsághalmaz. A kapcsolódó rendszerszámlálók és lista `InventoryReadSnapshot` pillanatképből származnak.

A regresszió **80 további fiókkal, 80 további raktárral és 240 további helyi szerepkör-hozzárendeléssel** ellenőriz változatlan oldalszintű lekérdezésszámot. Ez nem éles terheléses garancia: a teljes raktári aggregáció és szerveroldali részletes szűrés memória-/futásidőigénye a raktárszámmal nő. Nincs új gyorsítótárazás, index vagy migráció. Az adatmodell nem tárol raktári életciklusállapotot, ezért ezt a dimenziót nem lehet hitelesen szűrni.

## Helyi adatok kizárólag olvasási ellenőrzése

2026. december 2., külön MySQL `REPEATABLE READ` + `READ ONLY` tranzakcióban, végén visszagörgetve. Nem készült tesztfiók, tagság vagy más helyi üzleti adat. A jelentéshez nem írtunk ki személynevet, e-mailt, tokent vagy technikai munkamenetadatot.

| Mutató | Megfigyelt érték |
|---|---:|
| Összes / aktív / inaktív fiók | 6 / 6 / 0 |
| Aktív szerepkör: raktáros / raktárvezető / admin | 4 / 1 / 1 |
| Használható adminfiók | 1 |
| Aktív nem admin tárolt tagsággal / tagság nélkül | 2 / 3 |
| Aktív tárolt tagság, használható helyi jog nélkül | 0 |
| Inaktív fiók megőrzött tagsággal | 0 |
| Egy / több raktárhoz rendelt aktív nem admin | 2 / 0 |
| Nyilvántartott raktárak | 12 |
| Aktív helyi tag nélkül / használható helyi felügyelő nélkül | 11 / 11 |

Az utolsó sor nem jelent 11 kezelhetetlen vagy inaktív raktárat: a globális adminisztrátor elérheti őket. Ezek számolt megfigyelések, nem alkalmazásba égetett referenciaértékek.

## Érintett fájlok

- Új: `app/Queries/AccessOverview.php`, `app/Http/Controllers/AccessOverviewController.php`, `app/Support/PartnerCoverage.php`.
- Új: `resources/views/components/user-layout.blade.php`, `resources/views/users/{access-overview,access-details,access-field,access-ring}.blade.php`.
- Integráció: `app/Http/Controllers/{UserController,PartnerController,PartnerAnalysisController}.php`, `app/Support/{AppNavigation,ListingColumns,InventoryHelp,ProductAnalysisPresentation}.php`, `routes/web.php`.
- Nézetek: `resources/views/users/{index,create,show}.blade.php`, `resources/views/partners/{index,form,statistics,statistics-field,statistics-filters}.blade.php`, `resources/views/products/flow-chart.blade.php`.
- Tesztek: `tests/Feature/{AccessOverviewTest,PartnerAnalysisTest,AppNavigationTest}.php`, `tests/Unit/PartnerCoverageTest.php`, `tests/Browser/{access-overview,partner-analysis,compact-layout}.spec.js`, `tests/Browser/{access-overview-fixture,partner-analysis-fixture}.php`, `tests/Concurrency/listings.php`.
- Dokumentáció: ez a fájl, `felhasznaloi-hozzaferes.md`, `adatvedelmi-audit.md`, `partnerstatisztika.md`.

## Ellenőrzési megjegyzések

Az új, adatbázisból friss adminellenőrzés első célzott futásában a frissen létrehozott tesztmodell még nem töltötte vissza a DB alapértelmezett hozzáférési verzióját. Az ellenőrzés a meglévő védelmekhez hasonló egész számú összehasonlítást kapott; az elavult modell és valódi visszavont session továbbra is elutasított. A létrehozási listakontextus tesztje HTML-entitással kódolt URL-t ellenőriz, nem nyers `&`-et. A partnerwidget korábbi globális hatókörét nem hagytuk összevethetetlenül az új raktári naplóval: ugyanabból a lekérdezésből számol és ugyanoda vezet.

A teljes alkalmazásszintű Laravel/Playwright-zárófuttatás és bármely PDF-fejlesztés továbbra is 9/D.5. Új felhasználói PDF, személyesadat-export és teljesítmény-/bejelentkezési rangsor nem készül.

## Végleges teszteredmények

- Célzott Laravel-regresszió: **113 sikeres teszt, 1043 állítás**, 10,18 s. Az AccessOverviewTest 11 esete mellett a 9/A fiókkezelés, első jelszóbeállítás, session-visszavonás, audit, utolsó-admin védelem, több helyi szerepkör, partnerlefedettség/hatókör, navigáció és nyers Blade-utasítás keresés is sikeres.
- Kapcsolódó teljes célzott Playwright: **82/82 sikeres**, 4,4 perc, 0 kihagyás és 0 újrapróbálkozás. Tartalmazza a valódi visszavonás utáni böngészős Vissza-védelmet, a 7 képernyőszélességet, nagy betűt, billentyűzetet/érintést, külön mezőpreferenciát, régi fiókszerkesztést és partner-/termékdiagram-regressziót.
- Izolált MySQL-listaregresszió: **354 sikeres teszt, 3575 állítás**, 1:51,487; saját tesztadatbázisa eltávolítva.
- Production build sikeres (2,87 s), `git diff --check` sikeres.
- Új tranzakciós konkurenciatesztet nem futtattunk: szerepkörosztás, jelszókezelés, zárolás, auditírás és készletkönyvelési szolgáltatás nem változott. A hozzáférési szűkítés olvasási felületet érint; a meglévő biztonsági és session-regressziók lefutottak. Teljes alkalmazásszintű futás továbbra is 9/D.5.
- A helyi üzleti adatbázisba írás nem történt. Nincs új migráció/config/függőség, commit/push/merge/ágváltás. A korábbi módosítások megmaradtak. A saját ideiglenes tesztképek és a helyi olvasási segédprogram eltávolítva; nincs átadandó képcsomag vagy ZIP.
# Kompakt hozzáférési nézet – 9/D.4.3

A csoportosított összesítők és műveleti oszlopok az alább dokumentált, változatlan `AccessOverview`-számításokra épülnek. A régi egyedi mezőpreferenciák megmaradnak; az új kompakt nézet visszaállítással kérhető. A részletes UX-változások és a kapcsolódó Szerepkörök almodul a [szerepkör-dokumentációban](szerepkorok-es-jogosultsagi-matrix.md) szerepelnek.

## 9/D.4.5 – Raktárközpontú használati nézet

A korábbi statisztikai nyitóképet a napi adminisztrációhoz igazított sorrend váltja: négy raktári mutató, kompakt figyelmeztetések, raktárankénti lista, végül alapból zárt **Hozzáférési statisztikák**. Az utóbbi megőrzi a korábbi hét fiókösszesítőt és mindkét diagramot. A diagramok aktív/inaktív/összes fiókköre továbbra sem szűri a fő mutatókat vagy a raktári listát. A `statistics=1` a statisztikai szakaszt nyitva állítja vissza.

A négy fő mutató: nyilvántartott raktárak, aktív helyi taggal rendelkező raktárak, aktív helyi tag nélküli raktárak és aktív tagság nélküli munkatársak. A forrás az `AccessOverview::data()` új `warehouseSummary` része és a meglévő `summary.unassigned_staff`; a korábbi adatkontraktus nem változik. Egy aktív, első jelszavára váró munkatárs aktív tagságot jelenthet, de használható képességet nem. A globális adminisztrátor egyik helyi létszámba sem számít bele. A tagság nélküli munkatárs ellenőrzendő állapot, önmagában nem hibás fiók.

Az alapmezők: raktár, aktív helyi munkatársak, használható helyi felügyelők, állapot és részletek. A régi mezők, rendezések, kétszintű rendezés, szűrők, lapméret és lefúrás megmaradnak. A mezőválasztóban az összesített **Tagságok** és **Műveleti jogosultságok** alternatívái az egyedi mezőknek: csoport bekapcsolásakor a hozzá tartozó egyedi mezők kikapcsolnak, egyedi mezőnél a csoport kapcsol ki. Korábbi explicit egyedi választás ütközésnél elsőbbséget kap; csak csoportot tartalmazó ritka régi beállításnál a csoport marad látható. Más listák beállításai nem változnak.

A raktári részletek táblázatban és kártyán is kezdetben zártak. Megnyitáskor látható az öt műveleti képesség külön fióklétszáma, valamint az aktív, inaktív és használható helyi tagságok száma. Egy munkatárs több képességnél is szerepelhet; ezek nem összegezhetők. A munkatársnévsor csak megnyitáskor töltődik be, tízes lapokkal, korlátozott magasságú görgethető területen. Név, globális szerepkör, az adott raktár helyi szerepkörei, állapot, esetleges jelszóbeállítási akadály, adatlap és szerkesztési hivatkozás jelenik meg. E-mail és globális admin nem kerül ebbe a válaszba.

A kizárólag olvasási célú `GET /users/access-overview/warehouses/{warehouse}` (`AccessOverviewController::members`) a már meglévő adminisztrátori védelemre épít, olvasási snapshotban frissen ellenőrzi a használható adminfiókot és hozzáférési verzióját. Csak az adott raktár tagságait tölti előre a helyi szerepkörökkel; a lapméret fix tíz, a túl nagy oldalszám az utolsó lapra kerül. A válasz `private, no-store`. A bezárás megszakítja a lekérést és törli a névsort; újranyitás új adatot kér. Megszakított vagy későn visszaérkező válasz nem írhatja felül az aktuális állapotot. Hibánál a korábbi névsor nem marad látható.

Üres raktárból is elérhető a **Munkatárs hozzárendelése**: az `assign_warehouse` paraméterrel a meglévő felhasználólistára vezet, ahol választható és kereshető meglévő munkatárs, illetve új fiók is létrehozható. Globális adminisztrátort ez a választó nem kínál fel. Az érintett név mellett a rejtett opcionális oszlopoktól független hozzárendelési link látszik. A meglévő felhasználószerkesztő a célraktárt üres helyi szerepkörrel előkészíti; a GET nem ír adatot és nem ad jogot. A szerepkör kiválasztása, változásellenőrzés és kifejezett mentés a meglévő `UserAccess` auditált folyamatán megy át. A megszakítás nem hoz létre tagságot. Meglévő tagságot az előkészítés nem duplikál és annak szerepköreit nem írja felül.

Érintett komponensek: `AccessOverview`, `AccessOverviewController`, a `users/access-*` sablonok, `access-warehouse.js`; a meglévő `UserController`, felhasználólista/kártya és fiókűrlap csak a célraktári előkészítést és a helyi szerepkör szerinti olvasási szűrőt kapta meg. A közös `ListingColumns`, `listing-view.js` és mezőválasztó az alternatív mezőcsoportokat kezeli. Jogosultsági policy, middleware, írási szolgáltatás, audit, tranzakció és utolsó-admin védelem nem változott. Nincs új migráció vagy függőség.

### A 9/D.4.5 érintett fájljai

- Olvasási adatforrás és vezérlők: `app/Queries/AccessOverview.php`, `app/Http/Controllers/AccessOverviewController.php`, `app/Http/Controllers/RoleOverviewController.php`, `app/Http/Controllers/UserController.php`, `routes/web.php`.
- Közös mezőkezelés: `app/Support/ListingColumns.php`, `resources/js/components/listing-view.js`, `resources/views/components/listing-columns.blade.php`.
- Új megjelenítési vezérlők: `resources/js/components/access-warehouse.js`, `resources/js/components/role-catalog.js`, regisztrációjuk `resources/js/app.js`.
- Hozzáférési sablonok: `resources/views/users/access-overview.blade.php`, `access-warnings.blade.php`, `access-details.blade.php`, `access-field.blade.php`, az új `access-expanded.blade.php` és `access-members.blade.php`.
- Szerepkörök sablonjai: `resources/views/users/roles.blade.php`, új `roles-comparison.blade.php` és `roles-local-comparison.blade.php`.
- Fióklista és előkészítés: `resources/views/users/index.blade.php`, `cards.blade.php`, `create.blade.php`, `warehouse-summary.blade.php`, új `assign-link.blade.php`.
- Laravel: új `tests/Feature/UserModulePresentationTest.php`; a meglévő `AccessOverviewTest.php` és `RoleOverviewTest.php` felületi elvárásainak pontosítása.
- Böngésző: új `tests/Browser/user-module-usability.spec.js` és `user-module-fixture.php`; `access-overview.spec.js`, `role-overview.spec.js`, `column-help-lifecycle.spec.js`. Az izolált MySQL-készlethez a `tests/Concurrency/listings.php` bevonja az új megjelenítési regressziókat.
- Dokumentáció: `docs/hozzaferesi-attekintes.md`, `docs/szerepkorok-es-jogosultsagi-matrix.md`, `docs/felhasznaloi-hozzaferes.md`.

A felsorolás csak ezt az újratervezési fázist tartalmazza; a munkafában lévő korábbi fejlesztések ettől függetlenül megmaradnak.

### 9/D.4.5 – Ellenőrzési eredmények és korlátok

- **Laravel: 188 sikeres teszt, 2772 ellenőrzés**, a kapcsolódó felhasználó-, tagság-, igény-, fuvar-, áthelyezési, terhelési, statisztikai, navigációs és közös listaregressziókban. Új osztály: `UserModulePresentationTest` (7 teszt).
- **Kapcsolódó Playwright: 107/107 sikeres, 6,1 perc**, egyben futtatva, `--trace off --retries 0`. Tartalmazza a felhasználói modulon kívül a közös listák, nézetváltók, mezőválasztók, súgók, navigáció és alacsony ablakos elrendezés regresszióit is.
- A szerepkörválasztás valódi böngészős Vissza lépésének hozzáadása után az új használhatósági fájl ismét **6/6 sikeres, 27,5 másodperc**. Ez a fenti készlet részhalmaza, nem hat új külön teszteset; az alkalmazáskód közben nem változott.
- **Izolált MySQL: 379 sikeres teszt, 4121 ellenőrzés**. Az eldobható `inventory_listing_test_*` adatbázist a futtató a végén eltávolította. Ez soros MySQL-regresszió; a változatlan írási/zárolási szolgáltatások teljes konkurenciakészletének újrafuttatását nem jelenti. A SQLite-specifikus audit-triggerhiba tesztje továbbra is csak a Laravel/SQLite-készletben fut.
- **Production frontend build és `git diff --check`: sikeres.**

Ellenőrzött szélső esetek: nulla helyi tag; csak inaktív vagy csak jelszóbeállításra váró tagság; több helyi szerepkör miatti létszámduplikáció elkerülése; globális admin kizárása a helyi létszámból; 23 tag tízes lapozása és túllépett oldalszám; újranyitás után késő régi válasz és 403-as hiba; jogosulatlan és elavult adminmodell; GET-előkészítés írás nélkül; üres raktárból meglévő fiók hozzárendelésének teljes megerősített mentése; örökölt teljes és ritka mezőpreferencia; ugyanazon adatok csoportos/egyedi átfedése; szerepkörfülek billentyűzetes használata; frissítés és böngészős visszanavigálás; 320, 375, 640, 768, 1024, 1440, 1920 px, továbbá 320 × 256 px 24 px alapbetűvel; a korábbi érintéses és közös komponenspróbák.

A kezdeti böngészős hibák közül két elvárás a korábbi felirathoz/tördeléshez kötődött, az új hozzárendelési teszt pedig a lapozott listából keresés nélkül várta a próbamunkatársat. Ezeket a tényleges felhasználói folyamatra pontosítottuk. A súgó életciklustesztjének végén az új, hosszabb mezőválasztó szabályosan felfelé nyílva elfedte a kattintani kívánt nézetváltót; a teszt ezen kívülkattintásos részéhez nagyobb ablakot kapott, a külön kisablakos elvárások változatlanok. Ellenőrzést nem kapcsoltunk ki, kattintást nem kényszerítettünk át fedő elemen. A ritka, csak összesített csoportot tartalmazó régi preferencia helytelen feloldását célzottan javítottuk és regresszióval ellenőriztük.

Az ellenőrzött hatókörben nem maradt ismert regressziós hiba. A katalógus továbbra is karbantartandó leíró nézet, nem személyenkénti, minden üzleti állapotra kiterjedő engedélyszámító. A teljes alkalmazásszintű zárófuttatás a 9/D.5 feladata; ez a munka nem helyettesíti azt. Új migráció, konfiguráció, függőség, jogosultsági szabály vagy üzleti adatbázis-írás nem készült. Minden teszt külön tesztadatbázison futott.

A Git-ág és HEAD változatlan: `feature/keszlet-elemzes-es-utanpotlas`, `1d08752f10f8ee5b51af14dcca12325b3d8651d6`. Nincs staging, commit, push, merge vagy ágváltás; a korábbi módosítások megmaradtak. A közös régi tesztek 12 ideiglenes képfájlját a futás után eltávolítottuk, az előzetesen meglévő fájlokat megőriztük. Átadandó képernyőkép vagy ZIP nincs.

## 9/D.4.6 – Kompakt alapnézet és megőrzött mezőpreferenciák

A sok oszlopos/kártyás állapotot tiszta, korábbi választást nem tartalmazó böngészővel és elmentett preferenciákkal külön ellenőriztük. Az alapdefinícióban nem volt új hiba: a `ListingColumns::forRoute('users.access-overview')` pontosan a **Raktár, Aktív helyi munkatársak, Használható helyi felügyelők, Hozzáférési állapot, Részletek** mezőket kapcsolja be. A korábbi, kifejezetten bekapcsolt részletes mezők visszatöltésével a sokmezős megjelenítés reprodukálható. Ez a felhasználó által elmentett beállítás megőrzése; a konkrét helyi böngészőtárat nem töröltük vagy írtuk át.

Az egyéni választás mellett most megjelenik az **Egyéni mezőbeállítások láthatók** jelzés és a **Kompakt alapnézet visszaállítása** művelet. Csak a kifejezett kattintás állítja vissza az öt alapmezőt, a meglévő közös `resetColumns()` segítségével. A nézetválasztás, keresés, szűrés és rendezés nem állítódik vissza. A többi lista nem kapott új viselkedést.

Az új böngészős regresszió külön próbálja mindkét nézetben a friss alapállapotot, a régi egyedi mezőválasztást, a régi csoportosított választást és a kettő ütközését. A nyers mentett mezőérték megmaradását is ellenőrzi a visszaállító gomb használatáig. A nullás, kifejezetten bekapcsolt képességmező továbbra is látható; az érték alapján nem rejtjük el. A helyi tag nélküli kártya alapból nem jeleníti meg az öt műveleti nullát, megnyitott részleteiben viszont mind az öt pontos számláló, az érthető üres névsor és a meglévő hozzárendelési művelet elérhető. A lapozott névsor, a jogosultsági ellenőrzés és a mentési folyamat változatlan.

Ehhez a finomításhoz csak a `resources/views/users/access-details.blade.php` kapott jelzést és visszaállító gombot; a közös alapbeállításokat és tárolási szabályokat nem kellett újraírni. A további megjelenítési és teszteredményeket a [szerepkör-dokumentáció 9/D.4.6 szakasza](szerepkorok-es-jogosultsagi-matrix.md#9d46--végső-megjelenítési-finomítások) foglalja össze.

## 9/D.4.8/A – Írási határok és friss jogosultság

A közös termék/csomagolás/partner írása admin/manager feladat. A raktári konfigurációhoz és helyi minimumhoz admin vagy manager+helyi supervise kell. Manuális bevételezés és vevői visszáru receive, beszállítói visszáru pick, minősítés/selejtezés supervise képességgel végezhető az érintett raktárban. A worker supervisor operatív jogai megmaradnak, konfigurációs vagy globális törzsadatírási jogot nem kap. Az írás és a replay friss tranzakciós actor-/tagságellenőrzéssel védett.

A RoleReference jelenleg 52 funkciót ír le; a korábbi 48 soros tesztszámok történeti adatok. A későbbi olvasási projekciók, vezetői járműtörzs, helyi névsor és közös szerepkör-súgó nem készült el ebben a fázisban. A részletes megvalósítás, a tesztelvárás-változások és a 92 auditpont státusza az [írási jogosultságok dokumentációjában](jogosultsagi-rendszer-irasi-jogok.md) olvasható. A teljes jogosultsági rendszer és a fejlesztési ág még nem tekinthető lezártnak.

## Aktuális adathatókör – 9/D.4.8/B

A korábbi fejlesztési beszámolók szerepkör- és tesztadatai a készítéskori állapotot mutatják. A jelenlegi olvasási szabályok elsődleges leírása az [olvasási jogosultságok](jogosultsagi-rendszer-olvasasi-jogok.md). Worker számára nincs ár, érték vagy ABC. A közös operatív listák helyi tagságra, a részletes termék-/kategóriaelemzések worker esetén helyi supervise raktárakra szűrtek. A manager külön hálózati összesítést választhat, idegen raktári lefúrás nélkül. Partnerforgalom csak admin vagy helyi tagsággal rendelkező manager számára érhető el. A meglévő PDF ugyanazt a rekord- és mezőhatókört követi, mint a képernyő. A mennyiségi és könyvelési igazságforrások nem változtak.


## 9/D.4.8/C – Aktuális jogosultsági kiegészítés

Az adminisztratív Hozzáférések oldal és végpontjai továbbra is admin-only. Az új, szűkített helyi munkatársi névsor a konkrét raktár **Munkatársak** fülén található: admin minden raktárban, manager csak az adott raktárban supervise mellett olvashatja. Worker supervisor is tiltott. A névsor külön DTO-t használ, nem ad e-mailt, fiókazonosítót, idegen tagságot vagy fióktörténetet. A hozzárendelt, használható és használható felügyelői létszám explicit nem-admin tagságokat számol, többszörös szerepet egyszer. A manager nem kap hozzárendelési műveletet.

Részletes szabályok és futási bizonyíték: [C jelentés](jogosultsagi-rendszer-vezeto-es-katalogus.md).
