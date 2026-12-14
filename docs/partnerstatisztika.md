# Partnerstatisztika – 9/D.3

> 9/D.4.8/B: az alábbi korábbi fejlesztési beszámolók szerepkörös állításai történeti állapotot rögzítenek. A készletfogalmak és könyvelési szabályok változatlanok. A jelenlegi rekord- és mezőhatókör elsődleges leírása az [olvasási jogosultságok dokumentációja](jogosultsagi-rendszer-olvasasi-jogok.md).


## Felmérés és megőrzött működés

A `Partner` partnertörzs neve/típusa közös készletkezelői adat; típusai: `customer` (vevő), `supplier` (beszállító), `both` (mindkettő). Az `archived_at` külön, kézzel állított állapot, nem a forgalom hiányából számolt minősítés. A `Partner::supportsMovement()` az új kézi könyveléshez aktív, megfelelő típusú partnert követel, de az elemzés nem írja át vele a múltat.

A kapcsolódó `inventory_movements.partner_id` idegen kulcsa törlést tiltó, a `partner_name` rögzítéskori névpillanatkép. A `PartnerController::destroy()` kapcsolt mozgásnál archiválást kér; az archiválás/visszaállítás és a `PartnerDuplicateCheck` megerősítést, valamint a `MasterDataEditor` konkurens szerkesztési védelmét megőriztük. A partnerlista keresése, kontakt-/típus-/állapotszűrése, rendezése és írási folyamatai változatlanok.

Önálló, csak olvasható partneradatlap nem volt: a meglévő szerkesztési űrlap tartalmazta a közvetlen mozgásnapló-hivatkozásokat. Nem készült második szerkesztő, CRM vagy párhuzamos mozgásnapló. Ugyanez az űrlap kapott partnerre szűrt statisztikai linket, a meglévő hozzáférések megtartásával.

## Navigáció és hatókör

A közös `partner-layout` felső menüje pontosan két nézetet kínál: Partnerlista és Statisztika (`GET /partners/statistics`). Létrehozáskor/szerkesztéskor a lista aktív. Az új oldalról a `PartnerListContext` titkosított listakontextusával térünk vissza, megtartva a keresést, összetett szűrést, kétszintű rendezést és lapozást. A nézet- és oszloppreferencia fiókonkénti meglévő tárolása megmarad. A statisztika külön `partner-analysis` preferenciakulcsot használ, nem írja át a Partnerlista mezőit.

A statisztika ugyanazt a `StockAnalysisScope` jogosultsági határt használja, mint a korábbi új készletelemzések: adminisztrátor minden raktár, más készletkezelő csak a raktári tagságok `request` képességével elérhető raktár. Tagság nélkül közös partnertörzs továbbra is látható, az új raktári elemzés és annak keresője 403. Jogosulatlan raktár/termék manipulált azonosítója sem bővíti a hatókört. A közös katalógusban létező partner kiválasztható, de idegen raktári forgalmát nem kapjuk meg.

A felső szűrők: raktár, jelenlegi partnertípus, kereshető konkrét partner, Budapest szerinti kezdő-/zárónap, jelenlegi kategóriaág és termék/SKU. A konkrét termék jogosultságát a közös hatókör ellenőrzi; kategóriánál a jelenlegi termékbesorolás és leszármazottak érvényesek, nem feltételezett történeti kategória. Az időszak az utolsó 30 naptári nap (mai napot beleértve), legfeljebb 3660 nap. Kezdőnap 00:00-tól a zárónap utáni 00:00-ig, UTC összehasonlítással; a 23/25 órás napokat kezeli. A kiválasztott hatókör szövegesen is látható.

A felső típusválasztó három egymást kizáró csoportot használ: csak vevő, csak beszállító, vevő és beszállító. Nem az új könyvelésre való alkalmasságot vizsgálja. Alapértelmezésben nincs típusszűrés, ezért a típusát később módosító partner igazolt régi mozgása megmarad a megfelelő irány rangsorában. Tudatosan kiválasztott aktuális típusszűrő a megadott jelenlegi partnercsoportra szűkít.

## Pontos mutatók

- **Nyilvántartott partnerek:** a közös, látható partnertörzs felső partner-/típusszűrő szerinti egyedi azonosítói, archiváltakkal együtt. Nem szűkül raktárra, dátumra vagy termékre. A két szerepű partner egyszer szerepel.
- **Forgalommal rendelkező partnerek:** ebből azok, amelyekhez legalább egy releváns, a kiválasztott időszakban/raktárkörben/termékkörben könyvelt sor tartozik.
- **Külső bevételezés/kiadás:** a partnerhez rendelt, valódi normál külső könyvelés darabszámának összege. Nem pénzérték, rendelés vagy igazolt értékesítés.
- **Bejövő/kimenő visszáru:** külön összeg, a ténylegesen könyvelt részleges mennyiségekkel. Nem nettósítjuk a normál forgalmat.
- **Könyvelési sorok:** a releváns sorok száma, nem ügyletek, fuvarok vagy rendelések száma.
- **Termékfajták:** ugyanazon partner releváns soraiban előforduló különböző termékazonosítók száma (`COUNT(DISTINCT product_id)`).
- **Utolsó mozgás:** a kijelölt időszakban és raktári/termékhatókörben látható legutolsó releváns sor UTC-ideje, Budapest szerint megjelenítve. Hiánya szöveges „Nincs mozgás az időszakban”, nem kitalált időpont.

A mozgás nélküliség csak a jelzett hatókörre vonatkozik. Nem nevezzük a partnert automatikusan inaktívnak, nem minősítjük és nem pontozzuk. A törzsadatmegoszlás gyűrűje és jelmagyarázata a partner-/típusszűrő szerinti partnertörzsre vonatkozik, nem raktári forgalomra; a három csoport nem fedi egymást. Üres törzskörnél nincs hamis gyűrű.

## Könyvelési forrás és partnerkapcsolat

A `MovementFlow::sql()` az eddigi Termékstatisztika besorolásának közös, változatlan CASE-kifejezése. Prioritás: selejtezési hivatkozás, visszáru-hivatkozás, belső feladás, belső átvétel, majd normál külső irány. A `ProductAnalytics` most ezt a közös kifejezést használja, régi átmozgatási kezelése változatlan. A Partnerstatisztika csak a négy külső/visszárus sorozatot veszi át. Belső tárhelymozgatás, régi/új raktárközi mozgatás, fuvarterv, picking, foglalás, selejtezés és minősítési felszabadítás nem partnerforgalom.

A `MovementFlow::partnerSql()` elsődlegesen a könyvelt sor közvetlen `partner_id` értékét használja. Az `InventoryService::recordReturn()` jelenleg ezt átveszi az eredeti könyvelésből, archiválás vagy típusváltozás után is. Régi, közvetlen azonosítót nélkülöző visszárusornál csak a strukturált `return_of_id` alapján öröklünk: az eredeti sor ugyanaz a termék és raktár, ellentétes irány, és eredeti, visszáru-/selejt-/fuvarhivatkozás nélküli kézi mozgás. Eltérő vagy hiányzó eredetinél nincs találgatás. Név, `partner_name`, megjegyzés vagy referencia nem hoz létre partnerkapcsolatot. Csoportosítás mindig partnerazonosító, nem név szerint történik; átnevezés nem bontja szét a partnert.

A partner nélküli, egyébként látható releváns sorok saját összesítést kapnak, fiktív partner és rangsorhely nélkül. Nincsenek benne a partnerforgalmi görbében és partneres fő mennyiségekben. Felső konkrét partner-/típusszűrő mellett a partner nélküli összesítés nem alkalmazható; ezt magyarázat jelzi, nem félrevezető nulla. Alsó részletes listaszűrés ezt sem számítja újra.

## Diagramok, rangsorok és részletes lista

Mindkét rangsor legfeljebb tíz, szigorúan pozitív normál külső mennyiségű partnert mutat. Visszáru nem növeli, nulla sorokkal nem töltjük fel, holtversenyben azonosító stabilizál. A rangsor neve a mozgásirányra utal, nem a jelenlegi partnertípusra. A partnerre lefúrás megőrzi a raktárt, időszakot és termékkört; a teljes listára ugrás megfelelő mennyiségi rendezést állít be.

A 9/D.2.1 csoportosított SVG-oszlopdiagramja és közös `analysis-chart` adaptere paraméterezve újrahasznosul. Nincs új könyvtár. A négy sorozat külön kapcsolható, kezdetben külső bevétel/kiadás látható. Ugyanaz a napi (62 napig), heti (366 napig), majd havi bontás érvényes, teljes időtengellyel és mozgás nélküli időegységekkel. A közös skála egész darabszámú osztásokat használ (`ceil(max/4)`, legalább 1-es lépés); ez a termékforgalmi diagramon is megszünteti a tört darabszámú tengelyjelölést. A pontos adatok hoverrel, fókuszból, nyílbillentyűvel, érintéssel és kibontható teljes adattáblában érhetők el. Hosszabb/keskeny nézetben a diagram saját tartománya görgethető.

A részletes lista külön partnernév-keresést, aktuális típusszűrést és időszaki forgalommal/forgalom nélkül szűrőt használ. Ezek, a kétszintű rendezés, lapozás és mezőválasztás nem módosítják a felső elemzés eredményeit. Táblázat/kártya, fiókonkénti külön preferencia, szöveges súgó és pontos darabszám-formázás működik. Szükségtelen kapcsolattartói nevet/e-mailt/telefont nem jelenítünk meg a statisztikában vagy a kereső API-jában.

## Lefúrás a meglévő mozgásnaplóba

A külön bekapcsolható „Kapcsolódó napló” mező a meglévő `movements.index` nézetre vezet, `partner_analysis=1` jelöléssel, megőrzött partner-, raktár-, kategória-, termék- és dátumszűrőkkel. Nem jött létre második mozgásnapló.

Ebben a jelölt nézetben a `MovementListing` már a konstruktorban ellenőrzi a közös raktári elemzési hatókört (a keresőjavaslat-ág előtt is), majd a négy releváns mozgásfajtát használja, visszárunál a fenti partnerörökléssel és Budapest szerinti UTC-időhatárokkal. A szűkített mód látható szöveges jelzést kap. A kategória külön aktív szűrőjelzés és rejtett űrlapmező, a jelölés a napló részleteiből történő visszatéréskor a `MovementListContext` része.

A szokásos mozgásnapló korábbi hozzáférési és dátumszűrési jelentése megmarad. Az új mód nem ad szerkesztési, visszáru- vagy készletkönyvelési jogot; a céloldalak meglévő írási jogosultságai változatlanok.

## Lekérdezések és korlátok

A `PartnerAnalytics` raktár- és időhatárral szűrt forrásból csoportosított SQL-összesítést készít. A partnerkapcsolat egy skalár, legfeljebb egy eredeti sort kereső alkérdezés, ezért nem sokszorozza meg a mennyiségeket. A katalógus és a partnerenkénti aggregáció nem partnerenként kérdezget mozgásokat. Az időtengelyhez a szerver kurzorral olvassa a már szűrt időszakot, nyers mozgásokat nem küld a böngészőbe. A teljes kapcsolódó elemzés `InventoryReadSnapshot` ismételhető olvasási pillanatképből származik, írás nélkül.

A regresszió 120 további partner és 120 további (egyenként 2 147 483 647 db-os) mozgás mellett változatlan oldalszintű lekérdezésszámot követel; a 257 698 037 640 db összeg és azonos mennyiségek stabil sorrendje is ellenőrzött. Ez nem éles terheléses garancia: a teljes partnertörzs és csoportosított eredmény szervermemóriát, a hosszú időszak sok mozgása időt igényel. Nincs új index/migráció, függőség, gyorsítótárazás vagy párhuzamos készletnyilvántartás.

A jelenlegi partnernév/típus és termékkategória jelenlegi törzsadat. Nem áll rendelkezésre teljes történeti típus-/kategória-pillanatkép. Történeti pénzérték, árbevétel, rendelési átfutás vagy partnermegbízhatóság nem igazolható ezekből az adatokból, ezért nem számítjuk.

## Helyi adatok írásvédett ellenőrzése

2026. december 2., külön helyi MySQL `REPEATABLE READ` + `READ ONLY` tranzakcióban, végén visszagörgetve, adminisztrátori teljes raktárkörben. Vizsgált időszak: **2026. november 3. – december 2.**

| Mutató | Megfigyelt érték |
|---|---:|
| Nyilvántartott partnerek | 13 |
| Csak vevő / csak beszállító / mindkettő | 6 / 6 / 1 |
| Archivált partner | 0 |
| Időszaki partnerforgalommal rendelkezik | 5 |
| Partneres külső bevételezés | 44 db |
| Partneres külső kiadás | 7 db |
| Partneres bejövő visszáru | 5 db |
| Partneres kimenő visszáru | 3 db |
| Partnerhez nem rendelt releváns sor | 13 |
| Nem rendelt külső bevételezés / kiadás | 2482 / 78 db |
| Nem rendelt bejövő / kimenő visszáru | 68 / 0 db |

Ezek olvasáskor számolt megfigyelések, nem alkalmazásba égetett referenciaértékek. A kapcsolattartói adatokat nem exportáltuk. A helyi adatbázison nem futott seed, migráció, visszaállítás vagy teszt; az olvasási segédprogramot eltávolítjuk a lezáráskor.

## Érintett fájlok

- Új: `app/Queries/PartnerAnalytics.php`, `app/Http/Controllers/PartnerAnalysisController.php`, `app/Support/MovementFlow.php`.
- Új: `resources/views/components/partner-layout.blade.php`, `resources/views/partners/{statistics,statistics-filters,statistics-details,statistics-field}.blade.php`.
- Közös olvasás/navigáció: `app/Queries/{ProductAnalytics,MovementListing}.php`, `app/Support/{ProductAnalysisPresentation,MovementListContext,AppNavigation,InventoryHelp,ListingColumns}.php`, `routes/web.php`.
- Meglévő nézetek: `resources/views/partners/{index,form}.blade.php`, `resources/views/movements/index.blade.php`.
- Közös diagram/kereső: `resources/views/products/{flow-chart,chart-tooltip}.blade.php`, `resources/js/components/{analysis-chart,stock-analysis-filters}.js`.
- Tesztek: `tests/Feature/{PartnerAnalysisTest,AppNavigationTest}.php`, `tests/Browser/{partner-analysis,compact-layout}.spec.js`, `tests/Browser/partner-analysis-fixture.php`, `tests/Concurrency/listings.php`.
- Dokumentáció: ez a fájl, `docs/partnerek.md`, a termékelemzési PDF-feljegyzés.

## Feltárt és javított részletek

- A régi mozgásnapló UTC-napjai és közvetlen partnerazonosítós keresése nem fedte volna pontosan a Budapest-időszakot és az eredeti mozgásból igazolt régi visszárukört. A jelölt, szűkített olvasási mód egységesíti a lefúrást, a normál nézet átírása nélkül.
- SQLite-ban egy számított `COALESCE` kifejezés és szövegként kötött partnerazonosító nem egyezett meg; a jelölt naplószűrés egész azonosítót köt. A MySQL-regresszió ugyanezt ellenőrzi.
- A közös forgalmi diagram egész darabszámú tengelylépést kapott, nem tört darabszámokat.
- A fuvaros kizárás integrációs tesztje valódi feladást és részátvételt hajt végre az izolált tesztadatbázison; a védett fuvaros könyvelési sorokat nem írja felül és nem töri meg az immutabilitást.

## 9/D.5 feljegyzés

Partnerforgalmi riport indokolt lehet a raktár/időszak/partner/típus/termékhatókör, négy forgalmi mennyiség, könyvelési sor-/termékfajtaszám és utolsó látható időpont feltüntetésével. A partner nélküli összesítés külön szerepeljen, a típusmegoszlás törzsadat-hatókörét jelezni kell. Az export ugyanazt a raktári jogosultságot és név szerinti adatminimalizálást használja. Teljes partnernévjegyzék/contact-export és pénzügyi riport nem indokolt. Ebben a fázisban nem készült új PDF.

A végső vizuális ellenőrzésben a termék-ABC tengelyfeliratainak arányos méretét és a tooltip kumulált/egyedi pénzértékének egyértelmű feliratát is felül kell vizsgálni. A közös egész darabszámú forgalmi tengelyt most javítottuk. A teljes alkalmazásszintű zárófuttatás továbbra is 9/D.5.

## Végleges ellenőrzés

- Célzott Laravel-regresszió: **230 sikeres teszt, 2026 állítás** (16,23 s). Az új partnerstatisztikai kilenc eset mellett a korábbi partnerkezelés/duplikáció/archiválás/kontaktadatok, mozgáslista és közös termékdiagramok/Blade-mezők/navigáció ellenőrzése is sikeres.
- Kapcsolódó teljes célzott Playwright-futás: **89/89 sikeres** (4,9 perc), 0 kihagyás és 0 újrapróbálkozás. Új navigáció és listakontextus, saját/idegen raktár, pontos partneres/visszárus/partner nélküli mennyiségek, személyes adatok kihagyása, lassú keresőválasz eldobása, mezőválasztók, négy kapcsolható sorozat, egész darabszámú tengely, billentyűzet és érintés, 320/375/768/1024/1440/1920/2048 px, nagy szöveg és hosszú név, valamint a korábbi partner-/mozgás-/termék-/készletfelületek is ellenőrzöttek.
- Izolált MySQL-listaregresszió: **341 sikeres teszt, 3462 állítás** (1:55,872), saját tesztadatbázisa eltávolítva.
- Production build sikeres (1,78 s), `git diff --check` sikeres.
- A teljes alkalmazáscsomagot nem futtattuk: az továbbra is 9/D.5. Üzleti/tranzakciós szolgáltatás és készletkönyvelési szabály nem változott, ezért új konkurenciateszt nem indokolt; a valódi feladás/részátvétel integrációs regressziója sikeres.
- A helyi üzleti adatbázisba írás nem történt. Nincs commit/push/merge/ágváltás. A korábbi módosítások megmaradtak. A saját ideiglenes tesztképek és a helyi olvasási segédprogram eltávolítva; nincs átadandó képcsomag vagy ZIP.

## 9/D.4 – Lefedettség és szerkesztési lap egységesítése

A partner nélküli blokkban irányonként pontos mennyiségi lefedettség szerepel, nulla nevezőnél nem alkalmazható állapottal, partner-/típusszűrő mellett teljes arány nélkül. A típusszeletek színes jelmagyarázatot kaptak, azonos nevű partnereket stabil azonosító különböztet meg kontaktadat nélkül. A partner szerkesztési lap számlálói és linkjei most ugyanazt a jogosult raktárkörű partnerstatisztikai naplómódot használják; a korábbi globális widget helyett a közös partnertörzs-jog nem ad automatikusan raktári összesítést. A normál mozgásnapló globális szabálya, az opcionális partnerkapcsolat és az üzleti könyvelés megmaradt. A részleteket és ellenőrzéseket a [9/D.4 dokumentum](hozzaferesi-attekintes.md) tartalmazza.

## Aktuális adathatókör – 9/D.4.8/B

A korábbi fejlesztési beszámolók szerepkör- és tesztadatai a készítéskori állapotot mutatják. A jelenlegi olvasási szabályok elsődleges leírása az [olvasási jogosultságok](jogosultsagi-rendszer-olvasasi-jogok.md). Worker számára nincs ár, érték vagy ABC. A közös operatív listák helyi tagságra, a részletes termék-/kategóriaelemzések worker esetén helyi supervise raktárakra szűrtek. A manager külön hálózati összesítést választhat, idegen raktári lefúrás nélkül. Partnerforgalom csak admin vagy helyi tagsággal rendelkező manager számára érhető el. A meglévő PDF ugyanazt a rekord- és mezőhatókört követi, mint a képernyő. A mennyiségi és könyvelési igazságforrások nem változtak.


## 9/D.5.3 – Partnerstatisztika PDF

A Statisztika fejlécéből testreszabható partnerforgalmi PDF nyitható (`reports.partner-statistics`). Közös adatolvasó: PartnerAnalysisController::analysisData, változatlan PartnerAnalytics/MovementFlow szabályok és InventoryReadSnapshot. Kizárólag admin és helyi jogosult manager; workernek és hálózati partnerforgalomra nincs exportjog. Nincs kontaktcímtár vagy pénzügyi érték az exportban. [Tartalom, függőségek, jogosultság, mérés és tényleges teszteredmények](partnerstatisztika-pdf.md).
