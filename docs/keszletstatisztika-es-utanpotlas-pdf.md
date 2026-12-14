# Készletstatisztikai és utánpótlási PDF-ek – 9/D.5.1

Ág: `feature/pdf-riportok-velegesitese`. Dátum: 2026. december 10. A fejlesztés olvasási riportokat ad a meglévő elemzésekhez; nem módosít készletet, foglalást, igényt vagy fuvarállapotot. Nem készült migráció, új függőség, környezeti konfiguráció vagy új modulfül. A Laragon üzleti adatbázisát a tesztek nem használják írásra.

## Belépési pontok és üzleti rendeltetés

| Dokumentum | Oldal és másodlagos fejlécművelet | Közvetlen PDF-végpont |
| --- | --- | --- |
| Készletstatisztika | `/stock/statistics` · **Statisztika PDF** | `GET /riportok/keszletstatisztika.pdf` · `reports.stock-statistics` |
| Készlethiány-kimutatás | `/stock/shortages` · **Hiánylista PDF** | `GET /riportok/keszlethianyok.pdf` · `reports.stock-shortages` |
| Utánpótlási javaslatok | `/stock/shortages/{stock}` · **Javaslatok PDF** | `GET /riportok/utanpotlas/{stock}.pdf` · `reports.replenishment` |

Az utolsó dokumentum egy meglévő célraktári készletsor döntés-előkészítő áttekintése. Nem új rendelés, igénylőlap vagy kombinált elosztási terv. A három végpont ugyanazzal a szolgáltatással készít előnézetet (`preview=1`), külön lapon megnyitható PDF-et és letöltést. Minden válasz `private, no-store` és `nosniff` fejlécet kap.

## Adatforrások és számítási jelentés

### Készletstatisztika

A képernyő és a PDF közös adatolvasója a `StockAnalysisController::statisticsData()`. Ugyanazt a `StockAnalysisScope`, `StockAnalytics`, `InventoryMetrics`, `StockStatisticsCharts` és kategóriahierarchia-megoldást használja. A korábbi termékkereső JSON-válasza megmaradt, a PDF nem válik keresési végponttá `lookup` paramétertől.

- Fizikai, kitárolható és közvetlenül kiadható mennyiség; a két utóbbi nem újabb hozzáadandó készletszelet.
- Jogosultság szerint látható tranzit; beérkező és kimenő rész külön. A kimenő áru már nem a forrás fizikai készlete. Hálózati összeg csak a meglévő szabály által megengedett hatókörben jelenik meg.
- Lefoglalt, összekészített, elkülönített, betárolásra váró és inaktív tárhelyen lévő mennyiség. Ezek átfedhetnek: összegüket nem nevezzük fizikai készletnek.
- A készletsorral rendelkező termékfajták száma `COUNT(DISTINCT product_id)` a közös metrikákból. Nem állítjuk, hogy mindegyikből pozitív készlet van.
- A fizikai készlet összetételének diagramja kizárólag a közös, ellenőrzött diszjunkt bontást mutatja. Ellentmondásos bontásnál nincs kitalált gyűrűdiagram.
- Kategóriaág- vagy raktármegoszlás a közös sávadatokkal, pontos számértékekkel. Hálózati módban a raktárbontás egyetlen összesítés, nem idegen raktári névsor.
- Fizikai készletérték kizárólag adminisztrátornak/raktárvezetőnek, a jelenlegi egységárakon. Ez nem történeti bekerülési érték.
- Opcionális helyi készletsorlista: fizikai, kitárolható, közvetlenül kiadható mennyiség; ugyanazon elemzési szűrők, raktárnév/terméknév/sorazonosító szerinti stabil sorrend. Hálózati módban ez a blokk szerveroldalon tiltott.

Külön hiány- vagy termékminimum-számítást nem vezettünk be a statisztikai PDF kedvéért; a hiányok önálló, erre szolgáló dokumentumban elemezhetők.

### Készlethiány-kimutatás

A PDF közvetlenül a képernyő `StockShortages` lekérdezését használja, lapozás nélkül. A minimumvizsgálat alapja a **kitárolható**, nem a fizikai készlet. A helyi készletsorminimum és a hálózati termékminimum két külön eredményhalmaz; nem adjuk össze őket. A saját termékminimum és közvetlen kategória-alapminimum öröklési szabálya nem változott.

A sorokban termék/SKU/kategória, raktár vagy hálózati jelölés, fizikai és kitárolható készlet, minimum, jelenlegi hiány, a minimum forrása és hiányállapot látszik. Az állapot felirata a képernyő és a PDF közös `StockShortages::stateLabel()` metódusából származik; nem új készletszámítás. Opcionális az úton lévő/tervezett mennyiség és az üres megjegyzési oszlop.

Az összesítő a keresés és elemzési hatókör teljes eredményét mutatja **állapotszűrő nélkül**. A részletes lista már a kiválasztott állapotszűrőt is alkalmazza. Ezt a dokumentum megmagyarázza, ahogy a képernyő is. A két rendezési szint és irány megmarad; a `page` és `per_page` nem csonkolja az exportot. Üres szűrési eredményhez értelmes üres állapot tartozik.

A jelenlegi hiányból nem vonjuk le sem a még nem helyi készletnek számító tranzitot, sem a fel nem adott igényt. Globális vagy jogosultság miatt nem megtekinthető utánpótlási érték nem alakul nullává.

### Utánpótlási javaslatok

A `StockAnalysisController::replenishmentData()` a képernyő és a PDF közös olvasója. A `ReplenishmentSuggestions::query()/donors()`, a közös készletmutatók és a meglévő igény-policy dolgoznak mögötte.

A forrás szabálya változatlan: a közvetlenül kiadható mennyiség, legfeljebb a forrás helyi minimum fölötti kitárolható többlete. A cél jelenlegi hiánya, ténylegesen úton lévő utánpótlása, még fel nem adott aktív igényei és a meglévő szabály szerinti további szükséglet külön jelenik meg. A foglalás és az összekészítés ugyanannak az igénynek az állapota, nem második szállítmány.

Minden forrássor **külön alternatíva**, a képernyő korábbi `min(szükséglet, többlet)` mennyiségével és az adott alternatíva utáni fennmaradó hiánnyal. Ezek a közös adatolvasóban állnak elő; a PDF Blade-sablon nem számol saját ajánlást. Több forrást vagy több cél dokumentumait nem szabad közös kiosztásként összeadni. A két cél által ugyanarra a forrásra készült javaslat külön döntési helyzet, nem kétszer lefoglalt készlet. A jelenlegi rendszernek nincs kombinált többcélos elosztási algoritmusa; ilyet ez a fázis sem vezet be.

Ismeretlen céloldali elérhetőségnél a javasolt mennyiség és fennmaradó hiány is ismeretlen. Feladás előtti meglévő igénynél figyelmeztetés jelenik meg. A forrásoldali többlet nem garantált későbbi készlet. A kötelező döntés-előkészítő nyilatkozat minden tartalmi opció mellett megmarad.

## Szűrések, előnézet és testreszabás

- Mindhárom dokumentum: legfeljebb 120 karakteres cím, álló/fekvő A4, automatikus előnézet, külön lap, letöltés, alaphelyzet.
- Statisztika: fő mutatók, állapotok, fizikai összetétel, megoszlás és opcionális helyi részletező kapcsolhatók. A készletérték kapcsoló a fő mutatókra vonatkozik; a megoszlás pénzügyi mutatója külön választható, ha jogosult rá a felhasználó. A megoszlás mutatója/csoportja a képernyő alkalmazott beállításával indul.
- Hiánylista: összesítő, részletes lista, úton/tervezett oszlop, üres megjegyzési oszlop. Alapértelmezésben fekvő A4.
- Utánpótlás: céloldali összesítő, forrásalternatívák, megtekinthető folyamatban lévő igények, üres megjegyzési oszlop.
- A tartalom nélküli kombináció a kliensen és a szerveren is tiltott. A tiltott hálózati részletező és a jogosulatlan pénzügyi opció nem teszi ezt megkerülhetővé.

A `StockAnalysisScope` az új PDF-útvonalaknál is ugyanazt az alapértelmezett helyi/hálózati módot használja, mint a megfelelő oldal. A hiányriport fejlécében a tényleges minimumvizsgálati mód az irányadó, akkor is, ha a kérés külön megadott `scope` és `mode` paraméterei eltérnek. Manipulált paraméter nem nyit meg új raktárt.

Az `x-report-pdf` és `x-pdf-preview` közös megoldása maradt: közel teljes képernyős modal, összecsukható oldalsáv, változatlan fókusz-/görgetéskezelés és kérésverziózás. A régi iframe késői eseménye nem érvényes az új előnézetre. A bezárás nem navigál és nem ír listapreferenciát; a keresés, szűrés, rendezés, lapozás és nézet megmarad. Nincs új PDF-modulfül.

## Jogosultsági mátrix

| Riport | Adminisztrátor | Raktárvezető | Raktáros |
| --- | --- | --- | --- |
| Készletstatisztika | minden raktár vagy hálózat | tagsági raktárak, illetve külön hálózati összesítés | tagsági raktárak, csak mennyiségi adatok |
| Helyi hiánylista | minden raktár | tagsági raktárak | tagsági raktárak |
| Globális termékminimum | igen | igen, hálózati eredményként | nem |
| Utánpótlás | minden cél | a célban receive; források a saját olvasási raktárkörből | a célban receive; források a saját olvasási raktárkörből |
| Ár és érték | igen | igen | nem, manipulált opcióval sem |
| Hálózati részletes raktári sorok | nincs ilyen exportblokk | nincs ilyen exportblokk | hálózati riport sem érhető el |

A helyi receive képességet receiving_operator vagy supervisor adja; a globális manager szerep önmagában nem. A requester/dispatch_operator kaphat alap helyi mennyiségi statisztikát és hiánylistát, de ettől még nem kap céloldali utánpótlási részleteket.

A tagság nélküli manager csak hálózati összesítést használhat; a tagság nélküli worker e riportokat nem. Az inaktív, első jelszóra váró vagy visszavont hozzáférésű fiókot a meglévő friss szerveroldali védelem utasítja el. Minden új előnézeti/letöltési kérés új ellenőrzés; a már letöltött fájl visszamenőleg nem vonható vissza.

**Szűk exportdöntés:** az igényléshez kötött idegen forrásraktári elérhetőségi kivétel nem általános olvasási vagy exportjog. A PDF csak a képernyő utánpótlási részleteiben is olvasható, saját jogosult forrásokat használja; nem kér le idegen készletminimumot, fizikai készletet, rekeszadatot vagy készlettörténetet. Ha később ezt a kivételt is exportálni kellene, ahhoz külön üzleti döntés szükséges. A jelenlegi szűk megoldáshoz nincs függő jóváhagyás.

A `RoleReference` három új leíró sora: `documents.stock-statistics`, `documents.stock-shortages`, `documents.replenishment`; a katalógus így **64 művelet**. A közös szerepkör-súgó ugyanebből jeleníti meg a szabályokat. A tényleges engedélyezés továbbra is middleware, scope és policy; nem a katalógustól függ. A 9/D.4.9 dokumentációjában szereplő 61 sor történeti eredmény.

## Adatintegritás és teljesítmény

A teljes adatgyűjtés `InventoryReadSnapshot::run()` alatt történik. MySQL-en repeatable-read olvasási tranzakció ad közös nézetet a kapcsolódó metrikáknak, soroknak és ajánlásoknak. A Dompdf-renderelés a tranzakció után indul; nem tartunk írási zárat a PDF készítése alatt. Egyetlen megjelenítő opció sem foglal vagy könyvel készletet. Nem állítunk később reprodukálható, tárolt történeti állapotot. Kiállítás és lábléc: Europe/Budapest.

A részletes lista teljesen betöltődik, majd a meglévő Dompdf rendereli. Nincs csendes sorlimit, új queue, csomag vagy migráció. Emiatt nagyon nagy exportok memória- és időigénye a dokumentummérettel nő; korlátlan adatmennyiségű szinkron exportot nem garantálunk. A konkrét mérés a záróeredményeknél szerepel. A hosszú táblázat ismétlődő fejléccel több oldalra folyik, nem zsugorodik olvashatatlanul egy lapra.

## Ellenőrzések és eredmények

| Záróellenőrzés | Eredmény |
| --- | --- |
| Teljes Laravel, szűrés nélkül | **1564 teszt, 20 184 assertion**, sikeres; 4:59 |
| Érintett Playwright-specfájlok egybefüggően | **151/151 sikeres**, 18 teljes specfájl, 0 retry; 9,1 perc |
| Teljes meglévő izolált MySQL-listázási/integrációs regresszió | **536 teszt, 8400 assertion**, sikeres; 3:50 |
| Teljes üzleti MySQL-konkurenciacsomag | **244 ellenőrzés**, sikeres |
| A/B/C külön jogosultsági konkurencia | **10 / 6 / 9 ellenőrzés**, sikeres |
| Készletmutató- és PDF-pillanatkép-konkurencia | **6 ellenőrzés**, sikeres (4 korábbi + 2 új) |
| Teljes kapcsolódó PDF-csomag | **116 teszt, 2712 assertion**, sikeres; 1:34 |
| Production build | **Sikeres**, Vite 2,44 s |
| `git diff --check` | **Sikeres**, exit 0 |

A futások részben átfednek; a tesztszámokat nem adjuk össze. A PDF-csomag a 94 korábbi és 22 új esetet tartalmazza; ezek a teljes Laravel- és MySQL-regressziónak is részei. A teljes alkalmazásszintű Playwright-csomag szándékosan **nem** ennek a fázisnak a záróeredménye; az a 9/D.5.5 feladata. Itt mind a 18 érintett specfájl teljes terjedelmében, egyetlen futtatásban szerepel.

A pontos záróparancsok PowerShellben, minden PHP-csomaghoz külön ideiglenes Blade-könyvtárral (a `$env:VIEW_COMPILED_PATH` kizárólag az adott parancs környezetében):

```powershell
$taskViewPath = Join-Path (Get-Location) 'storage/framework/testing/9d51-release-views-laravel'
New-Item -ItemType Directory -Force -Path $taskViewPath | Out-Null
$env:VIEW_COMPILED_PATH = $taskViewPath
php vendor/phpunit/phpunit/phpunit --colors=never --log-junit storage/framework/testing/9d51-release-laravel.xml
# A következő parancsok önálló futások. A listings cache-e mysql, az A/B/C és metrics saját nevű; a fő run.php a megszokott környezetében futott.
php tests/Concurrency/listings.php
php tests/Concurrency/run.php
php tests/Concurrency/business-writes.php
php tests/Concurrency/business-reads.php
php tests/Concurrency/leadership-catalog.php
php tests/Concurrency/metrics.php
# Külön pdf cache-mappával:
$env:INVENTORY_STOCK_PDF_QA = '1'
php vendor/phpunit/phpunit/phpunit --colors=never --filter 'StockAnalysisPdfTest|PdfSignatureLayoutTest|PdfPrintLayoutTest|ExportPdfTest|ReportPdfTest|WorksheetPdfTest|PdfConfigurationTest|WarehouseInventoryPdfTest|LoadingPlanPdfOptionsTest|ShipmentIntentLoadingPdfTest|NavigationPdfPresentationTest'
# Önálló böngészős környezetben:
$env:INVENTORY_BROWSER_PORT = '8026'
npm run test:browser -- --trace off --retries 0 --output storage/framework/testing/9d51-release-browser-output tests/Browser/stock-analysis-pdf.spec.js tests/Browser/stock-analysis.spec.js tests/Browser/pdf-reports.spec.js tests/Browser/module-navigation-pdf.spec.js tests/Browser/category-statistics.spec.js tests/Browser/stock-views.spec.js tests/Browser/shipments.spec.js tests/Browser/manual-receipt.spec.js tests/Browser/warehouse-picking-pages.spec.js tests/Browser/warehouse-receiving-putaway.spec.js tests/Browser/quality-queue.spec.js tests/Browser/transfer-intents.spec.js tests/Browser/business-read-authorization.spec.js tests/Browser/leadership-catalog.spec.js tests/Browser/role-overview.spec.js tests/Browser/user-module-polish.spec.js tests/Browser/user-module-usability.spec.js tests/Browser/topbar-geometry.spec.js
npm run build
git diff --check
```

A fenti környezeti változók nem kerültek `.env`-be; éles konfigurációban nincs rájuk szükség. A tesztfuttatók saját véletlen nevű sémákat/ideiglenes SQLite-ot használnak és lezáráskor eltávolítják őket. A naplók figyelmen kívül hagyott helye `storage/framework/testing/9d51-*.log`. A korábbi sikertelen fejlesztési futásokat nem nevezzük sikeres zárófuttatásnak.

**Nyomtatási és vizuális bizonyíték:** 17 új riportváltozat, 49 oldal teljes szövegkoordináta-ellenőrzése, kilógó vagy U+FFFD helyettesítő karakter nélkül. Popplerrel 21 reprezentatív oldalnézetet ellenőriztünk: a 17 változat első oldalát és 4 folytatási/utolsó oldalt. Ebben álló/fekvő A4, megjegyzési oszlop, 100 karakteres nevek, 49 karakteres SKU, üres/ismert nulla/ismeretlen állapot, globális hiány és a 26 oldalas teljes készletsorlista szerepelt. A korábbi aláírási/nyomtatási regressziók is sikeresek. Ez nem mind a 49 oldal egyenkénti vizuális átnézése, és nem valódi nyomtatópróba. A diagramok pontos számértékeket és jelmagyarázatot is adnak, nem kizárólag színre támaszkodnak.

**Konkrét teljesítményminta:** 361 részletes készletsor és a kis minta egyaránt 11 adatbázis-lekérdezés; nincs soronkénti N+1 növekedés. A végleges, párhuzamos tesztterhelés mellett mért renderelés 3,11 s. A mérésig a PHP-folyamat csúcsmemóriája 182 MiB, a teljes külön PDF-futásé 192 MiB volt; ez nem egy tetszőleges méretű riport garantált erőforrásigénye. A korai, kisebb párhuzamos terhelésű próba 1,9 s volt; nem ezt állítjuk általános futásidőnek.


Az új próbák a valódi HTTP PDF-bájtokat és a képernyős adatforrást is vizsgálják: mindhárom típus, mindkét tájolás, előnézet/letöltés, cím és szekciók, teljes szűrt export, két rendezési szint, nulla/pontos minimum/ismeretlen állapot, globális/helyi eltérés, tranzit és elkülönítés, részleges fedezet, ugyanazon forrás két célhoz, jogvesztés és manipulált paraméterek. A megjelenítési minimumok a valós séma határain belüliek: termék- és raktárnév 100 karakter, SKU 50.

A MySQL-metrikateszt két új esete valódi második SQL-kapcsolat készletmódosítását véglegesíti a riport olvasásának közepén, majd az összesítő, sorok és megoszlás egyezését és az új külső állapot létrejöttét is ellenőrzi. Ez kontrollált konkurenciabizonyíték, nem minden terhelési helyzet garanciája.

Az első egybefüggő böngészős kör 150 sikeres és 1 hibás esetet adott: a futás elején betöltött katalógusteszt még 61 sort várt. A végleges, külön újraindított futás mind a 151 esete sikeres; ez nem retryval elfedett eredmény.

A kezdeti próbák tesztkörnyezeti eltéréseit javítottuk: az admin a teljes raktárkörre jogosult; SQL-ből újraolvasott objektumokat tartalmuk szerint kell hasonlítani; a régi átmozgatás indítása nem manuális mozgásrekord; a hosszú neveknek a MySQL-sémába is bele kell férniük. Az ismert nullás mennyiségeket konkrét legendamezőkön ellenőrizzük: a 0/0 százalékos arány nem értelmezhető, ettől a készlet még ismert nulla. A katalógusméretre vonatkozó korábbi 61/183 elvárás az új három művelet miatt 64/192 lett, a jogosultsági és technikaiadat-tiltási állítások változatlanul megmaradtak. A párhuzamos PHP-tesztek első körben közös Blade-cache-en Windows rename-ütközést jeleztek; külön ideiglenes `VIEW_COMPILED_PATH` használata elkülönítette a futásokat, alkalmazáskonfiguráció-változás nélkül. Nem lazítottunk timeoutot, retryt vagy üzleti elvárást.

## Érintett fájlok és lezárás

A változtatás 30 fájlt érint:

- `app/Http/Controllers/ReportPdfController.php`
- `app/Http/Controllers/StockAnalysisController.php`
- `app/Queries/StockShortages.php`
- `app/Support/ReportPdfOptions.php`
- `app/Support/RoleReference.php`
- `app/Support/StockAnalysisScope.php`
- `docs/jogosultsagi-rendszer-olvasasi-jogok.md`
- `docs/keszletstatisztika-es-utanpotlas-pdf.md`
- `docs/keszletstatisztika-es-utanpotlas.md`
- `docs/pdf-es-riportok.md`
- `docs/szerepkorok-es-jogosultsagi-matrix.md`
- `resources/views/components/report-pdf.blade.php`
- `resources/views/pdf/distribution.blade.php`
- `resources/views/pdf/replenishment.blade.php`
- `resources/views/pdf/stock-analysis-filters.blade.php`
- `resources/views/pdf/stock-shortages.blade.php`
- `resources/views/pdf/stock-statistics.blade.php`
- `resources/views/stock/replenishment.blade.php`
- `resources/views/stock/shortage-field.blade.php`
- `resources/views/stock/shortages.blade.php`
- `resources/views/stock/statistics.blade.php`
- `routes/web.php`
- `tests/Browser/stock-analysis-pdf.spec.js`
- `tests/Browser/user-module-usability.spec.js`
- `tests/Concurrency/listings.php`
- `tests/Concurrency/metrics.php`
- `tests/Feature/LeadershipCatalogAuthorizationTest.php`
- `tests/Feature/NavigationPdfPresentationTest.php`
- `tests/Feature/StockAnalysisPdfTest.php`
- `tests/Feature/UserModulePresentationTest.php`


**A 9/D.5.1 az ellenőrzött hatókörben elkészült.** Nem maradt ismert, javítatlan hiba vagy a jelenlegi szűk exportjogokhoz szükséges függő üzleti döntés. Nagy szinkron riportok memóriaigénye és a különálló utánpótlási alternatívák nem kombinálható jellege fent dokumentált korlát. A 9/D.5.2 előkészíthető, de nem kezdtük el.

A kiindulási munkafa tiszta volt, a 30 fájl e fázishoz tartozik. Az ág és a HEAD nem változott, nincs staged fájl, törölt követett állomány, titkos kulcsra utaló mintatalálat, új konfiguráció vagy migráció. A saját ideiglenes PDF-eket, renderképeket, böngészőképeket és tesztcache-eket eltávolítottuk; korábbi munkafájl nem került törlésre. Nem történt commit, push vagy merge. A sikeres tesztek nem teljes hibamentességi vagy minden lehetséges versenyhelyzetre szóló garanciák.


## 9/D.5.1.1 – Testreszabás és tördelés finomítása

A korábbi fázis eredményei fent történeti eredményként megmaradnak. A függő kapcsolók közös forrása a `ReportPdfOptions::dependencies()`; az oldalsáv ebből rendez és húz be, a szerver ugyanezen térkép szerint hatástalanítja a kikapcsolt szülőhöz tartozó beállítást. A kliens nem törli a korábbi választást. A rejtett child nem önálló tartalmi blokk; a Letöltés/Külön lapon letiltása és az iframe eltávolítása a meglévő közös előnézet feladata marad.

- Statisztika: készletérték a fő mutatók alatt; a pénzügyi megoszlás ettől független, workernek továbbra sem elérhető.
- Hiánylista: utánpótlási és üres megjegyzési oszlop a részletes lista alatt.
- Utánpótlás: megjegyzési oszlop a „Forrásraktári lehetőségek” blokk alatt. A külön alternatívák jelentése és a kötelező nyilatkozat megmarad.
- A kategóriariport meglévő tranzit/részletező függősége ugyanebbe a közös térképbe került. Más riportoknál nincs új függőség, a korábbi beállítások megmaradnak.

Hálózati készletstatisztikánál explicit választás hiányában kategóriaági csoportosítás az alapértelmezés. A képernyő alkalmazott beállítása és az explicit PDF-választás megmarad. Az üres `group` paraméter is az ajánlott alapértékre áll vissza, nem eredményez hamis hálózati sávot. Hálózati raktári csoportosításnál egy összesített szám jelenik meg, nem mesterséges teljes szélességű sáv. A jogosult helyi raktárbontás változatlan.

A rövid hiánymagyarázat korábban a teljes táblázat után állt, így az oldalt kitöltő utolsó sor után önálló oldalra kerülhetett. Most a táblázat előtti információs blokk része. A 28 soros izolált reprodukció mindkét tájolásban és a két oszlopkapcsoló mind a négy kombinációjában ellenőrzi az összes SKU-t, az ismétlődő fejléceket és azt, hogy az utolsó oldal adatot tartalmaz. Nincs merev oldaltörés, egész táblázatra kiterjedő töréstiltás vagy betűméret-csökkentés.

Az üres hiánylista, forráslista és megtekinthető igénylista címet és szöveget mutat, üres oszlopfejléc nélkül. A „nincs megtekinthető igény” nem állít hálózati hiányt. A jogosultsági és készletszámítási réteg nem változott. A három új riport rövid, saját oldalsávleírást kapott.

A zárófuttatások eredményei:

| Ellenőrzés | Eredmény |
| --- | --- |
| Teljes Laravel | 1566 teszt, 20 501 assertion, sikeres |
| Érintett Playwright, 18 teljes spec | 154/154 sikeres, 18 teljes spec egybefüggően, retry nélkül (10,4 perc) |
| Izolált MySQL-listázási/integrációs regresszió | 538 teszt, 8717 assertion, sikeres |
| Kapcsolódó PDF-csomag | 118 teszt, 3004 assertion, sikeres |
| A/B/C jogosultsági konkurencia | 10 / 6 / 9 sikeres |
| Készlet/PDF-pillanatkép-konkurencia | 6 sikeres |
| Production build és diff --check | Sikeres |

A csomagok átfednek, számaikat nem adjuk össze. A PDF-csomag korábbi, rendereléshez fájlokat mentő futása 3034 assertiont tartalmazott; a végső, exportfájl-mentés nélküli futás 3004-et. A különbség az opcionális QA-könyvtárbiztonsági ellenőrzésekből és az utólag hozzáadott üres csoportosítás két ellenőrzéséből ered, üzleti vagy megjelenítési teszt nem maradt ki. A teljes alkalmazásszintű Playwright továbbra is 9/D.5.5 feladat. A parancsok és környezeti elkülönítés a 9/D.5.1 leírásával azonos, `9d511-` napló- és külön view-cache-előtaggal. Az érintett specfájlok listája nem szűkült; három új függőségi eset került bele. Nincs timeout- vagy retry-emelés.

A konkrét új raktárnév-teszt javítása: a „Forrásraktár” mintanév egy általános „Forrásraktári lehetőségek” felirat részszövege is. A korábbi általános szövegtiltás helyett a teszt a név önálló HTML-szövegértékként való kiszivárgását tiltja, továbbra is megköveteli az üres jogosult forráslistát és tiltja a másik bizalmas raktár nevét. Az új böngészős teszt első változatában a változó `:visible` halmaz sorszámai kapcsolás közben eltolódtak. A statikus halmaz pillanatnyi láthatóságának vizsgálata sem volt megfelelő: az Alpine csak a következő frissítési ciklusban rejti el a childot. A végleges teszt kizárólag az önálló tartalmi blokkokat kapcsolja ki, az alárendelt mezőkhöz nem nyúl; külön ellenőrzi a megőrzött választást. Mindhárom célzott eset sikeres, a működési elvárás változatlan.

A tényleges PDF-ellenőrzés 26 változat 78 oldalának szöveghatárait vizsgálta, kilógás nélkül; hét reprezentatív oldalnézetet Popplerrel vizuálisan is átnéztünk, köztük a 28 soros fekvő lista első és utolsó oldalát, az álló megjegyzési oszlopos változatot, üres hiánylistát, több forrássoros utánpótlást és a hálózati összeg külön megjelenítését. Nem állítjuk, hogy a kézi ötoldalas mintát azonos adatokkal reprodukáltuk: annak konkrét rekordjai nem voltak csatolva. Az izolált 28 soros eset minden oszlopkombinációja adatot hagy az utolsó oldalon; a magyarázat forrás szerint is a táblázat elé került.

A saját 11 módosított fájl: `StockAnalysisController.php`, `ReportPdfOptions.php`, `components/report-pdf.blade.php`, `components/pdf-preview.blade.php`, a három új PDF-sablon, `StockAnalysisPdfTest.php`, `StockAnalysisTest.php`, `stock-analysis-pdf.spec.js` és ez a dokumentum. A korábbi, nem commitolt módosítások megmaradtak.


Korlát: a szinkron Dompdf-export memóriaigénye és a különálló alternatívák nem kombinálható jellege változatlan. Az érvényes séma 100 karakteres nevei/50 karakteres SKU-i teszteltek; tetszőleges, egy teljes lapnál magasabb táblázatcella általános szétszedését a Dompdf nem garantálja. Nem vezettünk be csonkolást ennek elfedésére. A 9/D.5.2 nem indult el. Nincs migráció, konfigurációs vagy üzletiadat-módosítás, commit, push vagy ágváltás.

A végső munkafa-ellenőrzés 32 nem commitolt fájlt mutat: a kiindulási 30 fájl megmaradt, e fázis 11 fájlt érint, közülük két korábban tiszta követett fájl (`pdf-preview.blade.php`, `StockAnalysisTest.php`) is módosult. Az ág és a HEAD változatlan, nincs staged fájl, törölt kiindulási állomány, új migráció/konfiguráció vagy titkos kulcsra utaló mintatalálat. A saját ideiglenes PDF-, renderkép-, böngészőkép- és view-cache-fájlok eltávolítva.
