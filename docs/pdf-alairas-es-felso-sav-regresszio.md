# 9/D.4.8/D.1 – PDF-aláírások és felső sáv

> 2026. december 10-i záróellenőrzés: [9/D.4.9 – integrációs audit](9-d-4-zaroellenorzes.md). A korábbi fázisok mátrixai és futási eredményei történeti bizonyítékok; az aktuális hatókört és korlátokat a zárójelentés rögzíti.

## Igazolt hibaokok

A felső sáv 1920 pixeles Raktárlista oldalán a keresőgomb tényleges szélessége **44 px**, `flex-shrink` értéke **0** volt. A felirat és gyorsbillentyű látható maradt: a gomb jobb széle 1681,83 px, a feliraté 1756,83 px, a gyorsbillentyűé 1818,42 px volt. A feladatgomb már 1685,83 px-nél kezdődött. Ez tényleges belső túlfutás és átfedés volt, miközben az oldal teljes szélessége továbbra is 1920 px maradt.

A közös alapméretezésben a `:is()` választó a legspecifikusabb ág, a `[data-account-menu] > summary` erősségét minden felsorolt elemre átvitte. Az alap 44 pixeles szabály specifikussága `(0,2,1)`, a széles keresőgombé `(0,2,0)` volt. Így a méret nem váltott át, a felirat viszont igen. A flexbox nem zsugorította össze a helyesen méretezett gombot: eleve a hibásan felülmaradó 44 pixeles szélességet kapta.

Az alapcsoport most `:where()` választót használ. A kereső szélessége, belső térköze, igazítása, háttere és két szöveges eleme ugyanazon, a fejléc saját konténerén értékelt **62 rem** feltételhez tartozik. A keresőből kikerültek a külön viewport-alapú `lg:` méretezési és vizuális szabályok. A teljes szélesség **16 rem**: alap betűmérettel 256 px, 24 pixeles gyökérbetűmérettel 384 px. A valódi kompakt gomb 44 px, felirata és billentyűjelzése `display:none`; akadálymentes neve megmarad. A többi felső vezérlő és a dinamikus Továbbiak algoritmusa nem épült újra.

A PDF-ekben több aláírás-megoldás maradt: a raktári leltár és rakodólista automatikus szélességű divjének felső szegélye kitöltötte a cellát; más dokumentumok aláhúzás-karaktereket használtak. A közös és helyi `.signatures` szabályok eltérő térközöket is adtak. Ezek helyett minden érintett dokumentum a közös `pdf.signatures` résznézetet és közös stílust használja.

## Végleges aláírásméretek és renderelés

| Tulajdonság | Megvalósítás / tényleges mérés |
| --- | --- |
| Normál vonalszélesség | 65 mm, álló és fekvő A4-en egyaránt; PDF-vektorokból mérve 65,000 mm |
| Vonalvastagság | 0,5 pt |
| Felirat látható szövegének távolsága | 2,861 mm a vizsgált termék-/raktári leltár, rakodólista és kitárolási munkalap mindkét tájolásában |
| Előző tartalomdoboz és vonal | 13 mm; az előző táblázat vagy megjegyzési terület saját belső térköze megmarad |
| Vízszintes igazítás | A vonal és a saját felirata is a cella közepén |
| Több aláírás | Egyenlő szélességű cellák, oldalanként 3 mm belső távolsággal |
| Szűk hely | `max-width:100%`; a három aláírásos, álló örökölt szállítólevélen 58,709 mm-es vonalak |
| Oldaltörés | A teljes aláírástábla és az egyes blokkok együtt tartva; nincs külön oldalra szakadt vonal/felirat vagy üres záróoldal a vizsgált esetekben |

A Dompdf fontmetrikája a CSS-doboz teteje és a látható betűk között saját térközt ad. Ezért a felirat CSS-margója **1 mm**, amely a kész PDF-ben mért **2,86 mm** látható távolságot eredményezi. A CSS-margót nem tekintettük automatikusan a festett szöveg távolságának.

Az elrendezés táblázatra, fizikai mértékegységekre, automatikus margóra és Dompdf által támogatott szélességkorlátra épül. Nincs PDF-en belüli flex/grid, új olvasó vagy generátor. A kapcsolók, alapértékek, feliratok és üzleti jelentések megmaradtak, beleértve a régi szállítólevél három aláíróját és raktári megjegyzéseit. Más tartalmi vagy tipográfiai rész nem kapott újratervezést.

## Mi hiányzott a korábbi tesztekből?

- A látható gomb és az oldal vízszintes túlcsordulásának ellenőrzése nem bizonyította, hogy a gomb felirata saját kattintható területén belül marad. Az átfedő szöveg a viewporton belül volt.
- A közös menü helyes működése nem igazolta a jobb oldali kereső méretének és feliratainak azonos kompakt feltételét.
- A PDF szöveges tartalma és az aláírás-felirat jelenléte nem mérte a tényleges vonalhosszt, vastagságot és felirat-igazítást.

Az új böngészős tesztek a keresőikon, felirat, billentyűjelzés, keresőgomb, feladatgomb, jelvényszám és fiókmenü téglalapjait hasonlítják össze. Ellenőrzik a kompakt állapotból visszatérést és a rAF-fel mintavett első festési/átméretezési képkockákat is. A minta 320, 375, 768, 1024, 1280, 1440, 1920 és 2560 px; 16 és 24 px betűméret; külön 320 × 256 px; nyitott és rejtett oldalsáv; rövid/hosszú név; admin/manager/worker; Raktárlista és Raktári áttekintés; frissítés és Vissza–Előre navigáció. A jelvény 1, 99 és 99+ értéke is külön ellenőrzést kapott.

A Laravel-tesztek a valódi Dompdf festési menetében, PDF-pontokban mérik az aláírásokat, nem böngészős HTML-geometriából következtetnek. A 12 új paraméterezett eset álló/fekvő, egy/két/három aláírós, egyoldalas és oldaltörés-közeli elrendezést vizsgál. A meglévő PDF-nyomtatási mátrix is megkapta ezt az ellenőrzést. A termékleltár, helyi leltár, rakodólista és kitárolási munkalap mindkét tájolásban, ki- és bekapcsolt aláírásokkal is tényleges PDF-kérésen futott át.

Az izolált HTTP-próbák **62 PDF-változatot** állítottak elő ideiglenesen. Ebből **17 dokumentum** aláírásait a környezetben már rendelkezésre álló pdfplumber a kész PDF-vektorok és szövegkoordináták alapján is ellenőrizte. Kilenc végleges oldalnézet Poppler-renderelését vizuálisan átnéztük: a négy fő dokumentum mindkét tájolását és a három aláírásos szállítólevelet. A termékleltár álló 7 és fekvő 8 oldalas volt; az aláírás kapcsolása egyiknél sem növelte az oldalszámot. Nem állítjuk, hogy a teljes 62 dokumentum minden oldalát egyenként vizuálisan átnéztük.

## Érintett fájlok

- Felső sáv: `resources/css/app.css`, `resources/views/layouts/quick-search.blade.php`.
- Közös PDF: `resources/views/pdf/signatures.blade.php`, `resources/views/pdf/shared-style.blade.php`.
- A helyi aláírások kivezetése: `resources/views/pdf/inventory.blade.php`, `warehouse-inventory.blade.php`, `loading-plan.blade.php`, `movements.blade.php`, `transfer.blade.php`.
- Új tesztek: `tests/Feature/PdfSignatureLayoutTest.php`, `tests/Support/ChecksPdfSignatureGeometry.php`, `tests/Browser/topbar-geometry.spec.js`, `tests/Browser/topbar-geometry-fixture.php`.
- Tesztbővítés: `tests/Feature/PdfPrintLayoutTest.php`, `tests/Concurrency/listings.php`.
- Dokumentáció: ez a jelentés, `docs/navigacio.md`, `docs/pdf-es-riportok.md`.

A felső sáv más komponenseit és a `module-navigation.js` működését megvizsgáltuk, de nem igényeltek módosítást. Nincs backend-, útvonal-, jogosultsági, készletkezelési, konfigurációs, migrációs vagy függőségi változtatás. A korábbi módosítások megmaradtak.

## Végleges ellenőrzések

- Laravel: **259 sikeres teszt, 4270 állítás**, nulla hiba és kihagyás.
- Izolált MySQL: **511 sikeres teszt, 7977 állítás**; az ideiglenes tesztadatbázis eltávolítva.
- Playwright: **152/152 sikeres**, 22 érintett specből, 8,7 perc alatt, újrapróbálkozás és trace-csomag nélkül. A kilenc új felsősáv-teszt és a D szakasz teljes érintett böngészős regressziója együtt futott le.
- Production build és `git diff --check`: **sikeres**.

Az érintett böngészős csomag a D szakasz 21 specjét és az új geometriai specet futtatja együtt; nem a teljes alkalmazásos 9/D.4.9 zárófuttatás. A futás Chrome-on történik. Más böngészők és valódi képernyőolvasók teljes ellenőrzése nem része ennek a feladatnak. Az örökölt egyedi szállítólevél korábbi, a betűkészlet által nem támogatott emoji-piktogramjai változatlanok; az aláírások átalakítása ezeket nem érinti.

Az ideiglenes 62 PDF és 9 renderkép, valamint a korábbi böngészős tesztek 5 új PNG-je eltávolítva. Nem készült átadandó képcsomag, ZIP, új riport vagy új funkció. Nem indult el a 9/D.4.9 szakasz. A 18 D.1-munkafájl mellett az összes korábbi módosítás megmaradt. Az ág `feature/keszlet-elemzes-es-utanpotlas`, a HEAD változatlanul `1d08752f10f8ee5b51af14dcca12325b3d8651d6`; commit, push, merge és ágváltás nem történt.
