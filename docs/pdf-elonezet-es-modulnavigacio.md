# 9/D.4.8/D – PDF-előnézet és modulnavigáció

> 2026.12.18.: a változatlan közös `module-navigation` és `topbar-action` komponenseket a három új profilaloldal is használja. A Továbbiak menü és a PDF-felületek kapcsolódó regressziói a [9/E.3.1](9-e-3-1-profilnavigacio-es-mfa-ux.md) futásában is szerepelnek. Az alábbi korábbi teszteredmények történeti adatok.

> 2026. december 10-i záróellenőrzés: [9/D.4.9 – integrációs audit](9-d-4-zaroellenorzes.md). A korábbi fázisok mátrixai és futási eredményei történeti bizonyítékok; az aktuális hatókört és korlátokat a zárójelentés rögzíti.

## Hatókör és változatlan alapok

A változtatás a meglévő PDF-felületek és felső modulnavigáció megjelenítését egységesíti. A generátorok, kérésvalidátorok, készletadatok, tranzakciók, A/B/C jogosultsági szabályok és a RoleReference 61 művelete nem változott. Nincs új riport, migráció vagy függőség. A helyi üzleti adatbázishoz nem történt írás. A fejlesztési ág és HEAD megmaradt; commit, push és merge nem történt. A korábbi munkafájlok megmaradtak.

## A meglévő PDF-belépési pontok térképe

| Modul / dokumentum | Belépési pont és összekötés | D szakasz |
| --- | --- | --- |
| Termékek / termékleltár | `products/index.blade.php` → `x-pdf-preview` | Közös előnézet életciklusa javult; a meglévő beállítások megmaradtak. |
| Készlet / készletriport | `stock/index.blade.php` → `x-report-pdf` → `x-pdf-preview` | Ugyanaz a közös előnézet. |
| Készletmozgások / napló | `movements/pdf-options.blade.php` → `x-pdf-preview` | Ugyanaz a közös előnézet. |
| Minősítési munkalista | `quality-returns/index.blade.php` → `x-report-pdf` | Ugyanaz a közös előnézet. |
| Átmozgatási igények | `transfer-intents/index.blade.php` → `x-report-pdf` | Ugyanaz a közös előnézet. |
| Fuvar / szállítmányjegyzék | `shipments/plan.blade.php` → `x-report-pdf` | Ugyanaz a közös előnézet. |
| Fuvar / rakodási sorrendterv | `shipments/pdf-preview.blade.php` → `x-pdf-preview` | Ugyanaz a közös előnézet és meglévő közvetlen PDF-végpont. |
| Kitárolás, átvétel, kézi és fuvaros betárolás | A meglévő feladat-adatlapok → `x-report-pdf` | Megmaradt munkalapok és opciók. |
| Kategóriastatisztika | `categories/statistics.blade.php` → `x-report-pdf` | Megmaradt tartalmi blokkok és megoszlási beállítások. |
| Raktárstatisztika | `warehouses/statistics.blade.php` → `x-pdf-preview` | Megmaradt raktárszűrés és dokumentumopciók. |
| Raktári leltárív | `warehouses/show.blade.php` → új `warehouses/inventory-pdf.blade.php` → `x-pdf-preview` | A felső PDF-fül helyett másodlagos fejlécművelet. A közvetlen `inventory-preview` cím ugyanazt a részkomponenst inline módban használja. |
| Korábbi önálló átmozgatás szállítólevele | `transfers/list-actions.blade.php`, `transfers/show.blade.php` → meglévő `export.transfer` letöltés | Meglévő rekordművelet maradt, nem kapott új riportfolyamatot. |
| Termékstatisztika/ABC, készletstatisztika/hiánylista, partnerek és felhasználók | Nincs meglévő PDF-riport | Nem készült új export; a további riportfejlesztés külön fázis. |

A térkép a meglévő forrásfájlokat és belépési pontokat írja le; nem mindegyik kapott közvetlen módosítást. A `x-report-pdf` a közös előnézet dokumentumspecifikus konfigurációja, nem külön PDF-olvasó.

## Működés

- A raktári fejléc **Leltárív (PDF)** gombja a validált, alkalmazott helyi szűrőket és rendezést használja. A lapméret/oldalszám nem korlátozza az összes szűrt találatot tartalmazó PDF-et. A korábbi admin/manager láthatóság megmaradt.
- A közös natív dialog mellett a háttér inaktív. A bezárás eltávolítja a keretet és időzítőket, visszaállítja a fókuszt és görgetést, nem navigálja el a forráslistát. A dokumentumspecifikus beállítások és a vakleltár védelme megmaradtak.
- Új opció azonnal érvényteleníti a korábbi keretet. A keret létrehozáskor rögzített kérésverziója védi az új előnézetet a késői load/error eseményektől. Az előnézet, külön lap és letöltés közös URL/opcióforrást és a meglévő szerverellenőrzést használja.
- A felső navigáció a szerver által engedélyezett, eredeti linkek stabil sorrendjét tartja. Az el nem férő végük a **Továbbiak** natív popoverbe kerül. Az aktív oldal a kapcsolón és a linken is érzékelhető. A gyorskereső/feladat/fiókműveletek kompakt változata hozzáférhető marad.
- A közös komponens a termék-, készlet-, készletmozgás-, raktári feladat-, átmozgatás/fuvar-, kategória-, raktár-, partner- és felhasználómodulban működik. Az oldalsávos főmenü nem szerveződött át.
- A mérés valós konténerszélességet, gombszélességet és betűmetrikákat használ. A resize/font/pageshow események újramérnek; a mérőelemek megmaradnak a betűméretváltozás észleléséhez. Az eredeti link nem válik jogosulatlanná vagy újonnan jogosulttá a mozgatástól.
- A menü Tab/Shift+Tab, Enter/Space, Escape, külső kattintás és érintés mellett használható. A fókuszált linket átméretezésnél is követi. A natív felső réteg miatt a menüt nem takarja táblázat vagy fejléc.
- JavaScript nélkül, hiányzó natív popover/ResizeObserver API mellett vagy elrendezési kivétel után ugyanazok a linkek natív details elemben maradnak hozzáférhetők.

## Az ellenőrzés közben talált hibák

1. A billentyűzetes fókuszváltás átmenetében az `activeElement` lehet `body`. Ez idő előtt bezárta a Továbbiak menüt. A bezárás most a `focusout.relatedTarget` alapján dönt.
2. Nagy ablakból keskenyre váltáskor a korábbi közvetlen linkek az újramérés előtti képkockában túlnyúlhattak. A közvetlen linkek saját zsugorodó konténere addig helyben vágja a túlnyúlást; a következő mérés a menübe rendezi őket. A popover a konténeren kívüli natív felső rétegben marad.
3. A korábbi böngészős elvárások közül néhány a megszüntetett PDF-fület, a mindig közvetlenül látható mobilfüleket vagy a B szakasz előtti globális leltárfeliratot várta. Ezeket a valódi, jogosultság szerinti és Továbbiakból elérhető célokra igazítottuk; a PDF-adattartalom elvárásai nem gyengültek.
4. A hosszú munkatárslista tesztje más csomagok tesztraktárai mellett tévesen az első listaoldalon kereste saját raktárát. Most annak egyedi nevére szűrve nyitja meg a listát; a 23 fős névsor, 10/10/3 lapozás és magasságkorlát elvárása változatlan. Az új érintéses tesztben a menü által takart oldalcím helyett ténylegesen a menün kívüli területre koppintunk.

## Érintett fájlcsoportok

- Új közös komponensek: `resources/views/components/module-navigation.blade.php`, `resources/js/components/module-navigation.js`; regisztráció: `resources/js/app.js`; stílus: `resources/css/app.css`.
- Modulburkolók: `resources/views/components/{product,stock,movement,category,partner,user,warehouse}-layout.blade.php`, `warehouse-task-tabs.blade.php`, `resources/views/transfers/tabs.blade.php`.
- Felső sáv: `resources/views/layouts/{topbar,quick-search,tasks}.blade.php`, `resources/views/components/topbar-action.blade.php`.
- PDF: `resources/views/components/pdf-preview.blade.php`, `resources/js/components/pdf-preview.js`, `resources/views/warehouses/{show,pdf-preview,inventory-pdf}.blade.php`.
- Új tesztek és segédek: `tests/Feature/NavigationPdfPresentationTest.php`, `tests/Browser/module-navigation-pdf.spec.js`, `module-navigation-helpers.js`, `navigation-pdf-fixture.php`.
- Meglévő tesztek igazítása: `tests/Feature/AppNavigationTest.php`, `tests/Browser/{leadership-catalog,navigation,responsive-topbar,pdf-reports,warehouse-pdf,warehouse-statistics,warehouse-capacity,warehouse-floor-plan,user-module-usability,role-overview}.spec.js`, `tests/Browser/user-module-fixture.php`, izolált MySQL-listázó `tests/Concurrency/listings.php`.
- Dokumentáció: ez a jelentés, `docs/navigacio.md`, `docs/raktarak.md`, `docs/pdf-es-riportok.md`.

Az ág teljes Git-diffje ezen felül a korábbi, megőrzött fejlesztéseket is tartalmazza; azokat nem tekintjük D-módosításnak.

## Ellenőrzési korlátok

A natív PDF-olvasó belső billentyűkezelése és megjelenése böngészőfüggő. Escape az alkalmazás felületéről bezár; a mindig elérhető bezárógomb, külön lap és letöltés biztos tartalék. Az automatizált böngészős ellenőrzés telepített Chrome-on futott; teljes Safari/Firefox és valódi képernyőolvasós audit nem történt. A 9/D.4.9 teljes alkalmazásos záróellenőrzése külön feladat marad. Nem készült átadandó képernyőkép vagy ZIP.

## Végleges teszteredmények

- Érintett Laravel/PDF/jogosultsági csomag: **247 sikeres teszt, 2913 állítás, 0 hiba, 0 kihagyás**. Ide tartozik az új `NavigationPdfPresentationTest`, a közös navigáció és munkaterület, helyi raktári leltár, PDF-beállítások/tördelés/munkalapok, rakodólista, valamint az olvasási/adatvédelmi és hozzáférési regressziók.
- Izolált MySQL-listázási/PDF/jogosultsági regresszió (`php tests/Concurrency/listings.php`): **499 sikeres teszt, 6620 állítás**. A futtató külön, véletlen nevű tesztadatbázisa eltávolítva. Ez nem a teljes alkalmazás üzleti konkurenciacsomagjának futási eredménye.
- Production build (`npm run build`): **sikeres**. `git diff --check`: **sikeres**; a meglévő CRLF/LF figyelmeztetések nem whitespace-hibák.
- Végleges, együttes Playwright-regresszió: **143/143 sikeres teszt, 8,1 perc**, 21 érintett specből, újrapróbálkozás és trace-csomag nélkül. Mind a 23 új eset és az összes érintett korábbi regresszió sikeres. A javítások utáni teljes érintett készlet futott le, nem csak a korábban hibás esetek.

A böngészős hatókör 21 érintett spec: az új modulnavigáció/PDF, raktári leltár és statisztika, általános PDF-riportok, navigáció, alacsony felső sáv, raktári kapacitás/tervrajz/adatlap/munkaterület, olvasási jogosultságok és vezetői katalógus, felhasználói hozzáférések/szerepkörök, mezőválasztók, első képkocka és súgó-életciklus, valamint kategóriastatisztika. Ez célzott, széles regresszió; nem a teljes Playwright-csomag és nem a 9/D.4.9 zárófuttatása.

Az új 23 böngészős eset ellenőrzi a 320, 375, 768, 1024, 1280, 1440, 1920 és 2560 pixeles szélességet; a 320 × 256 pixeles, 24 pixeles betűméretű ablakot; az egy/több/nulla túlcsorduló elemet; fókuszmegőrzést és oldalsávváltást; hosszú nevet és betűmetrikák újramérését; Vissza navigációt; admin/manager/worker hatókört; billentyűzetet és érintést; JavaScript és popover API nélküli tartalékot; PDF-opciókat, vakleltárt, valódi PDF-letöltést, oldal/lapméret/nézet/mező/görgetés megőrzését; leválasztott kereteseményt, ténylegesen késleltetett PDF-választ és jogosultság-visszavonás utáni elutasítást.

A megőrzött ág: `feature/keszlet-elemzes-es-utanpotlas`; a változatlan HEAD: `1d08752f10f8ee5b51af14dcca12325b3d8651d6`. A D szakasz 43 frontend-, Blade-, teszt- és dokumentációs fájlt érint. A kezdeti munkafájlok megmaradtak, az alkalmazás backend-, útvonal-, konfiguráció- és migrációfájljai a D szakasz alatt nem változtak. A korábbi böngészős tesztek újonnan előállított, figyelmen kívül hagyott PNG-fájljai az ellenőrzés után eltávolítva; nincs átadandó képcsomag vagy ZIP.
