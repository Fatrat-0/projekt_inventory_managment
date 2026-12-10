# Jogosultsági rendszer üzleti és technikai auditja – 9/D.4.7

> 2026. december 10-i záróellenőrzés: [9/D.4.9 – integrációs audit](9-d-4-zaroellenorzes.md). A korábbi fázisok mátrixai és futási eredményei történeti bizonyítékok; az aktuális hatókört és korlátokat a zárójelentés rögzíti.

Dátum: 2026. december 4. Vizsgált ág: `feature/keszlet-elemzes-es-utanpotlas`, HEAD: `1d08752f10f8ee5b51af14dcca12325b3d8651d6`, a meglévő, még nem commitolt 9/D módosításokkal együtt.

## Hatókör, bizonyíték és korlát

Ez forráskódra épülő, modulokon átívelő üzleti audit és célállapot-javaslat. Nem jogosultságmódosítás és nem behatolásteszt. A route-csoportot, a kontrollert/lekérdezést és az írási szolgáltatást együtt kell értelmezni. A 92 auditpont külön bontja az olvasást, törzsadatírást, könyvelést, jóváhagyást, visszavonást, statisztikát és dokumentumot. Az összevont, azonos szabályú endpointcsaládok tagjait a forrásjegyzék adja meg; a táblázat nem állít minden URL-re külön dinamikus negatív tesztet.

**Tény:** a meglévő backend működése az A mátrix. **Javaslat:** a B mátrix, D1–D13 változtatási jegyzékkel. **Futtatott ellenőrzés:** a végén megnevezett meglévő regressziók. A sikeres teszt azt igazolja, hogy a jelenlegi szabály érvényesül, nem azt, hogy üzletileg helyes. Az el nem végzett konkurenciapróbát vagy teljes végpont-fuzzolást nem tekintjük bizonyítottnak.

## Architektúra

- Globális szerepek: admin, manager, worker. Helyi szerepek: requester, dispatch_operator, receiving_operator, supervisor. Ezek definíciói nem változtak.
- Az öt helyi képesség uniója: Igénylő = request; Kitároló = request+pick+operate; Átvevő = request+receive+operate; Felügyelő = mind az öt. A globális manager **nem** automatikusan helyi supervisor. A worker viszont lehet supervisor egy konkrét raktárban.
- `User::hasWarehouseCapability()` a tagsági szerepek között keres, alapból current/shared locking readet használ. Több raktár tömbjére **bármelyik**, nem minden raktár egyezése elegendő. Ezért a forrás- és céljogot nem szabad egy ellenőrzésben AND feltételként értelmezni. A helper önmagában nem teljes hitelesítési/fiókállapot-ellenőrzés.
- `EnsureActiveSession` a web middleware-rétegben visszavonja az inaktív vagy eltérő access_version munkamenetet, és saját jelszó beállítására irányít. Az `auth` és a globális `role` middleware ezt egészíti ki. A `verified` név nem jelent igazolt e-mail-kényszert: a User nem implementálja a MustVerifyEmail interfészt. Az első saját jelszó ellenőrzése ettől külön, tényleges védelem.
- A helyi feladatokat a TransferIntentPolicy, ShipmentPolicy, InventoryTransferPolicy, WarehouseRelocationPolicy és WarehouseLoadVerificationPolicy védi. A Laravel névkonvenció szerinti policy-felderítés és Gate hívások működnek; nincs új általános RBAC vagy minden szabályt felülíró saját gate-rendszer.
- A tranzakciós munkafolyamatok `TransferWorkflowOperations::currentActor()` segítségével friss fiókot/verziót olvasnak, majd friss helyi szerepet ellenőriznek. UUID-idempotencia, állapot-, készlet-, kapacitás- és verzióvédelem ettől külön előfeltétel. Az adminisztrátori kivétel ezeket nem kapcsolja ki.
- A UserAccess a fiók-/tagságírást, auditot, utolsó használható admin védelmét és munkamenet-visszavonást kezeli. A RoleReference csak leíró nézet: se a menü, se a 48 soros mátrix nem engedélyezési igazságforrás.
- A törzsadatok többnyire route-szerepkört és optimista verziókezelést használnak. Ez nem ugyanaz az ellenőrzési réteg, mint az új könyvelő workflow-k friss, zárolt szerepvizsgálata.

## Jelölések

A = admin, M = manager, W = worker. G = globális, helyi tagság nélkül elérhető. – = tiltott/nincs ilyen művelet. Q/P/R/O/S(w) = request/pick/receive/operate/supervise az adott raktárban. A „saját raktár” a felhasználó **érvényes helyi tagságainak** raktára, nem az általa létrehozott rekord vagy egy szabadon küldött warehouse_id. V = saját kezdeményezésű igény vagy P a forrásban / R a célban. * = üzleti állapot és további feltételek is korlátozzák. „Változatlan” a B mátrixban az A teljes, mindhárom szerepre megadott szabályát és hatókörét jelenti.

A célállapotban GΣ kizárólag jóváhagyandó hálózati **összesített vezetői olvasás**, nem más raktár rekordlistája, dolgozói névsora vagy felügyelete. Helyi írás M+S(w) esetén mindkét feltétel kötelező. Az admin a felsorolt adminműveleteket a meglévő üzleti korlátok mellett végzi.

## A. Az eredeti 9/D.4.7 auditkori, forráskóddal igazolt mátrix

| ID | Művelet | A | M | W | Tényleges hatókör/korlát | Forrás | Minősítés |
|---|---|---|---|---|---|---|---|
| 01 | Vezérlőpult, globális készletmutatók és mozgásdiagram | G | G | G | globális; tranzit/fuvar részben szűrt | R3 | D1: Túl széles / eltérő adathatókör |
| 02 | Vezérlőpult személyes elrendezésének mentése | saját | saját | saját | saját fiók | R3 | OK: Megfelelő |
| 03 | Gyorskereső oldalak és termékek | G | G | G | globális termékkatalógus, menü szerepfüggő | R3 | D1: Túl széles / eltérő adathatókör |
| 04 | Saját profil megtekintése és szerkesztése | saját | saját | saját | saját; nem szerepkör-/tagságmentés | R1 | OK: Megfelelő |
| 05 | Jelszó, első jelszóbeállítás, kijelentkezés | saját | saját | saját | saját; első jelszó kötelező | R1 | OK: Megfelelő |
| 06 | Fióklista, adatlap, e-mail, hozzáférési előzmények | G | – | – | globális személyes adatok | R2 | OK: Megfelelő |
| 07 | Fióklétrehozás és szerkesztés | G | – | – | globális, auditált | R2 | OK: Megfelelő |
| 08 | Globális szerepkör és helyi tagság módosítása | G | – | – | globális hozzáféréskezelés | R2 | OK: Megfelelő |
| 09 | Inaktiválás és újraaktiválás | G* | – | – | saját/utolsó admin kivétel | R2 | OK: Megfelelő |
| 10 | Jelszóbeállító link adminisztratív küldése | G* | – | – | aktív célfiók; kézbesítés és verzió | R2 | OK: Megfelelő |
| 11 | Fiók fizikai törlése HTTP-n | – | – | – | nincs users.destroy route | R2 | OK: Megfelelő |
| 12 | Hozzáférési összesítők és raktári névsor JSON/HTML | G | – | – | globális adminadatok | R2 | OK: Megfelelő |
| 13 | Saját raktári munkatársak és helyi szerepkörök olvasása | G | – | – | nincs külön vezetői olvasási végpont | R2 | D8: Túl szűk |
| 14 | Általános szerepkör-súgó megnyitása | G | – | – | jelenleg adminoldalba ágyazott | R2 | D9: Túl szűk |
| 15 | Termékkatalógus listája, adatlapja, keresési JSON | G | G | G | ár és globális készlet is elérhető | R4 | D1: Túl széles / eltérő adathatókör |
| 16 | Termék létrehozása | G | G | G | globális törzsadat | R4 | D2: Túl széles |
| 17 | Terméknév, SKU, kategória szerkesztése | G | G | G | globális, verzió- és SKU-védelem | R4 | D2: Túl széles |
| 18 | Egységár megtekintése | G | G | G | globális árkatalógus | R4 | D3: Következetlen / részben túl szűk |
| 19 | Egységár módosítása | G | G | G | globális ár | R4 | D2: Túl széles |
| 20 | Termékminimum felülírása | G | G | G | globális min_stock_override | R4 | D2: Túl széles |
| 21 | Termékcsomagolás létrehozása, módosítása, eltávolítása | G | G | G | termékűrlappal; mennyiség/tömeg/méret | R4 | D2: Túl széles |
| 22 | Termék törlése | G* | G* | G* | kapcsolt adatok és üzleti védelem mellett | R4 | D2: Túl széles |
| 23 | Partnerlista, kereső és duplikációkeresés | G | G | G | globális partner- és kontaktadatok | R5 | D1: Túl széles / eltérő adathatókör |
| 24 | Partner létrehozása | G | G | G | globális törzsadat | R5 | D2: Túl széles |
| 25 | Partner szerkesztése | G | G | G | globális, verzió- és duplikációkezelés | R5 | D2: Túl széles |
| 26 | Partner archiválása, visszaállítása | G | G | G | globális; kapcsolatok megmaradnak | R5 | D2: Túl széles |
| 27 | Partner törlése | G* | G* | G* | csak ha a kapcsolati védelem engedi | R5 | D2: Túl széles |
| 28 | Kategórialista és hierarchia megtekintése | G | G | – | globális | R6 | D10: Túl szűk olvasás |
| 29 | Kategória létrehozása és szerkesztése | G | G | – | globális név/hierarchia/minimum | R6 | D11: Megfelelő üzleti szerep; technikai kockázat |
| 30 | Kategória törlése | G* | G* | – | gyermekek/termékek védelme | R6 | D11: Megfelelő üzleti szerep; technikai kockázat |
| 31 | Raktárlista és adatlap, helyi készlet megtekintése | G | G | – | manager bármely raktár adataihoz hozzáfér | R7 | D1: Túl széles / eltérő adathatókör |
| 32 | Raktár létrehozása | G | G | – | globális törzsadat | R7 | D11: Megfelelő üzleti szerep; technikai kockázat |
| 33 | Raktáradatok szerkesztése | G | G | – | manager tagság nélkül is módosíthat | R7 | D4: Túl széles helyi írás |
| 34 | Raktár törlése | G* | G* | – | használat/kapcsolt adatok védelme | R7 | D4: Túl széles helyi írás |
| 35 | Alaprajz, állvány, rekesz és kapacitás olvasása | G | G | G | az általános olvasó route-ok nem tagságfüggők | R8 | D1: Túl széles / eltérő adathatókör |
| 36 | Alaprajz és fizikai rendszer létrehozása/szerkesztése | G | G | – | manager minden raktárban | R8 | D4: Túl széles helyi írás |
| 37 | Rekeszparaméterek, terhelési határ szerkesztése | G | G | – | manager minden raktárban, kapacitásvédelemmel | R8 | D4: Túl széles helyi írás |
| 38 | Tárhelyhez rendelés és felszabadítás | G | O(w) | O(w) | adott raktár; készlethez és foglaláshoz kötött | R8 | OK: Megfelelő |
| 39 | Terhelési eltérések olvasása, előnézete | G | O(w) | O(w) | adott raktár | R9 | OK: Megfelelő |
| 40 | Terhelésellenőrzés és felügyelői rendezés rögzítése | G | S(w) | S(w) | adott raktár, friss ellenőrzés | R9 | OK: Megfelelő |
| 41 | Közös készletlista, keresési találatok és összegek | G | G | G | globális; nem StockAnalysisScope | R10 | D1: Túl széles / eltérő adathatókör |
| 42 | Helyi minimum módosítása | G | G | – | stock ID alapján, manager tagság nélkül is | R10 | D4: Túl széles helyi írás |
| 43 | Mozgáslista, adatlap, kiadási forrástörténet | G | G | G | globális, szereplőnevekkel | R11 | D1: Túl széles / eltérő adathatókör |
| 44 | Készletegyenleg és részletes elérhetőség JSON | G | G | G | általános stock endpoint, nem OUT-forrásjog | R11 | D1: Túl széles / eltérő adathatókör |
| 45 | Manuális bevételezés és fizikai készletkönyvelés | G | G | G | bármely raktár; védett betárolási batch | R11 | D5: Túl széles |
| 46 | Manuális többforrásos kiadás, előnézet és Smart Picking | G | P(forrás) | P(forrás) | friss, zárolt forráskészlet | R11 | OK: Megfelelő |
| 47 | Vevői visszáru rögzítése | G | G | G | eredeti OUT raktára, elkülönített IN | R12 | D6: Túl széles / eltérő könyvelési jog |
| 48 | Beszállítói visszáru rögzítése | G | G | G | eredeti IN raktára; tényleges OUT | R12 | D6: Túl széles / eltérő könyvelési jog |
| 49 | Visszáru minősítési munkalista olvasása | G | G | G | globális elkülönített készlet | R12 | D1: Túl széles / eltérő adathatókör |
| 50 | Elkülönített visszáru felszabadítása | G | G | G | indoklás, mennyiség és napló; nincs helyi szerep | R12 | D6: Túl széles / eltérő könyvelési jog |
| 51 | Visszáru selejtezése | G | G | G | megerősítés és napló; nincs helyi szerep | R12 | D6: Túl széles / eltérő könyvelési jog |
| 52 | Kézi bevételezés betárolási batch olvasása | G | R(cél) | R(cél) | helyi; nem azonos a globális mozgásadatlappal | R13 | OK: Megfelelő |
| 53 | Kézi/fuvaros betárolási ajánlás, célkeresés és előnézet | G | R(cél) | R(cél) | batch/tétel és célraktár ellenőrzött | R13 | OK: Megfelelő |
| 54 | Kézi/fuvaros betárolás véglegesítése | G | R(cél) | R(cél) | UUID, kapacitás és megmaradt mennyiség | R13 | OK: Megfelelő |
| 55 | Belső áthelyezés listája, forrásai és célajánlása | G | O(w) | O(w) | adott raktár; rekeszkapcsolat ellenőrzött | R14 | OK: Megfelelő |
| 56 | Belső áthelyezés ellenőrzése és végleges könyvelése | G | O(w) | O(w) | raktári összkészlet változatlan | R14 | OK: Megfelelő |
| 57 | Átmozgatási igénylista, adatlap és események | G | V | V | saját igény vagy P(forrás)/R(cél) | R15 | OK: Megfelelő |
| 58 | Igény létrehozása | G | Q(forrás vagy cél) | Q(forrás vagy cél) | nem kell mindkét raktárban szerep | R15 | OK: Megfelelő |
| 59 | Igény jóváhagyása és elutasítása | G | S(forrás) | S(forrás) | állapot- és verzióvédelem | R15 | OK: Megfelelő |
| 60 | Igény visszavonása | G | kezdeményező vagy S(forrás)* | kezdeményező vagy S(forrás)* | jóváhagyás után szigorúbb állapotszabály | R15 | OK: Megfelelő |
| 61 | Forrásfoglalás olvasása/létrehozása/feloldása | G | V / S(forrás) / S(forrás) | V / S(forrás) / S(forrás) | az olvasó részlet és írás eltér | R15 | OK: Megfelelő |
| 62 | Kitárolási feladat létrehozása | G | S(forrás) | S(forrás) | jóváhagyott igény/foglalás | R16 | OK: Megfelelő |
| 63 | Kitárolás olvasása, ajánlása és végrehajtása | G | P(forrás) | P(forrás) | védett összekészített készlet, nem új OUT | R16 | OK: Megfelelő |
| 64 | 2.0 fuvarlista és teljes fuvaradatlap | G | P(forrás) | P(forrás) | címzettnek külön átvételi munkafelület | R17 | OK: Megfelelő |
| 65 | 2.0 fuvar létrehozása és tervmódosítás | G | S(forrás) | S(forrás) | igény csatolás/leválasztás, sorrend, indulási idő | R17 | OK: Megfelelő |
| 66 | Jármű választása, rakomány szerkesztése és megerősítése | G | S(forrás) | S(forrás) | fuvaron belüli művelet, nem járműtörzs | R17 | OK: Megfelelő |
| 67 | Fuvarfeladás és tranzitba könyvelés | G | S(forrás) | S(forrás) | friss szerep és aktuális rakományállapot | R17 | OK: Megfelelő |
| 68 | Célraktári átvétellista, részlet és átvételtörténet | G | R(cél) | R(cél) | csak jogosult megállók | R18 | OK: Megfelelő |
| 69 | Célraktári rész-/teljes átvétel könyvelése | G | R(cél) | R(cél) | nem ad forrásoldali felügyeletet | R18 | OK: Megfelelő |
| 70 | 2.0 teljes fuvar visszavonása | – | – | – | nincs megfelelő új üzleti művelet | R17 | OK: Megfelelő |
| 71 | Régi önálló átmozgatás olvasása és PDF | G | P(forrás) vagy R(cél) | P(forrás) vagy R(cél) | nem saját-igény szabály | R19 | D12: Elkülönítendő legacy folyamat |
| 72 | Régi önálló átmozgatás indítása és visszavonása | G | S(forrás) | S(forrás) | legacy készlet- és foglalási logika | R19 | D12: Elkülönítendő legacy folyamat |
| 73 | Régi önálló átmozgatás átvétele | G | R(cél) | R(cél) | legacy finalize | R19 | D12: Elkülönítendő legacy folyamat |
| 74 | Régi többmegállós terv mentése, indítása, visszavonása | G | S(forrás) | S(forrás) | planning_mode és állapot szerint elkülönített | R19 | D12: Elkülönítendő legacy folyamat |
| 75 | Régi többmegállós megálló átvétele | G | R(cél) | R(cél) | megálló kapcsolat ellenőrzött | R19 | D12: Elkülönítendő legacy folyamat |
| 76 | Járműlista és kapcsolódó fuvarok JSON | G | P bármely forrásraktárban | P bármely forrásraktárban | nem admin csak aktív jármű; kapcsolt fuvar szűrt | R20 | D7: Túl szűk |
| 77 | Járműtörzs létrehozása és szerkesztése | G | – | – | globális közös erőforrás | R20 | D7: Túl szűk |
| 78 | Jármű aktiválása/inaktiválása | G | – | – | indoklás és üzleti ellenőrzés | R20 | D7: Túl szűk |
| 79 | Készletstatisztika és helyi készlethiány | G | Q(w) | Q(w) | csak tagsági raktárak, értékadatokkal | R21 | D3: Következetlen / részben túl szűk |
| 80 | Globális termékminimum és globális hiánylista | G | – | – | admin-only, manager tagsággal sem | R21 | D3: Következetlen / részben túl szűk |
| 81 | Termékstatisztika és ABC | G | Q(w) | Q(w) | tagsági készlet, ár és érték; globális minimum nem ugyanaz | R21 | D3: Következetlen / részben túl szűk |
| 82 | Partnerstatisztika és partnerforgalom | G | Q(w) | Q(w) | tagsági mozgások aggregátuma | R21 | D3: Következetlen / részben túl szűk |
| 83 | Kategóriastatisztika | G | G | – | globális minimumok, készlet és érték is | R22 | D3: Következetlen / részben túl szűk |
| 84 | Raktárstatisztika és kapacitásriport | G | G | – | bármely raktár/hálózat | R22 | D3: Következetlen / részben túl szűk |
| 85 | Termékleltárív, készlet- és mozgáskimutatás PDF | G | G | G | ugyanaz a globális olvasási kör, kérhető ár/személynév | R23 | D1: Túl széles / eltérő adathatókör |
| 86 | Minősítési munkalista PDF | G | G | G | globális; elrejthető oszlop nem jogosultság | R23 | D1: Túl széles / eltérő adathatókör |
| 87 | Kategória-, raktárstatisztika PDF és raktári leltárív | G | G | – | manager globális, workernek helyi felügyelőként sem | R23 | D3: Következetlen / részben túl szűk |
| 88 | Igénylista PDF | G | V | V | TransferIntentPolicy láthatóság | R23 | OK: Megfelelő |
| 89 | Kitárolási munkalap PDF | G | P(forrás) | P(forrás) | feladathoz kötött | R23 | OK: Megfelelő |
| 90 | Átvételi és kézi/fuvaros betárolási munkalap PDF | G | R(cél) | R(cél) | megálló/batch/tétel alapján | R23 | OK: Megfelelő |
| 91 | Teljes rakodólista és manifest PDF | G | P(forrás) | P(forrás) | teljes útvonal; címzett nem kapja meg pusztán R joggal | R23 | OK: Megfelelő |
| 92 | Raktári feladatszámlálók és speciális alaprajz-hivatkozások | G | a feladathoz tartozó P/R/O | a feladathoz tartozó P/R/O | a kapcsolt raktár és rekord ellenőrzött | R24 | OK: Megfelelő |

## B. Teljes javasolt célmátrix – még nincs implementálva

Minden A-beli auditponthoz tartozik célállapot. Az alábbi rövid kifejezésekben csak a felsorolt szerep/képesség enged; a többiek tiltottak. Az OK sorok változatlanok. A módosuló sorok üzleti indokát, kockázatát és tesztjét az ugyanazzal a D azonosítóval jelölt jegyzék adja meg.

| ID | Művelet | Céljog és adathatókör | Döntés/tesztcsomag |
|---|---|---|---|
| 01 | Vezérlőpult, globális készletmutatók és mozgásdiagram | A: G; M: saját raktár + GΣ; W: saját raktár mennyiségi adatai | D1 |
| 02 | Vezérlőpult személyes elrendezésének mentése | változatlan — az A mátrix teljes szabálya | OK |
| 03 | Gyorskereső oldalak és termékek | katalógus olvasása mindenkinek, ár nélkül; menü továbbra is szűrt | D1 |
| 04 | Saját profil megtekintése és szerkesztése | változatlan — az A mátrix teljes szabálya | OK |
| 05 | Jelszó, első jelszóbeállítás, kijelentkezés | változatlan — az A mátrix teljes szabálya | OK |
| 06 | Fióklista, adatlap, e-mail, hozzáférési előzmények | csak A, változatlan | OK |
| 07 | Fióklétrehozás és szerkesztés | csak A, változatlan | OK |
| 08 | Globális szerepkör és helyi tagság módosítása | csak A, változatlan | OK |
| 09 | Inaktiválás és újraaktiválás | változatlan; *védelmek kötelezők | OK |
| 10 | Jelszóbeállító link adminisztratív küldése | változatlan — az A mátrix teljes szabálya | OK |
| 11 | Fiók fizikai törlése HTTP-n | ne legyen új törlési útvonal | OK |
| 12 | Hozzáférési összesítők és raktári névsor JSON/HTML | globális változat marad A | OK |
| 13 | Saját raktári munkatársak és helyi szerepkörök olvasása | A vagy M+S(w), minimális adatok; írás nélkül | D8 |
| 14 | Általános szerepkör-súgó megnyitása | A/M/W: tiszta súgó; számlálók és lefúrás csak A | D9 |
| 15 | Termékkatalógus listája, adatlapja, keresési JSON | A/M: üzleti katalógus; W: ár nélküli katalógus, helyi készlet | D1 |
| 16 | Termék létrehozása | A vagy M | D2 |
| 17 | Terméknév, SKU, kategória szerkesztése | A vagy M | D2 |
| 18 | Egységár megtekintése | A vagy M; W mennyiségi munkához ár nem kell | D3 |
| 19 | Egységár módosítása | A vagy M | D2 |
| 20 | Termékminimum felülírása | A vagy M | D2 |
| 21 | Termékcsomagolás létrehozása, módosítása, eltávolítása | A vagy M; csomag kiválasztása munkavégzéskor továbbra is operátori | D2 |
| 22 | Termék törlése | A vagy M, meglévő törlési védelmekkel | D2 |
| 23 | Partnerlista, kereső és duplikációkeresés | operátori választó minimális adat; teljes kontakt A/M | D1 |
| 24 | Partner létrehozása | A vagy M | D2 |
| 25 | Partner szerkesztése | A vagy M | D2 |
| 26 | Partner archiválása, visszaállítása | A vagy M | D2 |
| 27 | Partner törlése | A vagy M, meglévő védelemmel | D2 |
| 28 | Kategórialista és hierarchia megtekintése | A/M teljes; W olvasási kategóriakatalógus | D10 |
| 29 | Kategória létrehozása és szerkesztése | változatlan A/M; mentéskori friss ellenőrzéssel | D11 |
| 30 | Kategória törlése | változatlan A/M, meglévő védelemmel | D11 |
| 31 | Raktárlista és adatlap, helyi készlet megtekintése | A: G; M/W: saját raktári olvasási változat | D1 |
| 32 | Raktár létrehozása | A/M; a létrehozás ne adjon automatikus helyi felügyeletet | D11 |
| 33 | Raktáradatok szerkesztése | A vagy M+S(w) | D4 |
| 34 | Raktár törlése | A vagy M+S(w), kizárólag meglévő védelmekkel | D4 |
| 35 | Alaprajz, állvány, rekesz és kapacitás olvasása | A vagy helyi tag az adott raktárban | D1 |
| 36 | Alaprajz és fizikai rendszer létrehozása/szerkesztése | A vagy M+S(w) | D4 |
| 37 | Rekeszparaméterek, terhelési határ szerkesztése | A vagy M+S(w), védelem változatlan | D4 |
| 38 | Tárhelyhez rendelés és felszabadítás | változatlan — az A mátrix teljes szabálya | OK |
| 39 | Terhelési eltérések olvasása, előnézete | változatlan — az A mátrix teljes szabálya | OK |
| 40 | Terhelésellenőrzés és felügyelői rendezés rögzítése | változatlan — az A mátrix teljes szabálya | OK |
| 41 | Közös készletlista, keresési találatok és összegek | A: G; M/W: saját raktár; W ár nélkül | D1 |
| 42 | Helyi minimum módosítása | A vagy M+S(w) | D4 |
| 43 | Mozgáslista, adatlap, kiadási forrástörténet | A: G; M/W: saját raktár, folyamat szerinti részletek | D1 |
| 44 | Készletegyenleg és részletes elérhetőség JSON | helyi olvasási hatókör, OUT forrás továbbra is P(w) | D1 |
| 45 | Manuális bevételezés és fizikai készletkönyvelés | A vagy R(cél) | D5 |
| 46 | Manuális többforrásos kiadás, előnézet és Smart Picking | változatlan — az A mátrix teljes szabálya | OK |
| 47 | Vevői visszáru rögzítése | A vagy R(cél), eredeti mozgáskorlát megtartva | D6 |
| 48 | Beszállítói visszáru rögzítése | A vagy P(forrás), közös kiadási forrásvédelemmel | D6 |
| 49 | Visszáru minősítési munkalista olvasása | helyi R/O/S(w) olvasás | D1 |
| 50 | Elkülönített visszáru felszabadítása | A vagy S(w) | D6 |
| 51 | Visszáru selejtezése | A vagy S(w); esetleges értékhatár külön döntés | D6 |
| 52 | Kézi bevételezés betárolási batch olvasása | változatlan — az A mátrix teljes szabálya | OK |
| 53 | Kézi/fuvaros betárolási ajánlás, célkeresés és előnézet | változatlan — az A mátrix teljes szabálya | OK |
| 54 | Kézi/fuvaros betárolás véglegesítése | változatlan — az A mátrix teljes szabálya | OK |
| 55 | Belső áthelyezés listája, forrásai és célajánlása | változatlan — az A mátrix teljes szabálya | OK |
| 56 | Belső áthelyezés ellenőrzése és végleges könyvelése | változatlan — az A mátrix teljes szabálya | OK |
| 57 | Átmozgatási igénylista, adatlap és események | változatlan — az A mátrix teljes szabálya | OK |
| 58 | Igény létrehozása | változatlan — az A mátrix teljes szabálya | OK |
| 59 | Igény jóváhagyása és elutasítása | változatlan — az A mátrix teljes szabálya | OK |
| 60 | Igény visszavonása | változatlan; kezdeményező nem egyenlő felügyelővel | OK |
| 61 | Forrásfoglalás olvasása/létrehozása/feloldása | változatlan — az A mátrix teljes szabálya | OK |
| 62 | Kitárolási feladat létrehozása | változatlan — az A mátrix teljes szabálya | OK |
| 63 | Kitárolás olvasása, ajánlása és végrehajtása | változatlan — az A mátrix teljes szabálya | OK |
| 64 | 2.0 fuvarlista és teljes fuvaradatlap | változatlan — az A mátrix teljes szabálya | OK |
| 65 | 2.0 fuvar létrehozása és tervmódosítás | változatlan — az A mátrix teljes szabálya | OK |
| 66 | Jármű választása, rakomány szerkesztése és megerősítése | változatlan — az A mátrix teljes szabálya | OK |
| 67 | Fuvarfeladás és tranzitba könyvelés | változatlan — az A mátrix teljes szabálya | OK |
| 68 | Célraktári átvétellista, részlet és átvételtörténet | változatlan — az A mátrix teljes szabálya | OK |
| 69 | Célraktári rész-/teljes átvétel könyvelése | változatlan — az A mátrix teljes szabálya | OK |
| 70 | 2.0 teljes fuvar visszavonása | ne vezessünk be ebben a fázisban | OK |
| 71 | Régi önálló átmozgatás olvasása és PDF | jelenlegi védelem marad; később kivezetési döntés | D12 |
| 72 | Régi önálló átmozgatás indítása és visszavonása | jelenlegi védelem marad; ne kerüljön a 2.0-ra | D12 |
| 73 | Régi önálló átmozgatás átvétele | változatlan a kivezetésig | D12 |
| 74 | Régi többmegállós terv mentése, indítása, visszavonása | kivezetésig ugyanilyen helyi védelem | D12 |
| 75 | Régi többmegállós megálló átvétele | változatlan a kivezetésig | D12 |
| 76 | Járműlista és kapcsolódó fuvarok JSON | A/M globális járműolvasás; W helyi P mellett aktív lista | D7 |
| 77 | Járműtörzs létrehozása és szerkesztése | A vagy M; változatlan verzió/idempotencia/aktív fuvarvédelem | D7 |
| 78 | Jármű aktiválása/inaktiválása | A vagy M; ne legyen új fizikai törlés | D7 |
| 79 | Készletstatisztika és helyi készlethiány | A: G; M: tagsági raktárak értékkel; W+S: helyi mennyiségi elemzés | D3 |
| 80 | Globális termékminimum és globális hiánylista | A/M: GΣ, W: – | D3 |
| 81 | Termékstatisztika és ABC | A: G; M: helyi értékes elemzés és jóváhagyott GΣ; W+S: csak mennyiségi elemzés | D3 |
| 82 | Partnerstatisztika és partnerforgalom | A/M helyi üzleti riport; W operatív partnerlista, pénzügyi riport nélkül | D3 |
| 83 | Kategóriastatisztika | M: helyi részlet + külön GΣ; W+S: helyi mennyiségi olvasás | D3 |
| 84 | Raktárstatisztika és kapacitásriport | M: helyi részlet + GΣ; W: helyi operatív kapacitás | D3 |
| 85 | Termékleltárív, készlet- és mozgáskimutatás PDF | azonos helyi hatókör mint képernyőn; ár csak A/M | D1 |
| 86 | Minősítési munkalista PDF | helyi R/O/S olvasás, azonos képernyőszabály | D1 |
| 87 | Kategória-, raktárstatisztika PDF és raktári leltárív | képernyővel azonos célhatókör; W helyi mennyiségi munkalap | D3 |
| 88 | Igénylista PDF | változatlan — az A mátrix teljes szabálya | OK |
| 89 | Kitárolási munkalap PDF | változatlan — az A mátrix teljes szabálya | OK |
| 90 | Átvételi és kézi/fuvaros betárolási munkalap PDF | változatlan — az A mátrix teljes szabálya | OK |
| 91 | Teljes rakodólista és manifest PDF | változatlan — az A mátrix teljes szabálya | OK |
| 92 | Raktári feladatszámlálók és speciális alaprajz-hivatkozások | változatlan — az A mátrix teljes szabálya | OK |

## Változtatási jegyzék: indok, következmény, folyamat, teszt

A D azonosító az A/B táblázat minden érintett sorára visszahivatkozik. A prioritás az implementáció sorrendje, nem automatikusan sérülékenységi súlyosság. Nincs ebben az auditban bizonyított P0 távoli jogosultságátvétel.

| ID / prioritás | Jelenlegi → cél; indok és biztonsági következmény | Érintett folyamat, fájl és végpont | Kötelező következő teszt |
|---|---|---|---|
| D1 / P1 | Globális közös olvasás → saját raktári operatív nézet, külön vezetői GΣ. Jelenleg a tagságkorlátozott elemzésből kizárt adatok a közös listából, vezérlőpultból vagy PDF-ből másik úton elérhetők. Ez a jelenlegi tág olvasási politika ténye, nem bizonyított, a jelenlegi szabályt megkerülő IDOR. A célállapotban valamennyi alternatív adatcsatornát együtt kell lezárni. | R3/R4/R5/R8/R10/R11/R12/R23: dashboard, products.*, stock.index, movements.*, quality-returns.index, kereső/egyenleg JSON, export.* és reports.stock/quality; a hivatkozott query-k és sablonok. | Két idegen raktár + tagság nélküli szerepek; HTML/lista/adatlap/suggest/JSON/diagram/PDF azonos hatókör, jogosulatlan ID helyettesítése és összesítők. |
| D2 / P1 | Worker globális törzsadatírása → A/M üzleti törzsadatkezelés. Napi kiadáshoz nem kell SKU-t, csomagméretet, árat, termékminimumot vagy partnerarchívumot módosítani. A törzsadat és műveleti kiválasztó különválasztása csökkenti a teljes készletre ható hibát. Partner felvitele előre vezetői feladat; új jóváhagyási modult itt nem javasolunk implementálni. | R4/R5: ProductController store/update/destroy és savePackaging; PartnerController store/update/destroy/archive/restore, termék- és partnerűrlapok/JSON. | Worker GET űrlap és közvetlen POST/PATCH/DELETE tiltott; manipulált price/min_stock_override/packaging payload; manager sikere; meglévő törlési és verzióvédelem. |
| D3 / P1 üzleti döntés | Manager globális elemzésekből részben kizárt, worker Q tagsággal értékadatot kap, más képernyők globális értéket adnak → egyetlen elemzési hatókör, M üzleti értékadat, W mennyiségi működés. M GΣ jogosultsága külön jóváhagyandó. A pénzügyi érték nem pusztán elrejthető oszlop: backend lekérdezésből/JSON/PDF-ből is ki kell venni. | R21/R22/R23, StockAnalysisScope, StockShortages, ProductAnalytics, PartnerAnalytics, CategoryStatistics/CategoryAnalytics, WarehouseStatistics, PDF-adatforrások, ProductAnalysisPresentation. | Requester/operátor/S/manager/worker kombinációk; nem tagsági raktár; global mód; ABC value/issue; rejtett oszlop mellett sem JSON/HTML forrásban ár; GΣ-ból nincs idegen raktári lefúrás. |
| D4 / P1 | Manager bármely raktár konfigurációját/minimumát írhatja → A vagy M+S az érintett raktárban. A globális vezetői cím nem felügyelet minden telephelyen. Nem vonjuk el a műveleti supervisor P/R/O/S jogaiból következő napi munkát. | R7/R8/R10, StockController::minimum, WarehouseController::update/destroy, floor-plan update/storeSystem/updateSystem, storage bin update, locations store/update. | M tagság nélkül, M csak Q/P/R, M S másik raktárban tiltott; M+S helyben enged; W+S konfigurációs írás továbbra tiltott; objektum más raktár azonosítójával nem cserélhető. |
| D5 / P1 | Manuális IN minden raktárban → A vagy receive(cél). A tényleges átvételt a célraktári átvevő végzi; a védett batch és külön betárolás marad. Nem kérünk minden IN-hez új vezetői jóváhagyási lépcsőt. | R11: InventoryMovementController::store, InventoryService::authorizeMovement/receiveManual, kétirányú választók; R13 ugyanazon receive jog. | Tagság nélküli/idegen raktári IN tiltás, receive helyben siker, célváltás, azonos UUID replay és jogvisszavonás, betárolás védett mennyisége. |
| D6 / P1 | Visszáru/quality/scrap globális közös jog → customer IN receive, supplier OUT pick, release/scrap supervise a mozgás raktárában. A beszállítói visszáru tényleges kiadás: a sima OUT-nál szigorúbb forrásjogot nem kerülheti meg. Meg kell őrizni az eredeti mozgás, visszaküldhető mennyiség, védett készlet és napló összes korlátját. | R12: MovementReturnController, ReturnQualityController, InventoryService::recordReturn/processReturnQuality, ReturnQualityListing; supplier OUT forráshoz a meglévő közös kiadási védelmet kell használni, új ledger nélkül. | Q-only ne adhasson ki supplier returnt; receive ne selejtezhessen; worker+S helyben jogosult; idegen mozgás ID; részleges visszáru, karantén, készletforrás, kétszeri beküldés, visszavont szerep. |
| D7 / P2 | Járműtörzs csak A, manager olvasás is pickhez kötött → A/M üzleti flottakezelés. A közös globális járműtörzs indokolt kivétel; nem ad forrásraktári fuvarfeladási vagy adminisztrációs jogot. A kapacitás/aktív fuvar/indoklás/verzió/idempotencia védelem maradjon. | R20: VehicleController page/index/relatedShipments, VehicleRegistry::authorizeManage/save, VehicleListing; shipment-plans/vehicles GET/POST/PATCH. | M tagság nélkül láthat/kezelhet járművet, de nem láthat idegen fuvarrészletet és nem adhat fel fuvart; W tiltott írás; inaktiválás aktív felhasználásnál meglévő szabály szerint. |
| D8 / P2 | Nincs helyi munkatárs-olvasás managernek → A vagy M+S(w) minimális, csak olvasó névsor. Nem teljes UserController/index/show megnyitása! Ne szivárogjon más raktár, e-mail, audit vagy globális fiókállapot-történet. | R2: külön helyi olvasási kontraktus a meglévő tagságmodellel; AccessOverviewController::members mintának használható, jelenlegi adminvégpont védeleme marad. | M+S saját névsor, másik warehouse_id tiltott; M Q-only tiltott; POST szerepmódosítás továbbra A; kimeneti mezők és lapozás, nincs cross-warehouse eager load. |
| D9 / P2 | Teljes szerepköroldal csak A → általános leírás használható A/M/W fióknak, fiókszámlálók és felhasználói lefúrás csak A. A jelenlegi admin endpoint megnyitása önmagában adatot szivárogtatna: adatforrást és sablont is külön kell választani. | R2: RoleOverviewController, users.roles, roles*.blade, role-catalog.js, RoleReference. | Guest/inaktív/pending tiltás; worker súgó működik, de HTML/JSON forrás sem tartalmaz counts/context/fióklinket; adminnézet változatlan. |
| D10 / P2 | Worker nem nyithat kategórialistát/raktáradatlapot, miközben más kapcsolódó felületeket olvashat → szétválasztott olvasási és írási route/policy. A globális kategóriakatalógus operatív tájékozódás; készlet/érték nem jár automatikusan vele. | R6/R7 és AppNavigation; category index, warehouse read-only saját raktári változat. | Worker csak olvas; rejtett művelet közvetlen URL-je/POST-ja is tiltott; saját raktár részlete elérhető, másiké nem. |
| D11 / P1 technikai | Több master-data route ellenőriz, de a későbbi lock alatt nincs currentActor + friss szerep ellenőrzés. A MasterDataEditor verziókonfliktust véd, nem jogosultság-visszavonást. Statikusan azonosított TOCTOU-ablak; most nem reprodukáltuk versenyeztetett kéréssel. A már belépett, közben lefokozott manager írásának kizárása legyen egységes. | R4/R5/R6/R7/R8/R10; MasterDataEditor::update, StockController::minimum és az egyéb CRUD tranzakciók. Az új UserAccess/workflow minta használható; globális DB-zár bevezetése helyett dokumentált zárolási sorrend kell. | Barrieres MySQL: middleware után szerep/inaktiválás/access_version/tagság változik, az írás lockja előtt; tiltás + nulla üzleti változás. A szabály minden érintett D2/D4 és kategória/raktár master műveletre vonatkozzon. |
| D12 / P2 | Legacy és 2.0 eltérő készlet-/visszavonási folyamat → explicit kivezetési döntés és külön endpointok. A régi cancel nem a 2.0-s fuvar visszavonása. A jelenlegi ellenőrzések nem adnak általános grantet a régi végponton keresztül. | R19: InventoryTransferController/InventoryService és ShipmentController/ShipmentService; type/mode őrök. | 2.0 rekord beküldése legacy start/receive/cancel útvonalra; tiltás és nulla könyvelés; jogosult legacy működés csak a kivezetésig; címzett nem kap teljes fuvarmanifestet. |
| D13 / P3 feltételes | A verified middleware jelenléte nem e-mail-ellenőrzési kényszer, mert User nem MustVerifyEmail. Ez csak akkor hibás elvárás, ha üzleti követelmény az e-mail birtoklásának igazolása. Ne keverjük az első saját jelszóval. | R1: User, routes/auth.php, bootstrap/app.php; jelszókiadási módok. | Követelmény esetén külön verified/unverified szerepmátrix; a helyi ideiglenes jelszavas belépés maradjon használható a jóváhagyott kiadási mód szerint. |

## Helyi szerepek, kombinációk és öt képesség

| Helyzet | Most igazolt szabály | Célállapot |
|---|---|---|
| Nincs tagság, W | Közös listák, árak, termék/partner CRUD, IN/visszáru/quality; új elemzések és helyi feladatok tiltottak | Katalógus/saját profil/súgó; raktári könyvelés és más raktár készletadata tiltott |
| Nincs tagság, M | Előzőeken túl kategória/raktár CRUD, helyi minimum bármely raktárban, globális kategória/raktárriport; nincs járműkezelés, új helyi elemzés | Üzleti törzsadat/flotta + jóváhagyott GΣ; nincs helyi raktári írás helyi S nélkül |
| Egy helyi requester | Új elemzések elérhetők a tagsági raktárra; nincs P/R/O/S művelet | Igénylés és saját raktári operatív olvasás; nem pénzügyi elemzési grant |
| Dispatch operator | P és O és Q helyben | Megmarad; IN/selejtezés nem jár vele |
| Receiving operator | R és O és Q helyben | Megmarad; IN/customer return céljoga is R |
| Több szerep egy raktárban | Képességek uniója, nem emberszám-összeg | Megmarad |
| Eltérő szerep A/B raktárban | Az adott művelet raktárának szerepe számít | Megmarad; P(A) nem R(B), S(A) nem S(B) |
| W + supervisor | Helyi jóváhagyás, foglalás, feladatkiadás, feladás is engedett | Napi S műveletek + helyi quality/scrap; nem globális user/törzsadat/értékgrant |
| M helyi S nélkül | Globális CRUD létezik, helyi workflow S műveletek nem | Globális üzleti törzsadat létezik; helyi konfiguráció és döntés továbbra S-hez kötött |
| Inaktív / első jelszóra vár | Web middleware elutasít / jelszóbeállításra irányít; tagság tárolva marad | Megmarad, használható jogként nem számítható |
| Részleges visszavonás | UserAccess verzióemelés után régi session megszűnik; új belépéskor megmaradt szerep használható; workflow friss szerepet olvas | Megmarad, D11 kiterjesztés a master-data írásokra |

**Az öt képesség megfelelő a fizikai workflow magjához, de nem teljes üzleti engedélykatalógus.** A request minden érvényes helyi szerepben szerepel; ezért elemzési alapként inkább „valamilyen helyi tagság” jelentésű, és nem bizonyít elemzői vagy pénzügyi felhatalmazást.

Javasolt első megoldás: nem új szerepkör, hanem közös olvasási/pénzügyi/konfigurációs policy a meglévő globális szerep és tagság/S kombinációjából. Ez nem igényel új tagsági adatmodellt. Alternatíva csak jóváhagyott igény esetén: explicit read_analytics, view_value, manage_configuration képesség a központi CAPABILITIES térképben, a meglévő szerepekhez rendelve. A jelenlegi többes helyi szereptárolás miatt ez önmagában nem követel új táblát, de a policy-kat, navigációt, teszteket és jelentéseket mindenhol frissíteni kell; külön auditált értékszemélyenkénti granthez már új adatséma és újabb biztonsági feladat kellene. Általános egyéni jogosultságszerkesztőt nem javaslunk.

## Biztonsági következtetések és RoleReference-egyezés

1. A globális „common” CRUD, IN, return és quality jogosultság valóban szerveroldali grant, nem pusztán elrejtett gomb hibája. A role middleware és FormRequest authorize=true együtt ilyen széles működést ad. Üzleti újraszabályozást igényel.
2. A lokális workflow-knál látható query-scope és íráskori Gate nem csak menüellenőrzés. Általános, tetszőleges idegen rekordra működő P/R/S-megkerülést az átnézett minták és a futtatott tesztek nem igazoltak. Ez nem teljes IDOR-mentességi bizonyítvány.
3. Konkrét eltérés a kézi OUT és supplier return között: az OUT pick jogot kér, a return nem. A ReturnQualityController és MovementReturnController már használ currentActor-t: ezért itt **nem** hiányzó session-verzióellenőrzést állítunk, hanem hiányzó helyi/üzleti műveleti korlátot.
4. A scoped új elemzés tiltása nem adatvédelmi határ, amíg ugyanaz a készlet/ár/másik raktári adat a globális stock/product/movement/dashboard/PDF csatornán elérhető. Nem elég egy új statisztikai policy.
5. A nézetválasztó, mezőrejtés, PDF show_prices=false és navigációs rejtés nem adatszintű jogosultság. A backend kimeneti mezőit és aggregátumait kell korlátozni.
6. A 48 soros RoleReference fő állapotai az átnézett szerveroldali szabályokkal összhangban vannak; a most talált üzleti problémát nem szabad a mátrix átírásával „kijavítani”. A sorok viszont túl tömörek teljes audithoz: termék/partner read-write-delete, ár/minimum, quality release/scrap, raktári read/config és vezetői vs. munkalap PDF most külön auditpontot kapott.
7. A documents.transfer sor belső „intent-view” kategóriakódja félrevezető lehet karbantartáskor: ténylegesen InventoryTransferPolicy::view kell, nem a kezdeményezői igénykivétel. A jelenlegi sor szövege a forrás/céljogot leírja; működési megkerülést ez önmagában nem jelent.
8. Az actor nélküli vagy integer actoros régi szolgáltatáshívás nem önálló, nyilvános API-grant. Az auth-kontroller és service együtt vizsgálandó. Új integráció ne használja engedélyezés nélkül ezeket a régi belső útvonalakat.
9. Az adatok tenant-szerű teljes izolációja ma nem megvalósított követelmény a közös katalógus/stock vonalon. Ha ez a kívánt cél, dokumentált új hatókör szükséges, nem korábbi működésre ráolvasott garancia.

## Jóváhagyást igénylő üzleti döntések

- A globális M szerep központi üzleti vezetőt vagy telephelyvezetőt jelent? A javaslat: közös törzsadat/flotta és GΣ, de helyi művelethez helyi jog. Ha kizárólag telephelyvezető, GΣ maradjon admin-only.
- Mely hálózati aggregátumokat és ár/értékadatokat olvashat M, és engedhető-e azok lefúrása? Alapjavaslat: GΣ minimum/hiány és jóváhagyott vezetői összesítő, idegen raktári névsor vagy műveleti részlet nélkül.
- Kell-e operátornak egységár? Alapjavaslat: nem; munkalap és kiadás ár nélkül teljesíthető. Ha igen, termékár és teljes raktári készletérték ne legyen automatikusan azonos grant.
- A helyi supervisor lehet-e minősítő/selejtező worker globális szereppel? Javaslat: igen, helyben; értékhatáros kettős jóváhagyás csak külön elfogadott üzleti követelményként, most nem fejlesztendő.
- Ki módosíthat helyi minimumot és fizikai terhelési konfigurációt? Alapjavaslat A vagy M+S, a készletműveletre jogosító O ne legyen konfigurációs jog.
- Megmaradnak-e a legacy folyamatok? A kivezetés legyen külön adat- és munkafolyamatdöntés; 2.0 fuvarcancel nem vezethető be jogosultsági javításnak álcázva.
- Kell-e a súgó minden használható fióknak? Javaslat igen, személyes/adminadatok nélkül. Kell-e e-mail-ellenőrzési kényszer? Ez külön követelmény az első jelszótól.

Ezek nem a jelenlegi auditot blokkoló kérdések: a táblázatok a fenti alapjavaslatot adják, a következő implementáció előtt kell jóváhagyni az eltéréseket.

## Implementációs és regressziós sorrend – nem végrehajtott terv

1. Rögzített üzleti döntésekből központi read/manage/finance scope és külön CRUD policy; endpoint-onkénti kontraktuslista. Csak ezután a szerepkörleírás és menü frissítése.
2. P1: törzsadat és helyi konfiguráció jogainak szűkítése, friss tranzakciós actor-ellenőrzés; IN/return/quality egységes helyi határ. A meglévő készletkönyvelő szolgáltatások újrahasznosítása.
3. P1: közös listák, adatlapok, gyorskeresők, egyenleg, dashboard és exportok egységes scope-ja. Ár/érték a szerveroldali projekcióban korlátozva; nem csak Blade x-show.
4. P2: flotta vezetői kezelése, helyi névsor olvasás, tiszta szerepkör-súgó, olvasási útvonalak szétválasztása. Nincs új RBAC-admin.
5. Paraméterezett pozitív/negatív teszt: A/M/W × nincs/Q/P/R/S/összetett/másik-raktári tagság × aktív/inaktív/pending/elavult verzió. Minden módosító HTTP metódus közvetlenül, nem csak UI-gomb.
6. Folyamatregresszió: manuális IN → védett batch → részleges putaway; OUT több forrásból; customer/supplier return → quality; igény → foglalás → picking → fuvar → dispatch → részleges receiving → putaway. Nulla dupla foglalás/könyvelés.
7. MySQL barrieres próbák: már hitelesített kérésben globális és részleges helyi jogvisszavonás; ellenőrzés és lock közötti szerepváltás; megmaradt szereppel új belépés; idempotens replay jogosultsági ellenőrzéssel.
8. Dokumentumparitás: ugyanazon személy, szűrő és rekordhalmaz HTML/JSON/PDF változata; idegen azonosító és a másik oldalról látható fuvar összesítője; számláló és ár ne szivárogjon. Playwrightban menü, műveleti panel, direkt URL és késői aszinkron válasz.
9. Build, célzott majd teljes Laravel/Playwright/MySQL zárás a következő, tényleges módosítás után. A 9/D.5 teljes alkalmazás- és PDF-zárást ez az audit nem helyettesíti.

## Forrásjegyzék – a mátrix R hivatkozásai

A gyökér a repository. A route-nevek a routes/web.php és routes/auth.php fájlban kereshetők. A resource route minden releváns index/create/store/show/edit/update/destroy tagja az adott sorcsalád része, ahol a route except/only nem veszi ki.

- **R1:** app/Models/User.php (ROLES, ROLE_DESCRIPTIONS, isActive, isUsableAdministrator, hasWarehouseCapability); app/Models/WarehouseMembership.php (ROLES, CAPABILITIES); app/Http/Middleware/EnsureActiveSession.php, RoleMiddleware.php; bootstrap/app.php; routes/auth.php; app/Http/Controllers/ProfileController.php; app/Services/UserAccess.php::updateProfile; Auth/PasswordController.
- **R2:** routes/web.php admin csoport; UserController (index/show/create/store/edit/update/access/passwordLink); UserAccess (create/update/setActive/sendPasswordLink, administer/assertAdmin); AccessOverviewController (__invoke/members); RoleOverviewController::__invoke; Queries/AccessOverview; Support/RoleReference; resources/views/users/* és components/user-layout.
- **R3:** DashboardController; Queries/DashboardOverview::data/productAlerts/categoryAlerts; DashboardLayoutController; Support/AppNavigation::groups/warehouseTaskHome; AppSearchController::index; Support/AppSearch::results; dashboard/* és komponensnavigáció.
- **R4:** ProductController index/show/store/update/destroy/savePackaging; product form, cards, listing; Queries/ProductListing, InventoryMetrics; Services/MasterDataEditor::update/assertCurrent. routes products.*.
- **R5:** PartnerController index/store/update/destroy/duplicates/archive/restore/changeState; Http/Requests/PartnerRequest::authorize; Queries/PartnerListing; PartnerDuplicateCheck. routes partners.*.
- **R6:** CategoryController index/store/update/destroy/statistics; Http/Requests/CategoryRequest; kategóriák admin,manager route-csoportja; CategoryTree és hierarchiavédelem.
- **R7:** WarehouseController index/show/store/update/destroy/inventoryPreview/statistics; Http/Requests/WarehouseRequest; Queries/WarehouseStockListing, WarehouseStatistics; warehouses.* admin,manager route-csoport.
- **R8:** WarehouseFloorPlanController show/update/storeSystem/updateSystem és speciális forrás-/cél-alaprajzok; WarehouseStorageSystemController show/capacity/updateBin; WarehouseLocationController index/show/store/update/place/release; WarehouseCapacity, WarehouseFloorPlan, WarehouseStorageDesigner; WarehouseRelocationPolicy::authorize. A közös olvasó route-ok INVENTORY_ROLES, a konfiguráció admin,manager; place/release külön O.
- **R9:** WarehouseLoadVerificationController/PageController; WarehouseLoadVerificationPolicy::read/canVerify/verify; WarehouseLoadVerificationService; warehouses.load-checks.*, warehouse-load-verifications.*.
- **R10:** StockController::index/minimum; Queries/StockListing; Support/StockListContext; InventoryMetrics; stock.index és stock.minimum.
- **R11:** InventoryMovementController index/show/stock/store és OUT előnézet/források; InventoryService::recordMovement/receiveManual/authorizeMovement; WarehouseStockAvailability; SmartPicking; Queries/MovementListing. routes movements.*; IN és OUT külön service-ág.
- **R12:** MovementReturnController::create/store; ReturnQualityController::store/process; InventoryService::recordReturn/processReturnQuality; ReturnQualityQueueController; Queries/ReturnQualityListing; movements.return.*, movements.quality.store, quality-returns.index. A két kontroller currentActor hívását is vizsgáltuk.
- **R13:** ManualReceiptController; ManualReceiptPutawayService::authorize/recommendations/locations/preview; ShipmentReceiptPutawayController; ShipmentReceiptPutawayReader/Service; ReceiptPutawayCargo; SmartPutaway; ShipmentPolicy::putawayInWarehouse/putawayReceiptItem; movements.in.receipts.* (/movements/in/receipts) és shipment-receipt-items putaway route-családok.
- **R14:** WarehouseRelocationController; WarehouseRelocationPolicy; WarehouseRelocationService, WarehouseRelocationSources, WarehouseStockAvailability; warehouse-relocations.* és warehouse-relocation-pages.*.
- **R15:** TransferIntentController/PageController; TransferIntentPolicy visibleTo/create/approve/reject/cancel/reserveStock/releaseStock; TransferIntentService::transition; TransferStockReservationController/Service; TransferWorkflowOperations::currentActor/run; transfer-intents.*.
- **R16:** WarehouseTransferTaskController, WarehousePickingPageController; WarehouseTransferTaskService; TransferIntentPolicy::createPickingTask/viewPickingTask/executePickingTask/visiblePickingTasks; picking-task és warehouse-picking-pages.*.
- **R17:** ShipmentPlanningController; ShipmentPlanPageController; ShipmentPolicy viewAnyPlan/viewPlan/visiblePlans/createPlan/managePlan/dispatchPlan; ShipmentPlanningService create/updateDeparture/attach/detach/reorder/selectVehicle/saveCargoItem/confirmCargo/dispatch; ShipmentDispatchService; ShipmentCargoPreparation; ShipmentPlanReader/Readiness; shipment-plans.* és shipments.* új oldalak.
- **R18:** ShipmentReceivingController; WarehouseReceivingPageController; ShipmentReceivingReader/ShipmentReceiving; ShipmentPolicy::receivingWarehouseIds/receiveStop/receiveInWarehouse; stops.receiving és stops.receipts végpontok.
- **R19:** InventoryTransferController; InventoryTransferPolicy visibleTo/view/create/start/complete/cancel; InventoryService startTransfer/finalizeTransfer; ShipmentController; ShipmentService save/start/receive/cancel és requireLegacy; routes transfers.* és shipments régi POST/PATCH végpontjai.
- **R20:** VehicleController page/index/store/update/relatedShipments; VehicleRegistry::save/authorizeManage; VehicleListing::filters/paginate; ShipmentPolicy::viewAnyPlan/visiblePlans; vehicle-pages.index és shipment-plans.vehicles.*.
- **R21:** StockAnalysisController, ProductAnalysisController, PartnerAnalysisController; Support/StockAnalysisScope::__construct/global/products/rows/receiptWarehouseIds/navigationAllowed; Queries/StockShortages, StockAnalytics, ProductAnalytics, PartnerAnalytics; stock.statistics/shortages, products.statistics/abc, partners.statistics.
- **R22:** CategoryController::statistics; CategoryStatisticsListing::data, CategoryStatistics::rows (global_metrics és lokális metrics külön), CategoryAnalytics; WarehouseController::statistics; WarehouseStatistics és StockDistribution.
- **R23:** ExportController inventoryPdf/movementsPdf/transferPdf/warehouseInventoryPdf/warehouseStatisticsPdf; ReportPdfController intents/stock/category/quality/picking/receiving/putaway/manualPutaway/manifest; ShipmentController::pdf; PDF options és pdf/* sablonok. reports.*, export.*, warehouses.inventory-pdf/statistics-pdf, shipments.pdf.
- **R24:** WarehouseTaskCountsController, WarehouseOpenTaskCounts; WarehouseFloorPlanController picking/putaway/manualPutaway/relocation, kapcsolatellenőrzés; AppNavigation raktári feladatfülei.

## Futtatott ellenőrzés és munkafa

A jelen auditban a meglévő, izolált Laravel-készlet futott: **239 sikeres teszt, 2893 ellenőrzés, 70,19 másodperc**. Szűrő: UserAccessTest, UserManagementTest, WarehouseMembershipRolesTest, RoleOverviewTest, AccessOverviewTest, LegacyTransferAccessTest, TransferIntentWorkflowTest, ShipmentPlanningTest, StockAnalysisTest, ProductAnalysisTest, PartnerAnalysisTest, MovementReturnTest, ReturnQualityTest, ReturnQualityConfirmationTest, ReportPdfTest, WorksheetPdfTest. Napló: storage/framework/testing/9d47-audit-tests.txt. A phpunit.xml külön SQLite-kapcsolatot ír elő; nem a Laragon üzleti adatbázisa futott.

A kapcsolódó MySQL konkurenciaforrásban a már hitelesített picking/receiving és részleges tagság-visszavonás próbáit statikusan vizsgáltuk. **Ebben az auditban nem futott új MySQL-konkurencia- vagy Playwright-csomag**, nem készült új exploit/próbakód, és nem futott production build, mert az alkalmazás nem változott. A 9/D.4.6 korábbi 111 Playwright / 382 MySQL eredmény nem e fázis új mérési eredménye. A D11 master-data versenyablak még külön reprodukciót igényel.

Csak ez az új dokumentáció készült. Alkalmazáskódot, meglévő tesztet, szabályt vagy RoleReference sort nem módosítottunk. A helyi üzleti adatbázison nem futott reset, migráció vagy seeder. Az elkülönített tesztek saját sémát és tesztadatokat készítettek. Nincs függőségtelepítés, commit/push/merge vagy ágváltás; a korábbi módosítások megmaradnak. Képernyőkép-, PNG- vagy ZIP-átadás nincs.

## 9/D.4.8/A – Megvalósítási hivatkozás

Az A mátrix a 9/D.4.7 történeti kiinduló állapota, a B mátrix az akkor javasolt teljes célállapot. A D2/D4/D5/D6/D11 időközben megvalósított részét, mind a 92 auditpont aktuális státuszát és a futtatott teszteket az [írási jogosultságok dokumentációja](jogosultsagi-rendszer-irasi-jogok.md) tartalmazza. A többi terület ettől még nem tekinthető implementáltnak.

## 9/D.4.8/B – Aktuális olvasási szabályok

A fenti felmérés és mérési eredmény történeti állapot. Az olvasási hatókörök, a mezőprojekciók és mind a 92 pont következő állapota az [olvasási jogosultságok dokumentációjában](jogosultsagi-rendszer-olvasasi-jogok.md) található. Az A szakasz írási védelmei megmaradnak; C és a teljes 9/D.4.9 zárás külön munka.


## 2026. december 6. – Kapcsolódó C szakasz

A fenti audit/futtatási eredmény történeti állapot. A D7–D10 megvalósítása és mind a 92 pont aktuális A+B+C státusza a [raktárvezetői és katalógus-jogosultságok jelentésében](jogosultsagi-rendszer-vezeto-es-katalogus.md) található. A hat hátralévő pont implementálva, az aktuális referencia 61 műveletet tartalmaz. Ez nem teljes kiadási vagy biztonsági tanúsítás; a 9/D.4.9 zárás külön feladat.
