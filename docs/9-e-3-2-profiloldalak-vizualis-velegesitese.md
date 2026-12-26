# 9/E.3.2 – Profiloldalak vizuális véglegesítése

## Hatókör és kiindulás

A három önálló profilútvonal és a felső közös modulnavigáció megmaradt. A korábbi `max-w-4xl` keret nagy képernyőn is 896 px-re korlátozta a tartalmat. Az MFA kezelőkártyái nem alkottak egyértelmű vizuális hierarchiát, és a kódszámlálóhoz nem tartozott arányjelző.

A fejlesztés Blade-sablonokat és profilra korlátozott CSS-t érint. Nem változott alkalmazásoldali controller, adatbázis-lekérdezés, modell, hitelesítési szolgáltatás, útvonal, JavaScript-üzleti logika vagy séma. Nincs új függőség. A korábban még nem commitolt fejlesztések megmaradtak; az ág továbbra is `feature/adatvedelmi-es-biztonsagi-velegesites`.

## Közös elrendezés

A `profile-layout` legfeljebb 1440 CSS-pixel széles. Az `.app-page` meglévő vízszintes térközei megmaradnak: asztalon 24, mobilon 16 px. A kártyák belső térköze és távolsága asztalon 24, mobilon 16 px. A profiloldali H1 ugyanahhoz a kerethez igazodik; a bejelentkezési és más elkülönített hitelesítési oldalak kerete változatlan.

A többoszlopos módot névvel ellátott CSS-container query kapcsolja be, legalább 52 rem tényleges belső tartalomszélességnél. Így a nyitott oldalsáv és a nagyobb betűméret is befolyásolja a tördelést. A személyes és jelszóoldal aránya 1,25:1, az MFA két kezelőkártyája azonos szélességű. `minmax(0, …)`, tördelhető szöveg és minimális szélesség helyett szabadon zsugorodó elemek akadályozzák a túlcsordulást.

Az MFA-kártyák azonos sorban egymáshoz nyúlnak; flexoszlopban a művelet `margin-top:auto` igazítást kap. Nincs rögzített kártyamagasság vagy abszolút pozicionálással elrejtett layoutprobléma. Mobilon a kártyák természetes magasságúak és egymás alatt vannak.

### Előtte–utána mérések

Mindhárom útvonalon azonos eredmény, böngészőben mért konténer-border-box szélességek:

| Viewport | Oldalsáv | Elérhető főterület | Korábbi keret | Új keret | Új belső terület |
|---|---|---:|---:|---:|---:|
| 1440 px | nyitott | 1200 px | 896 px | 1200 px | 1152 px |
| 1440 px | összecsukott | 1440 px | 896 px | 1440 px | 1392 px |
| 1920 px | nyitott | 1680 px | 896 px | 1440 px | 1392 px |
| 1920 px | összecsukott | 1920 px | 896 px | 1440 px | 1392 px |

Tíz megmaradt kód mellett az új MFA-kezelőkártyák 1920 px-en 285/285 px magasak; gombjaik alsó éle egyaránt 671 px. 1440 px-en, nyitott oldalsávval 298/298 px, a gombok alsó éle 684/684 px. Ezek tartalomtól függő mérési eredmények, nem CSS-be írt méretek. A figyelmeztetést tartalmazó 1–3 és 0 kódos állapotban a magasság természetesen nő, de az azonos sorba kerülő kártyák és gombok igazítása megmarad. A régi kártyamagasságokra nem készült összehasonlítható numerikus alapmérés.

## Személyes adatok és jelszó

Balra a meglévő profilűrlap, jobbra a saját fiók áttekintése jelenik meg. A monogram Unicode-karakterekből, a mentett név első két szavából készül. A név és jelenlegi e-mail a controller által átadott saját `User` rekordból származik; nem az `old()` mezőértékből. A szerepkör a közös `users.role-badge`/szerepkörreferenciát használja. A fiókállapot `AccountState::label`, az MFA-állapot `MfaState`, az e-mail-hitelesítés `hasVerifiedEmail()` alapján jelenik meg. Függő e-mail-csere a meglévő külön jelzést használja, és nem írja felül a jelenlegi címet. Nincs új profilmező, képkezelés vagy fióktörlési művelet. A végső korrekcióban az inaktiválási tájékoztatás a fiókáttekintő alsó részébe került; a külön teljes szélességű sáv megszűnt.

A jelszóűrlap változatlanul a bal oldalon működik, saját dinamikus követelmény-, erősség- és hibajelzéssel. A jobb oldali statikus útmutató minimuma a közös `PasswordPolicy::MIN` értéke. Egyedi jelszót/jelmondatot és jelszókezelőt ajánl, nem ír elő mesterséges karakterösszetételt vagy időszakos cserét. Az erősségmérőt becslésként írja le. A munkamenetekre vonatkozó szöveg a meglévő visszavonási és újrahitelesítési szabályokat követi.

## MFA-hierarchia és hozzáférhetőség

1. Teljes szélességű állapotkártya: tényleges állapot, folyamatban lévő csere/beállítás, szükség esetén kötelező policy; aktív állapotban a meglévő beállítási időpont és hitelesítési mód.
2. Két igazított kezelőkártya: hitelesítő alkalmazás és helyreállítási kódok.
3. Kompakt helyreállítási tájékoztató.
4. Elkülönített, teljes szélességű veszélyes műveleti sor. Kötelező MFA mellett nincs kikapcsolási gomb.

Inaktív MFA esetén nincsenek üres kezelőkártyák vagy félrevezető kikapcsolási műveletek. A kötelező beállítás továbbra is a meglévő hitelesítési kapun keresztül történik.

A kódkészlet 10 CSS-szegmenssel és szöveges számlálóval jelenik meg. A meglévő controller csak az aktuális MFA-verzió fel nem használt kódjainak darabszámát adja át; a felület nem kér kódértékeket vagy azonosítókat. Nincs polling. A tízes készletméret a jelenlegi szolgáltatás rögzített készletméretéhez igazodik; dinamikus készletméret bevezetésekor ezt a megjelenítő paraméterét is össze kell hangolni.

| Megmaradt kód | Jelzés |
|---:|---|
| 4–10 | zöld szegmensek, tényleges darabszám |
| 1–3 | borostyán szegmensek és szöveges figyelmeztetés |
| 0 | piros üres jelző és egyértelmű figyelmeztetés |

A jelző nem kattintható és nem animált. `role="meter"`, értékhatárok, aktuális szám és magyar `aria-valuetext` teszi értelmezhetővé; a dekoratív szegmensek rejtve vannak a segítő technológiák elől. A szín mellett szöveg is jelzi az állapotot. Címsorok és címkézett szekciók, valódi linkek/gombok, meglévő fókuszkezelés és native dialog maradnak használatban. A közös ikonkomponens új lakat-, telefon- és kulcsikont kapott; a navigációban a személy, lakat és pajzs megkülönbözteti a három oldalt.

## Megőrzött biztonsági invariánsok

A CSRF, jogosultságok, jelszó-/friss kódellenőrzés, kódok egyszeri használata, MFA-verziók, zárolás, kéréskorlátozás, munkamenet-visszavonás, bizonytalan hálózati eredmény kezelése és titkos adatok ürítése változatlan. A megerősítő modalok meglévő űrlapjai és végpontjai megmaradtak. A helyi üzleti adatbázis, a saját MFA, `.env`, `APP_KEY` és Mailpit nem változott.

## Érintett fájlok ebben a szakaszban

Megjelenítés (9):

- `resources/css/app.css`
- `resources/views/components/profile-layout.blade.php`
- `resources/views/components/profile-account-summary.blade.php` (új)
- `resources/views/components/profile-password-guide.blade.php` (új)
- `resources/views/components/mfa-code-stock.blade.php` (új)
- `resources/views/components/icon.blade.php`
- `resources/views/profile/edit.blade.php`
- `resources/views/profile/password.blade.php`
- `resources/views/profile/partials/mfa.blade.php`

Tesztek (4): `tests/Feature/ProfileVisualTest.php` (új), `tests/Browser/profile-layout.spec.js` (új), `tests/Browser/mfa-fixture.php` (csak elkülönített tesztadatok), `tests/Browser/mfa.spec.js` (a tényleges kódfelhasználás és újragenerálás utáni friss jelző ellenőrzése).

Dokumentáció (5): ez a fájl, `9-e-3-1-profilnavigacio-es-mfa-ux.md`, `9-e-3-tobbtenyezos-hitelesites.md`, `9-e-2-3-jelszopolicy-es-fiokbiztonsagi-ux.md`, `navigacio.md`. Összesen 18 fájl; ez nem a korábbi fázisokat is tartalmazó teljes munkakönyvtár fájlszáma.

## Eredeti 9/E.3.2 ellenőrzések

A Laravel-futás izolált SQLite-adatbázist, a böngészős runner saját védett SQLite/runtime környezetet használ. A közös CSS/ikon érintése miatt a hitelesítési és navigációs tesztek mellett a PDF-regresszió is fut. MySQL-konkurenciateszt nem szükséges ehhez a megjelenítési változáshoz: nem módosult adatbázis-lekérdezés, tranzakció, modellprojekció vagy szerveroldali biztonsági szolgáltatás.

| Ellenőrzés | Eredmény |
|---|---|
| Teljes Laravel-csomag | 1756 sikeres teszt, 23 042 assertion; 5:03,636 |
| Új `ProfileVisualTest` célzott futás | 12 sikeres teszt, 104 assertion |
| Profilnavigáció + MFA + profil célzott Laravel | 46 sikeres teszt, 413 assertion |
| Új profil-layout Playwright-spec | 3/3 sikeres, 46,7 s; újrapróbálkozás nélkül |
| Érintett Playwright-regresszió, 26 specifikáció | 199/199 sikeres, 12,2 perc; `--retries=0 --trace=off` |
| Tényleges kódfelhasználás és újragenerálás utáni friss jelző | 2/2 sikeres, 22,0 s; a modal bezárása utáni állapot is ellenőrzött |
| JavaScript-unit | 13/13 sikeres, 0 kihagyott |
| Production build | sikeres, 3,33 s |
| Módosított PHP tesztfájlok `php -l` | mindkettő sikeres |
| `git diff --check` | sikeres, 0 kilépési kód |

A 26 érintett specifikáció a profil/MFA, jelszó, aktiválás és hozzáférés-helyreállítás, session-helyreállítás, navigáció, jogosultsági/felhasználói felületek, valamint a közös, raktári, készlet-, termék-, ABC- és partner-PDF-regressziókat tartalmazza. A teljes alkalmazás összes Playwright-specifikációja nem része ennek a futtatásnak; az alkalmazásszintű zárófuttatás a 9/E.9 feladata. A célzott 2/2 futás a legutóbb kiegészített számlálóellenőrzéseket is tartalmazza; ez nem két további, a 199-től független üzleti teszteset.

A futtatott ellenőrzésekben nem maradt hibás vagy kihagyott eset. A PHP/Laravel és a böngészős futások hibamentes eredménye nem helyettesíti a natív zoom és a segítő technológiák alábbi kézi vizsgálatát.

### Vizuális és reszponzív ellenőrzés

A kiindulási és végleges geometria mindhárom oldalon, 2560, 1920, 1440, 1280, 1024, 768, 390 és 320 CSS-pixelen, mindkét oldalsáv-beállítással mérve lett. Nem jelentkezett vízszintes oldaltúlcsordulás. 768 px-től lefelé a tartalom egyoszlopos; a kisebb szélességeken az oldalsáv meglévő mobilmódja működik.

23 ideiglenes, titkos mezőket kitakaró kép készült kizárólag mesterséges tesztfiókokról. A vizuális felülvizsgálat kiterjedt a személyes adatokra, hosszú névre/e-mailre, nem hitelesített és függő e-mailre, jelszóűrlapra/erősségre/hibára, aktív/inaktív MFA-ra, 10/9/6/4/3/2/1/0 kódra, modalokra, mobilra, összecsukott oldalsávra és a kötelező beállítási kapura. A képek ellenőrzése során a kártyaarányok, hierarchia, gombigazítás, figyelmeztetések és természetes mobilos sorrend megfelelőnek bizonyultak. A képek és a szakasz ideiglenes diagnosztikai állományai a munka végén törölve lettek; nincs végleges képcsomag vagy ZIP.

A 125/150/200%-os CSS `zoom` vizsgálat szimuláció, nem a böngésző natív nagyításának mérése. Csak legalább 320 CSS-pixelnyi effektív szélességen fut. Külön 20 px-es gyökérbetűmérettel is ellenőrzött a tördelés. A natív böngészőzoom és valódi képernyőolvasó bemondása kézi ellenőrzést igényel.

## Helyi kézi próba és következő szakasz

1. Frissítsd a böngészőt a friss builddel, majd nyisd meg a három profilfület. Normál megtekintéshez nem kell módosítani a saját biztonsági beállításokat.
2. Próbáld nyitott/összecsukott oldalsávval és kisebb ablakkal. A H1 és a kártyák azonos kerethez igazodjanak; ne jelenjen meg vízszintes oldalgörgetés.
3. Ellenőrizd a saját mentett nevet, szerepkört, e-mail- és MFA-állapotot. A jelszóoldalon figyeld meg a mezők melletti dinamikus jelzéseket.
4. Nézd meg az aktív MFA kártyáit és a kódkészletet. A veszélyes műveleti sor külön alul legyen. A modalokat Tab/Shift+Tab/Esc segítségével nyisd meg és szakítsd meg; véglegesíteni nem szükséges.
5. A saját böngészőben próbáld ki a natív 125%, 150%, 200% nagyítást és lehetőség szerint a képernyőolvasót. Saját kulcsról, QR-ről vagy kódról ne küldj képet.

A vizuális fejlesztés nem igazol éles üzemre való alkalmasságot. A korábbi Composer/npm auditjelzések nem tekinthetők megoldottnak. Modern, container queryt és native dialogot támogató böngésző szükséges. A felhasználó saját böngészős vizuális elfogadása továbbra is szükséges.

A 9/E.4 számára a közös profilkeret, a három önálló útvonal és a bővíthető navigáció készen áll. Munkamenet-/eszközlista, távoli kiléptetés, eszközfelismerés és új biztonsági adatgyűjtés ebben a szakaszban nem készült. A következő fázis előtt a saját böngészős megjelenítés elfogadása és a jelenlegi változások szokásos felülvizsgálata javasolt; automatikus commit/push/merge nem történt.

## Személyes adatok – utolsó vizuális korrekció

A korábbi teljes szélességű „Fiókkezelés” sáv önálló műveleti területnek látszott, pedig kizárólag tájékoztatást tartalmazott. Ezért megszűnt. A változatlan „A fiók inaktiválását a rendszergazdától kérheted.” szöveg pontosan egyszer, a Fiók áttekintése kártya végén jelenik meg, „Fiók inaktiválása” címmel, közös információs ikonnal és vékony elválasztóval. A rész semleges: nincs piros jelzés, figyelmeztető háttér, gomb, link vagy új végpont.

A személyes adatok gridje külön `profile-personal-columns` jelölést kapott. A már meglévő 52 rem-es container query kétoszlopos módjában kizárólag ez a grid használ `align-items:stretch` igazítást. Így a kártyák teteje és alja is egy vonalban van, az 1,25:1 oszloparány és a 1440 px-es keret változatlan. Egyoszlopos módban megmarad az `align-items:start`, a kártyák saját tartalmuk magasságát követik. Nincs fix magasság, minimumkártyamagasság, térkitöltő vagy a mentési gombot alulra toló elrendezés. A gomb közvetlenül az űrlapmezőket követi.

A fiók-, e-mail- és MFA-állapotok a meglévő MFA-oldallal egyező, visszafogott jelvényeket kaptak. A szövegek továbbra is az `AccountState::label`, `MfaState::label`, illetve `hasVerifiedEmail()` közös forrásait követik. A fiók használhatóságát a közös `AccountState::usable`, az MFA szükségességét/aktivitását a meglévő `MfaState` szabja meg. A használható fiók és a pozitív állapot zöld, az ellenőrzést vagy helyreállítást igénylő állapot borostyán. A kikapcsolt opcionális MFA semleges szürke. A közös globális szerepkörjelző és a függő e-mail-csere megmaradt. Nem módosult szerveroldali állapotértelmezés vagy hozzáférési szabály.

### A kis korrekció érintett fájljai

Összesen 6 meglévő fájl:

- `resources/views/profile/edit.blade.php`
- `resources/views/components/profile-account-summary.blade.php`
- `resources/css/app.css` – egy kizárólag személyes profilgridre ható szabály
- `tests/Feature/ProfileVisualTest.php`
- `tests/Browser/profile-layout.spec.js`
- Ez a dokumentáció.

A Jelszó módosítása és Kétlépcsős hitelesítés oldalak sablonjai, a navigáció, az ikonok, az űrlap mentési folyamata és a 1440 px-es közös keret nem változott ebben a korrekcióban. Nincs migráció, függőség, új API, alkalmazásoldali JavaScript vagy üzleti/biztonsági backendmódosítás.

### Új célzott vizsgálatok

Az új böngészős eset normál, validációs hibás, függő e-mail-cserés és hosszú név/e-mail állapotban vizsgálja a 320, 375, 768, 1024, 1280, 1440 és 1920 px-es szélességeket. Asztalon a valódi oldalsávgombokkal vált állapotot. Az ellenőrzés kártyageometriát, túlcsordulást, természetes mobilos sorrendet, a tájékoztató egyetlen és belső előfordulását, valamint a műveleti elemek hiányát vizsgálja. A próba tényleges profilmentést és a mentett név frissülését is ellenőrzi a tesztfiókon, továbbá a Név → E-mail → Profil mentése billentyűzetes sorrendet. A Laravel-teszt mindhárom szerepkört, a mentett adatokat, az állapotjelzéseket, a nem hitelesített címet és a megőrzött hozzáférési kapukat is lefedi. A profilra be nem léphető állapotok jelvényeit komponensszinten vizsgálja, nem kerüli meg a belépési kapukat.

| Normál állapot | Elrendezés | Profiladatok | Fiók áttekintése |
|---|---|---:|---:|
| 1920 px, mindkét oldalsávállapot | két oszlop | 558 px magas | 558 px magas |
| 1440 px, mindkét oldalsávállapot | két oszlop | 558 px magas | 558 px magas |
| 375 px | egy oszlop | 370 px magas | 542 px magas |
| 320 px | egy oszlop | 370 px magas | 562 px magas |

A magasságok mért, tartalomfüggő eredmények, nem CSS-be rögzített értékek. A vizsgált kombinációkban nem volt vízszintes oldaltúlcsordulás. Nyolc ideiglenes, titkos mezőket kitakaró tesztkép vizuális ellenőrzése is megtörtént a normál, hibás, függő és hosszú állapotok asztali és 375 px-es változatán. A képek és a korrekció ideiglenes diagnosztikai fájljai törölve lettek; nincs végleges képcsomag vagy ZIP.

A meglévő profilteszt ellenőrzi a 125/150/200%-os CSS-nagyítási szimulációt és a 20 px-es gyökérbetűméretet is. Ez nem natív böngészőzoom; annak és a tényleges képernyőolvasó-bemondásnak a helyi kézi vizsgálata továbbra is szükséges.

### Korrekció utáni regresszió

A tesztadatbázisok elkülönített SQLite-adatbázisok, a helyi Laragon üzleti adatbázis és a meglévő saját MFA érintetlen maradt. A közös CSS-fájl módosítása miatt a profil/MFA/navigáció mellett az érintett közös és modulonkénti PDF-előnézetek is szerepelnek a böngészős futásban. A teljes alkalmazás valamennyi Playwright-specifikációja nem része ennek a kis korrekciónak. MySQL-konkurenciateszt nem szükséges, mert nem változott tranzakciós, session-, jogosultsági vagy más backendlogika.

| Korrekció utáni ellenőrzés | Eredmény |
|---|---|
| Teljes Laravel-csomag | 1757 sikeres teszt, 23 079 assertion; 4:55,470 |
| Érintett Playwright-regresszió, 14 specifikáció | 126/126 sikeres, 7,5 perc; újrapróbálkozás és trace nélkül |
| Célzott `ProfileVisualTest` | 13 sikeres teszt, 141 assertion |
| Új személyesadat-elrendezési Playwright-eset | 1/1 sikeres, 7,9 s, újrapróbálkozás nélkül |
| JavaScript-unit | 13/13 sikeres, 0 kihagyott; alkalmazásoldali JS nem változott |
| Production build | sikeres, 3,63 s |
| Módosított PHP tesztfájl `php -l` | sikeres |
| `git diff --check` | sikeres |

A 14 futtatott böngészős specifikáció: `profile-layout`, `mfa`, `navigation`, `password-layout`, `account-security`, `auth-session`, `module-navigation-pdf`, `pdf-preview-layout`, `warehouse-pdf`, `pdf-reports`, `product-analysis-pdf`, `stock-analysis-pdf`, `partner-analysis-pdf`, `form-dialog-ux` (mind `tests/Browser/*.spec.js`). A végső futásban nem maradt sikertelen eset. Az első új komponenspróba tesztadat-előkészítését pontosítani kellett: a DB-alapértékként kapott szerepkört frissített modellen vizsgáljuk. Alkalmazáskódot vagy jogosultsági szabályt emiatt nem változtattunk. Ismert fennmaradó termékhiba az ellenőrzött hatókörben nincs; a natív zoom és a saját böngészős vizuális elfogadás továbbra is kézi feladat.

### Kézi vizuális elfogadás

1. Frissítsd a `/profile` oldalt. A korábbi alsó sáv ne jelenjen meg; az inaktiválási információ kizárólag a jobb oldali kártyában legyen.
2. Asztalon nyisd/csukd az oldalsávot: a kártyák felső és alsó széle igazodjon, a Profil mentése gomb maradjon a mezők után.
3. Keskeny ablakban előbb a Profiladatok, majd a saját tartalmi magasságú Fiók áttekintése kártya jelenjen meg.
4. Ellenőrizd a saját mentett adatokat és az állapotjelzéseket. Opcionálisan kikapcsolt MFA semleges jelzést kapjon. Az inaktiválási tájékoztató ne kínáljon műveletet.
5. Próbáld ki a natív 125/150/200%-os nagyítást és a Tab/Shift+Tab navigációt. A másik két profilfül megjelenése maradjon megfelelő. Ehhez nem kell megváltoztatni a saját jelszót vagy MFA-t.

A vizuális elfogadás után a 9/E.3.2 lezárható. A 9/E.4 funkciói ebben a korrekcióban sem készültek el. Nem történt commit, push, merge vagy ágváltás.
