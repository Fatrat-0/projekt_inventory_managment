# Raktárvezetői jogosultságok és közös katalógus – 9/D.4.8/C

> 2026. december 10-i záróellenőrzés: [9/D.4.9 – integrációs audit](9-d-4-zaroellenorzes.md). A korábbi fázisok mátrixai és futási eredményei történeti bizonyítékok; az aktuális hatókört és korlátokat a zárójelentés rögzíti.

Dátum: 2026. december 6. Ág: `feature/keszlet-elemzes-es-utanpotlas`. Kiinduló HEAD: `1d08752f10f8ee5b51af14dcca12325b3d8651d6`.

A korábbi, nem commitolt A és B módosítások megmaradtak. Nem történt commit, push, merge, ágváltás, új függőség, szerepkör, migráció vagy konfigurációváltozás. A helyi Laragon üzleti adatbázisa nem kapott írást, seedet vagy resetet. A tesztadatok memóriabeli SQLite-ban, saját ideiglenes böngészős SQLite-ban, illetve véletlen nevű, a futtató által létrehozott és törölt MySQL-adatbázisokban készülnek.

## D7 – Globális járműtörzs, helyi fuvarjogok

Az admin és manager tagság nélkül is olvashatja, létrehozhatja, szerkesztheti, aktiválhatja és inaktiválhatja a közös flottát. A `BusinessReadAccess::fleet()` elkülöníti ezt a fuvarterv megtekintésétől. A worker továbbra is helyi pick képességgel olvashat aktív járműveket; írásra supervisor szerepkörrel sem jogosult. A manager tagság nélkül nem kap fuvartervezési, készletfoglalási, kitárolási vagy feladási jogot.

A `VehicleController::relatedShipments()` a változatlan `ShipmentPolicy::visiblePlans()` szűrését használja, ezért a lista, darabszám és hivatkozás sem ad idegen fuvarrészletet. A fuvartervező aktív járműveket kér le; a szerver külön ellenőrzi az aktív állapotot és az opcionális járműverziót.

A `VehicleRegistry::save()` meglévő tranzakciója a `TransferWorkflowOperations::currentActor()` friss shared/current olvasása után a meglévő `BusinessWritePolicy::master()` feltételt ellenőrzi. Ez a fiókállapotot, szerepet, access_version értéket és saját jelszó beállítását is védi. A jogosultságellenőrzés az idempotens eredmény visszaadása előtt történik, az egyedikulcs-ütközés utáni újraolvasásban is. A járműsor zárja, a verzió, kanonikus rendszám, numerikus kapacitáskorlátok, indoklás és append-only műveleti napló megmaradt. Nincs új globális adatbáziszár és nincs fizikai törlési felület.

A meglévő üzleti szabály nem általános „foglalt jármű nem inaktiválható” tiltás: a tervezethez vagy úton lévő fuvarhoz kapcsolt jármű inaktiválható. Inaktiválás után új választás és feladás nem engedett; a már jogszerűen feladott fuvar járműpillanatképe és történeti kapcsolata megmarad. A C szakasz ezt megőrzi, nem vezet be új foglalási rendszert vagy menet közbeni visszakönyvelést.

## D8 – Raktári munkatársak

Elérés: konkrét raktár felső navigációjának **Munkatársak** füle, `GET /warehouses/{warehouse}/munkatarsak`. Ugyanez JSON-kérésre szűkített választ ad. Admin minden raktárat olvashat; manager kizárólag helyi supervise mellett. Worker supervisor is tiltott. A már meglévő általános raktári hatókör továbbra is elutasítja az idegen raktárat. Az adminisztratív `UserController` és `AccessOverviewController` nem nyílt meg a managernek.

A névsor kizárólag kifejezett, kanonikus szereppel rendelkező manager/worker tagságokat számol, egy munkatársat egyszer. A globális admin nem helyi tag. Név, globális szerepleírás, az adott raktár helyi szerepei, használhatóság és ténylegesen használható képességek szerepelnek. Inaktív vagy első jelszóra váró fióknál a tárolt tagság látszik, használható képesség nincs. A válasz nem tartalmaz más személy e-mailjét, telefonszámát, jelszótechnikai állapotát, azonosítóját, más raktári tagságát vagy fióktörténetét.

Az összesítő három száma az egész jogosult helyi névsorra vonatkozik; a név-, helyi szerep- és állapotszűrő a megjelenített sorokat szűri. A lista 15 soros lapozást és név szerinti stabil sorrendet használ. A lekérdezésszám nem nő soronként. Managernek nincs szerkesztési művelete; admin a meglévő hozzáférés-adminisztrációra léphet tovább.

## D9 – Közös súgó és saját hozzáférés

Elérés: jobb felső fiókmenü → **Szerepkörök és jogosultságok**, `GET /szerepkor-sugo`. Minden használható, hitelesített fióknak elérhető. A `RoleHelpController` külön adatforrás: nem kérdezi le a felhasználói összesítőket, és nem ad counts, adminisztratív context, névsor vagy fióklista-link mezőt. A `RoleReference::publicGroups()` ugyanazokat a definíciókat használja, belső `source` és `rule` nélkül. Az adminisztratív `/users/roles` változatlanul admin-only, saját számlálóival és listahivatkozásaival.

A `users.role-catalog` Blade-részlet, a meglévő `roleCatalog`/`roleMatrix` JavaScript, összehasonlítók és akadálymentes jelölések közösek. Nincs párhuzamos kézi mátrix. A `RoleReference` jelenleg **61 műveletet** ír le: az 58 sorhoz a külön kategóriaírás, helyi névsor és közös súgó sorai adódtak. A referencia leíró nézet, nem jogosultsági igazságforrás.

A **Saját hozzáférésem** kizárólag az aktuális fiók kanonikus helyi szerepeit és az azokból származó képességeket mutatja raktáranként. Adminnál globális hozzáférést jelez, nem hoz létre képzelt tagságokat. Tagság nélkül elmagyarázza a közös funkciókat és a helyi műveletek hiányzó előfeltételét. Nincs saját jogosultságszerkesztő vagy igénylési folyamat; a készlet-, kapacitás- és üzleti állapotfeltételek megmaradnak.

Az új olvasási oldalak a B szakasz friss jogosultságpillanatképét, `private, no-store` válaszát és közös háttér/bfcache-ellenőrzését használják. A közös súgó nem indít párhuzamosan adminoldali automatikus újratöltést. A már beengedett válasz nem vonható vissza utólag; a visszavonás után induló új kérés viszont friss ellenőrzést kap. A letöltött vagy másolt adatpéldány nem hívható vissza.

## D10 – Kategóriakatalógus és meglévő raktári olvasás

A meglévő `/categories` lista workernek is olvasható, tagság nélkül is. Keresés, szülő/gyermek kapcsolat, kategóriaútvonal és az ág operatív termékkatalógusára vezető link megmarad. Az index útvonal közös, a create/edit/store/update/destroy útvonalak vezetői és A-szakaszbeli írásvédelme változatlan. Workernek a minimumok, írási műveletek és az ezekhez tartozó rendezési/mezőválasztó-metaadatok sincsenek a DOM-ban. A lekérdezés nem tölti be a minimumértékeket a worker katalógusához. Nincs globális készlet-, ár-, érték-, ABC- vagy PDF-kivétel.

A raktárlista/adatlap, alaprajz, tárhely és kapacitás B-szakaszbeli tagsági olvasási védelme újrahasznosult. Nem készült második raktári hatókör. Manager tagság nélkül hálózati összesítést kap, de raktárlista-linket nem kínál a felső sáv. A worker részletes kategóriastatisztikája csak supervise raktárak mennyiségi adataira vonatkozik; a katalógus nem nyitja meg a statisztikát.

## 92 auditpont – aktuális A+B+C státusz

**49 implementálva, 43 változatlan, 0 következő szakaszra vár.** A hat C-pont: 13, 14, 28, 76, 77, 78 implementálva. Az A és B történeti táblázatait nem írtuk át visszamenőleg. A változatlan állapot az eredeti auditban és az A/B jelentésben rögzített szabály fennmaradását jelenti; nem új biztonsági tanúsítás.

| # | Auditpont | A+B+C állapot | Magyarázat |
| --- | --- | --- | --- |
| 01 | Vezérlőpult, globális készletmutatók és mozgásdiagram | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 02 | Vezérlőpult személyes elrendezésének mentése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 03 | Gyorskereső oldalak és termékek | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 04 | Saját profil megtekintése és szerkesztése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 05 | Jelszó, első jelszóbeállítás, kijelentkezés | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 06 | Fióklista, adatlap, e-mail, hozzáférési előzmények | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 07 | Fióklétrehozás és szerkesztés | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 08 | Globális szerepkör és helyi tagság módosítása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 09 | Inaktiválás és újraaktiválás | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 10 | Jelszóbeállító link adminisztratív küldése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 11 | Fiók fizikai törlése HTTP-n | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 12 | Hozzáférési összesítők és raktári névsor JSON/HTML | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 13 | Saját raktári munkatársak és helyi szerepkörök olvasása | Implementálva | D8: szűkített helyi munkatársi névsor; admin vagy manager + helyi supervise. |
| 14 | Általános szerepkör-súgó megnyitása | Implementálva | D9: közös súgó és saját hozzáférés; adminszámlálók nélkül. |
| 15 | Termékkatalógus listája, adatlapja, keresési JSON | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 16 | Termék létrehozása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 17 | Terméknév, SKU, kategória szerkesztése | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 18 | Egységár megtekintése | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 19 | Egységár módosítása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 20 | Termékminimum felülírása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 21 | Termékcsomagolás létrehozása, módosítása, eltávolítása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 22 | Termék törlése | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 23 | Partnerlista, kereső és duplikációkeresés | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 24 | Partner létrehozása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 25 | Partner szerkesztése | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 26 | Partner archiválása, visszaállítása | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 27 | Partner törlése | Implementálva | D2 + D11: a fenti írási szabály és tranzakciós védelem. |
| 28 | Kategórialista és hierarchia megtekintése | Implementálva | D10: közös, ár- és minimumadat nélküli worker kategóriakatalógus; az írás tiltott. |
| 29 | Kategória létrehozása és szerkesztése | Implementálva | D11: friss tranzakciós ellenőrzés; az üzleti szerepkör változatlan. |
| 30 | Kategória törlése | Implementálva | D11: friss tranzakciós ellenőrzés; az üzleti szerepkör változatlan. |
| 31 | Raktárlista és adatlap, helyi készlet megtekintése | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 32 | Raktár létrehozása | Implementálva | D11: friss tranzakciós ellenőrzés; az üzleti szerepkör változatlan. |
| 33 | Raktáradatok szerkesztése | Implementálva | D4 + D11: a fenti írási szabály és tranzakciós védelem. |
| 34 | Raktár törlése | Implementálva | D4 + D11: a fenti írási szabály és tranzakciós védelem. |
| 35 | Alaprajz, állvány, rekesz és kapacitás olvasása | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 36 | Alaprajz és fizikai rendszer létrehozása/szerkesztése | Implementálva | D4 + D11: a fenti írási szabály és tranzakciós védelem. |
| 37 | Rekeszparaméterek, terhelési határ szerkesztése | Implementálva | D4 + D11: a fenti írási szabály és tranzakciós védelem. |
| 38 | Tárhelyhez rendelés és felszabadítás | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 39 | Terhelési eltérések olvasása, előnézete | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 40 | Terhelésellenőrzés és felügyelői rendezés rögzítése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 41 | Közös készletlista, keresési találatok és összegek | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 42 | Helyi minimum módosítása | Implementálva | D4 + D11: a fenti írási szabály és tranzakciós védelem. |
| 43 | Mozgáslista, adatlap, kiadási forrástörténet | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 44 | Készletegyenleg és részletes elérhetőség JSON | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 45 | Manuális bevételezés és fizikai készletkönyvelés | Implementálva | D5 + D11: a fenti írási szabály és tranzakciós védelem. |
| 46 | Manuális többforrásos kiadás, előnézet és Smart Picking | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 47 | Vevői visszáru rögzítése | Implementálva | D6 + D11: a fenti írási szabály és tranzakciós védelem. |
| 48 | Beszállítói visszáru rögzítése | Implementálva | D6 + D11: a fenti írási szabály és tranzakciós védelem. |
| 49 | Visszáru minősítési munkalista olvasása | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 50 | Elkülönített visszáru felszabadítása | Implementálva | D6 + D11: a fenti írási szabály és tranzakciós védelem. |
| 51 | Visszáru selejtezése | Implementálva | D6 + D11: a fenti írási szabály és tranzakciós védelem. |
| 52 | Kézi bevételezés betárolási batch olvasása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 53 | Kézi/fuvaros betárolási ajánlás, célkeresés és előnézet | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 54 | Kézi/fuvaros betárolás véglegesítése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 55 | Belső áthelyezés listája, forrásai és célajánlása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 56 | Belső áthelyezés ellenőrzése és végleges könyvelése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 57 | Átmozgatási igénylista, adatlap és események | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 58 | Igény létrehozása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 59 | Igény jóváhagyása és elutasítása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 60 | Igény visszavonása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 61 | Forrásfoglalás olvasása/létrehozása/feloldása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 62 | Kitárolási feladat létrehozása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 63 | Kitárolás olvasása, ajánlása és végrehajtása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 64 | 2.0 fuvarlista és teljes fuvaradatlap | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 65 | 2.0 fuvar létrehozása és tervmódosítás | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 66 | Jármű választása, rakomány szerkesztése és megerősítése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 67 | Fuvarfeladás és tranzitba könyvelés | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 68 | Célraktári átvétellista, részlet és átvételtörténet | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 69 | Célraktári rész-/teljes átvétel könyvelése | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 70 | 2.0 teljes fuvar visszavonása | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 71 | Régi önálló átmozgatás olvasása és PDF | Változatlan | Legacy folyamat; kivezetése nem része A/B/C-nek. |
| 72 | Régi önálló átmozgatás indítása és visszavonása | Változatlan | Legacy folyamat; kivezetése nem része A/B/C-nek. |
| 73 | Régi önálló átmozgatás átvétele | Változatlan | Legacy folyamat; kivezetése nem része A/B/C-nek. |
| 74 | Régi többmegállós terv mentése, indítása, visszavonása | Változatlan | Legacy folyamat; kivezetése nem része A/B/C-nek. |
| 75 | Régi többmegállós megálló átvétele | Változatlan | Legacy folyamat; kivezetése nem része A/B/C-nek. |
| 76 | Járműlista és kapcsolódó fuvarok JSON | Implementálva | D7: admin/manager teljes flottalista; a fuvarok továbbra is policy-szűrtek. |
| 77 | Járműtörzs létrehozása és szerkesztése | Implementálva | D7: admin/manager globális törzsadatírás, friss tranzakciós actor- és verzióellenőrzéssel. |
| 78 | Jármű aktiválása/inaktiválása | Implementálva | D7: aktiválás/inaktiválás manager számára is, audit/verzió/idempotencia és meglévő fuvarvédelem mellett. |
| 79 | Készletstatisztika és helyi készlethiány | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 80 | Globális termékminimum és globális hiánylista | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 81 | Termékstatisztika és ABC | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 82 | Partnerstatisztika és partnerforgalom | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 83 | Kategóriastatisztika | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 84 | Raktárstatisztika és kapacitásriport | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 85 | Termékleltárív, készlet- és mozgáskimutatás PDF | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 86 | Minősítési munkalista PDF | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 87 | Kategória-, raktárstatisztika PDF és raktári leltárív | Implementálva | D1/D3: friss olvasási hatókör, szerveroldali mezőprojekció és a meglévő dokumentumok paritása. |
| 88 | Igénylista PDF | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 89 | Kitárolási munkalap PDF | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 90 | Átvételi és kézi/fuvaros betárolási munkalap PDF | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 91 | Teljes rakodólista és manifest PDF | Változatlan | A meglévő üzleti/policy-határ megmaradt. |
| 92 | Raktári feladatszámlálók és speciális alaprajz-hivatkozások | Változatlan | A meglévő üzleti/policy-határ megmaradt. |

## Tesztfuttatások

| Ellenőrzés | Végleges eredmény |
| --- | --- |
| Célzott Laravel-regresszió (C és kapcsolódó régi tesztek) | 134 teszt, 2366 ellenőrzés, 0 hiba |
| Teljes Laravel-csomag | **1522 teszt, 18 325 ellenőrzés, 0 hiba, 0 kihagyott** |
| Izolált MySQL-regresszió | **464 teszt, 6393 ellenőrzés, 0 hiba** |
| Meglévő készlet- és munkafolyamat-konkurencia | **244/244 sikeres** |
| A szakasz írási konkurenciája | **10/10 sikeres** |
| B szakasz olvasási konkurenciája | **6/6 sikeres** |
| C szakasz új konkurenciája | **9/9 sikeres** |
| Új felületek célzott Playwright-köre | 10/10 sikeres; a végső közös futás új érintéses esettel bővült |
| Érintett Playwright-csomagok végső egybefüggő futása | **131/131 sikeres, 21 csomag, Chrome, 1 worker, 0 újrapróbálkozás (11,0 perc)** |
| Production build | Sikeres, 116 modul |
| `git diff --check` | Sikeres |

A teljes Laravel-csomag a B szakasz 1496 esetéhez képest 26 új C-regresszióval bővült. Az első teljes C futás öt régi elváráseltérést talált; a következő körben a fuvaroldali manager-járműtörzs-hivatkozás további egy régi tiltó elvárása került elő. A végleges teljes futás sikeres. A MySQL-csomag első futásában a két régi RoleReference-elvárás bukott, az újrafuttatott teljes 464 eset már sikeres. A történeti B 188/189 és 44/44 eredményeit nem vontuk össze utólag.

A böngészős futások elkülönített eredményei: az első széles kör 115/130 volt (11 elavult kategória-span-szelektor, egy menüdarabszám, egy régi mátrixszám, egy 403/404 hatókör-elvárás, egy túl korai mezőolvasás). A következő 129/131-es kör a futás elején betöltött két régi elvárást még használta. A következő 130/131-es körben az üres oszlopválasztó túl korai számlálása került elő; a javított várakozás külön 1/1, majd a végleges közös futás **131/131** lett. Két külön, párhuzamos újrafuttatási kísérlet a 8025-ös ideiglenes tesztkiszolgáló indulási időtúllépése miatt tesztekig sem jutott; a végső kör a működő 8024-es portot használta. Ezeket nem számítottuk sikeres tesztfutásnak.

A végső közös csomag tartalma: `leadership-catalog`, `business-read-authorization`, `business-write-authorization`, `role-overview`, `access-overview`, `user-access`, `user-management`, `user-module-polish`, `user-module-usability`, `categories`, `warehouse-details`, `warehouse-workspace-ux`, `shipment-planning`, `shipment-dispatch-workspace`, `navigation`, `responsive-topbar`, `listing-columns`, `listing-column-position`, `column-first-paint`, `column-help-lifecycle`, `context-help`. A teljes alkalmazás minden Playwright-csomagja nem futott le: annak kiadási zárása a 9/D.4.9 feladata. A sikeres 131 esetet nem nevezzük teljes alkalmazásszintű Playwright-zárásnak.

A C konkurenciapróbái külön folyamatot és explicit fájlbarriert használnak. A worker régi MySQL repeatable-read pillanatképet és régi actor/jármű modellt tart, a másik folyamat ezután véglegesít. A kilenc eset: manager lefokozása írás előtt, fiókinaktiválás, hozzáférési verzió változása, első jelszó kötelezővé tétele, jogosulatlan idempotens újraküldés, jogszerű véglegesítés utáni lefokozás történetmegőrzéssel, inaktiválás előtti régi választás elutasítása, járműverzió-változás utáni régi választás elutasítása, és választás utáni inaktiválás történeti kapcsolatának megőrzése. A meglévő 244-es készletcsomag ezen felül mindkét sorrendű járműinaktiválás–fuvarfeladás párhuzamosságot is ellenőrzi.

Az új Laravel-tesztek a három globális szerepkör × nincs/requester/pick/receive/supervisor/kombinált helyi szerep mátrixát, vegyes raktári tagságokat, inaktív/pending/elavult verziójú munkameneteket, a DTO-k tiltott mezőinek tényleges hiányát, globális számlálók lekérdezésének elmaradását, helyi névsor deduplikációját, lapozását, állapotát és konstans lekérdezésszámát ellenőrzik. Tiltott írásnál adatbázis-változatlanságot is vizsgálnak.

### Szándékosan módosított korábbi tesztelvárások

- `AppNavigationTest`, `AppWorkspaceTest`: tagság nélküli worker négy helyett öt közös céloldalt kap, az új olvasási kategóriakatalógussal. A többi tiltott oldalt továbbra is közvetlenül tesztelik.
- `CategoryManagementTest`: worker index GET most engedett; create/edit/store/update/destroy továbbra is tiltott.
- `VehicleRegistryLifecycleTest`: a manager már jogszerűen írhat, ezért a tiltott felügyelői írást workerrel ellenőrzi; az aktív választó lekérdezése explicit `active_only=1`. A teljes audit-, történeti és feladási ellenőrzés megmaradt.
- `ShipmentDispatchWorkspaceTest`: managernek látható a járműtörzs kezelési hivatkozása; workernek továbbra sem.
- `UserModulePresentationTest`: 58 helyett 61 szabály, 174 helyett 183 globális szabályrészlet; manager járműírás engedett, kategóriaolvasás és -írás külön szabály. A worker írási és névsorhatára tiltott marad.
- `categories.spec.js`: a kategórianév a termékkatalógusra mutató hivatkozás lett, ezért a létrehozási segéd a pontos nevű, szerep szerinti linket keresi a korábbi belső span-szelektor helyett. Az üzleti elvárások nem változtak.
- `navigation.spec.js`: a helyi worker mobilmenüjében nyolc helyett kilenc link van a márkajelzéssel együtt; az új kategórialink célját külön ellenőrzi. A fókuszcsapda, Escape és háttérkattintás ellenőrzése megmarad.

- `user-module-usability.spec.js`: a régi, A-szintű 52 soros mátrixelvárás az aktuális 61-re frissült; a kiválasztás, összehasonlítás, újratöltés és visszanavigálás változatlanul ellenőrzött.
- `warehouse-workspace-ux.spec.js`: idegen raktárnál a B szakasz hatókörvédelme 404-et ad, nem 403-at; a tiltást és a worker írási/PDF-hivatkozásainak hiányát továbbra is szigorúan ellenőrzi.
- `user-module-polish.spec.js`: nézetváltás és újratöltés után a korábbi egyszeri DOM-olvasás néha még az Alpine láthatósági frissítése előtt üres mezőlistát kapott. Most a rekord láthatóságát és az eredeti, pontos mezőkészletet automatikusan váró elvárás ellenőrzi, késleltetés vagy lazított elvárás nélkül. Az első képkocka és oszloppozíció külön tesztjei is megmaradtak.

- `listing-columns.spec.js`: az üres lista oszlopszámának tesztje megvárja a mezőválasztó láthatóságát a kötelező mezők számolása előtt. A pozicionálás alatti szándékosan rejtett panelen a korábbi egyszeri számlálás néha nullát olvasott; az oszlopszám- és colspan-elvárás változatlan.

Nincs új migráció vagy konfigurációs igény. Az A/B írásvédelmi és készletkönyvelési szolgáltatások változatlanságát a C-kezdő munkapéldánnyal is összehasonlítottuk; korábbi módosított fájl nem veszett el.

## Módosított fájlok

A C szakasz előtti munkapéldányhoz képest **56 fájl** érintett; ez nem a teljes, korábbi fejlesztéseket is tartalmazó HEAD-diff fájlszáma.

- `app/Http/Controllers/CategoryController.php`
- `app/Http/Controllers/RoleHelpController.php`
- `app/Http/Controllers/VehicleController.php`
- `app/Http/Controllers/WarehouseCoworkerController.php`
- `app/Models/User.php`
- `app/Queries/CategoryListing.php`
- `app/Services/VehicleRegistry.php`
- `app/Support/AppNavigation.php`
- `app/Support/BusinessReadAccess.php`
- `app/Support/ListingColumns.php`
- `app/Support/RoleReference.php`
- `docs/adatvedelmi-audit.md`
- `docs/atmozgatasok-es-rakodasi-terv.md`
- `docs/felhasznaloi-hozzaferes.md`
- `docs/hozzaferesi-attekintes.md`
- `docs/jogosultsagi-rendszer-irasi-jogok.md`
- `docs/jogosultsagi-rendszer-olvasasi-jogok.md`
- `docs/jogosultsagi-rendszer-uzleti-audit.md`
- `docs/jogosultsagi-rendszer-vezeto-es-katalogus.md`
- `docs/kategoriak.md`
- `docs/navigacio.md`
- `docs/raktarak.md`
- `docs/szerepkorok-es-jogosultsagi-matrix.md`
- `resources/views/categories/actions.blade.php`
- `resources/views/categories/index.blade.php`
- `resources/views/categories/master-name.blade.php`
- `resources/views/components/category-layout.blade.php`
- `resources/views/components/warehouse-layout.blade.php`
- `resources/views/layouts/topbar.blade.php`
- `resources/views/shipments/plan-vehicle.blade.php`
- `resources/views/shipments/plan.blade.php`
- `resources/views/transfers/tabs.blade.php`
- `resources/views/users/own-access.blade.php`
- `resources/views/users/role-catalog.blade.php`
- `resources/views/users/role-help.blade.php`
- `resources/views/users/role-summary.blade.php`
- `resources/views/users/roles.blade.php`
- `resources/views/warehouses/coworkers.blade.php`
- `routes/web.php`
- `tests/Browser/categories.spec.js`
- `tests/Browser/leadership-catalog-fixture.php`
- `tests/Browser/leadership-catalog.spec.js`
- `tests/Browser/listing-columns.spec.js`
- `tests/Browser/navigation.spec.js`
- `tests/Browser/user-module-polish.spec.js`
- `tests/Browser/user-module-usability.spec.js`
- `tests/Browser/warehouse-workspace-ux.spec.js`
- `tests/Concurrency/leadership-catalog.php`
- `tests/Concurrency/listings.php`
- `tests/Feature/AppNavigationTest.php`
- `tests/Feature/AppWorkspaceTest.php`
- `tests/Feature/CategoryManagementTest.php`
- `tests/Feature/LeadershipCatalogAuthorizationTest.php`
- `tests/Feature/ShipmentDispatchWorkspaceTest.php`
- `tests/Feature/UserModulePresentationTest.php`
- `tests/Feature/VehicleRegistryLifecycleTest.php`

## Korlátok és a 9/D.4.9 feladata

Az ág még nem kiadásra kész. A 9/D.4.9 feladata a teljes alkalmazásszintű Playwright-zárás, az összes munkafolyamat végső szerepkörös/mező- és erőforrás-paritásellenőrzése, a dokumentáció és a telepítési konfiguráció összhangja, a fennmaradó hibák kezelése, valamint a review és merge előkészítése. A C szakasz ezt és a 9/D.5 új riportjait nem kezdte el. A tesztek nem teljes végpont-fuzzolás, behatolásteszt vagy automatikus GDPR-tanúsítás.
