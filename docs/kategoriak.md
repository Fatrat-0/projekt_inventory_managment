# Kategóriakezelés

> Aktuális kiegészítés (2026. december 6.): [9/D.4.8/C – raktárvezetői és katalógus-jogosultságok](jogosultsagi-rendszer-vezeto-es-katalogus.md). A korábbi szakaszok tesztszámai történeti adatok.


Az adminisztrátorok és a managerek kereshető, lapozható listán kezelik a kategóriákat. A keresés több szót kapcsol össze ÉS feltétellel a kategória és közvetlen szülője nevében; a `%`, `_` és `!` karakter literális. Gépeléskor a közös keresőkomponens legfeljebb nyolc javaslatot ad, ékezetfüggetlen kereséssel. A javaslat pontos kategóriaazonosítót választ, azonos nevű kategóriáknál a szülő és az ID segít. Új szöveg gépelése megszünteti a korábbi pontos szűrést.

Fő- és alkategóriákra lehet szűrni. Asztalon az oszlopfejléc, kártyás nézetben a rendezésválasztó rendezi a teljes szűrt listát. A név, a két minimum és a közvetlen termék- és alkategóriaszám rendezhető. Azonos értéknél a kategóriaazonosító ad stabil sorrendet. A hiányzó minimum mindkét irányban a beállított értékek után jelenik meg. A javaslatok a szerverről, az aktuális szűrők alapján érkeznek. A lapméret 15/25/50/100, a már nem létező oldalszám az utolsó érvényes oldalra irányít. Hibás HTML-szűrők az alaplistára vezetnek hibaüzenettel, JSON-kérésnél 422 jár.

A teljes kategóriaútvonal látható a listában és a szülőválasztóban. A Termékek az ágban menüpont a meglévő terméklista kategóriaszűrőjét nyitja, amely a teljes leszármazotti ágat tartalmazza. A listában jelzett termék- és alkategóriaszám ezzel szemben kizárólag a közvetlen kapcsolatok darabszáma.

## Kereshető szülő és termékgyorsgomb

A létrehozó/szerkesztő űrlap szülőmezője a közös autocomplete-választót használja. Több szóval és ékezetek nélkül is kereshető a teljes kategóriaútvonal; a végén az ID segít azonos nevű kategóriák megkülönböztetésében. A kurzorbillentyűkkel és Enterrel, illetve egérrel is választható találat. A pusztán begépelt, ki nem választott szöveg nem érvényes szülő. A törlőgomb kiüríti a választást, így a kategória főkategória lesz. Üres, opcionális mezőben az Enter nem választja ki önkényesen az első találatot.

Önmaga, a teljes saját ág és minden már körkörös ősláncú kategória hiányzik a szülőjavaslatokból. A szerveroldali ellenőrzés változatlanul érvényes. Ha egy kiválasztott szülőt közben töröltek, az űrlaphiba után a választó figyelmeztet és nem enged automatikusan üres szülővel menteni: másik találatot kell választani vagy kifejezetten törölni a mezőt. Hibajavítás után az érvényes korábbi választás és a listakontextus megmarad.

A szerkesztőlapon a Termékek az ágban gyorsgomb a mentett kategória és minden leszármazott termékeinek számát mutatja. Készletsor nélküli, nulla és pozitív készletű termékek egyaránt beleszámítanak, minden termék egyszer. A szám a teljes ágra vonatkozik, nem csak a terméklista első oldalára. A gyorsgomb név szerint rendezett, kizárólag az ágra szűrt terméklistát nyit; a számláló és a terméklista közös kategóriabejárást használ. Üres ágnál is működő, nullás hivatkozás jelenik meg. Az űrlap még nem mentett módosításai nem részei a számlálónak. Új kategóriánál nincs ilyen gyorsgomb.

A szövegbevitel közbeni kompozíciós Enter (`isComposing`, illetve a régebbi 229-es billentyűkód) nem választ ki találatot. A normál Enter továbbra is kiválasztja a kijelölt találatot. Erre külön böngésző-regressziós teszt készült.

## Hierarchia és törlés

A saját kategória és összes leszármazottja nem választható szülőnek. A szerver ezt közvetlen PUT-kérésnél is ellenőrzi, tranzakción belül: a hierarchia aktuális sorait azonosítósorrendben zárolja, majd ellenőrzi és menti a módosítást. A szülő teljes ősláncát végigjárja: már korábban létrejött körkörös ághoz sem lehet új vagy meglévő kategóriát kapcsolni. A hibás kapcsolat megszüntetése továbbra is megengedett. A kategória létrehozása és törlése ugyanezt a zárolási sorrendet használja. Ez az alkalmazás kezelővégpontjainak védelme, nem adatbázis-szintű körtiltó constraint. A megjelenítési segéd egy korábban keletkezett körnél is véges bejárást használ.

Terméket vagy alkategóriát tartalmazó kategória nem törölhető a kezelőfelületen, illetve a DELETE-végponton. A gyermekeket és termékeket előbb át kell sorolni. A FK-védelem által jelzett késői termékkapcsolat érthető validációs hibává alakul, a tranzakció visszagördül. Az adatbázis meglévő `nullOnDelete` szülőkapcsolata nem változik: közvetlen modell-/adatbázistörlésnél továbbra is érvényes, a korábbi hierarchiateszt ezt külön ellenőrzi.

## Minimumok és visszatérés

A név legfeljebb 100 karakter, az opcionális minimumok 0 és 2147483647 közötti egész számok. Az üres minimum NULL, a 0 külön beállított érték. A termékenkénti alapérték a közvetlen kategóriából jön, ha nincs termékszintű felülbírálás; nem öröklődik végig az ősökből. A **9/C.2 szándékos üzleti változása**, hogy a kategóriaminimum a teljes leszármazotti ág minden raktárból összesített, kitárolható készletére vonatkozik. A küszöbértékeket nem írjuk át. A pontos minimum nem hiány; ismeretlen elérhetőség nem nulla, megfelelő vagy hiányos állapot. Az űrlap és a lista jelzi a hatóköröket. A raktári készletsor helyi minimuma továbbra is külön szabály.

Létrehozás, mentés és megszakítás megőrzi a lista szűrését, rendezését és lapozását, korlátozott méretű, titkosított, engedélyezett kulcsokat tartalmazó kontextussal. Külső visszatérési URL-t nem fogad el. Törlés után a pontos kategóriaszűrő és a lapozás törlődik, a többi feltétel megmarad. A Mentés gomb megakadályozza az ismételt beküldést; a böngésző visszaállított űrlapján a `pageshow` esemény visszaengedi a mentést, a mezők tartalmának törlése nélkül. Azonos nevek továbbra is megengedettek. A régi, üres `show` végpont és a két duplikált űrlapsablon megszűnt.

## Ellenőrzés

```powershell
php artisan test --filter=CategoryManagementTest
php artisan test --filter=CategoryQuickAccessTest
npm run test:browser -- categories.spec.js
```

A PHP-tesztek keresést, típus- és pontos szűrést, rendezést, lapozást, számlálókat, hierarchiautakat, körtiltást, validációt, törlésvédelmet, visszagördülést, kontextust és jogosultságokat ellenőriznek. A zárolási sorrendhez nem készült új kétfolyamatos MySQL-versenyhelyzetteszt. A böngészőtesztek elkülönített SQLite adatbázison futnak: javaslatválasztás, űrlaphiba javítása, szülőválasztás, rendezés, billentyűzetes menü, törlés megszakítása és mobilnézet. Nincs új migráció vagy seeder.

## Kategóriastatisztika – 9/C.2

A felső modulsávban a **Kategórialista** mellett **Statisztika** nyílik (`GET /categories/statistics`, `categories.statistics`). Mindkettő a meglévő `admin,manager` jogosultságot használja. A szerkesztő és a listára visszatérő kontextus megmarad. A statisztikai válasz `no-store, private`.

A részletes elemzés kibontható kategóriafát tartalmaz. A részfa fizikailag és kitárolható mennyisége, globális minimuma és szöveges állapota látható. A Részletek elkülöníti a **közvetlenül besorolt termékek** készletét a **teljes részfa** értékeitől, és megmutatja a további védett állapotokat, tranzitot, fizikai készletértéket, egyedi termékfajtákat és a globális minimum alatti termékek számát. Innen szűrt készlet- és terméklista nyitható. A készletlink megőrzi a raktárszűrőt; a terméklista összesített mennyisége globális.

A keresés a teljes útvonalban, több szó ÉS kapcsolatával, magyar ékezetektől függetlenül működik; a speciális karakterek literálisak. A javaslat pontos kategóriarészfát választ. Szabad szöveg vagy állapotszűrés mellett az őskategóriák megmaradnak jelölt hierarchikus környezetként; az előnézet kibontja a találathoz vezető utat. A megjelenített szülő teljes részfaérték, nem a szűrt gyermekek részösszege. A találatszám a valódi találatoké, nem a kiegészítő őssoroké.

A rendezés hierarchikus nézetben testvérek között történik. A teljes fa nincs lapozva, így a szülő–gyermek kapcsolat nem szakad két oldalra. Az **Összes kategória** lapos nézet stabilan rendezett és 15/25/50/100 sorral lapozható. Mindkét nézet használja a közös kereső-, szűrő-, kétszintű rendező-, táblázat/kártya- és mezőválasztó komponenseket. Hiányzó érték mindkét rendezési irányban utolsó; végső holtversenyt az ID dönt el. A pénz szerinti összehasonlítás decimális.

A fa nyilakkal, Home/End és Enter/Space billentyűkkel is kezelhető. Mobilon kártyás alapnézet van; a felhasználó megőrzött nézetpreferenciája elsőbbséget élvez. JavaScript nélkül a teljes fa és az alap GET-szűrés használható. A minimum nem csak színes, szöveges jelölést is kap.

### Aggregáció és raktárszűrés

Az `App\Queries\CategoryStatistics::rows()` közös `InventoryReadSnapshot` alatt olvas. Az `InventoryMetrics` / `WarehouseStockAvailability` számításait SQL-ben közvetlen kategória szerint csoportosítja, majd a kategóriaösszegeket levelektől a gyökérig adja hozzá. Nem tölti be és nem járja be kategóriánként külön a termékeket vagy készletsorokat. A `CategoryTree` biztosítja az útvonalat, részfát és a találatok részfáinak unióját. A fejléc ezen az unión a **közvetlen** kategóriaösszegeket adja össze, ezért egy szülő és gyermeke együttes megjelenítése nem számol kétszer. Példa: közvetlen 10/20/30 → részfa 60/50/30 → fejléc 60.

Az aggregátumokat az `InventoryMetrics::totals()` adja; a `StockValue` biztosítja a pontos decimális pénzt SQL/MySQL és SQLite alatt is. Az ismeretlen elérhetőség felfelé terjed, nem helyettesítjük a még ismert testvérág részösszegével. Régi adatbeli kör esetén a bejárás véges, az érintett kör részfaértékei ismeretlenek és hibaüzenet jelenik meg; a közvetlen adatok és a fejléc ismert fizikai összege megmaradnak. A meglévő írásoldali ciklus- és törlésvédelem változatlan.

Raktárszűréskor a fizikai állomány, elérhetőség, védett mennyiségek és készletérték helyiek. A kategória minimuma és hiányállapota **mindig a globális részfa** alapján készül, külön globális darabszámmal és figyelmeztető magyarázattal. A globális termékminimum-hiányszám szintén globális. Globális nézetben a termékfajták száma a teljes katalógus egyedi termékeit tartalmazza, készletsor nélkül is; egy raktárban az ott készletsorral rendelkező egyedi termékeket (a nulla sort is). Ugyanaz a termék több raktárban nem duplázódik a globális számlálóban.

A tranzit csak a tényleges, még át nem vett régi/új tételeket tartalmazza, jogosultság szerint. Globálisan egy tétel egyszer számít; raktárszűrésnél kizárólag a **célraktár** alapján szűr. A foglalás nem új fizikai készlet. A közös készletnézetek meglévő hatóköre változatlan, a korlátozott tranzitösszeg nem mutat jogosulatlan tételeket. A raktári statisztika ugyanazokat a készletmutatókat használja; a tömeg- és raklapkapacitás diagramjai külön dimenziók és változatlanok.

A 9/C.2.1 elemzési diagramjai az alább leírt, egymást kizáró bontást használják; a részletes táblázat megmarad. Új kategóriastatisztikai PDF a 9/C.3 feladata; nincs működés nélküli PDF-gomb.

### A minimumszabály tényleges hatása

2026. november 30-án a helyi adatok **csak olvasási, repeatable-read MySQL-tranzakcióban** készült pillanatképe: 22 kategória, közvetlen szabállyal 6, részfaszabállyal 3 hiányjelzés. A minimumot tartalmazó öt nem levélkategória:

| Kategória | Minimum | Közvetlenül kitárolható | Teljes részfa | Régi → új állapot |
| --- | ---: | ---: | ---: | --- |
| Elektromos gépek | 60 | 36 | 180 | Hiány → megfelelő |
| Kéziszerszámok | 80 | 75 | 337 | Hiány → megfelelő |
| Munkavédelmi felszerelések | 100 | 0 | 325 | Hiány → megfelelő |
| Rögzítéstechnika és Segédanyagok | 200 | 349 | 464 | Megfelelő → megfelelő |
| Villanyszerelési anyagok | 120 | 0 | 100 | Hiány → hiány |

Levélkategóriánál nincs jelentésváltozás. A korábbi közvetlen számítás fogyasztója a `DashboardOverview::categoryAlerts()` volt; most a közös `CategoryStatistics` részfaalapú állapotát használja, ugyanazzal a hiánymennyiség/ID szerinti sorrenddel és lapozással. Az adatok és küszöbértékek nem módosultak. A fenti számok pillanatfelvételt jelentenek, nem seedelt elvárásokat.

### Teljesítmény és regresszió

A 9/C.2 alapaggregáció globálisan **4**, raktárszűrés mellett **6 adatlekérdezést** használ: kategóriametaadat, globális termékkatalógus-összesítő, készlet- és tranzitcsoportosítás, helyi szűrésnél még két csoportosítás. Ez nem függ a kategóriák/termékek számától; a kategória- és raktárszűrő validálása, jogosultsági middleware és a raktárválasztó külön olvasás. A rollup lineáris a kategóriák számában; az útvonalak és az UI ősláncai a fa mélységétől is függenek. A fa megjelenítése az összes kategóriaaggregátumot memóriában tartja; ez nem teljes katalógus-/készletbetöltés, de extrém kategóriaszámra még nincs terheléses benchmark.

- `CategoryStatisticsTest`: 150 további mélység, 1200 termék / 2400 készletsor, állandó lekérdezésszám, pontos nagy pénzösszeg, kategória- és termékátsorolás, NULL/0/pontos minimum, ismeretlen adatok és régi kör, vegyes védett állapotok, raktári egyezés, tranzitjogosultság.
- `ShipmentReceivingTest`: tényleges részátvétel kategóriánként is megőrzi a fizikai + tranzit mennyiséget, növeli a betárolási védelmet, de nem a kitárolható készletet.
- `category-statistics.spec.js`: fa/billentyűzet, útvonalas javaslat, szűrés, testvérsorrend, unionösszeg, globális minimum helyi nézetben, cél szerinti tranzit, lapozás, nézetpreferencia, 320–2048 px, nagy érték/hosszú név és JavaScript nélküli működés.
- A célzott MySQL-futtató a kategóriastatisztika tesztjeit is lefuttatja saját véletlen nevű sémán.

Nincs migráció, új konfiguráció, új tárolt aggregátum, seeder vagy készletíró folyamat.

A 9/C.2 korábbi, 2026. november 30-i célzott záróellenőrzése: Laravel **122 teszt / 1317 ellenőrzés**, izolált MySQL-listaregresszió **258 teszt / 2280 ellenőrzés**, kapcsolódó Playwright-csomag **49/49**, a kibővített új kategóriatesztek végső ismétlése **6/6**. A production build és a `git diff --check` sikeres. Nem készült képernyőkép, trace-csomag vagy ZIP. Ez nem teljes alkalmazásszintű tesztfutás; az a 9/C zárására marad, a teljes MySQL-konkurenciacsomaggal együtt.


## Elemzőfelület és kompakt törzsadatlista – 9/C.2.1

A Kategórialista törzsadatkezelő marad. A Termékek és alkategóriák csoport közvetlen kapcsolatokat mutat, a Minimumok csoport termékenkénti alapminimumot és globális kategóriaág-minimumot. Az összetevők külön rendezhetők a közös kétszintű rendezőben, az összevont fejléc az adott csoport aktív rendezési mezőjét használja. A hárompontos menü, lapozás, jogosultság és visszatérési kontextus megmarad. Főkategóriánál a név alatt „Főkategória · #ID” szerepel a név ismétlése helyett; a többi sor teljes útvonalat és ID-t mutat. Nincs dekoratív mappaikon. A régi oszlopbeállításokat a meglévő `listingView` csoportmigrációja veszi át: a csoport akkor rejtett, ha korábban minden összetevő rejtve volt. Más listák preferenciáihoz nem nyúlunk.

A statisztika sorrendje: fejléc → elemzési szűrők → összesítők → diagramok → figyelmet igénylő kategóriák → részletes kategóriaelemzés. A felső **Raktár** és kereshető **Kategória** választó minden elemzési adatot és a részletes elemzés alapágát vezérli. Kiválasztáskor automatikus GET-navigáció történik, nincs külön AJAX-állapot vagy késői válasszal felülírható diagramadat. A böngésző előre/vissza művelete ugyanabból az URL-ből állítja vissza a teljes oldalt. A választóban a megkezdett, még ki nem választott keresés nem indít elemzést; a törlőgomb visszaállítja az összes kategóriát. A meglévő autocomplete komponenst használjuk, JavaScript nélkül natív választó és beküldőgomb áll rendelkezésre.

A részletes elemzés saját `search`, `detail_category_id`, `stock_status`, `sort_by/then_by`, `mode`, `per_page/page` feltételei kizárólag a részletes sorokat módosítják. Nem változtatják a felső összesítőket, diagramokat vagy hiánylistát. A részletes találatok részfauniójára vonatkozó fizikai/kitárolható részösszeg külön, szövegesen jelenik meg. A pontos javaslat ebből a részletes körből választ, nem változtatja meg a felső `category_id` elemzési ágat. Az új ág választása vagy a lefúrás a részletes szűrőket alaphelyzetbe állítja; a raktár és a törzsadatlista visszatérési kontextusa megmarad.

### Diagramok és lefúrás

- **Fizikai készlet összetétele:** a raktári statisztika meglévő SVG gyűrűjét és diagramkártyáját használja, azonos színekkel. Szeletei A/L/Q/S/B, nem tartalmaz külön foglalás- vagy tranzitszeletet. Csak ismert, nem negatív és P-vel egyező bontás rajzolható; nulla állomány üres állapot, bizonytalan bontás külön figyelmeztetés. Az L nem a közvetlenül kiadható D szinonimája.
- **Készletmegoszlás:** vízszintes sávok, fizikai / kitárolható / fizikai készletérték mutatóváltással. A pontos értékek szövegesen is látszanak, érintéshez és billentyűzethez nem kell tooltip. A pénz az aktuális egységár szerinti fizikai érték, nem bekerülési költség; a számítás és maximum-összehasonlítás decimális, csak a rajzolási százalék kerekített.
- Összes kategóriánál kizárólag a főkategóriák teljes részfái szerepelnek. Kiválasztott ágnál külön elem a **Közvetlen termékek**, mellette a közvetlen gyermekek teljes részfái. Ezek egymást kizáró csoportok. A szülő teljes értéke nem újabb szelet. A közvetlen elem nem mesterséges kategória és nem kattintható; levélnél nincs értelmetlen további lefúrás.
- A kategóriasor linkje új elemzési ágat választ. A fölötte látható útvonallal bármelyik ősre vagy az összes kategóriára lehet visszalépni. A másik csoportosítás ugyanennek az ágnak raktárankénti megoszlása; kiválasztott raktárnál csak az az egy raktár szerepel. Raktári sorra kattintva a raktárszűrő is beállítható.
- Az összes elem elérhető görgethető listán; nincs csonkolt diagram vagy mesterséges Egyéb kategória. A raktárbontás az adott körben készletsorral rendelkező raktárakat mutatja, nulla mennyiségű sorral is. Ha bármely csoport értéke ismeretlen, az adott mutató összes sávja eltűnik: az ismert részértékek szövegesek maradnak, a teljes eloszlás ismeretlenségét jelöljük. A többi ismert mutató továbbra is választható. Régi hierarchiaciklusnál a kategóriaeloszlás figyelmeztet és nem rajzol hiányos teljes bontást.

A Figyelmet igénylő kategóriák szakasz globális F-et, minimumot, hiányt és minimumteljesülést mutat; a sáv 100%-nál telítődik, a szöveg a tényleges százalékot közli. Öt hiányos kategória látszik először, a többi kibontva érhető el. Az összes kategória minimumállapota külön nyitható meg, így NULL, nulla, pontosan elért és ismeretlen állapot is látható. Nulla minimumnál nincs osztás. A `low_descendant_count` a már kiszámított globális állapotok alapján egyedi hiányos leszármazottakat számlál, nem változtatja meg a szülő saját állapotát. A hiányos szülők és gyermekek hiánymennyiségeiből nincs közös, duplázó teljes hiányösszeg.

### A hierarchia vizuális javítása

A korábbi táblázatban a behúzás 10 px-es lépéssel, legfeljebb 40 px-ig nőtt, kártyán pedig a teljes kártya margója változott. A levelek nem foglaltak a nyíl számára helyet, ezért azonos mélységű levél és szülő szövege eltért; a mély szintek túl hasonlóak voltak.

Most közös `statistics-entry` mutatja a nevet: minden sorban 24 px-es nyílhely, tényleges mélységű vezetővonal és asztalon 20 px-es lépés van. A táblázat rögzített oszlopelrendezése megakadályozza a lenyitás miatti vízszintes ugrást. Mobilon 12 px a lépés, legfeljebb 36 px-es behúzással; asztalon 120 px a maximum. Mélyebb ágnál teljes útvonal és szintszám segít. A hierarchia nyila és a visszafogott, hozzáférhető készletbontás-ikon külön vezérlő. A részletes bontás tartalma megmarad; megnyitása nem olvas új készletsort. A kötelező Állapot külön oszlop, a Készlet közös cellában mutatja F-et és P-t. A régi fizikai/kitárolható mezőpreferenciák csoportként öröklődnek.

### Adatforrás és teljesítmény

A `CategoryAnalytics` kizárólag a `CategoryStatistics` már kiszámított közvetlen és részfaértékeit alakítja elemzési adatokká. Nem számít új üzleti elérhetőséget. A `StockDistribution` egy további, raktár szerint csoportosított `InventoryMetrics`-lekérdezést készít a meglévő `StockValue::sumSql()` értékszámítással. A vezérlő a listát, elemzést és raktárbontást közös `InventoryReadSnapshot` alatt olvassa. A készlet- és minimumképletek, írások, jogosultságok és a tranzit láthatósága változatlanok. Új JSON-végpont nincs; a HTML csak a jogosultság szerint már szűrt tranzitösszeget kapja.

A 4/6 alap-adatlekérdezés megmarad; a diagramokkal együtt **5/7 adatlekérdezés** van, nem termékenként/raktáranként ismétlődő olvasás. Külön 250 új termékkel ellenőrizzük a változatlan darabszámot és a pontos pénzösszeget; a korábbi 1200 termék / 2400 készletsor és mély hierarchia regressziója is megmarad. A validáció, middleware és a raktárválasztó metadata-olvasása ebbe nem tartozik bele. Minden kategóriaaggregátum a memóriában marad; extrém kategóriaszámra továbbra sincs terheléses benchmark. A részletes kereső és felső kategóriaválasztó a meglévő, kliensoldali metaadat-választót használja.

A raktári statisztika közös készletmegoszlás-komponenst és kompakt összesítőket kapott; részletes működése a raktári dokumentációban. Nem változott migráció, konfiguráció, seeder, készletíró szolgáltatás vagy PDF-export.


9/C.2.1 célzott záróellenőrzés (2026. november 30.): Laravel **166 teszt / 1443 ellenőrzés**, saját MySQL-sémás listaregresszió **264 teszt / 2346 ellenőrzés**, végső célzott Playwright **29/29**. A production build és a `git diff --check` sikeres. A böngészőtesztek 320/375/768/1024/1440/1920/2048 px szélességet, nyitott asztali oldalsávot, mélységenkénti tényleges koordinátát, oszlopstabilitást és 700/900/1080 px magasság mellett a mezőválasztó panel helyét mérik. A 11 szintes fa mobilon 36 px, asztalon 120 px maximális behúzással és teljes mélységjelzéssel olvasható. A szűrő törlésének próbája valódi eseménykezelési hibát talált (a törlőgombban keresett beviteli mezőt); a javítás a szűrőűrlap saját mezőjét használja. A meglévő tesztek üzleti elvárásai megmaradtak, csak a szándékosan összevont felület szelektorai és a különválasztott elemzési/részletes hatókör elvárásai frissültek. A részletes régi 25/65 darabos unióösszegek továbbra is külön ellenőrzöttek; a felső elemzés változatlan 135 darabos hatóköre új ellenőrzés.

A tesztek izolált adatbázison futottak; a helyi Laragon-adatok nem módosultak. Nem készült képernyőkép, PNG, ZIP vagy trace-csomag. Nem futott teljes alkalmazásszintű tesztcsomag vagy teljes MySQL-konkurenciacsomag; ezek a 9/C zárására maradnak. A 9/C.3 PDF-fázis nem kezdődött el.


## Kontextussúgók és diagramok térkihasználása – 9/C.2.2

A részletes hierarchikus/lapos elemzés struktúrája nem változott. A Tranzit felirat helyett Úton lévő készlet szerepel a mezőválasztóban, rendezőben, összesítőben és részletes bontásban; a `transit` kulcs és a rendezési paraméter megmarad. Helyi szűrésnél a magyarázat célraktárra és látható tételekre vonatkozik. A kitárolhatóság, globális minimum, állapot és termékfajták értelmezése a közös fogalomtárból érhető el. A kártyák és az oszlopválasztó azonos magyarázatokat használnak. A készletmegoszlás súgója a kiválasztott mutatót követi, nem magyaráz készletérték helyett kitárolhatóságot.

A gyűrűk és a készletmegoszlás közös rácsa `items-start`, a diagramkártyák természetes magasságúak. A jelmagyarázat korábbi `mt-auto` eltolása megszűnt; nem nyúlik le a szomszéd kártya aljáig. A középre igazított SVG gyűrű 208–224 px körüli alapmérettel, kisebb képernyőn a rendelkezésre álló helyre korlátozva jelenik meg. A középső érték és a jelmagyarázat együtt marad. A jelmagyarázatban a darabszám mellett arány is van; a kis pozitív szelet nem tűnik el 0%-ként. Nulla és inkonzisztens állapot külön, szöveges visszajelzést kap.

A sávdiagram címkéje és értéke kétoszlopos, tördelhető sorban van. A teljes csoportlista megmarad; csak maximális belső magasság van, minimális vagy rögzített magasság nincs. Kevés csoport esetén nem marad üres görgethető felület. A két választó továbbra is azonos magasságú. A kategória-/raktárbontás, mutatóváltás, lefúrás, útvonal és a részletes szűrés elkülönülése változatlan.

Az eredeti 5/7 adatlekérdezés nem nőtt; a súgók és százalékok nem kérdeznek adatbázist. A kategóriaminimum, készletképletek, diagramcsoportok és skálázás nem változott. A közös súgó és a diagram regressziója külön ellenőrzi a tényleges gyűrűméretet, középre igazítást, legfeljebb 24 px diagram–jelmagyarázat rést, a címke/érték elválasztását és a túlcsordulást 320–2048 px között.


## Teljes záróellenőrzés – 9/C.4

A teljes regresszió nem folytonos kategóriaazonosítóknál átfedő globális diagramsávot talált. A `CategoryAnalytics` a kiválasztott modelleket ismét azonosító szerint kulcsolja; új Laravel- és böngészős eset védi a főág és gyermekág elkülönítését. Az aggregált egyenleg és a minimumszabály változatlan. A futási parancsok, hibajavítások, pontos eredmények és merge-állásfoglalás a [9/C.4 zárójelentésben](9c4-regresszios-zaroellenorzes.md) szerepelnek.


## 9/D.4.8/C – Aktuális jogosultsági kiegészítés

A meglévő kategórialista workernek tagság nélkül is olvasható: név, szülő/gyermek kapcsolat, hierarchikus útvonal, keresés és az ág operatív termékkatalógusának hivatkozása szerepel. Minimum-, ár-, érték- és globális készletadat nem kerül a katalógusba vagy mező-/rendezésválasztó metaadatába. Kategóriaírás közvetlen HTTP-kéréssel is tiltott. Admin és manager CRUD megmaradt. A részletes worker kategóriastatisztika továbbra is csak supervise raktárak mennyiségi adataira vonatkozik; a katalógus nem ad statisztikai vagy PDF-kivételt.

Részletes szabályok és futási bizonyíték: [C jelentés](jogosultsagi-rendszer-vezeto-es-katalogus.md).
