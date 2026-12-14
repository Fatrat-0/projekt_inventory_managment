# Termékstatisztika és ABC-elemzés – 9/D.2

> 9/D.4.8/B: az alábbi korábbi fejlesztési beszámolók szerepkörös állításai történeti állapotot rögzítenek. A készletfogalmak és könyvelési szabályok változatlanok. A jelenlegi rekord- és mezőhatókör elsődleges leírása az [olvasási jogosultságok dokumentációja](jogosultsagi-rendszer-olvasasi-jogok.md).


## Felületek és hatókör

A Termékek felső menüje: Terméklista, Statisztika (`GET /products/statistics`), ABC-elemzés (`GET /products/abc`). A régi `/products` lista, adatlap, szerkesztés és leltár PDF megmaradt. A három felső nézet aktív jelölést kap; a régi listára a meglévő `ListingReturnContext` állapotával lehet visszatérni. Az új olvasási oldalak `private, no-store` választ adnak és megőrzött oldal visszatérésekor friss olvasást indítanak.

A `StockAnalysisScope` változatlan jogosultsági határa érvényes: adminisztrátor minden raktárból, más készletkezelő kizárólag helyi tagság szerinti raktárból elemez. Tagság nélkül az új oldalak nem érhetők el. Manipulált raktár-/termékazonosító nem bővíti a hatókört. A meglévő terméktörzs és egységár közös láthatósága nem ad több raktári készletadatot. Új árláthatósági szabály nincs. A régi átmozgatások összesítése, idővonala és ismertmozgás-jelzése az `InventoryTransferPolicy::visibleTo()` szűrését is alkalmazza: az igénylői tagság önmagában nem ad forrásoldali kitárolási vagy céloldali átvételi rálátást.

Raktár, kategóriaág és szerveroldali választóval termék/SKU szűrhető. A kategóriaág közvetlen és leszármazott termékei egyszer szerepelnek. Az időszak Budapest szerinti, kezdőnapon 00:00-tól a zárónap utáni 00:00-ig, UTC-adatbázis-összehasonlítással. Ez kezeli a 23/25 órás napokat is. Alapértelmezés 30 nap; legfeljebb tízéves időszak választható, hibás tartományt elutasítunk, adatot nem csonkítunk észrevétlenül.

Az aktuális készlet nem időszakvégi történeti készlet. Az időszak csak a forgalmat és a külső kiadási alapú ABC-t változtatja. A fizikai készletérték alapú ABC az aktuális állapotot mutatja.

## Adatforrások és számlálók

`ProductAnalytics` a közös `InventoryMetrics::stockRows()` / `totals()` SQL-vetületből, `StockValue` decimális összegzésével számol. A kapcsolódó olvasásokat `InventoryReadSnapshot` fogja össze. A termékcsomagolás továbbra is opcionális `ProductPackaging`; a készlet és mozgás mennyisége már alapegységű darabszám. Csomagolási egységeket itt nem váltunk át újra.

- Nyilvántartott termék: egyedi termékazonosító, nem készletsor. Adminisztrátor teljes raktárkörében a készletsor nélküli termék is része a katalógusnak, ismert nulla fizikai készlettel.
- Egy konkrét raktárban csak a hozzá tartozó készletsorral rendelkező termékek szerepelnek, nulla készletsorral is. Más felhasználó csak a jogosult raktárkörben készletsorral rendelkező terméket kapja. Nem készül termék × raktár mátrix.
- Pozitív fizikai készletű: összesített fizikai mennyiség > 0.
- Kifogyott: fizikai mennyiség 0, ismert elérhetőséggel. Ismeretlen elérhetőség külön számláló; nem nulla.
- Globális minimum alatt: csak adminisztrátor teljes raktárkörében, a közös globális kitárolható mennyiség és a saját termékminimum/közvetlen kategória alapminimuma alapján. A minimum öröklési szabálya nem változik.
- Helyi minimum alatt érintett termék: a kiválasztott raktárkörben legalább egy helyi minimumot sértő készletsorhoz tartozó egyedi termék. Nem a készletsorok száma, és nem helyi készlet/globális minimum összehasonlítás. Egy termék lehet egyszerre helyileg hiányos és valamely másik sorában ismeretlen, ezért a problémaszámlálókat nem adjuk össze.
- Fizikai készletérték: fizikai darabszám × aktuális egységár, termékenként összegezve. Nem történeti bekerülési érték vagy bevétel. Az elérhetőség bizonytalansága önmagában nem teszi ismeretlenné az egyébként ismert fizikai mennyiség/egységár értékét.

## Forgalom besorolása

A strukturált hivatkozásokat használjuk, nem a `reference` szabad szövegéből találgatunk.

| Adat | Sorozat |
|---|---|
| `scrap_of_id` | Selejtezés; nem külső kiadás |
| `return_of_id`, `type=in/out` | Külön bejövő/kimenő visszáru |
| `shipment_transit_item_id` | Új fuvar belső feladása |
| `shipment_receipt_item_id` | Új fuvar belső átvétele, a tényleges részátvételi mennyiség |
| Ezek nélküli `inventory_movements`, `type=in/out` | Könyvelt külső bevételezés/kiadás |
| Régi `inventory_transfers.created_at`, forrás | Régi belső feladás, egyszer |
| Régi lezárt átmozgatás `updated_at` | Befejezettnél céloldali átvétel, visszavontnál forrásoldali visszaállítás, belső bevétel |

A régi folyamat nem hoz létre `inventory_movements` sort; külön forrásából számítjuk, nem tükrözzük külső kiadásként. A lezárás a meglévő `InventoryService::finalizeTransfer()` állapotmódosításának rögzített `updated_at` ideje; ez nem külön megváltoztathatatlan átvételi időbélyeg. Kézi adatbázis-helyesbítés vagy import esetén ennek megbízhatóságát külön felül kell vizsgálni.

Foglalás, picking feladat, készletet nem változtató belső elhelyezés és fuvarterv nem külső könyvelt kiadás. A minősítés miatti felszabadítás nem új bevételezés; a selejtezési könyvelés külön sorozat. A külső kiadás bruttó mennyiségét nem nettósítjuk visszáruval. Ez nem igazolt értékesítési vagy keresleti mennyiség.

A forgalom 62 napig napi, 366 napig heti, utána havi Budapest-bontás. A korszakot a szerver olvassa és csoportosítja, a nyers mozgáslistát nem küldi a kliensnek. A sorozatok közös relatív skálát használnak. A készletérték és a külső kiadás rangsora az első 10 terméket mutatja; a teljes termékkészlet lapozott elemzésben elérhető.

Az időszakban mozgás nélküli termékek külön szűrhetők. Pozitív készlet / készlet nélkül, időszakban létrehozott és a jogosult hatókörben ismert mozgás nélküli állapot külön látszik. Ezek nem elfekvő/elavult minősítések. Hiteles történeti készletpillanatkép nélkül forgási sebesség vagy készletfedezeti nap nem készül.

## ABC-algoritmus

Az `AbcClassification::classify()` bemenete a teljes jogosult elemzési termékkészlet, termékazonosítóval és pontos decimális vagy NULL `value` értékkel. Nem tárol terméktulajdonságot. Elsődleges alap az aktuális fizikai készletérték; másodlagos alap a kiválasztott időszak bruttó külső kiadásának mennyisége × aktuális egységár. Strukturált történeti egységár nincs a modellben, ezért az utóbbi kötelező neve: „Külső kiadások becsült értéke, aktuális egységárakon”.

1. Érték szerint csökkenő rendezés; holtversenyben stabil termékazonosító.
2. Alapértelmezett határok A=80%, B felső=95%, módosítható 0–100 között, legfeljebb két tizedessel, A < B.
3. Azonos pozitív hozzájárulású csoport összes termékének osztályát a csoport **előtti** kumulált összeg határozza meg. Kerekítés nélküli keresztbeszorzás: előző összeg × 100 < teljes érték × küszöb. Pontosan a határon a következő csoport már a következő osztály. A határt átlépő egész csoport az előző osztályban marad.
4. Emiatt egy domináns termék, illetve egyenlő értékű összes termék akár egyetlen A osztályt is alkothat. A tényleges osztályarányokat megmutatjuk; nem erőltetjük a célértékeket.
5. Nulla hozzájárulás külön „Nulla értékű” csoport, nem C. Ismeretlen érték külön állapot. Ha a teljes összeg ismeretlen, az ismert pozitív sorok sem kapnak teljesnek feltüntetett ABC-besorolást; az ismert részösszeg nem teljes elemzés. Negatív érték hibás bemenet.
6. A `brick/math` már meglévő decimális aritmetikája számol és hasonlít; a megjelenítési százalékot nem használjuk döntési alapnak. Az egyedileg kerekített arányok összege eltérhet 100%-tól.

A részletes keresés, osztály-/aktivitásszűrés, két rendezési szint és lapozás csak **ezután** történik. Nem számítja újra az osztályt vagy az eredeti értékrangsorhoz tartozó kumulált hozzájárulást. A felső hatókör, alap vagy küszöb módosítása új elemzést készít.

Az osztálymegoszlás és kumulált görbe a teljes eredményen alapul. A görbe a pozitív hozzájárulású, besorolt termékek eredeti rangsorát használja. A megjelenítés körülbelül 180 egyenletesen választott pontját a kezdőponttal, végponttal és minden tényleges osztályhatárral egészítjük ki (legfeljebb körülbelül 185 pont). Kizárólag a rajz ritkított, a besorolás és a részletes adatok nem. Nulla vagy ismeretlen teljes értéknél nincs hamis görbe. A/B/C színezése indigo/kék/zöldeskék, elkülönül a piros készlethiánytól.

## UX és technikai korlátok

A közös listakomponensek, súgók, kétlépcsős rendezés, táblázat/kártya váltó, fejléc jobb végén lévő oszlopválasztó és fiókonkénti preferenciák megmaradtak. A részletes oldalon alfejléc van, így oldalanként egy főcím marad. A hiánykártyák műveleti menüje a jobb felső sarokban, a készlet/minimum és hiány egymás mellett lehet; nincs külön Műveletek mezőfelirat. A mezőkulcsok és jogosultságok változatlanok, a globális hiánykereső nem ígér raktárnév szerinti keresést.

A `ProductAnalytics` termék-/mozgásaggregációi csoportosított lekérdezések; a kategóriakapcsolat előtöltött. A 250 további katalógustermékes regresszió ugyanannyi lekérdezést követel. Az ABC teljes hatóköre szükségképpen szerveroldalon rendeződik, ezért nagy katalógusnál memória- és futásidőigénye van; nincs éles teljesítménygarancia vagy új gyorsítótárazás. A böngésző csak lapozott részleteket, első 10 rangsort, összesített időszakokat és a rajzhoz szükséges pontokat kapja.

Nincs új migráció, függőség, készletírás, minimumátírás, automatikus optimalizálás vagy beszerzési funkció. A meglévő könyvelési és tranzakciós szolgáltatások nem változtak. A tesztadatok külön SQLite-állományokon és saját nevű MySQL-sémákon készülnek.

## Írásvédett helyi eredmények

2026. december 1., külön helyi MySQL READ ONLY tranzakcióban: 57 katalógustermék, 56 pozitív fizikai készlettel. Aktuális fizikai készletérték: **27 659 550,00 Ft**. Kifogyott termék: 1; globális minimum alatt: 7; ismeretlen elérhetőség: 0; a vizsgált időszakban ismert mozgás nélküli termék: 45.

| Stock-alapú osztály | Termék | Érték | Tényleges arány |
|---|---:|---:|---:|
| A | 21 | 22 429 900 Ft | 81,1% |
| B | 16 | 3 901 400 Ft | 14,1% |
| C | 19 | 1 328 250 Ft | 4,8% |
| Nulla értékű | 1 | 0 Ft | 0% |
| Ismeretlen | 0 | – | – |

2026. november 2. – december 1. bruttó külső kiadása aktuális egységáron **267 700 Ft** becslést ad: A 2 termék / 241 900 Ft, B 1 / 24 000 Ft, C 3 / 1800 Ft; 51 nulla hozzájárulású termék. A nagy A-arány a dokumentált küszöbátlépési szabály következménye. Ezek megfigyelt eredmények, nem beégetett alkalmazásértékek. Üzleti adatot nem állítottunk vissza vagy módosítottunk.

## Automatizált ellenőrzés

`AbcClassificationTest`: pontos és átlépett határ, azonos értékek, domináns/egyenletes eloszlás, nulla és ismeretlen összeg, nagy decimális érték, hibás küszöbök.

`ProductAnalysisTest`: több raktárban egyszer számolt termék, aktuális és időszaki alap elkülönítése, read-only megtekintés, külső/belső/visszáru/selejtezés, régi átmozgatás, valódi új feladás és részátvétel, DST-napi UTC-határok, részletes szűrés/rendezés/lapozás alatti változatlan ABC, jogosultság-visszavonás, régi átmozgatások meglévő olvasási jogosultsága (igénylő/kitároló/átvevő), kategóriaág és globális/helyi minimum elkülönítése, nagyobb katalógus és N+1-védelem.

`product-analysis.spec.js`: navigáció, valódi összegek, részletes keresés, nulla kiadási érték, közvetlen jogosulatlan URL, kártyás mezők és hiánykártya felső menüje, 320/375/768/1024/1440/1920/2048 px és nagy betűméret. A korábbi termék- és készletnézeti regressziók is megmaradnak. Teljes alkalmazásszintű Laravel/Playwright-zárófuttatás a 9/D.5 része.

## 9/D.5 PDF-feljegyzés

Később termékstatisztikai és ABC-riport készülhet a mostani teljes hatókörű adatszerkezetből: aktuális/becsült alap és időszak feltüntetése, küszöbök és szabály, nulla/ismeretlen állapot, teljes jogosult rangsor, pontos pénzérték, megfelelő tájolás/oszlopszélesség és valódi PDF-oldalak vizuális ellenőrzése. Ebben a szakaszban nincs új PDF-gomb vagy PDF-implementáció.

## Érintett fájlok ebben a fázisban

- Új backend: `app/Http/Controllers/ProductAnalysisController.php`, `app/Queries/ProductAnalytics.php`, `app/Support/AbcClassification.php`.
- Új megjelenítés: `resources/views/components/product-layout.blade.php`, `resources/views/products/{statistics,abc,analysis-filters,analysis-details,analysis-field}.blade.php`, `resources/views/stock/shortage-card.blade.php`.
- Integráció: `routes/web.php`, `app/Support/{AppNavigation,InventoryHelp,ListingColumns}.php`, `resources/views/products/{index,show,create,edit,form}.blade.php`, `resources/views/stock/shortages.blade.php`.
- Tesztek: `tests/Feature/{ProductAnalysisTest,AppNavigationTest}.php`, `tests/Unit/AbcClassificationTest.php`, `tests/Browser/{product-analysis,compact-layout}.spec.js`, `tests/Concurrency/listings.php`.
- A korábbi 9/D.1–9/D.1.1 módosítások megmaradtak. A közös `StockAnalysisScope` és `stock-analysis-filters.js` azokból újrahasznosított, nem párhuzamos üzleti számítás.

## Záróellenőrzésben javított hibák

- A statikus termékstatisztikai útvonalak a dinamikus termékadatlap elé kerültek.
- A Blade-előkészítés és a többszörös főcím javítva.
- A kiadási alapú értékoszlop súgója becslést magyaráz, nem fizikai készletértéket.
- A régi átmozgatási adatokra is érvényes az eredeti hozzáférési szűrés.
- Ismeretlen teljes érték esetén a statisztika nem címkéz teljesként részösszeget; az ismeretlen hozzájárulást a számszerű rangsor nem kezeli nullaként.

A végleges célzott Laravel-csomag **101 sikeres teszt, 849 állítás** (13,02 s). Kapcsolódó Playwright: **36/36 sikeres** (2,0 perc), 0 kihagyás és 0 újrapróbálkozás. Production build sikeres (2,39 s); `git diff --check` sikeres. Teljes alkalmazásszintű futást nem végeztünk. A tranzakciós szolgáltatások nem változtak, ezért új konkurenciateszt nem indokolt. Az ideiglenes saját tesztképek és a helyi olvasási segédprogram eltávolítva. Nincs commit, push, merge vagy ágváltás.

Izolált MySQL-lista- és riportregresszió: **326 sikeres teszt, 3276 állítás** (1:52,559); a saját ideiglenes adatbázis eltávolítva. A 9/D.2 végleges célzott ellenőrzéseiben nem maradt hibás teszt.

## Manuális ellenőrzés utáni Blade-javítás

Az egységár ágában az `Ft@break` közvetlen szövegkapcsolat miatt a Blade `\B@` felismerése kihagyta az utasítást. Az `@break` szövegként jelent meg, és a switch a következő, elemzési érték ágába is továbbfutott. A vezérlőutasítások most külön sorban vannak; számítás és üzleti szolgáltatás nem változott. A részletes táblázat és kártyák mezői a közös `data-listing-column` jelölést használják.

A regresszió javítás előtt pontosan reprodukálta a `38 000 Ft@break 5 320 000 Ft` hibát. Javítás után külön pontos szövegeket ellenőriz minden mezőre, ismeretlen értékre, nulla/ismeretlen osztályra és mozgás nélküli termékre. Valódi oldalválaszokban a statisztika, készletérték-ABC és kiadási ABC táblázatát és kártyáját is ellenőrzi. Az összes nézetsablon fordított HTML-részében keres fordítatlan Blade-utasításokat. A böngészős regresszió mindhárom esetben mindkét nézetben ellenőrzi az egységár és érték pontos tartalmát, valamint egymástól független elrejtését és visszakapcsolását.

Érintett javítási fájlok: `resources/views/products/analysis-field.blade.php`, `resources/views/products/analysis-details.blade.php`, `tests/Feature/ProductAnalysisRenderingTest.php`, `tests/Feature/ProductAnalysisTest.php`, `tests/Browser/product-analysis.spec.js`, ez a dokumentum.

Javítás utáni ellenőrzés: célzott Laravel **76 sikeres teszt, 658 állítás**; kapcsolódó Playwright **33/33 sikeres**, újrapróbálkozás nélkül (1,7 perc); production build és `git diff --check` sikeres. A teljes alkalmazáscsomagot ebben a célzott hibajavításban nem futtattuk. A helyi üzleti adatbázist nem módosítottuk.

## 9/D.2.1 – Operatív statisztika és értékhozzájárulás elkülönítése

A Statisztika részletes listáján a fizikai készlet, kitárolható készlet, fizikai készletérték, időszaki külső bevételezés/kiadás és készlet-/aktivitási állapot jelenik meg. Az egységár opcionális mező. Az ABC-listán a választott alap szerinti fizikai készlet vagy időszaki bruttó külső kiadás, aktuális egységár, elemzési érték, egyedi/kumulált arány és ABC-osztály szerepel. A két oldal rendezési választéka elkülönül, de a közös kétszintű rendezést használja. A Statisztika korábbi ABC-osztályszűrője már nem szűkít rejtetten operatív adatokat.

A preferenciakulcsok változatlanok: fiókonként külön `product-analysis-statistics` és `product-analysis-abc` tárolás. A megmaradt mezőkulcsok (`quantity`, `value`, `price`, stb.) régi láthatósága megőrződik. A kivezetett statisztikai ABC-mezők mentett kulcsait a meglévő komponens figyelmen kívül hagyja; új állapotmező kötelező. Nincs másik oldalról átvett preferencia vagy kényszerített preferenciatörlés.

A kártyafejléc termék/SKU/kategória, az ABC-n osztályjelzés; az összetartozó mutatók két oszlopban, a fő érték kiemelten jelenik meg. A mezőválasztó minden beállítása a táblázatban és a kártyában is érvényes. A számok jobbra igazítva, tabuláris számjegyekkel szerepelnek. A felső hatókörszűrő normál szélességű frissítést és egyértelmű törlőlinket kapott. A pozitív kifogyás/hiány számláló piros; a nulla nem piros. Az ismeretlen elérhetőség külön borostyánszínű jelzés, nem kitalált nulla.

### Diagramok és hozzáférhetőség

Új `ProductAnalysisPresentation` kizárólag a már kiszámított adatok rajzi vetületét készíti elő. A közös `AbcClassification`, `ProductAnalytics`, `InventoryMetrics`, jogosultsági és könyvelési szolgáltatások szabályai változatlanok. Nem készült új adatlekérdezés vagy migráció.

Az ABC SVG-n olvasható rang- és 0–100%-os tengely, rács, a ténylegesen beállított A/B célküszöb szaggatott vonala és külön felirata, valódi A/B/C tartomány, osztályvégpont és annak pontos szöveges értéke szerepel. A célküszöb nem osztályhatár: a rajz nem sorol át semmit. A nulla hozzájárulású termék nem hosszabbítja a besorolt rangsort; az ismeretlen vagy nulla teljes összegnek nincs hamis görbéje. Az osztályösszesítő kártyák a részletes listát szűrik, a teljes elemzést nem számítják újra.

A forgalmi SVG csoportosított oszlopokat mutat. Kezdetben a külső bevétel/kiadás látható; mind a hét meglévő sorozat külön kapcsolható. A megjelenített sorozatok közös skálát használnak. A kijelölt Budapest-időszak minden napi/heti/havi időegysége szerepel, üres időegységnél a hiányzó könyvelés ismert nulla. Az első/utolsó részidőszak felirata a valódi határra szűkül. Nincs történeti készletszint vagy fiktív forgalom. A pontos teljes forgalom kibontható adattáblában is elérhető, a sorozatok elrejtése azt nem csonkítja.

A diagramok a vezérlőpult `activityChart` fókusz/hover/Escape állapotkezelését használják újra az `analysis-chart.js` SVG-célokra és sorozatokra alkalmazott adapterében. A tulajdonságleírók megőrzik a közös reaktív gettereket. Hover, fókusz, nyílbillentyű, Enter/szóköz és érintés nyitja a pontos értékeket; Escape bezárja a magyarázatot. A megjelenített pontok az eredeti adatokat követik, a tooltip nem sorol át és nem tárol készletet.

Keskeny képernyőn a diagram saját görgethető tartománya őrzi az olvasható tengelyeket; nem az egész oldal szélesedik. Hosszabb idősornál vízszintes görgetés szükséges. A sűrű ABC-rajz legfeljebb kb. 185 interaktív mintapontot mutat; minden termék a teljes részletes listában elérhető. Ez tudatos megjelenítési korlát, nem mintavételezett osztályozás.

### Rangsorok és hibavédelem

Csak ismert, szigorúan pozitív hozzájárulás kerül a legfeljebb tíz soros rangsorba, stabil azonosító szerinti holtversennyel. Üres rangsornál magyarázat látszik, nulla termékekkel nem töltjük fel. A teljes mennyiségi rangsor a Statisztika `external_out desc` listájára vezet, megőrzött időszakkal és hatókörrel; a készletérték-link ugyanígy `value desc`. Nem ígérjük, hogy a darabszám szerinti sorrend egyezik az aktuális áras kiadási ABC-ével.

A korábbi `Ft@break` regresszió minden pontos mezőszöveges ellenőrzése megmaradt; a Statisztika értékmezőjének új, pontos címkéje „Fizikai készletérték”. Minden nézetsablon fordított HTML-részének nyers Blade-utasítás keresése is megmaradt. Az első interakciós futás feltárta a reaktív getterek másolási hibáját; az adapter leírókat megőrző átvétele javította. Egy kezdeti üresdiagram-teszt a közös súgó SVG-ikonját is grafikonnak nézte; a regresszió most kifejezetten az ABC-rajz jelenlétét vizsgálja.

### Érintett fájlok ebben a finomításban

- `app/Support/ProductAnalysisPresentation.php`, `app/Http/Controllers/ProductAnalysisController.php`: olvasási megjelenítés, mezők, rendezés; az adatlekérdező üzleti számítás nem változott.
- `app/Support/ListingColumns.php`, `app/Support/InventoryHelp.php`: elkülönített mezők és kontextusfüggő súgók.
- `resources/views/products/{statistics,abc,analysis-filters,analysis-details,analysis-field,analysis-card-field,abc-chart,flow-chart,chart-tooltip}.blade.php`.
- `resources/js/components/analysis-chart.js`, `resources/js/app.js`: közös interakció adaptere és regisztrációja, új függőség nélkül.
- `tests/Unit/ProductAnalysisPresentationTest.php`, `tests/Feature/{ProductAnalysisTest,ProductAnalysisRenderingTest}.php`, `tests/Browser/product-analysis.spec.js`, `tests/Browser/product-flow-fixture.php`, `tests/Concurrency/listings.php`.
- Ez a dokumentum. A korábbi 9/D.1–9/D.2 módosítások megmaradtak.

### 9/D.5-re maradó PDF-feladatok

Az operatív és ABC-mezők külön riportja, a célküszöb/tényleges osztályhatár feliratozása, a pozitív rangsor, minden forgalmi sorozat és az üres időegységek átvezetése, valamint a nyomtatási méretben is olvasható tengelyek és többoldalas táblázatok ellenőrzése továbbra is 9/D.5. Ebben a fázisban nincs új PDF-riport.

### 9/D.2.1 végleges ellenőrzési eredmények

- Célzott Laravel: **110 sikeres teszt, 1138 állítás**, 11,40 s. Ide tartozik az ABC-matematika, új prezentációs határ-/ritkítás-/időegység-tesztek, a pontos Blade-mezőszöveg, a teljes sablonfordítási vizsgálat, jogosultság, kategória/minimum, forgalombesorolás és állandó lekérdezésszám.
- Kapcsolódó Playwright: **40/40 sikeres**, 1,8 perc, újrapróbálkozás nélkül. A hét szélesség, nagy szöveg, korábbi listák, minden új mezőnézet, egymástól független oszlopelrejtés, preferencia-kompatibilitás, tényleges osztályhatárok, nulla diagram, fókusz/Escape/nyíl és érintés, hét kapcsolható forgalmi sorozat és szélsőséges (egymilliárdos) mennyiség is ellenőrzött.
- Izolált MySQL-listaregresszió: **331 sikeres teszt, 3351 állítás**, 1:47,273; saját ideiglenes adatbázisa eltávolítva.
- Production build sikeres (2,06 s); `git diff --check` sikeres.
- A teljes alkalmazáscsomag és a PDF-záróellenőrzés továbbra is 9/D.5. Üzleti/tranzakciós szolgáltatás nem változott, új konkurenciateszt nem szükséges.
- A helyi Laragon üzleti adatbázisba írás nem történt. Nincs commit/push/merge/ágváltás, új migráció vagy függőség. A korábbi módosítások megmaradtak. A saját ideiglenes tesztképeket eltávolítottuk, nincs átadandó képcsomag vagy ZIP.

## 9/D.3 közös diagram-feljegyzés

A partnerforgalom ugyanazt a paraméterezhető időtengelyes nézetet és interakciós adaptert használja négy sorozattal; a termékforgalom hét sorozata megmarad. A közös darabszámtengely egész lépésközt kapott. A 9/D.5 végső vizuális vizsgálatához feljegyzés: ABC-tengelyfeliratok arányos betűmérete, és a tooltip kumulált pénzértékének egyedi termékértéktől egyértelműen elkülönített feliratozása. Ebben a partnerfázisban nem készült új ABC-számítás vagy PDF.

## Aktuális adathatókör – 9/D.4.8/B

A korábbi fejlesztési beszámolók szerepkör- és tesztadatai a készítéskori állapotot mutatják. A jelenlegi olvasási szabályok elsődleges leírása az [olvasási jogosultságok](jogosultsagi-rendszer-olvasasi-jogok.md). Worker számára nincs ár, érték vagy ABC. A közös operatív listák helyi tagságra, a részletes termék-/kategóriaelemzések worker esetén helyi supervise raktárakra szűrtek. A manager külön hálózati összesítést választhat, idegen raktári lefúrás nélkül. Partnerforgalom csak admin vagy helyi tagsággal rendelkező manager számára érhető el. A meglévő PDF ugyanazt a rekord- és mezőhatókört követi, mint a képernyő. A mennyiségi és könyvelési igazságforrások nem változtak.


## 9/D.5.2 – Termékstatisztikai és ABC PDF-export

A Statisztika és az önálló ABC-oldal fejlécéből közös, testreszabható riport nyitható. A `reports.product-statistics` ugyanazt a supervise/vezetői elemzési határt, a `reports.product-abc` a meglévő vezetői értékjogot követi. Hálózati módban csak termékösszegek; workernek nincs ár, érték, értékrangsor vagy ABC. A termékleltárív változatlan. Közös adatolvasó: `ProductAnalysisController::analysisData()`, változatlan `ProductAnalytics`/`AbcClassification` számításokkal és `InventoryReadSnapshot` olvasással. A két új dokumentumművelet a leíró szerepkör-katalógusban is szerepel. [Tartalom, függőségek, jogosultság, mérés és tényleges teszteredmények](termekstatisztika-es-abc-pdf.md).
