# Inventory App – szakdolgozati készletkezelő

Magyar nyelvű Laravel-alkalmazás több raktár készletének, raktári feladatainak és raktárközi fuvarjainak kezelésére. BSc mérnökinformatikus szakdolgozati projekt, fiktív demonstrációs adatokkal. Az aktív szoftverfejlesztés befejeződött; a funkcióbefagyasztás érvényes. A következő munkaszakasz a szakdolgozat dokumentációja és bemutatója.

**Kiadási állapot:** a II. szakaszt és a szakdolgozati kiadásra véglegesítést a felhasználó elfogadta. A v1.0.0 kiadási dokumentáció elkészült; a végső commit, main-merge, push és annotált Git-tag még felhasználói feladat. A korábbi ellenőrzések szerint a PHP/npm biztonsági frissítések, az izolált MySQL-telepítés, a teljes Laravel- és célzott MySQL/Chromium-regresszió sikeresek; a Composer teljes/no-dev és npm audit 0/0/0. Ebben a dokumentációs lezárásban nem futott új teszt vagy audit. [v1.0.0 kiadási megjegyzés](docs/kiadasi-megjegyzesek-v1.0.0.md), [központi terv, v1.16 és Git-lépések](docs/fejlesztesi-terv-es-kontextusatadas.md#1822-iii--v100-kiadási-előkészítés-és-felhasználói-lezárás-v116).

## Fő funkciók

- Termékek, alapértelmezett csomagolások, hierarchikus kategóriák és partnerek.
- Raktárak, vizuális tervrajz, állvány/szint/rekesz hierarchia, súly- és raklapkapacitás.
- Bevételezés, többforrásos kiadás, belső áthelyezés, forrásfoglalás és Smart Picking/Putaway ajánlások.
- Átmozgatási igények, többmegállós fuvarterv, fordított rakodási sorrend, feladás, átvétel és betárolás.
- Készletmutatók, kategória-/termék-/partnerstatisztika, ABC-elemzés, testreszabható PDF-riportok.
- Globális és raktári szerepkörök, fiókbiztonság, TOTP MFA és saját munkamenetek kezelése.

## Környezet és követelmények

Laravel 12, Blade/Alpine.js, Tailwind/Vite, MySQL/MariaDB, Dompdf; Composer és npm lockfájlokkal rögzített függőségek.

- PHP **8.2+**, a lockfájl szerinti kiterjesztésekkel. Ellenőrzött: PHP 8.3.33; PDO MySQL, mbstring, XML/DOM, fileinfo, OpenSSL, ctype, tokenizer szükséges; a PDF-képfeldolgozáshoz GD ajánlott. A `composer check-platform-reqs` a tényleges csomagkövetelményeket ellenőrzi.
- Composer 2; ellenőrzött verzió 2.10.2.
- Node.js **22.12+ vagy 24 LTS** ajánlott. Vite 7 technikai minimuma 20.19 vagy 22.12; Node 18 nem megfelelő. Ellenőrzött: Node 24.21.0 / npm 11.19.0.
- MySQL 8+ vagy MariaDB 10.6+, InnoDB. Az aktuális telepítési próba MySQL-en futott, nem külön MariaDB-próba.
- Laragon/Apache vagy helyi PHP fejlesztői szerver; Apache DocumentRoot: a projekt `public` könyvtára.

A folyamatban lévő feature ág javításai csak a megfelelő commitból vagy main-merge után érhetők el. Az útmutató az ellenőrzött kiadásjelölt forrásra vonatkozik.

## Friss, kizárólag helyi demonstráció telepítése

Új könyvtárat és **új, üres demóadatbázist** használj. A meglévő `inventory-app` adatbázist és `.env` fájlt ne írd felül.

```powershell
git clone https://github.com/Fatrat-0/projekt_inventory_managment.git inventory-app-demo
cd inventory-app-demo
composer install --no-interaction --prefer-dist
npm ci
Copy-Item .env.example .env
```

A MySQL-ben hozz létre például `inventory_app_demo` adatbázist utf8mb4 karakterkészlettel, majd a másolat saját `.env` fájljában töltsd ki a helyi hozzáférést:

```dotenv
APP_NAME="Inventory App Demo"
APP_ENV=local
APP_DEBUG=false
APP_URL=http://127.0.0.1:8000
APP_LOCALE=hu
APP_FALLBACK_LOCALE=hu
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=inventory_app_demo
DB_USERNAME=SAJAT_HELYI_FELHASZNALO
DB_PASSWORD="SAJAT_HELYI_JELSZO"
MAIL_MAILER=log
QUEUE_CONNECTION=sync
```

A két jelszó/felhasználó helyőrző, nem valós környezeti adat. A `DB_URL` maradjon üres, ha külön DB-mezőket használsz. A log mailer nem kézbesít külső levelet: a levelek kizárólag a saját demó `storage/logs` könyvtárában vizsgálhatók; e naplót ne oszd meg nyilvánosan.

```powershell
composer check-platform-reqs
php artisan key:generate --no-interaction
php artisan migrate --no-interaction
php artisan db:seed --no-interaction
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Nyisd meg a http://127.0.0.1:8000 címet. Laragon virtuális host használatakor az APP_URL és a public webroot a saját példányhoz igazodjon. Builddel nincs szükség `npm run dev` vagy queue worker futtatására ebben a sync demómódban. A seederek a fődemó mellett kapacitási, tervrajz-, visszáru-, betárolási és fuvar-előkészítési példákat is adnak. Csak local/testing környezetben futnak.

**Alkalmazáskulcsot csak az új példány üres APP_KEY mezőjéhez generálj.** Meglévő telepítés kulcsának újragenerálása a titkosított MFA-/egyéb adatok olvashatóságát megszüntetheti. A `migrate:fresh` és az automatikus teljes adatbázistörlés nem telepítési lépés.

## Időzónák

Laravel/PHP: UTC; MySQL/MariaDB alkalmazáskapcsolat: mindig +00:00; üzleti/megjelenítési zóna: Europe/Budapest. A DATE mezők önálló naptári dátumok. DB_UTC_READY aktiválási kapcsoló már nincs; egy régi sor figyelmen kívül marad. A globális MySQL- vagy Windows-időzónát nem kell átállítani. A DB_URL/read-write opciók nem írhatják felül a konvenciót. [Részletes időzóna-dokumentáció](docs/9-e-4-3-2-magyarorszagi-idozona-kezelese.md).

## Demófiókok

Az alábbiak nyilvános, kizárólag fiktív helyi bemutatóhoz készült hitelesítők. Külső/éles környezetben nem használhatók.

| Szerepkör | E-mail | Demójelszó |
|---|---|---|
| Adminisztrátor | admin@raktar.hu | admin123 |
| Raktárvezető | manager@raktar.hu | manager123 |
| Raktáros | worker@raktar.hu | worker123 |

Az első bemutatót adminnal érdemes kezdeni. A raktári dolgozók műveleti hozzáférése tagságtól és helyi szerepkörtől függ; a kevesebb elérhető funkció vagy egy tiltott művelet önmagában nem hiba. Az MFA kötelezősége a meglévő policy beállítása; a demóseeder nem állít be telefonos titkot helyetted.

## Rövid bemutatási útmutató (10–15 perc)

1. Lépj be adminnal, mutasd meg a vezérlőpultot, a készletmutatókat és a 7/30/90 napos diagramot.
2. A Termékeknél keresd a `DEMO-SP-001` cikkszámot; mutasd meg a keresést, fejléc szerinti rendezést, csomagolást, táblázat/kártya és mezőválasztó működését.
3. Nyiss kategóriastatisztikát, majd Termékstatisztikát/ABC-elemzést; a nézet és PDF ugyanazt a kiválasztott hatókört kövesse.
4. A Raktárak között nézd meg a **Bemutató raktár – Központi kapacitás** adatait, tárhelyeit és tervrajzát. A készlet és a súly/raklapkorlát külön fogalom.
5. A Készletmozgásoknál nézd meg egy bevételezés/kiadás naplóját. Átmozgatásoknál mutasd meg az igény, fuvar és raktári feladat elkülönítését; a **Bemutató raktár – Fuvar-előkészítés** példái több állapotot szemléltetnek.
6. A Smart Putaway bemutatásához használd a DEMO-SP-001 terméket és a Központi kapacitás raktárat. Egy 100 db-os, 5,5 kg-os, nem raklapos rakomány ajánlása kipróbálható a meglévő betárolási/áthelyezési folyamatban. Ismeretlen méret mellett az ajánlás feltételes lehet; az ajánlás önmagában nem foglalás.
7. Mutass egy készlet-/kategória-/termék-/partner-PDF előnézetet és testreszabást. A letöltött PDF a letöltéskori adatpillanatot mutatja.
8. A saját profilban mutasd meg a munkameneteket és az MFA felületét. Kijelentkezés után dolgozói fiókkal a szerepkörfüggő hozzáférés is bemutatható. MFA beállításakor a demópéldány helyreállító kódjait is biztonságosan kezeld.

A fizikai feladás/átvétel vagy készletművelet tényleges véglegesítése csak az űrlap ellenőrzése és a szükséges üzleti feltételek teljesülése után következzen; a bemutató nem igényli a normál adatbázis módosítását.

## Automatizált ellenőrzések

Tesztekhez elkülönített fejlesztői példány és a szükséges dev-függőségek kellenek; ne futtass teszteket éles konfigurációcache-sel.

```powershell
php vendor/phpunit/phpunit/phpunit --no-progress
node --test tests/JavaScript/*.test.mjs
node tests/Browser/run.mjs --trace=off --retries=0
php tests/Integration/mysql-timezone.php
```

A PHPUnit elsődlegesen memóriabeli SQLite-ot használ, a böngészős futtató saját ideiglenes alkalmazást/adatbázist indít. A MySQL-futtató külön véletlen nevű sémát hoz létre és töröl; ehhez helyi CREATE/DROP DATABASE jogosultság kell. [Konkurenciatesztek](tests/Concurrency) és a pontos történeti/célzott eredmények a központi tervben találhatók. Tesztszám nem százalékos kódlefedettség.

```powershell
composer audit
composer audit --no-dev
npm audit
```

Az npm devDependencies besorolása nem jelenti azt, hogy minden csomag csak fejlesztéskor fut: például az Axios bekerül a böngészős bundle-be. A buildhez a Vite/Tailwind dev-függőségei is szükségesek, ezért a build előtt ne használd az `npm ci --omit=dev` módot.

## Ismert és elfogadott korlátok

- A korábbi teljes Chromium 699/700 eredményét az egyszeri, később nem reprodukált geometriai eltéréssel együtt dokumentáltuk; a fókuszeltérés és további WebKit-próbák korlátai is megmaradnak. Négy natív WebKit-dátumbeviteli eset kihagyott, nem sikeres. Teljes Safari/WebKit-támogatás nincs igazolva.
- A minimális új telepítési próba nem új, teljes készletkönyvelési vagy MFA-regresszió. A korábbi teljes és konkurenciatesztek külön bizonyítékok.
- A PDF-próba a válaszokat és a PDF-formátumot ellenőrzi; valódi nyomtató, natív viewer belseje, teljes segítőtechnológiai és terhelési mátrix nincs igazolva.
- Fizikai 3D/tengelyterheléses kamionoptimalizálás, új admin sessionközpont, vonalkódkezelés, további kiosztás és preferenciák elhalasztott bővítések; nem részei a kiadásnak.
- A Composer strict validálás a két szándékosan rögzített MFA-csomagverzió miatt 1-es kóddal tér vissza; a manifest/lock érvényes és a teljes/no-dev audit 0. PHP 8.2-kompatibilitás a csomagkövetelmények alapján megőrzött, ténylegesen PHP 8.3.33-on ellenőrzött.

## Külső szerver / éles használat

Ez a demóútmutató nem éles üzemeltetési minősítés. Külső telepítés előtt friss függőségi audit, saját titkok és nem demófiókok, HTTPS, debug kikapcsolása, public webroot, megfelelő hozzáférések és mentés szükséges. Friss, nem demonstrációs példányhoz .env.production.example használható; valódi levelezés külön konfigurációt igényel. A `deploy.sh` meglévő segédszkript, nem a helyi demótelepítés része, ebben a körben nem futott és nem kapott új élesítési tanúsítást. Meglévő adatbázison mentés és adatmegőrző migráció szükséges; az APP_KEY maradjon meg. [Hozzáférési útmutató](docs/felhasznaloi-hozzaferes.md).

### Átmozgatási igények bemutatója

A tesztfiókok létrehozása és a migrációk futtatása után a bemutatóhoz külön hozzáadható két raktári tagság.

```bash
php artisan db:seed --class=TransferIntentMembershipDemoSeeder
```

A `worker@raktar.hu` a pécsi telephely igénylője. A `manager@raktar.hu` a budapesti központ felügyelője. A meglévő tagságokat a seeder megtartja.

A bal oldali **Átmozgatások** menüben a raktáros hozzon létre egy Budapest → Pécs igényt. A budapesti felügyelő vagy az adminisztrátor elbírálhatja azt az adatlapon.
