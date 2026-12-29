# Inventory App v1.0.0 – kiadási megjegyzés

**Előkészítés és felhasználói elfogadás: 2026.12.29.** A II. szakaszt a felhasználó lezárta, a szakdolgozati kiadásra történő véglegesítést elfogadta. Az aktív szoftverfejlesztés befejeződött, a funkcióbefagyasztás érvényes. A végső commit, main-merge, push és annotált v1.0.0 Git-tag létrehozása még hátravan; ez nem megtörtént publikálásról szóló közlemény.

## Megvalósított funkciók

- Többfelhasználós, több raktárt kezelő, magyar nyelvű készletnyilvántartás; termékek, csomagolások, hierarchikus kategóriák és partnerek.
- Bevételezés, több forráshelyes kiadás, belső áthelyezés, készletfoglalás, Smart Picking és indokolt Smart Putaway-ajánlások.
- Raktári tervrajz, állvány–szint–rekesz hierarchia, súly- és raklapkapacitás, terhelésellenőrzés.
- Átmozgatási igények, többmegállós fuvarterv, fordított felrakodási sorrend, járműnyilvántartás, feladás, tranzitkészlet, átvétel és betárolás.
- Vezérlőpult, termék- és kategóriaszintű készlethiányok, termék-/partnerstatisztika, ABC-elemzés, testreszabható PDF-riportok és munkalapok.
- Globális és raktári jogosultságok; fiókaktiválás, jelszó-helyreállítás, TOTP MFA és saját munkamenetek kezelése.
- UTC-időbélyegek, UTC-adatbáziskapcsolat és Europe/Budapest üzleti/megjelenítési időzóna.

## Technológia és telepítés

Laravel **12.78**, Symfony **7.4.27**, PHP, Blade/Alpine.js, Tailwind/Vite, MySQL/InnoDB és Dompdf; Composer- és npm-lockfájlokkal rögzített függőségek. A Pint **1.30.7** megőrzi a PHP 8.2-es csomagkövetelményekkel való kompatibilitást.

Ellenőrzött környezet: **PHP 8.3.33, Composer 2.10.2, Node.js 24.21.0, npm 11.19.0**, helyi MySQL. A friss, elkülönített telepítésben a függőségek, migrációk, demonstrációs seederek, production build és demóbelépés sikeresek voltak. Adminnal 18 oldal és 6 PDF-válasz, raktárossal a felhasználókezelés tiltása is ellenőrzött. Ezek a II/II.1 automatizált próbái, nem a III. szakaszban végzett új kézi tesztek.

A pontos telepítési lépések, követelmények és a 10–15 perces bemutató menete a [README-ben](../README.md) szerepelnek. A demót új adatbázisba kell telepíteni; a meglévő adatbázis, alkalmazáskulcs és MFA-adatok megőrzendők. A nyilvános demófiókok kizárólag helyi, fiktív bemutatóhoz valók. A demó levelezése naplóalapú, nem külső levélkézbesítési igazolás.

## Korábbi ellenőrzési eredmények

Az alábbiak a II.1-ben már lefuttatott, dokumentált eredmények. A III. kiadási előkészítésben nem indult új audit, build vagy regresszió.

| Ellenőrzés | Eredmény |
|---|---|
| Teljes Laravel / SQLite | 2000/2000 teszt; 24 496 assertion |
| Célzott MySQL-integráció | 800/800 teszt; 9981 assertion |
| MySQL-konkurencia | 244 készlet/logisztikai, 38 munkamenet- és 9 MFA-próba; mind sikeres |
| Célzott Chromium | 10/10; üzleti folyamatok és három böngésző-időzóna |
| Végleges Pint-csere utáni célzott kör | 25/25 teszt; 81 assertion |
| Composer teljes / no-dev és npm audit | 0 / 0 / 0 találat a II.1 végső ellenőrzésekor |
| Platformellenőrzés és production build | Sikeres |

A teljes üzleti regresszió az első jelölttel, a végleges lockkal azonos futásidejű csomagokon futott. Utána kizárólag a fejlesztői Pint változott 1.33-ról 1.30.7-re; ezt külön telepítés, audit/platform-ellenőrzés és a 25 célzott teszt ellenőrizte. Nem történt új teljes regresszió e csere után. A tesztkészletek átfednek, a tesztszám nem százalékos kódlefedettség. Részletes bizonyítékok: [központi terv, 18.21](fejlesztesi-terv-es-kontextusatadas.md#1821-ii1--php-biztonsági-frissítések-és-kiadási-záróellenőrzés-v115).

## Ismert korlátok és kiadási határ

- A korábbi teljes Chromium-kör 699/700 eredménye és két később nem reprodukált böngészős eltérés megmarad dokumentálva. A WebKit-próbák további korlátai és négy kihagyott natív dátumbeviteli eset miatt teljes Safari/WebKit-támogatás nem igazolt. A későbbi 10/10 célzott Chromium ezt nem írja felül.
- Külön PHP 8.2- és MariaDB-futtatás, teljes valós eszköz-/segítőtechnológiai/nyomtatási mátrix és tartós nagy terhelésű minősítés nem történt.
- A Composer strict validálása két korábbi, pontos MFA-csomagverzió-rögzítési figyelmeztetés miatt 1-es kóddal tér vissza; a manifest/lock érvényes, az auditok tiszták. Az önálló MySQL-futtató TimezoneProbe segédosztályának korábbi PSR-4 figyelmeztetése is megmarad.
- A hiányzó fizikai adatokkal adott betárolási ajánlás feltételes; nem bizonyított térkitöltés. A fuvarterv megállósorrendet kezel, nem 3D- vagy tengelyterheléses rakodásoptimalizáló.
- Az adminisztrátori munkamenetközpont, további vonalkódos folyamatok, preferenciák és egyéb elhalasztott bővítések nem részei a kiadásnak. A teljes backlog megmaradt, ezek nem minősülnek megvalósítottnak.

**Minősítés:** felhasználóilag elfogadott, telepíthető és bemutatható BSc szakdolgozati alkalmazás; nem éles vállalati üzemeltetési tanúsítás. Következő aktív szakasz: **a szakdolgozat dokumentációja és bemutatója**. A végső Git-lépések a [központi terv 18.22 fejezetében](fejlesztesi-terv-es-kontextusatadas.md#1822-iii--v100-kiadási-előkészítés-és-felhasználói-lezárás-v116) találhatók; az annotált tag a végleges main commitra kerül majd.
