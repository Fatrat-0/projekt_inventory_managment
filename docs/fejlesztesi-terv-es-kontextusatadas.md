# Inventory App – fejlesztési terv és kontextusátadás
## A 9/E. szakasztól a szakdolgozati kiadásig

**Belső verzió:** v1.3 – a 9/E.4.3.1 dokumentációs lezárása és Git-mérföldkő előkészítése, 2026. december 26.
**Eredeti rekonstrukció:** 2026. december 26. Az állandó elérési út a felhasználó átnevezése után: `docs/fejlesztesi-terv-es-kontextusatadas.md`.
**Cél:** a projekt központi, folyamatosan karbantartott fejlesztési terve és kontextusátadása. A részletes követelmények és a szakdolgozati kiadásig vezető koncepció megmaradnak.

**Aktuális kiindulópont:** a 9/E.1–3 és 9/E.4.1–2 megvalósítása dokumentált; a 9/E.4.3 és 9/E.4.3.1 működő, automatizáltan ellenőrzött munkafájlállapot. A 9/E.4.3.1 a vizsgált hatókörben dokumentációsan Lezárva, commitolásra előkészített. A felhasználó a jelen feladatban megerősítette a mobilkártyák, dátum/színek, nagy zoom, gombon belüli spinner és vizsgált lejárat elfogadását. A Git-lezárás még nem történt meg; a fizikai/a11y/alvás-próbák és teljes integráció megmaradnak. Az időzóna továbbra is **9/E.4.3.2**, az idegen munkamenetek adminisztrációja **9/E.4.4**, az együttes zárás **9/E.4.5**. Elfogadott sorrend: 9/E.4.3.2 → 9/E.4.4 → 9/E.4.5. Következő feladatként kizárólag az időzóna műszaki felmérése és tervezése indulhat külön utasításra; most ezt sem kezdtük el.

> **Az értelmezés sorrendje:** aktuális kód és legfrissebb, az adott tárgyra vonatkozó dokumentált eredmény → a 18. fejezet bizonyítékjegyzéke → korábbi részjelentések → rekonstruált tervezési szöveg. A „Lezárva” egy megjelölt fejlesztési hatókör lezárását jelenti, nem automatikusan éles telepítést, teljes kézi elfogadást vagy Git-merge-et. Az 1–17. fejezet követelményei között vannak korábbi javaslatok is; az el nem fogadott bővítések nem válnak kötelezővé ettől a konszolidációtól. A 18. fejezet rögzíti az eltéréseket, döntéseket és bizonyítékokat. Ez dokumentációs felmérés, nem új biztonsági minősítés vagy most lefuttatott alkalmazásteszt.

---

## 1. Projektcél és kiadási stratégia

A projekt egy magyar nyelvű, webes, több raktár kezelésére alkalmas készletgazdálkodási és raktári munkafolyamat-rendszer. Egyúttal BSc mérnökinformatikus szakdolgozat alapja. A korábbi rekonstrukció PTE MIK intézményt nevezett meg; ezt a vizsgált repó nem igazolja, ezért az intézményi részleteket a szerzőnek kell megerősítenie (B-059).

A cél **nem a lehető legtöbb funkció**, hanem egy szakmailag koherens, megbízható, ellenőrizhető és bemutatható, lehetőleg v1.0.0-val lezárható alkalmazás:

- helyes készlet- és kapacitásszámítások, tranzakciós védelem;
- jól elhatárolt globális és raktárszintű jogosultságok;
- teljes felhasználói fiókéletciklus, biztonságos hitelesítés;
- áttekinthető, következetes, reszponzív, magyar felület;
- értelmes statisztikák, ABC-elemzés és testreszabható PDF-dokumentumok;
- biztonságosan üzemeltethető, menthető és visszaállítható alkalmazás;
- reprodukálható tesztek és dokumentáció;
- világos határ a megvalósított funkciók és a jövőbeli ötletek között.

A rekonstruált tervben kb. 35–40 oldalas várható terjedelem szerepel; az ezt alátámasztó konzulensi vagy hivatalos előírás a vizsgált repóban nem található. Ez ellenőrizendő tervezési adat, nem igazolt követelmény (B-059). A lényeg a probléma, tervezés, adatmodell, üzleti folyamatok, technikai döntések és ellenőrzés bemutatása; hosszú kódlisták helyett csak a különösen érdekes részletek kerüljenek ábrába, a többi szükség esetén mellékletbe. A dolgozat alapjául lehetőleg stabil, lezárt kódállapot szolgáljon. A mindenkori hivatalos egyetemi követelményeket külön kell ellenőrizni.

### 1.1 Technikai és munkakörnyezeti kontextus

A korábbi beszámolók alapján:

- Laravel, PHP, MySQL (Laragon Windows fejlesztői környezet), Blade, Alpine.js, Vite.
- Helyi repo: `C:/laragon/www/inventory-app`; alkalmazás: `http://inventory-app.test`.
- A Laravel tesztek SQLite-ot és elkülönített MySQL-környezetet is használnak; Playwright böngészős regressziók; külön MySQL-konkurenciatesztek.
- PDF-generálás Dompdf-fel, közös előnézet és testreszabási panel.
- A tényleges keretrendszer- és függőségverziókat, adatbázis- és session-konfigurációt mindig az aktuális repo alapján kell ellenőrizni (composer.lock, package lock, config, migrációk, futtatók).
- A 9/E eredeti feature ága: `feature/adatvedelmi-es-biztonsagi-velegesites`. A most ellenőrzött ág ugyanez, HEAD: `a005f43820ff3556c0cd788ce1db8ccfb4e5532f`; 317 korábban meglévő módosított/új Git-bejegyzéssel és üres staginggel indult a dokumentációs feladat. Ez nem új, lezárt release-commit.

### 1.2 Mire támaszkodhatunk az eddigi eredményekből?

A felhasználó által korábban bemásolt jelentések szerint elkészült:

- **9/A:** felhasználókezelés, hozzáférésbiztonság, többes raktári szerepkörök, audit.
- **9/B:** közös listakomponensek, kétszintű rendezés, mezőválasztók, táblázat/kártya, visszanavigálás, egységes űrlapok, reszponzivitás.
- **9/C:** készletmutatók egységesítése, hierarchikus kategóriastatisztika, diagramok, PDF-ek, teljes záróregresszió.
- **9/D.1–4:** készletstatisztika és utánpótlás, termékstatisztika és ABC, partnerstatisztika, felhasználói hozzáférések és szerepkörök, a jogosultsági rendszer részletes üzleti és technikai auditja és korrekciója.
- **9/D.5:** riportok és közös PDF-előnézet véglegesítése.
- **9/E.1–3:** a felhasználó pontosítása szerint a biztonsági és adatvédelmi audit, a fiók- és jelszóbiztonság, valamint a kétlépcsős hitelesítés lezárva.
- **9/E.4.1–2:** a munkamenet-architektúra, valamint a saját munkamenetek és eszközök kezelése lezárva.
- **9/E.4.3–9/E.4.3.1:** az időkorlátok, figyelmeztetések és stabilizálás megvalósultak; a legfrissebb célzott eredmények és a részben hátralévő kézi elfogadás a 18.2-ben szerepelnek. A 9/E.4.3.2, 9/E.4.4 és 9/E.4.5 még hátravan. A korábbi teljes futások nem a jelenlegi teljes munkafa friss tesztbizonyítékai.

A 9/D.5 záráskor jelentett, történeti referenciaeredmények (nem most futtatott tesztek):

| Ellenőrzés | Jelentett eredmény |
|---|---:|
| Teljes Laravel | 1605 teszt, 21 431 ellenőrzés |
| Teljes Playwright | 531/531, 76 fájl, 37,5 perc |
| Playwright hibás / kihagyott / retry | 0 / 0 / 0 |
| Izolált MySQL | 570 sikeres |
| PDF-regresszió | 150 teszt, 3840 ellenőrzés |
| Üzleti konkurenciapróbák | 244 sikeres |
| A/B/C jogosultsági konkurencia | 10 / 6 / 9 sikeres |
| Készlet/PDF/partner-pillanatképek | 9 sikeres |
| Production build és diff-ellenőrzés | sikeres |

Ezek nem kötelezően elérendő új darabszámok, és egyes tesztcsomagok átfedhetik egymást. Az aktuális ág saját tesztleltárát kell használni.

Ismert korábbi korlátok és nyitott megfigyelések:

- A Dompdf nagy, szinkron riportjai növekvő memória- és időigényűek; az egy oldalnál magasabb táblázatcellák problémásak lehetnek. A natív PDF-olvasók működése böngészőfüggő.
- Egy korábbi, Laragon-újraindítás utáni `ERR_TOO_MANY_REDIRECTS` jelenséget nem sikerült reprodukálni. Nem tekinthető kijavítottnak. A dokumentált regressziókban a lejárt munkamenet szabályos loginra irányítást eredményezett. Nem szabad az APP_URL/session beállításokat találgatás alapján módosítani.
- Nem készült teljes, független behatolási teszt, GDPR-tanúsítás vagy éles terhelési benchmark. A sikeres tesztcsomag nem jelent általános sebezhetetlenséget.

---

## 2. Megőrzendő üzleti, biztonsági és UX-szabályok

Ezek az alapelvek nem veszhetnek el az új funkciók miatt.

### 2.1 Hozzáférési modell

A korábbi 92 műveletre bontott jogosultsági audit eredményei az irányadók; az aktuális szabályok forrása mindig a szerveroldali kód.

- Globális szerepkörök: **Adminisztrátor (admin), Raktárvezető (manager), Raktáros (worker)**.
- Egy munkatárs ugyanabban a raktárban több helyi szerepkört kaphat: **Igénylő, Kitároló, Átvevő, Felügyelő**. Ezekhez a meglévő öt képesség (request, pick, receive, operate, supervise) tartozik, a pontos leképezést ellenőrizni kell.
- A helyi képességek összeadódnak, de csak a saját raktárra vonatkoznak. Egy manager nem automatikusan helyi supervisor. Egy worker helyi supervisor lehet az operatív jogosultságokon belül.
- Globális törzsadat- és flottakezelés az admin/manager hatáskörében, a raktárkonfiguráció admin vagy manager + helyi supervise feltételhez kötve, az elfogadott audit szerint.
- A manuális bevételezés és vevői visszáru receive, a beszállítói visszáru pick, a felszabadítás/selejtezés supervise jogot igényel az érintett raktárban, a meglévő adminisztrátori kivétellel és üzleti védelmekkel.
- A worker nem kaphat árakat, készletértékeket, ABC-adatot vagy teljes kapcsolattartói adatot sem HTML-ben, sem JSON-ban, sem PDF-ben vagy manipulált paraméterrel.
- A manager hálózati összesítője nem jelent hozzáférést idegen raktárak részletes rekordjaihoz. A helyi munkatárslista csak a jogosult raktárra és szükséges adatokra korlátozódik.
- A szerepkörkatalógus/súgó dokumentálja a tényleges szabályokat; nem önálló jogosultságdöntő rendszer.
- Új szerepkör vagy új képesség bevezetése csak igazolt üzleti szükség és előzetes egyeztetés esetén.
- Az utolsó használható adminisztrátor védelme, inaktiválás, hozzáférés-visszavonás, munkamenetverzió és konkurenciavédelem megmarad.

### 2.2 Készletintegritás és versenyhelyzetek

- A készlet életciklusa, foglalások, kitárolás, feladás, átvétel, betárolás, elkülönítés és tranzit nem duplázható és nem kerülhető meg.
- A már jogszerűen véglegesített üzleti eseményeket utólagos jogvesztés nem írja át.
- A visszavont jogosultsággal egy később könyvelő vagy idempotens újraküldött kérés nem folytathat jogosulatlan műveletet. A meglévő friss, zárolt ellenőrzések és lock-sorrend megőrzendők.
- A fizikai, szabadon álló, közvetlenül kiadható, kitárolható, lefoglalt, elkülönített, összekészített, betárolásra váró és tényleges tranzit mutatókat közös, már kialakított számítások biztosítják. Az új funkciók nem készíthetnek saját közelítő képleteket.
- Új feladatkiosztás, vonalkódleolvasás vagy műveleti felület nem könyvelhet közvetlenül a meglévő szolgáltatások megkerülésével.
- Decimális értékkezelés, ismeretlen/nulla állapotok, konzisztens pillanatképek, teljes szűrt exportok és vakleltári védelem változatlanul követelmények.

### 2.3 Felület

- A jelenlegi, világos, letisztult dizájn az alap; ne induljon új, párhuzamos komponensrendszer.
- A listák használják a bevált közös keresőt, Szűrők → Rendezés sorrendet, mezőválasztót a kialakított fejlécpozícióban, táblázat/kártya nézetet, lapozást, mentett beállításokat és visszatérési kontextust, ha ezek valóban kellnek az adott oldalhoz.
- Az összevont, összetartozó adatok kompakt megjelenítése maradjon; külön rendezhetőséghez nem kell minden adatból külön oszlopot csinálni.
- Magyar, rövid, felhasználóbarát feliratok; szükség esetén közös súgó, tooltip, billentyűzet, fókusz, Escape és érintéses működés.
- Ne legyen dekoratív mérőszám, duplikált információ, felesleges dashboard, zsúfolt táblázat. Az elsődleges műveletek legyenek könnyen megtalálhatók.
- A PDF-ek közös előnézete, egy helyen maradó bal oldali beállításkapcsolója és nyomtatásbarát megjelenése maradjon.
- A korábbi böngészős méretmátrix 320–2048 CSS px közötti szélességeket vizsgált, beleértve a kis magasságot és nagyított betűméretet; a releváns új felületeket ugyanilyen szemlélettel kell tesztelni.

---

## 3. Eredeti ötletek és a hozzájuk tartozó döntések

A felhasználó az alábbi lehetőségeket vetette fel. Ezekből nem mindegyik kötelező a szakdolgozati kiadásig.

| Ötlet | Döntés / javasolt forma | Helye |
|---|---|---|
| Jelszó beállítása admin által küldött e-mailes linkkel | Igen; egyszer használható fiókaktivációs / jelszó-visszaállítási folyamat, a valódi jelszót csak a felhasználó ismeri | 9/E.2 |
| Új helyről belépés ellenőrzése, OTP | Igen, de az e-mailes megerősítés és a valódi második faktor külön kezelendő. Új eszköz felismerése óvatosan, IP alapján nem automatikus tiltás | 9/E.3–4 |
| Aktív bejelentkezések, eszközök, kiléptetés | Igen; valódi szerveroldali munkamenet-kezelés, saját fiókbiztonsági felület | 9/E.4 |
| Raktári feladatkiosztás | Erősen hasznos, önálló üzleti funkció, a jelenlegi workflow-kra építve | 9/F |
| Dark mode és high contrast | Hasznos, de külön UI/akadálymentességi ág; a PDF marad nyomtatásbarát | 9/H |
| Preferált súly- és hosszúságegységek | Opcionális felhasználói megjelenítési beállítás, nem új készlet- vagy kapacitáslogika | 9/H |
| Vonalkódok | Nagyon jól illeszkedő WMS-funkció; első körben egyszerű szkenneres azonosítás és címkék | 9/G |
| Ütemezett feladatok és adatbázismentés | Igen; a rendszerüzemeltetéshez szükséges külön szakasz | 9/I |
| Minden táblához backup tábla | Nem; auditálás és valódi, elkülönített mentés külön megoldás | 9/I |
| Login rate limiting és DDoS-védelem | Igen, több rétegben. Nem szükséges kizárólag a login külön konténere | 9/E.5, 9/K |
| Támadásészlelés, automatikus fióktiltás | Igen az események/reagálás tekintetében, de nyers számláló alapján végleges automatikus fióktiltás nem | 9/E.6 |

A funkciók bevezetése nem jelent automatikus engedélyt más jogosultsági vagy üzleti szabályok megváltoztatására.

---

## 4. Fejlesztési ütemterv és státusz

A státuszok kizárólag: **Lezárva, Folyamatban, Tervezett, Elhalasztva, Döntésre vár, Opcionális, Ellenőrizendő**. Jelentésük és a bizonyítási dimenziók: 18.1–18.2. Az alábbi prioritásszövegek az eredeti koncepció irányai, nem újonnan jóváhagyott határidők vagy üzleti kötelezettségek.

| Szakasz | Téma | Státusz | Prioritás / pontosítás |
|---|---|---|---|
| 9/E.1 | Biztonsági és adatvédelmi audit | Lezárva | Az audit készen van; a megállapítások rendezése külön feladat. |
| 9/E.2 | Fiók- és jelszóbiztonság, .1–.3 finomítások | Lezárva | Kód/automatizált hatókör; éles bevezetés és maradék korlátok külön. |
| 9/E.3 | MFA, .1–.2 profil-UX és utóellenőrzések | Lezárva | Helyi telefonos siker dokumentált; kötelező rollout/recovery nem igazolt. |
| 9/E.4.1 | Munkamenet-architektúra és szerveroldali visszavonás | Lezárva | Meglévő alap, nem újraépítendő. |
| 9/E.4.2 | Saját munkamenetek és eszközök | Lezárva | A műveletenkénti jelszó/faktor-szabály a végleges alap. |
| 9/E.4.3 | Munkamenet-időkorlátok és lejárati figyelmeztetések | Lezárva | Megvalósítási hatókör; kézi maradványok és integráció külön. |
| 9/E.4.3.1 | Stabilizálás és böngészőkompatibilitás | Lezárva | Vizsgált hatókör dokumentációsan/kézzel elfogadva; commitolásra előkészített, Git-lezárás még nem történt. Fizikai/integrációs maradvány külön tétel. |
| 9/E.4.3.2 | Magyarországi időzóna kezelése | Tervezett | B-001; elfogadott következő szakasz, első része csak felmérés/tervezés. |
| 9/E.4.4 | Adminisztrátori munkamenet-kezelés | Tervezett | B-005; elfogadottan az időzóna után, üzleti részletei döntendők. |
| 9/E.4.5 | Munkamenetek integrációs záróellenőrzése | Tervezett | B-006; nem azonos a .3.1 célzott motoronkénti futásával. |
| 9/E.5 | Próbálkozáskorlátozás és böngésző/PDF hardening | Tervezett | Eredeti magas prioritás; auth-alapok már működnek. |
| 9/E.6 | Biztonsági központ és incidenskezelés | Tervezett | Eredeti magas prioritás; meglévő auditot újrahasználni. |
| 9/E.7 | Személyes adatok életciklusa | Döntésre vár | Megőrzés/felelősök előtt nincs automatikus törlés. |
| 9/E.8 | Adatvédelmi és üzemeltetési követelmények | Tervezett | Eredeti magas prioritás; környezeti döntések szükségesek. |
| 9/E.9 | Teljes biztonsági záróellenőrzés | Tervezett | Az eredeti terv szerinti biztonsági kiadási kapu. |
| 9/F | Raktári feladatkiosztás | Opcionális | Eredeti üzleti javaslat; nem a telepítés új neve. |
| 9/G | Vonalkódos termék-, csomagolás- és tárhely-azonosítás | Opcionális | Eredeti üzleti javaslat; valódi eszközpróbával. |
| 9/H | Megjelenés és mértékegység-preferenciák | Opcionális | Az alap hozzáférhetőségi ellenőrzések ettől külön megmaradnak. |
| 9/I | Ütemezés, háttérmunka, mentés/visszaállítás | Tervezett | Eredeti nagy prioritás; éles minimum és kényelmi UI külön. |
| 9/J | Teljesítmény és megfigyelhetőség | Tervezett | Mérési eredmény szerinti sorrend; nincs kitalált SLA. |
| 9/K | Deployment és üzemeltetési véglegesítés | Tervezett | Eredeti nagy prioritás; éles minimum környezetfüggő. |
| 9/L | Bemutató, referenciaadatok és dokumentáció | Tervezett | Szakdolgozati bemutatás és reprodukálhatóság. |
| 9/M | Végső audit és kiadás | Tervezett | A tervezett stabil szakdolgozati kiadás zárópontja. |

A betűjelölések az eredeti terv folytonosságát szolgálják. A további ágak nevei és a részek finomabb felbontása a tényleges scope és felhasználói jóváhagyás alapján véglegesítendő. Nem kötelező a teljes 9/F–H funkcióhalmazt megvalósítani, mielőtt a mentési és kiadási feladatokhoz érünk: időhiány esetén a 9/I, 9/K és 9/M előnyt élvez.

---

## 5. 9/E – Adatvédelmi és biztonsági véglegesítés

Tervezett munkavégzés az eredeti `feature/adatvedelmi-es-biztonsagi-velegesites` ágon vagy az aktuális, felhasználó által létrehozott folytatóágon.

### 5.1 9/E.1 – Biztonsági és adatvédelmi audit (Lezárva)

Ez a szakasz eredetileg írásvédett auditot és döntési tervet jelentett. Visszamenőleg nem kell újra lefuttatni a teljes auditot, ha rendelkezésre áll az elkészült jelentés; csak az aktuális következő feladat függőségeit kell ellenőrizni.

Az auditnak az alábbiakat kellett/kell lefednie:

- login, kijelentkezés, remember-me, jelszóváltozás, reset, adminisztratív fióklétrehozás és inaktiválás;
- e-mail ellenőrzése, egyszer használatos aktivációs/reset tokenek, MTA/SMTP és fejlesztői levéltesztelés;
- session driver és tárolás, session ID regenerálás, `access_version` vagy a jelenlegi revokációs mechanizmus;
- MFA és helyreállítás, még nem teljesen hitelesített állapotok;
- bejárható route-ok, middleware-csoportok, JSON, PDF, keresési javaslatok, bfcache és cache fejlécek;
- brute force és jelszószórás, e-mail/OTP küldési limitek, exportok erőforrásigénye;
- személyes adatok, naplók, IP/UA, adatbázis, megőrzési célok;
- konfigurációs eltérések, titkok, HTTPS/proxy/süti és hibaoldalak;
- adatintegritás, utolsó admin, párhuzamos visszavonás és üzleti művelet;
- fenyegetésmodell, prioritások, hiányosságok, döntendő üzleti kérdések, tesztterv.

A jelenlegi kódban már meglévő megoldásokat azonosítani kell, nem újratervezni. A régebbi jelentésekben szereplő DB-session, hozzáférési verzió, fiókbeállító link, ideiglenes jelszó és alapszintű limiter nem helyettesíti a mostani ág ellenőrzését.

### 5.2 9/E.2 – Fiók- és jelszóbiztonság (Lezárva)

Eredeti cél: az admin ne legyen kénytelen a munkatárs állandó jelszavát ismerni. Javasolt elsődleges folyamat:

1. Admin létrehozza a fiókot, beállítja a szükséges globális/raktári szerepköröket.
2. A felhasználó a konfigurált, megbízható alkalmazás-URL-re mutató e-mailes, egyszer használható linket kap, maga állít jelszót.
3. A fiók csak a kötelező beállítási és ellenőrzési lépések után jogosult üzleti oldalakra.
4. Adminisztratív kényszerített változtatásnál a korábbi munkamenetek/remember-me hozzáférések a jóváhagyott szabályok szerint visszavonódnak. Az érintett új jelszóbeállító linket kap.
5. Lejárt vagy már használt link nem használható fel újra; az újraküldés kezeli az előző linket. A levélkézbesítési hiba nem vezet véletlen fiókaktiváláshoz.
6. Jelszó-reset nem törölheti automatikusan a már beállított MFA-t, és nem hozhat létre teljes értékű belépést az MFA megkerülésével.

Első körben a keretrendszer meglévő password broker/jelszóbeállítási megoldását kell használni, ha illeszkedik. A token titkos tárolása (ellenőrző hash), lejárat, egyszeri atomi felhasználás, célhoz kötés, host ellenőrzése és redakció követelmény. A korábbi kontextus 60 perces alapértéket említett a beállító linkre; ez csak ellenőrizendő történeti érték, nem most meghatározott kötelező szabály. A meglévő kézi/ideiglenes jelszavas alternatíváról a tényleges audit és felhasználói döntés alapján kell rendelkezni.

Tesztelés: érvényes/lejárt/újraküldött/manipulált/egyszerre beváltott link; inaktív fiók; eltérő e-mail; e-mail hiba; tömeges küldés korlátozása; jelszó- és tokenadatok nem kerülnek naplóba; login, reset, MFA és üzleti route-ok kölcsönös védelme. Levélteszt fake vagy fejlesztői levélfogadó segítségével, nem valós munkatársak címére.

**Státusz: Lezárva** a kód- és automatizált hatókörben, S04–S07 bizonyítékai szerint. A bevezetési és kézbesítési maradványok külön B-azonosítóval megmaradnak. A működő folyamatot nem állítjuk át a rekonstruált terv kedvéért.

### 5.3 9/E.3 – Kétlépcsős hitelesítés (Lezárva)

A korábbi terv szerint a jelszó + authenticator alkalmazásban generált TOTP a javasolt második faktor. Az e-mailes beállítólink, e-mail-ellenőrzés és az e-mailes egyszeri kód nem egyenértékű egy független authenticatorral. A TOTP sem ad teljes adathalászat-ellenállást; passkey/WebAuthn egy későbbi, külön értékelhető továbbfejlesztés.

Eredeti üzleti javaslat: MFA kötelező a kiemelt jogosultságú fiókoknál (admin, manager, helyi felügyelő), opcionális a többi worker számára. A 2FA-s fejlesztésben elfogadott pontos szerepkör-szabály **elsőbbséget élvez**; ha a tényleges policy eltér, azt dokumentálni kell, nem önkényesen módosítani.

Megőrzendő biztonsági célok:

- teljes üzleti session csak a szükséges első és második faktor után jöhet létre;
- átmeneti beállítási/challenge állapot csak a szükséges route-okat éri el; közvetlen URL, API, PDF, remember-me nem kerülheti meg;
- a TOTP titok védett, a beállítás ellenőrzéssel fejeződik be; nincs QR/titok szivárgás normál HTML/JSON/log válaszban;
- próbálkozási és újrajátszási védelem, szerveroldali idő és párhuzamos ellenőrzés;
- egyszer használható, védetten tárolt recovery kódok, biztonságos újragenerálás;
- MFA letiltása, faktorcsere, elveszett telefon és adminisztratív helyreállítás ellenőrzött művelet; egyszerű e-mail/reset nem kerülheti meg az MFA-t;
- értelmes helyreállítási és utolsó-admin folyamat; nincs rejtett, általános fejlesztői bypass;
- az érzékeny változásokhoz friss megerősítés és releváns biztonsági esemény tartozik.

**A következő munkamenetben nem a 2FA újraépítése a feladat.** A legfrissebb 9/E.3 és 9/E.4.1–3 dokumentáció és tesztek alapján azonosítsd a releváns tényleges faktor/policy, session-alapú challenge, revokáció, recovery és lejárati mechanizmust. Csak annyit vizsgálj át, amennyit a 9/E.4.4 igényel; a kapcsolódó regressziók változatlanul fussanak.

### 5.4 9/E.4 – Munkamenet-kezelés és eszközbiztonság

A 9/E.4 eredeti öt fő egysége mellett a .3.1 stabilizálás és .3.2 időzóna külön alszakasz. A .1–.3 megvalósítás kész, a .3.1 dokumentációs és közölt kézi elfogadása Lezárva; Git-lezárása még nem történt meg. Elfogadott folytatás .3.2 → .4.4 → .4.5; pontos bizonyítékok a 18.2 és 18.9 alatt. Az alábbi eredeti követelmények megmaradnak, az aktuális implementációt és elfogadást nem írják felül.

#### 5.4.1 9/E.4.1 – Munkamenet-architektúra (Lezárva)

A szerveroldali munkamenet-nyilvántartás, hozzáférés- és revokációs modell a további szakaszok alapja. A tényleges implementációt kell megőrizni: meglévő session storage, teljesen és részlegesen hitelesített állapotok, azonosítóforgatás, munkamenet- és fiókverzió-védelem, egyedi és összes session visszavonása, remember-me kezelése, párhuzamos kérések védelme és szükséges metaadatok. A v1.2 olvasási ellenőrzés és a részjelentések szerinti konkrét megfeleltetés a 18.2-ben található; a tartós remember-me ki van vezetve, a registry és az érvényességi szabály már működik.

A 9/E.4.4 a már elkészült központi mechanizmusra épüljön. Ne hozzon létre második session-tárolót, új, eltérő lejáratszámítást vagy pusztán admin felületből végzett nyers adatbázissor-törlést.

#### 5.4.2 9/E.4.2 – Saját munkamenetek és eszközök (Lezárva)

Az alábbiak a korábbi tervezési célok és regressziós szempontok; nem újra elvégzendő feladatok.

##### Felhasználói cél

A saját fiókomban áttekinthető legyen, hogy milyen böngészőkből/eszközökről van még használható bejelentkezésem, melyik a jelenlegi, mikor volt az utolsó aktivitás, és szükség esetén egyetlen munkamenetet vagy minden más munkamenetet megszüntethessek.

A cél fiókbiztonság, nem munkatársak folyamatos megfigyelése.

##### Javasolt felület

A korábbi felületjavaslat **Biztonság → Aktív munkamenetek** szakasz vagy fül volt. A megvalósult önálló **Munkamenetek és eszközök** profilaloldal az irányadó (S14), nem új menü létrehozása. A megőrzött tervezési szempontok:

- eszköztípus (asztali / mobil / ismeretlen);
- böngésző/operációs rendszer érthető rövid megnevezése, ha felismerhető;
- „Jelenlegi munkamenet” jelölés;
- utolsó aktivitás, opcionálisan létrejött ideje, ha ténylegesen rögzített;
- IP-cím korlátozott megjelenítése, ha igazoltan szükséges; hely legfeljebb hozzávetőleges, nem biztos állítás;
- „Kijelentkeztetés” az egyes saját másik munkamenetekhez;
- „Minden más munkamenet megszüntetése” megerősítéssel;
- gyanús bejelentkezés esetére biztonsági útmutatás/jelszóváltoztatás hivatkozás.

Ne jelenjen meg nyers session ID, cookie, remember token, TOTP titok, recovery kód vagy belső adatbázis-payload. Az ismeretlen UA/hely ne legyen kitalált adat. A böngészőlapok nem feltétlenül külön munkamenetek. „Aktív” itt érvényes, nem visszavont és nem lejárt belépést jelent, nem valós idejű online jelenlétet.

##### Megvalósítási alapelvek

- Ellenőrizni a meglévő session storage-ot, MFA-t, fiók/access-version rendszert és remember-me működést; lehetőség szerint ezeket használni.
- Egy munkamenet egyedi visszavonása valódi szerveroldali érvénytelenítés legyen, ne kizárólag a listából eltávolítás. A többi session maradjon meg, ahol ezt a művelet ígéri.
- Egy visszavont eszköz ne tudjon ugyanazzal a remember-me jogosultsággal és mentett cookie-val észrevétlenül új teljes sessiont létrehozni. Ha a jelenlegi remember-me mechanizmus nem tud eszközszintű revokációt, a lehetőségeket és UX-következményt dokumentálni kell, és az egyébként biztonságos megoldásról dönteni (például célzott tokenkezelés, vagy egyértelműen jelzett szélesebb revokáció). Ne ígérjünk granularitást, ha nincs meg.
- A jelenlegi session megszüntetése külön, érthető kijelentkezési művelet; a „minden más” ne léptesse ki váratlanul a jelenlegit.
- Session ID forgatása, lejárat, törlés, párhuzamos kérések és ismétlődő visszavonás konzisztensen működjön. Ne éledjen újra egy visszavont session egy késői mentés miatt.
- Fiókverzió, jelszóreset, inaktiválás, jogosultság- vagy MFA-változás esetén a meglévő teljes vagy részleges revokációs szabályok maradjanak érvényben.
- A session-azonosító ne legyen más fiók ellen használható, a listázás és megszüntetés saját fiókhoz kötött szerveroldali ellenőrzést igényel (IDOR elleni teszt). Az esetleges adminisztratív visszavonás csak a meglévő admin műveletek, újramegerősítés és audit keretében történhet.
- Az aktuális ágon megvalósított 2FA-t minden belépési útvonalon tiszteletben kell tartani; félkész challenge nem jelenhet meg teljesen aktív sessionként.
- Az ismeretlen eszköz felismerésénél ne használjunk invazív böngésző-ujjlenyomatot vagy kötelező külső geolokációs API-t. A hálózatváltás/IP-változás önmagában nem bizonyít fiókátvételt. Az új eszköz eseménye alapján küldhető tájékoztatás, illetve alkalmazható a már jóváhagyott MFA/újrahitelesítés. Pontos hely- vagy folyamatos aktivitáskövetés nem cél.
- Kritikus műveletnél friss hitelesítés/MFA a 9/E.3 tényleges policy-jával összhangban. A technikai logika és az események később a 9/E.6 biztonsági naplóba integrálhatók anélkül, hogy két párhuzamos rendszert építenénk.
- Az adatminimalizálás kerüljön a modellbe: ne másoljuk át a teljes session-payloadot egy új eszköztáblába. Az új metaadatok megőrzése és takarítása a 9/E.7/I szabályaival legyen összeegyeztethető.

##### Minimum elfogadási próbák

1. Két külön böngészőkontextus ugyanazzal a fiókkal; mindkettő helyesen megjelenik, aktuális megjelöléssel.
2. Az A munkamenetből B célzottan megszüntethető; B következő védett HTML/JSON/PDF kérését a szerver elutasítja vagy loginra viszi, A használható marad.
3. Vissza–Előre cache, másik fül, késői válasz, remember-me cookie, már lejárt session, törölt session, párhuzamos kérés nem kerülheti meg a revokációt.
4. „Minden más” művelet három független sessionnel; az aktuális ténylegesen marad, a másik kettő megszűnik.
5. Más fiók sessionjének manipulált azonosítóval való olvasása/megszüntetése tiltott.
6. A magasabb jogosultságú fiók és a recovery/reset/inaktiválás szerepkörváltásos esetei megfelelnek a 2FA és hozzáférés policy-jának.
7. Ha revokáció közben már fut készletírás, a meglévő friss jogosultság- és tranzakcióvédelmi mechanizmus nem enged később jogosulatlan könyvelést; a vállalt szemantikát konkrét konkurenciapróbával igazoljuk. A már commitolt jogszerű művelet nem fordul vissza.
8. Új, ismeretlen, hibás, hosszú UA és hiányzó IP kezelése; közös NAT/mobilhálózat váltása nem okoz véletlen végleges tiltást; támogatott magyar UI és reszponzivitás.
9. Érzékeny azonosítók nem látszanak, naplóban sem; saját eszközlista más felhasználótól teljesen elzárva.
10. A korábbi MFA/regressziós, redirect, access-version, utolsó-admin és közös listakomponens próbák megmaradnak.

##### Hatókör vége

A saját munkamenetek kezelése lezárva. A fentieket a 9/E.4.4–5-ben regressziós szempontként kell megőrizni. A már elfogadott UX, sessionmodell és revokációs szabályok elsőbbséget élveznek.

#### 5.4.3 9/E.4.3 – Időkorlátok és lejárati figyelmeztetések (Lezárva a megvalósítási hatókörben)

A fejlesztés elkészült; a frissebb 9/E.4.3.1 eredmények és a 18. fejezet az irányadók. Az alábbi eredeti ellenőrzési terv történeti referencia. A tényleges időkorlátok, konfigurációs kulcsok, figyelmeztetési intervallumok, hosszabbítási szabály és már lefuttatott tesztek az újabb ág dokumentációjából olvasandók ki. Nem kell a timeoutokat kitalálni vagy újraimplementálni.

**A manuális ellenőrzés javasolt menete, a valódi policy szerint:**

- Normál bejelentkezés és aktív használat: a munkamenet szabályos kezelése, hibás figyelmeztetés nélkül.
- Az inaktivitási határ közelében a már megvalósított lejárati figyelmeztetés időben és érthetően megjelenik; a hátralévő idő, folytatás/kijelentkezés és fókusz a tényleges UX szerint működik.
- A felhasználó engedélyezett munkamenet-hosszabbítása nem kerülheti meg az abszolút lejáratot vagy más biztonsági korlátot, amennyiben ilyen szerepel az elfogadott policy-ban.
- A valóban lejárt munkamenet szerveroldalon elutasított; a kliensoldali visszaszámlálás nem jogosultságdöntő. Régi lap, Vissza–Előre navigáció, PDF-előnézet, késői AJAX-válasz vagy másik fül nem éleszti fel.
- Két fülben, másik böngészőben, háttérbe tett böngészőnél és alvó/újraindított gép után nincs megtévesztő állapot vagy indokolatlan átirányítási hurok. Elveszett hálózat után a szerverállapot legyen irányadó.
- Kényszerített kijelentkezés, saját session megszüntetése, fiók- vagy MFA-változás és lejárati figyelmeztetés együttműködése. Az új login ismét tiszteletben tartja a 2FA-t.
- Mentetlen űrlap, aktív készletművelet vagy nyitott előnézet lejáratkor: világos jelzés, nincs dupla könyvelés, automatikus, jogosulatlan újraküldés vagy kiszivárgó érzékeny adat.
- Billentyűzetes kezelés, mobil és alacsony ablak, képernyőolvasó számára értelmezhető üzenet, az elfogadott figyelmeztetés pontos megjelenése.

Időgyorsítás vagy rövidített teszt-timeout kizárólag izolált, dokumentált tesztkörnyezetben; az üzleti/éles konfigurációt nem módosítjuk. A kézi ellenőrzés eredményét a felhasználó igazolja; ha hibát talál, azt reprodukáljuk és célzottan javítjuk, mielőtt lezártnak jelölnénk. Ha a kézi ellenőrzés már megtörtént a frissebb beszélgetésben, az ott rögzített eredmény az irányadó.

#### 5.4.3.1 Stabilizálás és böngészőkompatibilitás

Lezárva a vizsgált hatókörben: a kód, a dokumentált célzott automatizált ellenőrzések és a jelen feladatban megerősített kézi elfogadás alapján. Commitolásra előkészített; Git-lezárás még nincs. A fizikai/a11y/alvás/integráció feladatai külön megmaradnak (18.9).

#### 5.4.3.2 Magyarországi időzóna

Külön, még nyitott feladat. A 9/E.4.3.1 dokumentációja kifejezetten ide sorolja. Az APP_TIMEZONE, adatbázis-időzóna, régi időbélyegek, dátumszűrők és üzleti időszakok nem változtak. Javasolt előzetes felmérés: Europe/Budapest megjelenítés, UTC tárolási konvenció, téli/nyári átállás, üzleti napok, szűrők, PDF/export és szerver–kliens egyezés; migráció vagy konfigurációváltás csak jóváhagyott terv alapján. A sorrend már elfogadott: .3.2 → .4.4 → .4.5. Az időzóna-architektúra továbbra is javaslat; első lépés külön műszaki felmérés és tervezés, implementáció nélkül.

#### 5.4.4 9/E.4.4 – Adminisztrátori munkamenet-kezelés (tervezett)

**Cél:** jogosult adminisztrátor tudja áttekinteni és szükség esetén visszavonni egy kiválasztott felhasználó még használható munkameneteit, anélkül, hogy belépne annak fiókjába, vagy megismerné a titkos hitelesítési adatokat. Ez fiókbiztonsági és incidensreagálási funkció, nem munkatársi jelenlét- vagy teljesítményfigyelés.

**Előfeltétel:** a 9/E.4.1–2 már lezárt implementációjának és a 9/E.4.3 aktuális státuszának egyeztetése. A manuális ellenőrzés esetleges hibáját előbb javítani; már bizonyítottan elkészült komponenseket újra felhasználni. Ezzel nem kezdődik meg a 9/E.5 vagy a 9/E.6 teljes fejlesztése.

##### Javasolt funkció és felület

- Elsődlegesen a meglévő Felhasználók modulhoz kapcsolódjon: egy fiók adminisztratív részletein vagy a jelenlegi UX-be illő „Munkamenetek” szakaszban. Kényelmes lefúrás a felhasználólistából, ha indokolt. Ne legyen külön új, zsúfolt dashboard pusztán az admin sessionlista miatt.
- A saját sessionlistában már bevált közös megjelenítési elemek újrahasználása: eszköz/böngésző/OS, érvényes bejelentkezési állapot és időpontok az aktuális sessionmodell szerint, esetleges lejárati állapot. Az admin saját jelenlegi sessionje legyen egyértelműen megkülönböztetve, ha saját fiókját nézi. A nyers session-azonosító és hitelesítési token soha ne jelenjen meg.
- Egy kiválasztott munkamenet visszavonása, illetve a célfiók összes releváns munkamenetének megszüntetése, átlátható következménnyel és megerősítéssel. A pontos elérhető műveleteket a meglévő session- és remember-me modell alapján kell meghatározni.
- A célfiók inaktiválása, jelszóresetje, MFA-helyreállítása és jogosultságmódosítása továbbra is a saját meglévő, külön védett művelet. A session-visszavonás nem jelenti automatikusan ezeket, nem tiltja le feltétlenül a fiókot, és nem ad hozzáférést az adminnak a munkatárs fiókjába.
- Valódi adminisztratív művelethez a meglévő audit- és megerősítési szabvány illeszkedjen: aktor, cél, művelettípus, időpont, eredmény, szükség esetén minimális indoklás. Ha a 9/E.6 eseménymodell még nincs kész, a meglévő auditot használjuk, dokumentált későbbi integrációval.
- Felhasználói tájékoztatás a visszavonásról a jóváhagyott értesítési politikának megfelelően; ne küldjünk szükségtelen leveleket vagy bizalmas adatot.

##### Biztonsági és üzleti határok

- Szerveroldali adminisztrátori hozzáférés (nem csak rejtett menügomb). Manager, worker, helyi supervisor ne kezelhessen más fiók munkameneteit, hacsak nincs külön elfogadott szabály; az alapértelmezett döntés szerint ez adminisztrátori hatáskör.
- Az adminisztrátor saját maga és más adminisztrátor sessionjeinek kezelése, valamint az utolsó használható adminisztrátor védelme az aktuális fiókbiztonsági policy szerint. A session-revokáció önmagában nem egyenlő a fiók inaktiválásával; a teljes adminisztratív kizárás kockázatát és a biztonságos helyreállítást tisztázni kell. Ne vezessünk be automatikusan új kivételt vagy tiltást.
- Az adminisztratív action a 9/E.4.1 központi revokációs szolgáltatását és a 9/E.3 friss hitelesítési/MFA-korlátait használja. Az actor jogát és célazonosítót a megfelelő szerveroldali, szükség esetén zárolt szakaszban is ellenőrizni.
- Fiókhoz kötött sessionazonosító, idegen/manipulált azonosító, lejárt vagy már visszavont session, ismételt kérés és párhuzamos revokáció biztonságos kezelése.
- A visszavont session a tényleges policy szerint ne éledhessen újra remember-me-ből, késői sessionmentésből vagy eltérő tabról. Az aktív felületen az állapot a szerverrel konzisztensen frissüljön.
- Az admin ne kapjon jelszót, nyers session payloadot, cookie-t, remember tokent, OTP-t, recovery kódot, MFA-titkot, szükségtelen teljes IP-történetet vagy részletes dolgozói aktivitáskövetést. A jogosult admin is csak a célhoz szükséges metaadatokat kapja.
- A közös időkorlátokat és lejárati figyelmeztetéseket nem módosítjuk a kézi visszavonás kedvéért. A megszüntetett munkamenet kapja az elfogadott lejárt/visszavont állapotot, ne legyen redirect loop.
- Nem készül manipulálható, webes session-impersonation, SQL-konzol vagy külön infrastruktúra. A 9/E.6 biztonsági központ még nem része ennek a feladatnak.

##### Elfogadási és regressziós minimum

1. Admin listázása célfiókra korlátozott, helyes számú használható sessionnel; más felhasználók sessionjei nem keverednek a célfiókéval. Üres, lejárt, inaktív, már visszavont állapot helyes.
2. Admin egy konkrét munkamenetet megszüntet; a célfiók másik, nem érintett munkamenete és az intézkedő admin saját munkamenete a vállalt szemantika szerint megmarad. A célzott böngésző következő védett kérése elutasított.
3. Összes céloldali session visszavonása több tényleges böngészőkontextussal; remember-me, MFA, helyes visszalépési/cache viselkedés. A nem célzott fiókok hozzáférése változatlan.
4. Jogosulatlan adminoldali route, API/JSON, módosított fiók/session azonosító, CSRF, elavult jogosultság és hiányzó vagy lejárt friss hitelesítés negatív próbái; nem szabad más fiók metaadatait kiadni.
5. Új login/recovery az érvényes policy-val; az admin saját/egyéb admin célműveletei és az utolsó admin védelme; fiókállapot és MFA nem módosul mellékhatásként.
6. Konkurencia: célzott revokáció kontra késői sessionmentés, folyamatban lévő kérés vagy készletírás; az intézkedő admin közbeni jogvesztése; megismételt revokáció. A teszt a tényleges szerveroldali visszavonást igazolja, nem csak a felület változását.
7. Audit és személyesadat-redakció: aktor/cél/eredmény pontos, hitelesítési adatok nem kerülnek válaszba vagy naplóba. A célfiók saját munkamenetlistája konzisztens.
8. Reszponzív, magyar, billentyűzetes UI; egyértelmű megerősítés és siker/hiba állapot; hosszú nevek, sok session, késői válasz, fókusz-visszaállítás.

A felület pontos helyét, a célzott/összes revokáció technikai lehetőségét és a megerősítés szabályát az aktuális kódból állapítsuk meg. Ha valamelyikhez új üzleti döntés szükséges, kérj egyeztetést. Releváns Laravel, Playwright és izolált MySQL-konkurenciapróbák, build és diff-ellenőrzés; az egész 9/E.4 integráció a 9/E.4.5 feladata.

#### 5.4.5 9/E.4.5 – Integrációs záróellenőrzés

A cél a teljes munkamenet-ág együttes ellenőrzése a 9/E.4.1–4 tényleges változásai alapján; nem csak a legutóbbi adminisztratív felület tesztelése.

- Rögzítjük a 9/E.4.3 manuális ellenőrzés eredményét, az esetleges javításokat és visszaellenőrzést.
- Központi session-architektúra, saját és admin kezelés, célzott/összes visszavonás, remember-me, normál login/MFA/recovery, jelszóváltozás, inaktiválás, jogosultságváltás, várakozó MFA és lejárt állapotok együttes regressziója.
- Időkorlátok és figyelmeztetések, több fül/eszköz, háttérbe kerülés, bfcache, késői válasz, újraindítás; a korábbi redirect incidenshez kapcsolódó releváns ellenőrzések.
- HTML/JSON/PDF védett kérések, admin jogosultság elvesztése, saját és idegen sessionazonosítók, session-metaadat minimalizálása, audit és tokenredakció.
- MySQL-konkurencia: visszavonás kontra futó üzleti művelet, session írás/forgatás és remember-me; tényleges, zárolt döntési pontok figyelembevételével. A készlet-, kapacitás- és fiókintegritási invariánsok megmaradnak.
- A meglévő 9/E.1–3 és vonatkozó korábbi jogosultsági tesztek, a kapcsolódó Laravel-, Playwright- és MySQL-csomagok, build és diff ellenőrzés; a teljes biztonsági ág zárófuttatása továbbra is 9/E.9. Ha a tényleges 9/E.4 terv külön teljes futást ír elő, azt teljesíteni kell.
- Dokumentáció, pontos tesztelt branch/HEAD, migrációs és üzemeltetési teendők, manuális próba eredménye, nyitott korlátok. A 9/E.4 csak ezek és a felhasználói ellenőrzés után jelölhető lezártnak. A 9/E.5 külön feladatként induljon.

### 5.5 9/E.5 – Próbálkozáskorlátozás és túlterhelés elleni védelem

Cél: a hitelesítés és a költséges végpontok ellenállóbbá tétele automatizált próbálkozásokkal, spam-mel és túlzott terheléssel szemben.

Auditálni kell a meglévő Laravel limitereket, cache-store-t és reverse proxy beállításokat. Ne cseréljük le a bevált megoldást pusztán az egységesítés kedvéért.

- Login: több jel alapján korlátozott próbálkozás, ideiglenes visszafogás, egységes felhasználóbarát válaszok. Fiók és megbízhatóan meghatározott kliens IP kombinációja; a fiók nem kerülhet korlátlan időre tiltásra kívülről generált sikertelen loginok miatt.
- Password reset, meghívás/újraküldés, e-mail ellenőrzés, TOTP/recovery: a feladathoz illő, külön limit és cooldown, e-mail/OTP-spam és enumeration ellen.
- Hitelesített, költséges útvonalak: PDF, statisztika, keresési javaslatok és nagy exportok külön erőforráskerete; normál raktári gépelés, gyors egymás utáni művelet és késői kérés ne okozzon indokolatlan letiltást.
- Definiált, konfigurálható, terhelési méréssel indokolható limitértékek. Ne kerüljön be megmagyarázatlan „X lekérdezés = hackelés” szabály.
- Megbízható proxy-forrás, kliens által hamisított forwarding headerek ne legyenek elfogadva.
- Több folyamat/példány esetén közös, atomi cache (például Redis) vizsgálata; helyi Laragon és teszt környezet fejlesztési működése maradjon.
- HTML és JSON válaszok, 429/Retry-After, feloldódás, normál felhasználói tájékoztatás. Limiter ne hozzon létre átirányítási vagy újrapróbálási hurkot.
- A hálózati DDoS-védelem és alkalmazásszintű throttling eltérő probléma. Élesben szükség lehet reverse proxyra, WAF-ra, peremszintű szolgáltatásra és erőforráskorlátokra; a login elszigetelt konténere önmagában nem oldja meg a hálózati vagy megosztott adatbázis-kimerítést.

Teszt: limit alatti rendes működés, határérték felett szabályos visszautasítás, időablak lejárata, külön fiókok/IP-k, több egyidejű kérés, érvénytelen és nem létező fiók, MFA-token spam, e-mail-cooldown, közös raktári NAT, nagy PDF, jogosultsági határok. Mérések és kontrollált tesztterhelés kizárólag az erre szolgáló izolált környezetben, nem éles vagy idegen rendszereken.

### 5.6 9/E.6 – Biztonsági központ és incidenskezelés

Cél: felismerhető és kivizsgálható fiók- és rendszerbiztonsági incidensek, kevés téves riasztással.

Az adminisztratív auditnapló és a biztonsági események eltérő feladatot láthatnak el. Meglévő audit megőrzi az üzleti/admin műveletek történetét; a security esemény a hitelesítés, visszaélés és reagálás jelzése. Közös infrastruktúra újrahasználható, ha az adatminimalizálás és a megőrzés megengedi.

**Példa események:** ismételt hitelesítési hiba, rate limit elérése, challenge kudarc, új eszközről sikeres login, reset/meghívás, jelszó- vagy MFA-módosítás, recovery felhasználás, munkamenet-visszavonás, adminisztratív felfüggesztés/feloldás, jelentős jogosultsági változás, ismétlődő tiltott hozzáférés vagy költséges végpont szokatlan használata.

- Eseményazonosító, időpont, típus, súlyosság, szükséges és megengedett aktor/cél azonosító, minimális technikai metaadat, korrelációs azonosító, kivizsgálási státusz. A konkrét adatmodell előzetes audit alapján.
- Ne naplózzunk jelszót, reset/OTP/recovery kódot, MFA seedet, session tokent, cookie-t, teljes request body-t, szükségtelen SQL-paramétert, vagy egész személyes rekordot.
- Nagy eseményszám esetén aggregálás, deduplikáció, riasztási cooldown, indexek és korlátozott tárolás; maga a logolás ne legyen DoS-felület.
- Szabályalapú és magyarázható kockázatjelzés. Nem kell „AI támadásdetektort” építeni.
- Query-szám, futásidő, exportméret és tiltott kérésarány **jelzés**, nem önálló bizonyíték. Normál statisztika vagy rosszul optimalizált alkalmazáskód is lehet erőforrásigényes.
- Biztonsági eseménynézet csak megfelelő admin számára. Kompakt lista/szűrés, kritikus és függő események, részletek, „kivizsgálás alatt” / „lezárva” vagy hasonló értelmes állapot, szükség esetén auditált admin megjegyzés. Ne legyen dolgozói teljesítményfigyelő felület.
- Az automatikus reakció fokozatos: limiter, ideiglenes endpoint/IP-korlátozás, szükség esetén friss hitelesítés, célzott session-visszavonás, értesítés. Fiók manuális felfüggesztése és feloldása indoklással, megfelelő megerősítéssel, az utolsó admin védelmével. Súlyos automatikus intézkedés csak külön elfogadott, több jelre épülő policy és biztonságos helyreállítás mellett.
- **Nem** építünk olyan mechanizmust, ahol bárki néhány elrontott belépéssel tartósan lezárathat más fiókot. Ne legyen pusztán IP vagy user agent alapján automatikus kompromittálódás-megállapítás.
- A felhasználói értesítés és az adminriasztás ne legyen önmagában hitelesítési vagy e-mail-spam felület.

Teszt: hamis riasztás normál raktári munkára; valóban ismétlődő sikertelen/időablakon túli események; deduplikáció; e-mail hiba; jogosulatlan loglekérés; érzékeny mezők redakciója; újraaktiválás nem éleszti fel a régi sessionöket; teljes adminvédelem; események tárolási és lekérdezési költsége. Kivizsgálási státusz nem ad üzleti jogosultságot.

### 5.7 9/E.7 – Személyes adatok életciklusa

Cél: csak indokolt adatot tároljunk szükséges ideig, és a dokumentált jogok/üzleti történet ne sérüljön.

- Készíts adatleltárt a felhasználói profil, partnerkapcsolatok, auditnapló, biztonsági események, session-metaadat, e-mail és tokenek, riportok, mentések és technikai logok alapján.
- Minden adattípushoz cél, forrás, hozzáférési kör, megőrzés, törlés/pseudonimizálás, mentési kezelés és jogalap/adatkezelői döntés szükséges. A tényleges adatkezelő határozza meg az alkalmazandó követelményeket, nem a kód önállóan.
- Személyes és üzleti adatok elkülönítése. A készletmozgások történeti integritása, kapcsolódó bizonylatok és hivatkozások megőrizhetők anélkül, hogy szükségtelen személyes részleteket korlátlan ideig tárolnánk.
- Lejárt jelszó-/meghívótokenek, sessionök, régi biztonsági metaadatok és ideiglenes exportok takarításának tervét dokumentálni. Ütemezés a 9/I-ben; ha a 9/E-ben futtató készül, legyen biztonságos dry-run és teszt a lejárati határokra.
- A felhasználó saját adatainak megismerése és az azonosított adatkezelői kérelmek folyamata; ahol megvalósítjuk, az export ne szivárogtasson más fiók, partner vagy üzleti jogosultsági kör adatát, és legyen megfelelően megerősített.
- Inaktiválás, archiválás, törlés és anonimizálás nem szinonimák. Ne legyen vak automatikus hard delete készlet- és auditfolyamatokba hivatkozó felhasználói rekordokra.
- Megőrzési időkre lehet műszaki javaslatot tenni (például rövidebb session-metaadat, hosszabb indokolt auditmegőrzés), de ne állítsunk be önkényes, jogilag kötelezőnek nevezett napértékeket. Az eredeti terv sem tekintette a példaszámokat elfogadott adatkezelési időnek.
- A biztonsági mentések megőrzését és visszaállítás utáni újraalkalmazandó törlési/revokációs állapotot külön kezelni kell. Az adatjogok nem automatikus engedélyek a régi üzleti adatok eltávolítására.

Teszt: jogosultság, célhoz kötött mezők, pontos határidő és időzóna, ismételt takarítás, kapcsolati integritás, aktív sessionök és élő tokenek védelme, helyreállítási folyamat, érzékeny adatok a mentésben. Tényleges helyi/éles adatokon nem futtatunk romboló törlést engedély nélkül.

### 5.8 9/E.8 – Adatvédelmi és üzemeltetési követelmények

A magyar felület és fejlesztői dokumentáció legyen összhangban az aktuális kóddal:

- adatkezelési tájékoztatóhoz szükséges tények, célok, adattípusok, hozzáférések, megőrzési szabályok, érintetti folyamat; a konkrét éles adatkezelő adatai és jóváhagyása szükséges;
- fiókaktiválás, TOTP, recovery, eszközlista és munkamenet-visszavonás felhasználói útmutató;
- admin fiókbiztonsági és incidenskezelési útmutató;
- szerveroldali auth/MFA/session állapotdiagram, jogosultsági és eseménymátrix, limiter konfiguráció;
- változások dokumentálása, ismert korlátok, mitigációk és üzemeltetési előfeltételek;
- releváns korábbi adatvédelmi audit és hozzáférési dokumentáció frissítése.

GDPR-kompatibilitás helyett pontos állítás: a fejlesztés milyen technikai/organizációs követelményeket támogat és mi igényel további adatkezelői döntést. Nem állítunk tanúsítást vagy teljes jogi megfelelést kizárólag alkalmazástesztek alapján.

### 5.9 9/E.9 – Teljes biztonsági záróellenőrzés

Teljes ág ellenőrzése, nem pusztán az utolsó részfeladaté.

- A 9/E.1 auditpontok, jóváhagyott tervezési döntések és 9/E.2–8 megvalósításának lefedettsége.
- Az előző 92 jogosultsági auditpont releváns regressziója, különös tekintettel route/middleware, HTML/JSON/PDF, worker adatvédelem, manager részletes/hálózati hatókör, lokális képességek.
- Hitelesítés, jelszó reset, e-mail, 2FA, recovery, remember-me, session revoke, fiókváltozás, utolsó admin, CSRF, session fixation, rate-limit, párhuzamos revokáció.
- Készlet- és tranzakcióintegritás az új hitelesítési és biztonsági réteg mellett.
- Teljes Laravel, teljes Playwright, izolált MySQL, korábbi üzleti és új concurrency csomagok, build és diff; a pontos szükséges futtatókat az aktuális repo alapján.
- Új migrációk izolált MySQL/SQLite adatokon; meglévő fiókok migrációja és biztonságos telepítés, visszagörgetési korlátok.
- Csak bizonyított hibák javítása; dokumentált, nem gyengített tesztelvárások.
- Ellenőrzés, hogy nincs titok, éles .env, privát kulcs, token, mentés, üzleti adatdump, screenshot vagy generált tesztartefaktum a diffben.
- Zárójelentés: branch, HEAD, tesztelt fájlállapot, teljes/targeted futások, első hibás és utolsó sikeres futás külön, opcionális/nyitott tételek, telepítési és visszaállítási útmutató.

Merge csak a felhasználó manuális commitja után, az általa ellenőrzött állapotban. A kódolással foglalkozó agent nem végez commitot, push-t, merge-et vagy ágváltást jóváhagyás nélkül.

---

## 6. 9/F – Raktári feladatkiosztás (önálló, üzletileg hasznos fejlesztés)

### 6.1 Miért érdemes?

A rendszerben már léteznek tényleges raktári műveletek (igények, kitárolás, átvétel, betárolás, fuvar, minősítés, terhelésellenőrzés). A feladatkiosztás ezek munkaszervezését támogatná. A raktárosnak ne kelljen több listán megkeresnie, hogy mi vár rá.

### 6.2 Javasolt első verzió

- Meglévő munkafolyamatok feladatainál kijelölhető jogosult munkatárs (admin vagy az adott raktárban jóváhagyott felügyelői/vezetői képességgel rendelkező aktor). A pontos kiosztási hatáskört a meglévő jogosultsági modellből és felhasználói döntésből kell meghatározni; globális manager szerepkör önmagában nem jelent idegen raktári jogot.
- `Feladataim` nézet az aktuális munkatársnak, releváns vezérlőpulti összesítő, és a jogosult raktárban `Feladatok` / kiosztási áttekintés.
- A meglévő feladat API/tábla és állapotgép újrafelhasználása. Felelős, kiosztó, időpont, prioritás (ha ténylegesen szükséges), esetleg megjegyzés/határidő és kiosztási történet.
- Csak aktív, az adott raktárra és feladattípusra tényleges képességgel rendelkező munkatárs választható. Másik raktár tagja vagy elvesztett jogosult nem kap műveleti jogot a hozzárendelés miatt.
- Jogosult átadás/újrakiosztás, kiosztatlan feladat, inaktiválás/jogvesztés kezelése. A feladat állapota és a hozzárendelés állapota ne keveredjen.
- A sikeres készletművelet hozza létre a teljesítést, ne egy külön „Kész” checkbox. A folyamat meglévő tranzakciós és auditvédelme változatlan.
- Értesítés lehet egyszerű appon belüli jelzés; e-mail csak indokolt esetben. Nem kell teljes projektmenedzsment vagy chatrendszer.

### 6.3 Döntendő kérdések

- A kiosztás tájékoztató munkaszervezés, vagy kizárólagos végrehajtási jog? **Első verzióra az ajánlás: nem önálló engedély; a meglévő képesség marad a jogosultság alapja.** Ha kizárólagos végrehajtás kell, annak átvételét, helyettesítését, beragadt feladatot és override-ot külön tervezzük.
- Egy feladatnak egy elsődleges felelőse legyen-e, vagy több résztvevő? Első verzióra egy felelős, ha nincs bizonyított üzleti igény többre.
- A különböző feladattípusok mely rekordjaihoz tartozik hozzárendelés (teljes workflow vagy konkrét munkalap/tételszint)? Auditálni kell a meglévő modellt, nem kitalálni polimorf táblát előre.

### 6.4 Elfogadás

Helyi jogosultsági és idegen raktáras negatív próbák; inaktív/jogvesztett felelős; önmagában nem jogosító assignment; párhuzamos kiosztás és feladatvégzés; időközbeni átvétel vagy véglegesítés; ismétlésvédelem; audit; munkalap- és készletösszesítő változatlan. Teszteljük a mobilos feladatelérést és a hosszú feladatlistát.

**Nem feltétlenül kiadási akadály**, ha időhiány miatt ez a funkció későbbi változatba kerül.

---

## 7. 9/G – Vonalkódok és azonosítás (önálló, üzletileg hasznos fejlesztés)

### 7.1 Miért érdemes?

A vonalkód a WMS természetes kiegészítése: gyorsabb termék- és tárhelyazonosítás, kevesebb kézi elgépelés, szemléletes szakdolgozati demonstráció.

### 7.2 Javasolt első verzió

- Termékhez és szükség esetén konkrét csomagolási egységhez rendelhető külső vonalkód. EAN/GTIN azonosító és belső egyedi kód fogalmának szétválasztása. Belső kódot nem nevezünk hivatalosan kiosztott GTIN-nek.
- Egyes csomagolásoknak külön azonosítójuk lehet; az egység és a szorzó a meglévő csomagolási adatból származzon. Azonos kód ne azonosítson több, kétértelmű célt.
- Raktári tárhelyhez/rekeszhez belső címke (Code 128 vagy QR, a használt eszközök szerint). Az azonosító stabil, nem tartalmaz felesleges személyes adatot, titkot vagy jogosultságot.
- USB/Bluetooth billentyűzet-emulációs (keyboard wedge) szkenner támogatása elsőként. Beolvasó mező és kézi bevitel ugyanazt az exact-match, jogosultságvizsgált feloldást kapja.
- Beolvasás a meglévő termékkeresés, kitárolás, átvétel, betárolás vagy tárhelyválasztás folyamatában. Első körben csak néhány igazoltan hasznos folyamat, ne minden felület egyszerre.
- A felület mutassa a felismert terméket/csomagolást, mennyiségi egységet és szükséges tárhelyet. Ismeretlen vagy kétértelmű kódnál érthető hiba.
- Nyomtatható címkék a meglévő PDF infrastruktúrához igazítva (kód, ember által olvasható azonosító, név, címkeméret). Nyomtatási és valódi szkennerpróbát külön jelentsük; ne állítsuk késznek puszta QR-kép megjelenésből.
- Kamerás mobilolvasás csak opcionálisan később, megfelelő HTTPS, böngészőtámogatás, engedélyezés és library ellenőrzés után; nincs kötelező külső feltöltés.

### 7.3 Biztonsági és üzleti feltételek

- Egy kód ismerete nem hozzáférési jogosultság. Nincs közvetlen nyers SQL/URL végrehajtás vagy automatikus követés ismeretlen QR-tartalomra.
- Vezető nullákat és hosszokat megőrző sztring tárolása; szükség szerint ellenőrzőszám, szabvány és egyediség validálása. A helyes támogatott szabványokat az implementációkor ellenőrizni.
- A szkennelés önmagában nem könyvel készletet, nem készít foglalást, nem teljesít feladatot; az igazolt üzleti művelet az eredeti szolgáltatáson keresztül történik.
- Gyors ismételt vagy dupla beolvasás szemantikája egyértelmű; téves dupla könyvelés kizárva; csomagolási mennyiség, aktív/inaktív kód, jogosult raktár és rekeszállapot ellenőrzött.

Teszt: ismert/ismeretlen, hibás, ütköző, vezető nullás kód, csomagolásegység, gyors ismétlés, kézi bevitel, idegen raktár, változott jogosultság, meglévő készletinvariánsok, címkenyomtatás és fizikai leolvasás, ha rendelkezésre áll eszköz.

---

## 8. 9/H – Megjelenés és profilpreferenciák

### 8.1 Téma és akadálymentesség

A meglévő felületet bővítjük, nem újratervezzük.

- Világos / sötét / rendszerbeállítás (automatikus), lehetőség szerint fiókhoz kötött preferencia. Bejelentkezés előtt eszközhöz kötött megjelenés, ha szükséges, következetes kezdeti render flash nélkül.
- Külön magas kontrasztú mód csak akkor, ha valóban javít használhatóságot. A magas kontraszt nem egyszerűen sötét mód; az alap és sötét témában is biztosítani kell az olvashatóságot, fókuszt és állapotok megkülönböztetését.
- Közös színtokenek és komponensek; ne ad hoc oldalankénti színátírás. Diagramok, tooltip, menük, dialogok, űrlaphibák, állapotjelzések, tervrajzok, üres/hibaállapotok, nyomtatási nézet, mobil és billentyűkezelés.
- Szín mellett szöveg/ikon; felhasználói kontraszt- és prefers-reduced-motion beállítások, látható fókusz. A releváns WCAG követelményeket ellenőrizzük; ne állítsunk teljes akadálymentességi tanúsítást pusztán néhány mérésből.
- A PDF-ek és nyomtatványok alapból nyomtatásbarát világosak maradnak; a sötét webes téma nem öröklődik automatikusan papírra.

Elfogadás: teljes komponensleltár és reprezentatív oldalak valódi vizuális tesztje; mindkét témában kontraszt és fókusz, reszponzivitás, 2FA/login, PDF-panel, fiókonkénti megtartás, illetve a korábbi világos UI regressziója.

### 8.2 Mértékegység-preferenciák

- Első körben csak reprezentáció: például súly kg vagy g, hossz mm/cm/m. Más rendszerű egység (lb/in) csak valós igény esetén.
- Az adatbázis kanonikus egysége és a készlet/kapacitás/tranzakció számításai változatlanok. Nem tárolunk felhasználónként eltérő fizikai valóságot.
- Közös, pontos decimális konverzió és egységfelirat; az összehasonlítás, szűrés és rendezés a kanonikus értékeken.
- Kezdetben a kritikus beviteli űrlapok, raktári geometria és hivatalos PDF-ek rögzített, egyértelmű egységgel maradhatnak. Ha később a bevitel is felhasználói egységben történik, egységváltás, visszaszámítás, kerekítés és határértékek külön tervet igényelnek.
- A riportok megjelenítési egysége legyen explicit; vakleltár és bizonylatok értelmezése ne sérüljön.

Elfogadás: nullás/ismeretlen érték, szélsőérték, kis különbségek, kerekítés, meglévő készlet- és kapacitásinvariánsok, két külön fiók preferenciája, PDF és képernyő következetesség. Ez a rész elhalasztható.

---

## 9. 9/I – Ütemezett feladatok, queue és mentés/visszaállítás

### 9.1 Alapelv

**Nem hozunk létre minden üzleti táblához automatikusan egy `*_backup` táblát.** Egy ugyanabban az adatbázisban levő másolat nem független katasztrófa-helyreállítási mentés, és tranzakciók, kapcsolatok, migrációk, adatok és megőrzési szabályok szinkronizálását bonyolítaná. A készletmozgási történet/audit mellett valódi, ellenőrzött, az elsődleges környezettől elkülönített mentés szükséges.

### 9.2 A javasolt scope

**Ütemezés és háttérmunka:**

- A tényleges Laravel-verzió és deployment alapján Scheduler és szükség esetén Queue Worker, külön választva az időzítést és a feldolgozást.
- Feladatok: lejárt token/session/metaadat takarítás a jóváhagyott retention szerint; eseményösszesítés/értesítések; mentés állapotának ellenőrzése; szükség esetén lassú riportok elkülönített feldolgozása. Nagy PDF queue-ra helyezése csak mért szükség alapján.
- Idempotencia, ugyanazon feladat párhuzamos futásának megakadályozása, retry/backoff, időkorlát, hibás job megfigyelése, graceful restart. Ne járjon a queue-hoz közvetlen üzleti jogosultságmegkerülés.
- Az időzítés működjön dokumentáltan helyi fejlesztői és éles környezetben; cron/scheduler szolgáltatás, worker felügyelete és health check. Ütemezett feladat ne fusson véletlenül valós adaton tesztként.

**Mentés:**

- MySQL konzisztens teljes mentés (és RPO szükség esetén binlog/point-in-time terv), sémával és szükséges üzleti kapcsolatokkal; a fájlstorage és konfiguráció/alkalmazáskulcsok helyreállítására külön terv.
- Működő adatbázis mentése biztonságos, adatbázistípushoz illő eszközzel, minimális szükséges DB-jogokkal. A mentés ne olvashatatlan, félkész üzleti pillanatképet adjon.
- Titkosított mentés, külön hozzáférési/jelszókulcs kezelés, nem nyilvános webrootban, nem Gitben. Javasolt 3-2-1 elv, külön/offline vagy módosítás ellen védett offsite példány és ellenőrzött kulcshozzáférés.
- Megőrzési idő, rotáció, tárhelykapacitás, checksum/integritás és hibás/kimaradt mentés észlelése. A mentések személyes adatait ugyanúgy meg kell védeni; a jogszabályi/üzleti megőrzés egyeztetendő.
- RPO (elfogadható adatvesztés) és RTO (elfogadható helyreállítási idő) előre meghatározása; napi mentés csak példa, nem automatikusan megfelelő minden használathoz.
- Visszaállítási próba elkülönített, új adatbázisba és környezetbe, soha nem vakon az üzleti DB-re. Ellenőrizni migrációt, táblákat, mennyiségeket, kapcsolatokat, auditot, 2FA- és titkosított mezők hozzáférhetőségét, majd tesztelt hitelesítési/revokációs helyreállítási szabályokat. Régi mentésből nem szabad akaratlanul újraérvényes sessionöket, lejárt tokeneket vagy visszavont hozzáférést életre kelteni.
- Futtatható, dokumentált visszaállítási runbook, mért idő, hibaforgatókönyv és mentésellenőrzés.

### 9.3 Felület

Ha indokolt, adminisztrátori **Rendszerállapot** betekintő oldal: utolsó sikeres mentés, ideje, állapot, ütemező/worker elérhetőség, sikertelen jobok aggregált száma; szükség esetén új mentés indítása csak kontrollált műveletként. Nem kötelező grafikus DB-backup rendszer.

**Ne** legyen admin webes felületből tetszőleges shell/SQL futtatás vagy egygombos, kontrollálatlan éles DB-restore. A DB mentés letöltése sem normál alkalmazási jogosultság. Üzemeltetői hozzáférés és alkalmazás-admin külön hatáskör.

### 9.4 Elfogadás

Tesztmentés sikeres, sérült/hiányzó mentés felismerése, storage-hiba, lejárati rotáció, párhuzamos job, leállás/újraindítás, titokvédelem, izolált visszaállítás és a visszaállított rendszer működésének igazolása. A helyi üzleti adatbázis írása nélkül. Végleges deployment előtt valós üzemeltetési feltételek között is meg kell erősíteni a mentési tervet.

---

## 10. 9/J – Teljesítmény és megfigyelhetőség

Ez lehet kisebb, célzott fázis. Nem cél egy teljes monitoring-platform vagy mikroszervizes újraírás.

- Ismételhető méret- és terhelési minták elkülönített adatbázisban (termék, készletsor, mozgás, kategória, partner, tagság, PDF oldalszám, egyidejű munkamenet). Rögzíteni környezetet és mintaméretet.
- Lekérdezésszám, N+1, indexek és tényleges query execution plan; p50/p95 vagy értelmes mért idő, memória, CPU/DB kapacitás, lassú végpontok.
- Közös készletaggregációk, részfa, ABC, nagy exportok és biztonsági események lehetséges szűk keresztmetszetei.
- A korábbi jelentésekben bizonyított állandó query-szám nem garantál korlátlan adatmennyiségen megfelelő futásidőt. Profilozás alapján javítsunk.
- Cache csak helyes invalidációval, jogosultság- és szűréshatókörrel; ne osszunk meg más fiók érzékeny adatát, ne használjunk elavult készletadatot jogosultságdöntéshez.
- Egészségjelzés, alkalmazási hibák, DB hibák, queue/backup állapot, 429-ek, válaszidők. Logrotáció és adatminimalizálás; ne tároljunk korlátlanul minden felhasználói lekérdezést.
- Nagy szinkron PDF: először ésszerű határok és mérés, szükség esetén később background export, jogosultságvizsgálattal generáláskor és letöltéskor, rövid élettartammal.

Elfogadás: előtte/utána összevethető mérés és célzott teszt, azonos üzleti eredmény és adatvédelem; nem elfogadható az eredmény pontatlanná tétele a gyorsulásért.

---

## 11. 9/K – Deployment és üzemeltetési véglegesítés

A pontos infrastruktúra még üzleti döntés. Helyi Laragon fejlesztői környezet; nem tekintjük automatán élesnek.

- Deployment környezet, PHP/DB támogatott verziók, webserver/reverse proxy, HTTPS, domain és APP_URL összehangolt kezelése.
- Produkciós hibamegjelenítés kikapcsolása, titkok környezeti/secret store-ban, megbízható proxyk, biztonságos cookie- és session-konfiguráció, host/redirect ellenőrzés.
- Adatbázis nem nyilvánosan elérhető, minimális jogosultság, mentési/jogosultsági feladatok külön. Megfelelő fájlrendszerjogok, log és privát storage elválasztása.
- Éles e-mail szolgáltató, korrekt publikus linkek, kézbesítés és konfiguráció; a helyi teszt ne küldjön valós üzeneteket. 2FA helyreállítás és admin bootstrap dokumentálva.
- Scheduler, queue, cache/session, rate-limit többfolyamatos üzem, reverse-proxy erőforráslimit és szükség esetén peremvédelem.
- Függőségek és sérülékenységi ellenőrzés, konfigurációs ellenőrzőlista, alap biztonsági HTTP-beállítások. A CSP és proxy változtatása ne törje meg észrevétlenül Blade/Alpine/Vite/iframe PDF működését.
- Build, karbantartási ablak, mentés, biztonságos migráció, cache kezelés, worker újraindítása, post-deploy smoke, visszagörgetési terv. Éles rendszer módosítása külön engedélyhez kötött.
- Konténerek opcionálisan megfontolhatók: web/app, worker/scheduler, DB/cache és proxy felelősségi szétválasztása a valódi üzemeltetési szükség szerint. Nem kell külön login service vagy Kubernetes pusztán a dolgozat kedvéért.
- Dokumentálni felelősségi határokat: alkalmazáskód, infrastruktúra, adatkezelő, üzemeltető, mentés és incidenskezelés.

A szakdolgozati demonstrációhoz elég lehet dokumentált, tiszta helyi/staging telepítés és élesítési terv. Éles szolgáltatásra vonatkozó teljesítmény- és biztonsági állítás csak tényleges ellenőrzés után.

---

## 12. 9/L – Demonstráció, referenciaadatok és felhasználói dokumentáció

- Elkülönített, determinisztikus demo/seed adatok. Soha ne írjuk felül a meglévő Laragon üzleti adatokat. Demo fiókok és jelszavak ne kerüljenek nyilvános/éles rendszerbe.
- Néhány koherens, végigjátszható folyamat: telephelyek, termékek, kategóriák, partnerek; raktári igény → jóváhagyás → kitárolás/fuvar/feladás → részátvétel → betárolás; készlet- és tranzitstatisztika; PDF; több helyi szerepkör; hozzáférés-visszavonás; fiókaktiváció és 2FA; opcionálisan feladatkiosztás, szkennelés.
- Mutassuk be a kivételes eseteket is: hiány, elkülönített készlet, nem elegendő kapacitás, jogosulatlan művelet, versenyhelyzet és helyes hibaüzenet.
- Rövid admin/raktárvezető/raktáros kezelési útmutató és telepítési útmutató. Ábrák a tényleges folyamatból, anonymizált/demó adatokkal, a véglegesítés után.
- Releváns exportok és diagramok példaállapotainak ellenőrzése. A képernyőképek készítését a felhasználó külön irányítja; nem küldünk kéretlen ZIP-et vagy nagyszámú screenshotot.
- A szakdolgozathoz összefoglalható bizonyítékok: modulok, adatmodell/ER-diagram, architektúra, workflow és jogosultsági mátrix, készletképletek, tranzakciók, MFA/session, tesztesetek, mért eredmények és korlátok.

## 13. 9/M – Végső audit és kiadás

Cél: stabil, reprodukálható állapot és dokumentált szakdolgozati átadás.

- Nyitott feladatok felülvizsgálata, az opcionális elemek egyértelmű kiadási vagy későbbi roadmap státusza.
- Teljes alkalmazásintegráció, Laravel + Playwright + izolált MySQL + releváns konkurenciák + PDF + build/diff + migráció, backup/restore próba. Tesztelt commit és telepített állapot azonosítható.
- Szerepkörök, személyes adatok és jogosultsági revokáció, logok, session/MFA, kulcskezelés, e-mail, rate-limit, kiadási konfiguráció és ismételhető telepítés ellenőrzése.
- UX regressziók, mobil, billentyűzet/érintés, magyar szövegek, ismert korábbi hibaesetek; reprezentatív riportok.
- Repó és dokumentáció egyezése, README, adatmodell, futtatók, migration/backup leírások, zárójelentés és korlátlista. Nem kerülhet bele valódi jelszó/titok/mentés.
- A felhasználó manuálisan készíti a szükséges commitokat, merge-et, esetleges `v1.0.0` taget az ellenőrzött kódállapoton.
- A dolgozatba és demonstrációba ne kerüljenek tervből átvett, de még meg nem valósított funkciók elkészültként. Külön „további fejlesztési lehetőségek” szakaszba kerülhetnek.

---

## 14. Közös munkavégzési és ellenőrzési szabvány

A felhasználó a Git-műveleteket maga intézi; a minőség megőrzése mellett szeretné a limitet és az ismétlődő munkát csökkenteni.

### 14.1 Minden fejlesztési egység kezdetén

1. Ellenőrizd a `git status --short`, aktuális branch, `git rev-parse HEAD` állapotot. Ha a repo nem a várt ág, jelentsd; ne válts ágat magadtól.
2. Nézd át a legfrissebb, közvetlenül releváns dokumentációt és kódot. Ne olvasd újra szükségtelenül minden korábbi modul teljes forrását.
3. Azonosítsd a már elkészült részeket és a tényleges hiányt. A terv nem parancs a meglévő kód átírására.
4. Rögzíts hatókört és rövid teszttervet. Ha üzleti jogosultsági, adatmegőrzési, migrációs vagy helyreállítási döntés kell, jelezd és szükség esetén kérj jóváhagyást.
5. A korábbi commitolatlan és felhasználói módosításokat őrizd meg. Releváns területen kis, következetes változtatások; ne refaktorálj indok nélkül.

### 14.2 Adat- és környezetvédelem

- A helyi Laragon üzleti adatbázis érintetlen marad. Nincs reset, migrate:fresh, seed, truncate, import/restore vagy romboló teszt rajta. Ha ellenőrzéshez kell, kizárólag indokolt olvasás, személyes adat minimalizálásával.
- Laravel/Playwright/MySQL tesztek elkülönített adatbázisokban; ellenőrizzük, hogy a futtató nem az üzleti DB-re mutat. A migrációkat új és meglévő adatos tesztkörnyezetben próbáljuk, az üzleti telepítést a felhasználó végzi.
- Se `.env` titok, se éles adatmentés, se valódi reset-/2FA-kód, privát cookie vagy személyes adat nem kerül a diffbe/naplóba/AI beszélgetésbe.
- A fejlesztői SMTP/tesztmail nem küld valódi felhasználóknak.
- Nem készítünk kéretlen ZIP-et, screenshot-csomagot; a vizuális teszt ideiglenes képei csak a teszthez szükségesek, személyes adat nélkül.
- Nem commitolunk, pusholunk, merge-elünk, váltunk ágat vagy tagelünk a felhasználó külön kérése nélkül.

### 14.3 Tesztstratégia és limitkímélés

- Egységenként releváns unit/feature és célzott böngészős regresszió + indokolt MySQL/konkurencia (különösen auth, revokáció, készletírás vagy atomi tokenhasználat változásakor).
- Új hiba: reprodukálható regresszió és a hibaok javítása; nem elvárásgyengítés. Ha a teszt volt hibás/elavult, indok és változatlan üzleti állítások.
- A production build fusson le a böngészős teszt előtt, ne párhuzamosan a manifestet használó futásokkal.
- A nagy teljes csomagok az ág vagy a kockázatos integráció lezárásakor fussanak, a korábbi célzott eredmények kiegészítéseként. Egy célzott futás nem azonos a teljes zárással.
- Automatizált teszt mellett valódi geometriai/viselkedési ellenőrzés az új UI-knál; puszta DOM jelenlét nem elegendő. PDF esetén a tényleges generált tartalom és indokolt esetben vizuális ellenőrzés.
- Független teszteket költséghatékonyan csoportosíts, de ne engedj a szükséges biztonsági és üzleti ellenőrzésekből. Ismétlés csak javított vagy indokoltan flakey futásnál; a retry-kat és kihagyásokat pontosan dokumentáld.
- Ha elfogy a munkakeret, állj meg egy biztonságos checkpointnál: fájlok, kész/nem kész részek, pontos következő lépés és még hiányzó próbák. Ne hagyj dokumentálatlan félkész migrációt vagy megkerülhető állapotot.

### 14.4 Kötelező záróbeszámoló formája

- Alcím és tényleges megvalósított scope.
- Megjavított valódi hibák és indokolt döntések.
- Új/érintett fő fájlok és aktualizált docs.
- Pontos futások: parancsok, tesztszám/assertion, hibás/kihagyott/retry, exit code ahol lényeges. Külön a nem futott ellenőrzések.
- Migráció, konfiguráció, függőség, telepítési lépés, hatás az adatbázisra.
- Ismert korlátok, nem reprodukált jelenségek, nyitott kérdések.
- Branch/HEAD és munkafájlállapot. Egyértelműen megjelölni, hogy a következő szakasz kezdhető-e vagy van blocker.
- Csak ellenőrzött hatókörre mondhatjuk, hogy nem ismert hiba. Nem állítunk elvégzett tesztet vagy független auditot bizonyíték nélkül.

---

## 15. Referenciadokumentumok a repóban

Az alábbi hivatkozások létezését a v1.2 konszolidáció ellenőrizte. A teljes, 64 dokumentumot lefedő forrásleltár a 18.6-ban található. Elsőként a legújabb 9/E.4.3.1 jelentés elejét, majd a 9/E.4.1–3 részletes leírásait kell olvasni; a fájlon belüli korábbi körök történeti eredmények.

| Fájl | Mire való? |
|---|---|
| `docs/felhasznaloi-hozzaferes.md` | Fiók és hozzáférési életciklus, többes helyi szerepkörök |
| `docs/adatvedelmi-audit.md` | Korábbi adatvédelmi audit és korlátok |
| `docs/adatvedelmi-uzemeltetesi-ellenorzolista.md` | Korábbi telepítési/üzemeltetési szempontok |
| `docs/szerepkorok-es-jogosultsagi-matrix.md` | Globális és helyi szerepkörök, műveletszabályok |
| `docs/jogosultsagi-rendszer-uzleti-audit.md` | A 92 pontos audit, tervezési döntések |
| `docs/jogosultsagi-rendszer-irasi-jogok.md` | Írási jogok, revokáció, zárolás |
| `docs/jogosultsagi-rendszer-olvasasi-jogok.md` | Olvasási hatókör, rejtett mezők, PDF/JSON |
| `docs/jogosultsagi-rendszer-vezeto-es-katalogus.md` | Manager, helyi névsor és szerepkörsúgó |
| `docs/hozzaferesi-attekintes.md` | Felhasználói és raktári hozzáférési UX |
| `docs/munkamenet-es-atiranyitasi-regresszio.md` | Korábbi nem reprodukált redirect incidens és tesztek |
| `docs/9-d-4-zaroellenorzes.md` | A jogosultsági és UI ág zárása |
| `docs/9-d-5-zaroellenorzes.md` | PDF ág integrációs zárójelentése |
| `docs/listanezet-szabvany.md` | Közös listák, mezőválasztó, rendezés |
| `docs/urlap-es-dialog-szabvany.md` | Űrlapállapot, validáció, fókusz |
| `docs/keszletmutatok.md` | Közös készletfogalmak, képletek |
| `docs/keszletstatisztika-es-utanpotlas.md` | Utánpótlás és készletnézetek |
| `docs/pdf-es-riportok.md` | PDF-leltár, közös előnézet, korlátok |

Korábban említett központi kódrészek: `UserAccess`, `BusinessWritePolicy`, `GuardBusinessWrites`, `InventoryMetrics`, `InventoryReadSnapshot`, `RoleReference`. Ezeket ne tekintsd garantáltan az aktuális fájlstruktúra egyetlen megoldásának; keresd meg a tényleges implementációt, session- és MFA-komponenseket.

### 15.1 Szakmai referenciaforrások

Az implementáció aktuális függőségverziójához és a tényleges adatkezelői követelményekhez igazodva:

- [OWASP Authentication Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html) – hitelesítési és throttling alapelvek, más felhasználó kizárására alkalmas lockout kockázata.
- [OWASP Multifactor Authentication Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Multifactor_Authentication_Cheat_Sheet.html) – MFA és helyreállítás.
- [OWASP Session Management Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html) – sessionvédelem, revokáció és ismételt hitelesítés.
- [OWASP Logging Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html) – biztonsági események és bizalmas naplózás.
- [Laravel 12 Authentication](https://laravel.com/docs/12.x/authentication) – a projekt pontos Laravel-verziójához kell igazítani a kapcsolódó password/session/limiter/queue/scheduler dokumentációt.
- [GDPR, 2016/679/EU rendelet, magyar és angol szöveg](https://eur-lex.europa.eu/legal-content/EN-HU/ALL/?uri=CELEX%3A32016R0679) – különösen 5. és 32. cikk; adatminimalizálás, megőrzés, biztonság, visszaállíthatóság és ellenőrzés. A dokumentum nem jogi tanács vagy megfelelőségi tanúsítás.
- [CISA StopRansomware Guide](https://www.cisa.gov/sites/default/files/2025-03/StopRansomware-Guide%20508.pdf) – elkülönített/titkosított és rendszeresen próbált mentések.

Ezek hivatkozási kiindulópontok, nem a tényleges alkalmazás auditeredményei.

---

## 16. Nyitott üzleti döntések és prioritások

Nem szükséges minden döntést most egyszerre lezárni. Az aktuális részfeladatnál relevánsakat tisztázzuk.

| Kérdés | Javasolt irány |
|---|---|
| Milyen MFA-policy készült el? | Implementált: önkéntes MFA, konfigurálható globális required_roles. Kötelező éles szerepkörök és helyi supervise-követelmény: D-002/B-015. |
| Milyen mezőket mutat az eszközlista? | Már implementált: saját munkamenet, becsült eszközadat, maszkolt IP, időpontok. Adminoldali mezők/megőrzés még döntendők; geolokáció nem elfogadott követelmény. |
| Egyedi session és remember-me viszonya? | Eldöntött és implementált: a tartós remember-me ki van vezetve; registry-alapú session és revokáció működik. Visszavezetése nem jelenlegi feladat. |
| Ismeretlen eszközről mi történjen? | Értesítés és meglévő MFA/reauth policy, nem merev IP-blokk. |
| Mi legyen magas kockázatú eseményre? | Fokozatos, magyarázható reakció, indokolt manuális felfüggesztés; ne lehessen kívülről ártatlan fiókot kizáratni. |
| Milyen megőrzés és adatjogok? | Adatkezelővel egyeztetett, dokumentált határidők és célok. |
| Kiosztott feladat kizárólagossá váljon-e? | Első körben munkaszervezés, nem új jogosultság. |
| Vonalkódos hardver? | Elsőként keyboard-wedge scanner és kézi adatbevitel; kamera később. |
| Dark mode és egységpreferenciák terjedelme? | Közös komponensek, megjelenítési preferencia, opcionális a kiadásig. |
| Mentés RPO/RTO, cél és kulcskezelés? | Az üzemeltetési igényből meghatározni, izolált restore-ral igazolni. |
| Éles célplatform? | A deployment körülményei még nem ismertek; ne tervezzünk szükségtelen mikroszervizeket. |

**Javasolt kiadási sorrend időkorlát esetén:** fejezzük be 9/E-t, majd legalább a mentési és telepítési minimumot (9/I, 9/K), a szükséges teljesítményjavításokat (9/J), a bemutatót és végső lezárást (9/L, 9/M). A feladatkiosztás és vonalkód jó üzleti bővítés, de csak akkor vállaljuk, ha az nem veszélyezteti a stabil kiadás és a szakdolgozat határidejét. A dark mode és egységpreferenciák még könnyebben későbbre tehetők. Az alap akadálymentesség természetesen nem csak opcionális dark mode kérdés.

---

## 17. Aktuális átadási instrukció új munkamenethez

Ez a központi terv **v1.3**, állandó helye `docs/fejlesztesi-terv-es-kontextusatadas.md`. Először a 18.2/18.9 aktuális lezárását és az érintett részjelentést olvasd el, majd ellenőrizd az ágat/HEAD-et/munkafát. A kész session-, MFA- és készletlogikát ne implementáld újra.

A 9/E.4.3.1 a vizsgált hatókörben dokumentációsan Lezárva, commitolásra előkészített. A felhasználó a nagy zoom, spinner, kártyák, dátum/színek és korábban vizsgált lejárat használhatóságát megerősítette; konkrét eszköz-/böngésző-/zoomérték-mátrixot nem adott. Git-lezárás még nincs. Az automatizált 6/6 offline próba nem kézi fizikai eszközteszt. Fizikai érintés/virtuális billentyűzet/képernyőolvasó/alvás, retention és teljes integráció megmaradnak.

**Elfogadott sorrend:** .3.2 időzóna → .4.4 admin sessionkezelés → .4.5 integráció. A .3.2 első része kizárólag műszaki felmérés és tervezés; most nem indult el. Javasolt, még nem végleges architektúra: UTC időpillanat-tárolás, Europe/Budapest megjelenítés és helyi üzleti időszak, helyes DST, régi adatok jelentésének ellenőrzése; session/MFA/token időtartam nem változik.

A 65 B-tétel és 12 D-döntés megmarad. A Git-terv a részletes .3.1 lezárási dokumentumban van: a jelen munkafa a teljes korábbi auth/MFA/session fejlesztést is tartalmazza, ezért nem külön kis timeout-fixként commitolandó. Git-művelet csak külön felhasználói utasításra; az új időzónaág alapja a teljes lezárt mérföldkő utáni aktuális tip, nem a régi main. A részletes docs + központi tervfrissítés szabálya változatlan.

---

## 18. Élő fejlesztési nyilvántartás – v1.3

### 18.1 Hatókör és bizonyítás

A konszolidáció a teljes, rekurzívan felderített `docs/` állományra terjed ki: **63 Markdown-fájl**, köztük ez a központi terv; jelenleg nincs további dokumentációs alkönyvtár vagy más fájltípus. Ezen felül a gyökér `README.md`: összesen **64 dokumentum**. A projekthez tartozó README/TODO/tervfájlok keresése a függőség- és Git-könyvtárakon kívül történt; külön TODO-fájl vagy másik központi fejlesztési terv nem került elő. A forrásleltár 18.6 alatt mind a 64 dokumentumot felsorolja.

Nem kizárólag TODO-keresés készült: a témák, hatókörök, szöveges korlátozások, manuális teendők, eredménytáblák és későbbi felülíró kiegészítések összevetése alapján különülnek el a még nyitott, már lezárt és pusztán opcionális elemek. A kódvizsgálat kizárólag olvasás volt. A jelen felmérés **nem futtatott tesztet, audit-szolgáltatást, readiness parancsot vagy adatbázis-lekérdezést**; az alábbi tesztszámok mind korábbi, hivatkozott futások.

| Státusz | Jelentés |
|---|---|
| Lezárva | A megjelölt fejlesztési/ellenőrzési hatókör lezárását bizonyíték igazolja; a környezeti maradvány külön tétel. |
| Folyamatban | A munka elkezdődött, valamely saját zárási feltétel hátravan. |
| Tervezett | Dokumentált következő feladat, még nem igazolt megvalósítás. |
| Elhalasztva | Kifejezetten későbbre hagyott feladat; célhely és ismert indok megőrzendő. |
| Döntésre vár | Üzleti, adatkezelői, infrastruktúra- vagy hatóköri döntés szükséges. |
| Opcionális | Ötlet vagy nem vállalt bővítés, nem automatikus kiadási követelmény. |
| Ellenőrizendő | Bizonyíték hiányzik vagy régi; ez önmagában nem igazolt alkalmazáshiba. |

A státusz nem sérülékenységi súlyosság vagy Git-állapot. Külön rögzítendő: **implementáció; automatizált ellenőrzés és hatóköre; manuális elfogadás; Git-lezárás; telepítés**. „Merge-érett” nem végrehajtott merge. Régi teljes eredmények és újabb részhalmazaik nem adhatók össze.

Kezdő állapot: `feature/adatvedelmi-es-biztonsagi-velegesites`, HEAD `a005f43820ff3556c0cd788ce1db8ccfb4e5532f`, **317** meglévő Git-bejegyzés, üres staging. Ebből nem állapítható meg minden részfázis külön commitja; ezt nem tekintjük igazoltnak.

### 18.2 Munkamenet-fejlesztés: aktuális bizonyítékjegyzék

| Fázis | Megvalósítás | Automatizált bizonyíték a részjelentésből | Kézi / Git / telepítési határ |
|---|---|---|---|
| 9/E.4.1 – Munkamenet-architektúra | Lezárva. AuthSession, SessionRegistry, InventorySessionGuard, middleware és tranzakciós assertCurrent; késői visszaírás elleni védelem. | S11 utóellenőrzés: teljes Laravel 1784 / 23238 assertion, kapcsolódó Playwright 46/46, session-konkurencia 19/19, MFA/token 9/9–9/9, üzleti 244. Történeti, nem friss teljes futás. | Nem újraépítendő. Adminfelület/retention külön, rollback/séma B-009/B-035. Git-lezárás most nem bizonyított. |
| 9/E.4.2 – Saját munkamenetek és eszközök | Lezárva. Lapozott saját lista, egyedi/minden-egyéb revoke, közös MFA és sorosított korlát. | S14–S15 saját végső táblái; a .3 auditjában ismét 32 MySQL-teszt / 236 assertion és 38/38 session-konkurencia. | Fizikai/zoomos kör és éles megosztott cache igazolása külön. |
| 9/E.4.3 – Időkorlátok és figyelmeztetések | Lezárva a megvalósítási hatókörben. Idle/abszolút határ, szerverállapot, olvasás ≠ megújítás, többfüles egyeztetés. | S17 utóaudit: teljes Laravel **1853 / 23708**, 19 érintett Playwright-spec **166/166**, MySQL-listák **570 / 9612**, timeout **23 / 127**, lejárati konkurencia **18/18**, session **38/38**, üzleti **244/244**. Történeti. | Kézi eredmény részben igazolt; .3.1 maradványai és .4.5 integráció külön. |
| 9/E.4.3.1 – Stabilizálás és böngészőkompatibilitás | Lezárva a vizsgált dokumentációs/megvalósítási hatókörben. Implementált egységes modalállapot, természetes görgetés, stabil spinner, hiba utáni fókusz és felhasználói dirty-jelzés. | S16 legutóbbi alkalmazásváltozás után: érintett Laravel **140/140, 1052 assertion**; teljes JS-unit **47/47**; hét érintett Playwright-spec Chromium **71/71**, Firefox **71/71**, WebKit végső **71/71**; build/diff sikeres. | Natív zoom/spinner és mobilkártyák kézi elfogadását a jelen feladat megerősítette, konkrét böngésző/zoom/eszközmátrix nélkül. Fizikai/a11y/alvás még külön; nem teljes alkalmazásos regresszió, nincs új teljes MySQL-futás. Git-lezárás még nem történt. |
| .3.1 utolsó teszt/docs kiegészítése | Az alkalmazáskód nem változott. Offline/online és lemondott kijelentkezés. | S16 első fejezete: desktop 1280×900 és mobil 320×930, motoronként **2/2**, összesen **6/6**, retries=0; nem új teljes motoronkénti futás. | Piszkozat megmaradt, 0 logout POST; offline spinner/fókusz helyes, online GET nem hosszabbít, explicit folytatás egyetlen POST. Böngészőkörnyezet offline-próba, nem fizikai Wi-Fi-kapcsolás. |
| 9/E.4.3.2 – Magyarországi időzóna kezelése | Tervezett. config/app.php jelenleg UTC; SessionPresentation a konfigurált app-zónában formáz. | Nincs Budapest/DST-feladatot lezáró bizonyíték. Magyar dátumformátum tesztje nem ilyen bizonyíték. | Tárolási/üzleti dátumszabály-felmérés szükséges, B-001. |
| 9/E.4.4 – Adminisztrátori munkamenet-kezelés | Tervezett. Profilhoz kötött sessionroute-ok vannak; más fiók önálló admin-sessionlistája/visszavonási felülete nem került elő. | A saját revokáció/integritás újrahasználható; adminfolyamatra új bizonyíték kell. | B-005, D-003; a saját tulajdonosi ellenőrzés nem tehető ki változatlanul adminroute-ra. |
| 9/E.4.5 – Integrációs záróellenőrzés | Tervezett. Nem helyettesíti a .3.1 részregressziója. | .3.2 és .4.4 után a teljes kombináció még ellenőrizendő, B-006. | Teljes biztonsági kiadási zárás E9, szakdolgozati kiadás M. |

**A 71-es eredmények pontos határa:** Chromium/Firefox a végleges alkalmazáskódon, a natív billentyűzetes görgetés tesztmintavételének utolsó pontosítása előtt futott. WebKit első teljes köre 70/71, a tesztpontosítás után 71/71; a két módosított specifikáció motoronként külön 25/25 lett. Ez nem új teljes Chromium-/Firefox-futás és nem az alkalmazás összes Playwright-tesztje. A kezdeti hibás és diagnosztikai körök nem törölhetők az eredménytörténetből.

**Manuális elfogadás – aktuális pontosítás:** S16 korábbi rétegei a zoom/spinner végső kézi próbáját még nyitottnak nevezték; a v1.2 helyesen ezt a bizonyítékhiányt jelölte. A jelen feladat §6 most kifejezetten elfogadja a jelenlegi/egyéb mobilos kártyát, magyar dátumot, hitelesítési színeket, nagy zoom mellett használható modalt, gombon belüli spinnert és a korábban vizsgált lejáratot. Ez új felhasználói lezárási bizonyíték, felülírja a korábbi általános „kézi elfogadás még hátravan” állítást ezekre a pontokra. Konkrét böngésző-, zoomérték-, eszközkombinációt nem állítunk. A fizikai/a11y/alvás-próbák B-003/B-004 alatt maradnak; B-013 a közölt zoomhatókörre Lezárva. A 6/6 automatizált offline kör nem felhasználói hardverteszt.

**Már eldöntött működés, amit nem nyitunk újra:**

- A tartós remember-me ki van vezetve (InventorySessionGuard::recaller/login); a technikai session-cookie működik. Nincs visszavezetendő per-device remember-tokenrendszer.
- Saját egyedi/tömeges revokációhoz műveletenkénti aktuális jelszó és aktív MFA-nál friss egyszer használható faktor kell (SessionRegistry::revokeOtherConfirmed/revokeOthersConfirmed, Mfa::confirmSensitive). Régebbi tízperces admin-fiókműveleti megerősítés nem ennek helyettesítője.
- A tényleges lejárat szerveroldali határ; auth_sessions.state csak utoljára rögzített állapot. SessionTimeouts::expiredReason/activeQuery, SessionRegistry::find/ownPage/terminationReason a közös alap. Lejáratnál revoked_at felismerési idő, nem visszadátumozandó határ.
- A sessions payload GC és auth_sessions retention külön. lottery=[2,100] nem időzítő; scheduler önmagában nem oldja meg B-002-t. Leállás után régi authenticated állapot nem hozzáférési engedély.
- Olvasott konfiguráció: admin 15 perc idle/8 óra abszolút; manager 30 perc/12 óra; worker 60 perc/12 óra; figyelmeztetés 2/5 perc. Nem az izolált kézi tesztmód 3/8 perces értékei. A helyi/éles runtime-configot most nem kérdeztük le.

### 18.3 Összevonások, státuszjavítások és ellentmondások

| Téma | Eltérés és konszolidált értelmezés | Követés |
|---|---|---|
| Következő fázis | v1.1 eleje .4.4-et mondott, későbbi jegyzéke .3.2-t is. .3.2 S16-ban név szerint szereplő külön feladat, nem számozási elírás. | B-001/B-005, D-001; 18.5 javaslat. |
| Lezárás kontra munkafa | E1–E4.2 megvalósult, de a jelen munkafa sok nem staged fájlja nem bizonyít részfázisonkénti commitot. | 18.2, B-062/B-060. |
| Teljes kontra célzott teszt | D5 531-es Playwright, E4.3 1853-as Laravel, .3.1 71-es és 6-os próbája külön állapot/hatókör. Nem összeadhatók. | B-006/B-011. |
| Telefonos MFA | S10 bevezetője a felhasználó sikeres helyi telefonos beállítását és belépését rögzíti. Régebbi „kipróbálandó” nem nyitja újra ezt. | B-008/B-063; recovery/rollout B-014/B-015. |
| Readiness és séma | S10 migráció előtti „hiányzó séma” nem aktuális DB-állapot. A parancs már megvan; mostani readiness nincs lekérdezve. | B-009. |
| Kötelező MFA | S03 supervise-képességhez kötött kötelezettséget is javasolt; config/mfa.php globális required_roles, alapértéke üres, S10 későbbi javaslata admin/manager. Helyi supervise-kényszer nem implementált szabály. | D-002/B-015. |
| E01/E04/E07/E12 | E-mail/fiókállapot és jelszópolicy E2-ben, MFA E3-ban, saját session/timeout E4-ben megvalósult. Admin és rollout ettől nem kész. | B-046 részhatókör; B-005/B-009/B-015 külön. |
| Vite és auditok | S07 szerint 7.3.7 → 7.3.8 javítva, package.json most is 7.3.8. Ez egy konkrét finding, nem teljes sérülékenységmentesség. S10 történeti **135 Composer-advisory / 17 meglévő csomag** és **4 npm-jelzés**; v1.1 csak npm-et említett. | B-046/B-007. Újramérés nélkül nem mai minősítés. |
| E5 limiterek | S03 még hiányzó auth-keretet írt. S05/S07 és a provider már named limitereket, S14 két revokációs útja sorosítást tartalmaz. | B-023/B-024: meglévő alap auditja, nem újraépítés. |
| Régi D4/D5 hiányok | B/C jogok D4 végére, termék-/ABC-/partner-PDF D5-ben elkészült. További exportigény nem automatikus megrendelés. | B-047, B-055. |
| 9/F telepítés | S21 régi „9/F telepítés” eltér a központi F feladatkiosztástól. Telepítési tartalom E8/I/K, a régi címke nem számozza át a roadmapet. | B-010/B-032–035/B-048. |
| Minimum kontra opcionális UI | B-010 mentési minimuma nem B-012 grafikus backup-automatizáló modulja. B-012 megmarad, részletek B-041–044; B-002 a B-030 életciklus részfeladata. | Nincs duplán megvalósítandó rendszer. |
| Lejárati állapotrendezés | Kérésre történő késői rögzítés dokumentált; hozzáférés közben tiltott. Retention és opcionális állapotrendező más cél. | B-002/B-064. |
| Régi szerepkörszövegek | Korai készlet-/visszárudocs tág szerepkört ír, frissebb A/B/C és D4 helyi képességet. A 2. fejezet és aktuális policy az alap. | B-047; regresszió B-011. |
| README és célplatform | README Node v18+ minimuma a pinelt eszközlánccal ellenőrzendő; deploy.sh nem backup/restore/worker bizonyíték. | B-035/B-059; README most nem módosul. |
| Intézményi részletek | PTE MIK / 35–40 oldal állításhoz nincs hivatalos vagy konzulensi forrás a repóban. BSc mérnökinformatikus cél megmarad. | B-059/D-011. |

Az eredeti Laragon/Chrome redirecthurok, az egyszeri modulnavigációs inicializálás és az elszigetelt MFA-fókuszjelenség nem minősíthető találgatással javítottnak. B-045 megőrzi a forrásokat/bizonyítási korlátot; ismétlődéskor titokmentes reprodukció szükséges. A már javított konkrét spinner/fókuszhibát ettől külön kezeljük.

### 18.4 Stabil feladatnyilvántartás

**B-001–B-012 változatlan azonosítóval megmarad.** Új tételek B-013-tól; a lezárt B-046/B-047/B-063 sem törlődik. A forrásazonosítók a 18.6 fájllinkjeire mutatnak, mellettük releváns fejezetnév. Soráthelyezés után is visszakereshetők.

Közös metaadatok: **N = nincs rögzített tételszintű üzleti prioritás**, nem „alacsony”. A 4. fejezet eredeti fázisprioritása megmarad, de nem pótolja a jóváhagyást. Ha nincs halasztási ok/dátum/felelős, az **nincs dokumentálva**; nem találjuk ki, hogy időhiány vagy technikai akadály volt. **J:** a konszolidáció javasolt zárási bizonyítéka; **F:** forrásban kifejezett elvárás. Javasolt célfázis nem új elfogadott ütemezés. Gyűjtő és részfeladat nem két implementáció.

#### Megőrzött B-001–B-012 tételek

| ID / feladat és leírás | Státusz | Fázis / prioritás | Eredet, forrás / fejezet | Függőség / halasztás | Elfogadás / nyitott kérdés |
|---|---|---|---|---|---|
| B-001 – Magyar időzóna, DST, időbélyeg, üzleti nap és export. | Tervezett | E4.3.2 / N | S16 „Korlátok és átadás”; központi 5.4.3.2. | D-001; régi adatok jelentése. Külön fázisra hagyva. | F: Europe/Budapest és óraátállás. J: éjfél/DST/HTML–JSON–PDF mátrix; időtartam nem változik. Régi timestamp-konvenció nem igazolt. |
| B-002 – Sessionmegőrzés/takarítás: payload és auth-audit külön, aktív rekordok védelme. | Döntésre vár | E7 → I / N | S13 „Aktivitás… takarítás”; S16 „A. Lejárt munkamenetek”; S03 §9–10. | B-030/D-004; E7-re halasztott retention-policy. | F: jóváhagyott megőrzés, aktív kötés/replay-tiltás. J: dry-run, határérték, párhuzamos renew/tombstone próba; nem pusztán state-alapú törlés. |
| B-003 – Fizikai érintés, virtuális billentyűzet, képernyőolvasó. | Ellenőrizendő | Javasolt E4.5/E9, alap UX / N | S16 „Hátralévő kézi elfogadás”; S06 manuális teendők; S08–09 kézi próbák. | Tényleges eszköz/segítő technológia. | F: valós fókusz/görgetés/bemondás/bevitel. J: eszköz/böngésző/állapot/eredmény rögzítése; viewport/ARIA nem kézi elfogadás. |
| B-004 – Valódi alvás/ébredés és helyi izolált kézi tesztmód. | Ellenőrizendő | Javasolt E4.5 / N | S14 kézi ellenőrzés; S17 „Telepítés… és kézi próba”, utóaudit. | Valós OS/hardver, biztonságos tesztfiók. | F: tényleges határ, több fül, offline visszatérés; nincs automatikus hosszabbítás/POST. Szimulált időugrás nem valós alvás. |
| B-005 – Admin idegenmunkamenet-kezelés és érzékeny intézkedés. | Tervezett | E4.4 / N | S13 „Átadás…”; S03 §8; központi 5.4.4. | B-001 ajánlott előfeltétel; D-003; registry/MFA/audit. | F: admin-only scope, célzott/összes revoke, friss hitelesítés, konkurencia. Teljes eseményközpont B-028, nem automatikusan .4.4 scope. |
| B-006 – Teljes munkamenet-integráció zárása. | Tervezett | E4.5 / N | S17 utóaudit; központi 5.4.5. | .3.2/.4.4; B-003/004/013/062 eredménye. | F: saját/admin revoke, MFA/auth, késői kérés, cache/több fül, HTML/JSON/PDF, MySQL-verseny; friss teljes/érintett eredmények külön. |
| B-007 – Composer/npm sérülékenységi felülvizsgálat és célzott rendezés. | Ellenőrizendő | Élesítés előtt E9/K; külön karbantartás / N | S03 E02/E16; S07 üzemeltetési korlátok; S10 „Függőségek és audit”; S06 zárás. | Aktuális lock, jóváhagyott auditfolyamat/javítási terv. | F: friss teljes audit, érintettség/javítás/rollback. Történeti 135 Composer / 17 csomag; npm 1 moderate + 1 high + 2 critical. B-046 nem teljes tisztaság. |
| B-008 – Telefonos MFA és bevezetési/helyreállítási gyakorlat gyűjtője. | Ellenőrizendő | E3 telepítés → E8/K / N | S10 bevezető és „Helyi telepítés…”; S08 kézi próba. | Telefonos siker már igazolt B-063; recovery B-014, rollout B-015. | F: teljes gyakorlat és második használható admin bizonyítéka hiányzik. Telefonos alapot nem kell a régi jelölés miatt újrakezdeni. |
| B-009 – Tényleges séma, auth/MFA-readiness és telepített policy. | Ellenőrizendő | E8/K, minden rollout / N | S07 „Kézi Laragon-átállás”; S10/S13 telepítés. | Környezeti hozzáférés, felhasználói telepítési lépés. | F: migrate:status, meglévő auth/password/MFA-readiness, helyes kulcs/cache/policy; nincs automatikus migráció. Régi hiányzó séma nem aktuális finding. |
| B-010 – HTTPS, pontos óra, mentés/restore előfeltételeinek gyűjtője. | Tervezett | E8/I/K / N | S10 telepítés; S08 korlátok; S03 §10; S21 lista. | D-006–008; B-032/034/035. | F: valódi célkörnyezeti bizonyíték/felelős; helyi HTTP-s siker nem éles minősítés. |
| B-011 – Teljes alkalmazásos biztonsági/böngészős regresszió. | Tervezett | E9 → M / N | S03 §14/E9; S06 zárás; S16 legutóbbi futások. | E2–8, B-007/B-006, telepítési minimumok. | F: teljes friss Laravel/Playwright/MySQL, build/diff, negatív jog/életciklus, titokredakció, azonosítható fájlállapot. Régi részteszt nem pótolja. |
| B-012 – Passkey, selfservice adatjogi UI, részletes rendszerállapot és teljes backup-automatizáló UI gyűjtője. | Opcionális | E3/E7/E8/I bővítés / N | S03 §7/E3/E7/E8; eredeti B-012. | B-041–044 részletezik, nem új kötelező csomag. | F: nem az éles minimum helyettesítője. J: külön scope-jóváhagyás után véglegesíthető az elfogadás. |

#### Biztonsági, üzemeltetési és ellenőrzési maradványok

| ID / feladat és leírás | Státusz | Fázis / prioritás | Eredet, forrás / fejezet | Függőség / halasztás | Elfogadás / nyitott kérdés |
|---|---|---|---|---|---|
| B-013 – A legutóbbi UI valódi böngészőzoom melletti használhatóságának kézi elfogadása. | Lezárva | .3.1, közölt kézi hatókör / N | Jelen feladat §6; S16 végleges lezárási fejezete. | Felhasználói sikerjelzés; konkrét böngésző/zoomérték/eszköz nincs megadva. | Bizonyíték: nagy zoom mellett használható modal és gombon belüli spinner elfogadva. Nem teljes 125/150/200/300/400/500%-os böngészőmátrix igazolása. Fizikai/a11y B-003, integráció B-006. |
| B-014 – Recovery/vészhelyreállítási gyakorlat és biztonságos letét. | Ellenőrizendő | E3 bevezetés → E8/I/K / N | S10 „Szerveroldali vészhelyreállítás”, kézi menet 8–11. | B-032, D-002/D-008; második admin, személyazonosítás/felelős. | F: tesztfiókos admin/CLI recovery, faktorcsere, revoke, mért restore; drill dátuma csak valódi próba után. Replayteszt nem gyakorlat. |
| B-015 – Kötelező MFA szerepkörei és bevezetési rendje. | Döntésre vár | E3 rollout/E8 / N | S03 §7 kontra S10 „Policy…”; config/mfa.php. | D-002, B-008/009/014. | F: használható adminok, recovery/tájékoztatás. J: elfogadott globális/helyi követelmény/határnap/pilot; nem hallgatólagos supervise-kényszer. |
| B-016 – Tartós fióklevél-kézbesítés/outbox és automatikus retry értékelése. | Elhalasztva | Javasolt I + E6/E8 / N | S07 nyitott korlátok; S04/S05 korlátok. | Későbbre hagyott tartóssági korlát; SMTP/queue döntés. | F: after-commit/defer nem tartós outbox. J: leállás/TTL/resend-sorrend/duplázás/kiesés próba, ha bevezetjük; addig dokumentált kézi újraküldés. |
| B-017 – Régi e-mail-címre külön biztonsági értesítés. | Döntésre vár | Javasolt E6/E8 / N | S07 nyitott korlátok; S03 §7. | Értesítési/adatminimalizálási döntés; B-016. | J: esemény/címzett/kézbesítés/hiba policy. Nem készült, de nem automatikusan vállalt funkció. |
| B-018 – Éles levélkézbesítési, időzítési és klienspróba. | Ellenőrizendő | E8/K / N | S04 helyi teendők; S05 bevezetés; S07 levelezési korlátok. | SMTP, kanonikus origin, támogatott kliensek. | F: accepted ≠ postaládába érkezés; aktiváló/reset/lejárt link, késői levél és szolgáltatói hiba. Most nincs külső levélküldés. |
| B-019 – Argon2id éles terhelésmérése. | Ellenőrizendő | E5/J/K / N | S07 nyitott korlátok; S06 teljesítménymérés. | Célhardver/auth-limitkeret. | F: éles mérés elmaradt. J: CPU/memória/párhuzamosság/késleltetés; paraméterváltás csak indokolt tervvel. |
| B-020 – Örökölt bcrypt és Unicode-kompatibilitási döntés. | Döntésre vár | Javasolt auth-karbantartás/E9 / N | S06 „Unicode, szóköz és kompatibilitás”. | Meglévő hitelesítők megőrzése. | F: >72 bájtos bcrypt-jelölt nem rehash-elhető igazolatlan suffixszel; NFC nem csendes átállás. J: külön verziózott stratégia; jelen viselkedés dokumentált korlát. |
| B-021 – Helyi jelszótiltólista verziózott karbantartása. | Ellenőrizendő | E8/K, karbantartás / N | S06 „Helyi tiltólista: forrás, licenc és lefedettség”. | Pinelt forrás/licenc/manifest/digest; meglévő tool/readiness. | F: frissítésnél együtt változó bizonyíték, regresszió, worker-restart; nem új eszköz implementációja. |
| B-022 – HIBP vagy bővebb kompromittáltjelszó-lista. | Opcionális | Későbbi auth-bővítés / N | S06 helyi tiltólista; S03 E12 javaslat. | Adatkezelési/függőségi döntés. | F: jelen lista nem teljes breach-lefedettség. J: külön forrás/adatküldési scope, nem automatikus követelmény. |
| B-023 – Auth-limiterek és többfolyamatos cache közös auditja. | Tervezett | E5 / eredeti fázis: magas | S03 §6/E05; S05 limitek; S14 sorosított korlát. | Named limiterek már vannak; proxy/cache/NAT célkörnyezet. | F: külön keretek, cachehiba/több node/hamis proxyadat; más érzékeny utak check/hit párhuzamossága. Nincs indokolatlan globális fiókzár. |
| B-024 – Drága PDF/statisztika/kereső/ajánlás kerete és 429 UX. | Tervezett | E5 / eredeti fázis: magas | S03 E06, §6/E5. | B-036 mérése, közös cache/lock. | F: user/összesített PDF-keret, TTL/felszabadítás, Retry-After, megszakítás/latest response; nincs végtelen retry. Konkrét szám nincs jóváhagyva. |
| B-025 – Védelmi fejlécek/CSP fokozatos bevezetése. | Tervezett | E5/K / eredeti fázis: magas | S03 E11, §11/E5. | Hosting/proxy/HTTPS; Alpine és assetigény-leltár. | F: report-only → ellenőrzött enforce, PDF iframe/font/SVG/diagram/tervrajz működik; HSTS működő HTTPS után. Productionfejlécek ismeretlenek. |
| B-026 – Dompdf fájlhozzáférés/PDF-JavaScript hardening. | Tervezett | E5/E8 / N | S03 E13/E5. | Assetgyökerek, teljes PDF-regresszió. | F: szűk chroot és PDF-JS kikapcsolhatóságának vizsgálata; nem a viewer saját JS-ének tiltása. Nincs igazolt exploit vagy mostani configváltozás. |
| B-027 – App/proxy/SMTP/APM/queue logredakció és rotáció. | Tervezett | E6/E7/E8/K / N | S03 E14, §9–10; S20 mátrix; S21 naplók. | D-004/D-006, infrastruktúra-hozzáférés. | F: tokenes URL/body/cookie/titok szűrés, retention/hold/olvasói kör; dontFlash nem teljes infrastruktúra-bizonyíték. |
| B-028 – Security-eseményszerződés és admin biztonsági központ. | Tervezett | E6 / eredeti fázis: magas | S03 E08, §8/E6; S07 eseményszerződés; S05 audit. | Meglévő UserAccessEvent/auth/MFA/session események; B-030. | F: minimális titokmentes tartós esemény, scope/deduplikáció/commit/rollback; nem dolgozói teljesítménykövetés. Fejlett UI és minimum határa döntendő. |
| B-029 – Incidensreakció, biztonsági zárolás/feloldás, felelősök. | Döntésre vár | E6/E8 / N | S03 §8/E6/§14; S21 incidens/helyreállítás. | D-005/D-007, B-028/B-014. | F: indok/audit/revoke/feloldás/utolsó-admin-védelem; sikertelen login nem tartós fióktiltás. J: szervezeti incidensgyakorlat/értesítés. |
| B-030 – Adatkategóriák megőrzése, kérelmek és történeti személyes mezők. | Döntésre vár | E7/E8 / eredeti fázis: magas | S20 történeti rekordok/mátrix/kérelmek; S03 E09/§9. | Adatkezelői döntések D-004/D-007. | F: FK/névpillanatkép/szabad szöveg/token/log/PDF/backup leltár, célzott redaktált kivonat/helyesbítés/korlátozás/hold/restore; nincs vak hard delete. Selfservice B-042 opcionális. |
| B-031 – Tényleges adatkezelési tájékoztató véglegesítése/közzététele. | Döntésre vár | E8/K / N | S19 kitöltendő részek és közzététel; S20/S21. | D-007, B-030, valós adatkezelő/szolgáltatók. | F: jóváhagyott cél/adatkör/címzett/megőrzés/elérhetőség. J: login/profil azonos aktuális tájékoztatóra hivatkozik. Nem jogi tanúsítás. |
| B-032 – Konzisztens mentés és bizonyított izolált restore. | Tervezett | I, E8/K minimum / eredeti nagy prioritás | S03 E15/§10; S21 mentés/restore; központi 9. fejezet. | D-008, kulcsletét, backupfiók/retention. | F: titkosított elkülönített másolat/hibajelzés, mért restore, készlet/FK/audit/MFA-kulcs és revoke/korlátozás újraalkalmazása. 15perc/4óra RPO/RTO csak régi javaslat. |
| B-033 – Scheduler, queue, failed job és biztonságos karbantartás. | Tervezett | I + E7/E8 / eredeti nagy prioritás | S03 §10; központi 9.2–9.4. | D-006, B-002/B-030 retention; B-016/B-032. | F: idempotens köteg/overlap-lock/retry/backoff/timeout/restart/heartbeat/lemezhely/hibajelzés. J: olvasó invariánsellenőrzés csak jelent, nem könyvel. |
| B-034 – Production infrastruktúra, HTTPS/origin/óra és minimumjogok. | Tervezett | E8/K / eredeti nagy prioritás | S03 E03/E10/§10–11; S21; S10 HTTPS/óra. | D-006/D-007, B-025/B-027/B-032. | F: debug off/public webroot/privát DB-cache-storage-devport/Secure cookie/trusted host-proxy/SMTP/óra, külön runtime-migráció-backup identitás és titkok. Helyi grant nem éles grant. |
| B-035 – Telepítés, readiness és rollback egyeztetése. | Tervezett | K → L / N | README élesítés; S03 §10; S07/S10/S13 bevezetés/rollback; deploy.sh. | B-009/B-032/B-034, eszközlánc. | F: staging/mentés/ablak/adatmegőrző migráció/cache-worker/smoke/rollback; régi kód nem kerülheti meg a session/MFA-védelmet. J: Node-minimum és vak key:generate félreérthetőségének külön docs-javítása. |

| ID / feladat és leírás | Státusz | Fázis / prioritás | Eredet, forrás / fejezet | Függőség / halasztás | Elfogadás / nyitott kérdés |
|---|---|---|---|---|---|
| B-036 – Nagy katalógus, mély kategória, tagság, idősor és tartós terhelés mérése. | Tervezett | J / mérés szerinti prioritás | S37 még vizsgálandó területek; S32 aggregáció; S27/S47/S55 korlátok; S38; központi 10. | Reális fiktív méretek/célkörnyezet. | F: N+1-mentesség nem éles benchmark. J: összevethető idő/memória/query plan/párhuzamosság, azonos üzleti eredmény és scope; index/cache mérésre. |
| B-037 – Nagy szinkron PDF skálázása, feltételes aszinkron export. | Opcionális | Mérés után J/I/E5 / N | S02/S46/S50/S51/S56 korlátok. | B-024/B-036; csak igazolt szükségre új queue/export. | F: nincs csendes csonkítás. J: generálás/letöltés friss joggal, rövid fájlélet, magas cellák kezelése. Addig dokumentált korlát, nem új exportmotor. |
| B-038 – Natív PDF, fizikai nyomtató, teljes több-böngészős riportpróba. | Ellenőrizendő | Javasolt E9/L/M / N | S01 PDF-hatókör; S49/S50 ellenőrzési korlátok; S18/S48. | Tényleges Safari/Firefox/Chrome, nyomtató/segítő technológia. | F: keret/PDF-bájt automatizált, natív viewer belseje nem; valódi nyomat/olvashatóság/fallback külön. Session-WebKit nem teljes Safari-riportaudit. |
| B-039 – Legacy átmozgatások/fuvarok kivezetési döntése. | Döntésre vár | Külön üzleti/adatmigrációs fázis / N | S30 D12; S28 fennmaradó feladatok; S22 történeti workflow. | Történeti adatok, aktuális policy/2.0 folyamat. | F: külön döntés, nem jogosultsági javításnak álcázott törlés/2.0 cancel. J: adat-/route-/tesztkivezetési terv; addig kompatibilis adatok megőrzése. |
| B-040 – Kategóriahierarchia kétfolyamatos zárolási lefedettségének egyeztetése. | Ellenőrizendő | Javasolt E9/J / N | S32 ellenőrzés; S58 zárolási hatókör; S01/S02 későbbi futások. | Meglévő MySQL barrierpróbák megfeleltetése. | F: régi kategóriafázis nem adott új kétszálú tesztet; a későbbi master-data suite neve nem bizonyít minden hierarchiaversenyt. J: előbb lefedettség, csak valódi résre új próba. |
| B-041 – WebAuthn/passkey, B-012 részfeladat. | Opcionális | Későbbi MFA-bővítés / N | S03 §7/E3, S08 korlátok; B-012. | RP ID/origin/HTTPS, több hitelesítő/recovery külön terv. | F: nem az első TOTP-verzió kötelező része. Elfogadás/ütem még nincs jóváhagyva. |
| B-042 – Teljes önkiszolgáló adatjogi UI, B-012 részfeladat. | Opcionális | E7 későbbi UI / N | S03 E7; S19/S20 kérelmi rend. | B-030/B-031. | F: szervezeti kérelmi rend szükséges, selfservice UI halasztható. J: identitás/redaktált scope, nem általános DB-letöltés. |
| B-043 – Részletes rendszerállapot-adminfelület, B-012 részfeladat. | Opcionális | E8/I későbbi UI / N | S03 §10/E8; központi 9.3. | B-033/B-034; minimális health/felügyelet külön. | F: nincs publikus stack/verzió/titok vagy tetszőleges shell/SQL/restore. J: célhoz kötött backup/worker betekintés. |
| B-044 – Teljes grafikus backup-automatizáló modul, B-012 részfeladat. | Opcionális | I bővítés / N | S03 E8; központi 9.1/9.3. | B-032 minimum előbb; infrastruktúra-/alkalmazásadmin külön. | F: nem táblánkénti _backup másolat, nem kontrollálatlan webes éles restore. Konkrét UI-megrendelés/elfogadás hiányzik. |
| B-045 – Nem reprodukált redirect/navigáció/MFA-fókusz megfigyelése. | Ellenőrizendő | Reprodukciónál, javasolt E9 / N | S43 „Ha az eredeti hiba…”; S11/S12/S15 korlátok; S16 kézi elfogadás. | Eredeti környezet/böngészőállapot hiányos. | F: véges új HTTP-lánc nem a régi ok bizonyítása. J: ismétlődéskor titokmentes státusz/Location/fókusz-időrend és regresszió; nincs találgató configátírás. |
| B-046 – Megvalósult E1 kódrészek: E01/E04/E07/E12 és konkrét E02 patch. | Lezárva | E2–E4.3 implementáció / N | S07/S06/S10/S13/S17, olvasott guard/config/package. | Rollout B-009/B-015, admin B-005, auditmaradék B-007. | Bizonyíték: hivatkozott implementáció/tesztek. Nem újranyitandó auditfinding; E07 admin/retention része nincs ezzel lezárva. |
| B-047 – Régi D4 A/B/C/D és D5 riport-hiánylisták rendezése. | Lezárva | D4.9/D5.5 / N | S28–31 → S01; S39/S55 régi PDF-feljegyzés → S02/S46/S56. | Történeti zárás; aktuális security-regresszió B-011. | Bizonyíték: megvalósítás és teljes akkori zárófutás. Nem készítünk még egy termék-/ABC-/partner-PDF-folyamatot. |

#### Üzleti bővítések, további korlátok és kiadás

| ID / feladat és leírás | Státusz | Fázis / prioritás | Eredet, forrás / fejezet | Függőség / halasztás | Elfogadás / nyitott kérdés |
|---|---|---|---|---|---|
| B-048 – Feladatkiosztás és Feladataim. | Opcionális | F / eredeti üzleti javaslat | Központi 6.; S03 §12 külön scope. | D-009; meglévő feladatállapot/policy. | A 6. fejezet javasolt elfogadása: jogosult felelős, jogvesztés/átadás/verseny/audit. Kiosztás önmagában nem végrehajtási engedély. |
| B-049 – Termék/csomagolás/tárhely vonalkód, címke és szkennelés. | Opcionális | G / eredeti üzleti javaslat | Központi 7.; S03 §12. | D-010, meglévő csomagolás/jogosultság. | A 7. fejezet javasolt elfogadása: exact-match, egységszorzó, vezető nulla, ismétlésvédelem, valódi olvasás. Kamera külön opció; szkennelés nem könyvelés. |
| B-050 – Sötét/rendszertéma és magas kontrasztú mód. | Opcionális | H / N | Központi 8.1; S03 §12. | Közös tokenek, D-010/B-003. | J: két téma komponensleltára, fókusz/állapot/diagram/preferencia; PDF nyomtatásbarát. Alap hozzáférhetőség nem e funkcióval együtt halasztható. |
| B-051 – Mértékegység/pénznem-preferencia pontosítása. | Döntésre vár | H / N | Központi 3./8.2; korábbi beszélgetési kg/lb, HUF/EUR/USD igény. | D-010; reprezentáció kontra bevitel/árfolyam/értékelés. | J: scope-döntés előbb. Kanonikus készlet/kapacitás nem változik. Megjelenítési pénznem nem devizakönyvelés; árfolyamforrás/történeti szabály nincs. |
| B-052 – Raktári aktív/inaktív életciklus. | Opcionális | Külön jövőbeli döntés / N | S27 rendeltetés és lekérdezési korlátok. | Függő készlet/fuvar/tagság következménye. | F: ma nincs ilyen mező; rekesz active nem raktár active. J: csak elfogadott igényre modell/átállás, nem hamis szűrő/számláló. |
| B-053 – Fizikai kamionrakodás, tengelyterhelés és térképes útvonal-optimalizálás. | Opcionális | Külön szállítási bővítés / N | S22 „Tervezet és rakodási sorrend”, későbbi kapacitásmodelltől megkülönböztetve. | Fizikai jármű/rakományadat, D-012. | F: régi változat fordított megállósorrend. J: mai össztömeg/raklapellenőrzés nem 3D/tengely/útvonal-optimalizálás; konkrét cél döntendő. |
| B-054 – Történeti ár/kategória/partnertípus és üzleti KPI. | Döntésre vár | Külön elemzési bővítés / N | S47 korlátok; S55 adatforrás; S38 értékfogalmak. | D-012, hiteles történeti forrás/modell. | F: jelenlegi törzsár nem történeti árbevétel; megbízhatóság/átfutás nem igazolható. J: csak új adatgyűjtési döntésre; nincs kitalált KPI. |
| B-055 – További riport, általános korrekció, automatikus beszerzés/átmozgatás, történeti készletpillanatkép. | Döntésre vár | Külön, még nem vállalt bővítések / N | S01 korlátok; S34 korlátok; S40 határok; S50 dashboard-export. | D-012; „nem része” nem későbbi implementációs ígéret. | F: már van visszáru/új riport; nincs általános vak korrekció/automatikus rendelés/változtathatatlan riportarchívum. J: igényenként döntés; dashboard-/userexport nem automatikus minimum. |
| B-056 – Százalékos kódlefedettség mérése. | Opcionális | Javasolt E9/L/M / N | S37 még vizsgálandó területek. | Xdebug/PCOV külön telepítési döntés; tesztszám nem százalék. | J: mért módszer/hatókör, nincs kitalált minimumszázalék vagy tükörteszt. |
| B-057 – Valódi jelszókezelő, clipboard és interaktív terminál kompatibilitás. | Ellenőrizendő | Javasolt E8/K/L / N | S06 Unicode/helyi teendők; S10 clipboard; S08 kézi próba. | Használt OS/böngésző/eszköz, teszttitok. | F: rejtett nem trimelő CLI, jelszókezelő/paste/mobilmásolás/alternatíva; OS-vágólaptörténetet az app nem garantálja. |
| B-058 – Megosztott terminál és böngészős tároló adatvédelme. | Ellenőrizendő | Javasolt E7/E9/K / N | S03 §9/§14; S20 leltár; S18 korlátok; S33/S41/S44 preferenciák. | B-030/D-007, meglévő fiókhoz kötött preferenciák. | F: userváltás/logout/storage-hiba, érzékeny draft-élettartam/cookie leltár; nincs bearer token localStorage-ban. Letöltött/megismert adat nem vonható vissza. |
| B-059 – README, demó, kezelési útmutató és szakdolgozati forma. | Tervezett | L / eredeti bemutatási cél | README; központi 1./12.; S21/S26; S60/S61/S62 demoeljárások. | B-035, stabil folyamatok, D-011. | F: elkülönített demó, nem éles tesztjelszavak. J: teljes workflow, ER/auth/folyamatábrák, aktuális telepítés/szerepkörök. Intézmény/terjedelem/határidő hiányos; képeket a felhasználó irányítja. |
| B-060 – Végső szakdolgozati kiadás és reprodukálható átadás. | Tervezett | M / eredeti kötelező zárópont | Központi 13–14.; S01/S02/S18 zárási szabvány. | E9, vállalt I/K/J/L minimumok, opcionális scope-döntés. | F: tesztelt commit, migráció/restore/deploy bizonyíték, teljes friss csomagok/korlátlista. Commit/merge/tag külön utasításra/felhasználói művelettel. |
| B-061 – Idempotenciakulcsok archiválási/ismétlési időtartama. | Döntésre vár | Javasolt E7/I / N | S34 „Korlátok”; S20 történeti rekordok/megőrzés. | B-030, aktív/hivatkozott műveletek, replay-ablak. | F: kulcs ma a mozgással együtt megmarad; archiváláskor együtt tervezendő a megőrzés/ismétlésvédelem. Régi kéréskulcs nem törölhető vakon. |
| B-062 – .3.1 lezárási bizonyíték és Git-mérföldkő követése. | Folyamatban | E4.3.1 Git-követés / N | S16 végleges lezárás; jelen feladat §6/§8. | Dokumentációs/közölt kézi rész Lezárva, Git-művelet még nem történt. | A megőrzött B-003/004/006/011/002 nem e dokumentációs lezáráskor teljesül. Következő bizonyíték a felhasználó által készített commit(ok) azonosítója; addig nincs Git-lezárás. |
| B-063 – Helyi telefonos MFA alapbeállítás és kódos belépés, B-008 lezárt része. | Lezárva | E3 helyi próba / N | S10 bevezető: felhasználói sikerjelzés; S08 meglévő hitelesítő. | Nem bizonyítja B-014/B-015 teljesülését. | Bizonyíték: dokumentált felhasználói visszajelzés. Eszköz/app/verzió/próbadátum részletes jegyzőkönyve nincs, nem találjuk ki. |
| B-064 – Opcionális kötegelt auth-session állapotrendező. | Opcionális | Csak külön E7/I-döntésre / N | S16 „A. Lejárt munkamenetek…” ajánlás. | B-002; admin nézet is tényleges érvényességet használjon. | F: hozzáféréshez nem kell új mechanizmus. J: friss zár/észlelési idő/duplaaudit/renew-verseny/batch terhelés kezelése. Nem retention-törlés. |
| B-065 – Tartós üzleti piszkozatmentés és lejárat utáni folytatás. | Opcionális | Külön UX/adatvédelmi döntés / N | S17 telepítés/kézi próba; S16 mentetlenadat-határ. | D-012/B-030, érzékeny mezők/userváltás. | F: most nyitott lap adata marad, nem tartós autosave. J: csak külön scope-ra; nincs titoktárolás/automatikus üzleti POST, friss verzió/jog ellenőrzés. |

### 18.5 Döntési lista és javasolt folytatás

Nem mostani engedélykérések: a megfelelő következő feladat előtt tisztázandó kérdések. A saját session/MFA már eldöntött szabályai a 18.2-ben maradnak, nem új nyitott döntések.

| ID | Döntés és jelenlegi bizonyítékhatár | Követés |
|---|---|---|
| D-001 | UTC tárolási konvenció és Europe/Budapest megjelenítés/üzleti nap; meglévő timestamp/DATE jelentése, kliens dátumbemenet, DST kétértelmű/nem létező időpont. App UTC, runtime DB/régi adatok most nem ellenőrzöttek. A .3.2 → .4.4 → .4.5 sorrend elfogadott; az architektúra és történeti adatok értelmezése külön döntés. | B-001/B-005 |
| D-002 | Kötelező MFA globális szerepek és szükséges-e helyi supervise; közös terminál/mailbox/authenticator; pilot/határnap/recovery-felelős. Globális konfigurálhatóság nem helyi képességpolicy. | B-008/B-014/B-015 |
| D-003 | Admin sessionkezelés: célfiók/saját admin, egyedi/összes művelet, friss jelszó+MFA és külön adminfiók-megerősítés viszonya, utolsó admin helyreállítása, indok/értesítés/adatmezők. OwnAction nem adminjog. | B-005/B-028 |
| D-004 | Adatkategóriánként felelős/cél/megőrzés/hold/törlés/korlátozás; auth-audit és payload külön. Nincs elfogadott önkényes napérték. | B-002/B-027/B-030/B-061/B-064 |
| D-005 | Securityközpont minimuma/UI-ja, értesítés, incidenskorlátozás/feloldás; kockázati jel nem bizonyíték. Régi címre értesítés vállalt legyen-e? | B-017/B-028/B-029 |
| D-006 | Hosting/proxy/SMTP/cache/queue/scheduler, támogatott eszközlánc/böngészők, hálózati védelem/célterhelés. Több node vagy Redis nem öncélú követelmény. | B-018/B-019/B-023–027/B-033–036 |
| D-007 | Valós adatkezelő/feldolgozók, tájékoztató és kérelmi/incidensrend felelőse, szervezeti jóváhagyás, közös gépek/letöltött PDF kezelése. Nem mostani jogi megfelelőségi döntés. | B-029–031/B-034/B-058 |
| D-008 | Mentési cél/retention/offsite/kulcsletét/hozzáférés és mért RPO/RTO. S03 15perc/4óra javaslat nem SLA; demó/éles vállalás külön. | B-010/B-014/B-032/B-044 |
| D-009 | Feladatkiosztás szükséges-e kiadásig; felelős/munkalap/tételszint; munkaszervezés vagy kizárólagos jog? Első ajánlás nem új grant. | B-048 |
| D-010 | Vonalkód/hardver/kamera, téma/kontraszt, mértékegység/pénznem terjedelme. HUF/EUR/USD felirat vagy átváltás? Árfolyamforrás/történeti jelentés nincs. | B-049–051 |
| D-011 | Tényleges intézmény, hivatalos előírás, konzulensi elvárás, határidő és vállalt kiadási minimum. Rekonstruált 35–40 oldal nem ellenőrzött előírás. | B-059/B-060 |
| D-012 | Legacy-kivezetés, fejlett rakodás, történeti KPI, további export/korrekció/beszerzés/autosave külön-külön vállalt-e? Régi „nem része” nem későbbi megrendelés. | B-039/B-052–055/B-065 |

**Elfogadott folytatás: 9/E.4.3.2 → 9/E.4.4 → 9/E.4.5.** Ezt a jelen feladat §9 véglegesítette. A dátumformázás már kész; az adminlista új időpontjai ugyanarra az időkezelésre épülnek, így kisebb a későbbi átírás kockázata. A .3.2 első része kizárólag műszaki felmérés és tervezés, most nem indult el. Az UTC időpillanat-tárolás, Europe/Budapest megjelenítés/helyi üzleti nap/DST javasolt architektúra, nem már elfogadott implementációs döntés.

A következő fázis előkészített határai, jelenleg végrehajtás nélkül:

1. A .3.1 közölt kézi elfogadása rögzítve a 18.2/18.9 alatt. A hiányzó fizikai/a11y/zoom/alvás-próbák megmaradnak a jegyzékben; nem teljesülnek egy új fázis indulásától. A Git-review/lezárás külön felhasználói lépés.
2. **.3.2 felmérés:** időbélyeg kontra naptári dátum, Laravel/DB/PHP/kliens zónák, régi rekordok tényleges konvenciója, üzleti nap/aggregációhatár, CSV/PDF/JSON/HTML és datetime-local bemenet. Egy kapcsoló nem terv; most nincs régi adatátalakítás.
3. **.3.2 minimális közös megoldás:** döntés után időpont-/üzletinap-kezelés, DST tavaszi hiányzó/őszi kettős időpont, éjfél, téli/nyári offset, kliens eltérő zónája. A session érvényesség eltelt időt mér, nem cserélhető 23/25 órás naptári logikára. Bizonytalan régi jelentésnél előbb egyeztetés, nem tömeges eltolás.
4. **.4.4:** közös registry/tényleges érvényesség/lejárat/MFA/audit újrahasználása; aktor és célfiók elkülönítése. Közös absztrakció csak szükséges mértékben, nem a saját tulajdonosi ellenőrzés megkerülése. D-003 az új végpontok előtt rendezendő.
5. **.4.5:** időzóna/admin után a teljes kombináció, korábbi revokációs/üzleti konkurenciák és kézi maradványok pontos eredménye. Ezután E5–E9 a 4–5. fejezet szerint.

B-007 aktuális függőségi helyzete és B-010 éles minimumai nem várhatnak vakon egy UI végére, ha valódi éles használat merül fel. Most nincs új audit vagy csomagfrissítés. E7 megőrzési döntéseiből az új adminadatgyűjtéshez szükséges részt annak bevezetése előtt tisztázni kell.

**Szakdolgozati kiadásig megőrzött út:** E lezárása → I/K szükséges üzemeltetési/mentési minimum → J mérés alapján szükséges javítás → L reprodukálható bemutató/dokumentáció → M végső kiadás. F/G/H és B-012 UI-bővítései csak vállalt időkeretben; nem szoríthatják ki a minőségigazolást. Alap hozzáférhetőség/adatvédelem/mentés nem pusztán opcionális téma.

### 18.6 Teljes forrás- és lefedettségi leltár

A későbbi kiegészítés felülírhatja az eredeti bevezető „következő fázis” állítását. A sorok a konszolidáció forrását/követését adják, nem új auditot. „Nincs önálló új feladat”: nincs más külön vállalt halasztás a közös korlátokon felül, nem általános hibamentességi állítás.

| Forrás | Fájl | Releváns fejezet / konszolidált követés |
|---|---|---|
| S01 | [9-d-4-zaroellenorzes.md](9-d-4-zaroellenorzes.md) | Korlátok/merge, 92 pontos audit és tesztbizonyíték: B-011/B-038/B-047/B-055. |
| S02 | [9-d-5-zaroellenorzes.md](9-d-5-zaroellenorzes.md) | Ismert korlátok/merge, teljes ág eredménye: B-007/B-037/B-045/B-047/B-060. |
| S03 | [9-e-1-adatvedelmi-es-biztonsagi-audit.md](9-e-1-adatvedelmi-es-biztonsagi-audit.md) | E01–E17, §6–14: teljes biztonsági/üzemeltetési javaslat/döntések. B-001–032/B-034/B-041–044/B-058; régi findingok felülírása 18.3. |
| S04 | [9-e-2-1-fiokbiztonsagi-regresszio-es-ux.md](9-e-2-1-fiokbiztonsagi-regresszio-es-ux.md) | Helyi teendők/korlátok: after-commit nem outbox, megerősítés más scope. B-016/B-018/B-045. |
| S05 | [9-e-2-2-hozzaferes-helyreallitasa-es-auth-navigacio.md](9-e-2-2-hozzaferes-helyreallitasa-es-auth-navigacio.md) | Kéréskorlátozás, Audit, Bevezetés/korlátok: B-016/B-018/B-023/B-028/B-029. |
| S06 | [9-e-2-3-jelszopolicy-es-fiokbiztonsagi-ux.md](9-e-2-3-jelszopolicy-es-fiokbiztonsagi-ux.md) | Unicode, Helyi tiltólista, manuális/zárófejezetek: B-003/B-007/B-013/B-019–022/B-057/B-062. |
| S07 | [9-e-2-fiokaktivalas-es-jelszobiztonsag.md](9-e-2-fiokaktivalas-es-jelszobiztonsag.md) | Kézi Laragon-átállás, üzemeltetési korlátok, eseményszerződés: B-009/B-015–019/B-027/B-028/B-035/B-046. |
| S08 | [9-e-3-1-profilnavigacio-es-mfa-ux.md](9-e-3-1-profilnavigacio-es-mfa-ux.md) | Helyi kézi próba/korlátok, végleges profilstruktúra: B-003/B-008/B-010/B-013/B-057/B-063. |
| S09 | [9-e-3-2-profiloldalak-vizualis-velegesitese.md](9-e-3-2-profiloldalak-vizualis-velegesitese.md) | Helyi kézi próba, vizuális elfogadás: B-003/B-007/B-013; sessionlista később elkészült. |
| S10 | [9-e-3-tobbtenyezos-hitelesites.md](9-e-3-tobbtenyezos-hitelesites.md) | Bevezető telefonos siker; függőségi audit; policy és teljes helyi próba: B-007–010/B-014/B-015/B-063. |
| S11 | [9-e-4-1-edge-case-ellenorzes.md](9-e-4-1-edge-case-ellenorzes.md) | Korlátok/átadás, barrieres versenyek és végső futások: B-006/B-009/B-011/B-045; régi .4.2 hiány felülírva. |
| S12 | [9-e-4-1-mfa-utolagos-ellenorzes.md](9-e-4-1-mfa-utolagos-ellenorzes.md) | Korlátok, MFA-életciklus/hibás állapot: B-006/B-045; elavult CSRF nem automatikus POST-replay. |
| S13 | [9-e-4-1-munkamenet-architektura-es-visszavonas.md](9-e-4-1-munkamenet-architektura-es-visszavonas.md) | Remember-me megszüntetése, aktivitás/takarítás, átállás/átadás: B-002/B-005/B-009/B-035/B-046. |
| S14 | [9-e-4-2-sajat-munkamenetek-es-eszkozok.md](9-e-4-2-sajat-munkamenetek-es-eszkozok.md) | Korlátok, végleges revokációs követelmények/sorosított keret: B-003–006/B-013/B-023/B-045. |
| S15 | [9-e-4-2-visszavonasi-edge-case-ellenorzes.md](9-e-4-2-visszavonasi-edge-case-ellenorzes.md) | Hatókör/megmaradó korlátok: B-006/B-013/B-045; korai konkrét UI-hibák javítva. |
| S16 | [9-e-4-3-1-munkamenet-stabilizalas-es-bongeszokompatibilitas.md](9-e-4-3-1-munkamenet-stabilizalas-es-bongeszokompatibilitas.md) | Legújabb offline próba, fókusz/spinner/görgetés, kézi elfogadás, késői lejárat/időzóna: B-001–006/B-013/B-045/B-062/B-064. |
| S17 | [9-e-4-3-munkamenet-idokorlatok-es-lejarati-figyelmeztetesek.md](9-e-4-3-munkamenet-idokorlatok-es-lejarati-figyelmeztetesek.md) | Időkorlátok, telepítés/kézi próba, utóaudit/zárófutások: B-004/B-006/B-011/B-013/B-065. |
| S18 | [9c4-regresszios-zaroellenorzes.md](9c4-regresszios-zaroellenorzes.md) | Git/korlátok/merge, PDF/konkurencia: B-011/B-037/B-038/B-058/B-060; C4 cél már teljesült. |
| S19 | [adatkezelesi-tajekoztato-tervezet.md](adatkezelesi-tajekoztato-tervezet.md) | Adatkezelő/cél/címzett/megőrzés/jogok kitöltendő részei és közzététel: B-030/B-031. |
| S20 | [adatvedelmi-audit.md](adatvedelmi-audit.md) | Történeti rekordok, megőrzési mátrix, érintetti kérelmek: B-027/B-030–032/B-058/B-061. |
| S21 | [adatvedelmi-uzemeltetesi-ellenorzolista.md](adatvedelmi-uzemeltetesi-ellenorzolista.md) | Élesítési lista minden csoportja; régi 9/F telepítés E8/I/K-ra átvezetve: B-010/B-018/B-027/B-029–035/B-058. |
| S22 | [atmozgatasok-es-rakodasi-terv.md](atmozgatasok-es-rakodasi-terv.md) | Tervezet/rakodási sorrend, telepítés/teszt, C jogosultsági kiegészítés: B-038/B-039/B-053; régi tömegmodell-hiány nem mai 2.0 leírás. |
| S23 | [atmozgatasok-keresesi-javaslatok.md](atmozgatasok-keresesi-javaslatok.md) | Távoli kereső/adathatókör/aszinkron életciklus és célzott teszthatár: nincs önálló új feladat; B-011/B-036. |
| S24 | [atmozgatasok-listak-rendezese.md](atmozgatasok-listak-rendezese.md) | GET-paraméterek, offsetlapozás/böngészőhatár: B-001/B-011/B-038; régi dropdown helyett S25. |
| S25 | [atmozgatasok-rendezesi-ablak-stabilitas.md](atmozgatasok-rendezesi-ablak-stabilitas.md) | Javított rendezési modal és teljes akkori regresszió: nincs önálló új nyitott feladat; B-011. |
| S26 | [felhasznaloi-hozzaferes.md](felhasznaloi-hozzaferes.md) | Fiók/tagság migráció/életciklus, E2 kiegészítés: B-009/B-030/B-035; régi e-mail-opcionalitást S07 felülírja. |
| S27 | [hozzaferesi-attekintes.md](hozzaferesi-attekintes.md) | Rendeltetés, lekérdezések/korlátok, D4.5 zárás: B-036/B-047/B-052. |
| S28 | [jogosultsagi-rendszer-irasi-jogok.md](jogosultsagi-rendszer-irasi-jogok.md) | Fennmaradó feladatok, D12/D13: B-039/B-046/B-047; B/C és e-mail-igazolás elkészült. |
| S29 | [jogosultsagi-rendszer-olvasasi-jogok.md](jogosultsagi-rendszer-olvasasi-jogok.md) | Konfiguráció/hátralévő munka, C/PDF-kiegészítés: B-047; kész adatscope nem újranyitandó. |
| S30 | [jogosultsagi-rendszer-uzleti-audit.md](jogosultsagi-rendszer-uzleti-audit.md) | D1–D13 jegyzék, jóváhagyási kérdések, későbbi A/B/C: B-015/B-039/B-047; kettős jóváhagyás nem vállalt funkció. |
| S31 | [jogosultsagi-rendszer-vezeto-es-katalogus.md](jogosultsagi-rendszer-vezeto-es-katalogus.md) | D7–D10, Korlátok/D4.9: B-047; D4 teljes zárása S01-ben megtörtént. |
| S32 | [kategoriak.md](kategoriak.md) | Ellenőrzés, hierarchia/aggregáció/teljesítmény, C4: B-001/B-036/B-040; korábbi PDF-halasztás feloldva. |
| S33 | [keszletlista.md](keszletlista.md) | Készletlista/minimum/mobil/nézetpreferencia: nincs önálló új halasztás; B-047/B-058, friss policy elsődleges. |
| S34 | [keszletmozgas-biztonsag-es-reszletek.md](keszletmozgas-biztonsag-es-reszletek.md) | Korlátok: beküldési kulcs archiválás/megőrzés, korrekció nem része. B-055/B-061. |
| S35 | [keszletmozgas-felulet.md](keszletmozgas-felulet.md) | Mozgásűrlap/böngészőteszt hatóköre: nincs önálló új vállalt halasztás; B-011/B-038. |
| S36 | [keszletmozgas-kereses-es-gyorsszurok.md](keszletmozgas-kereses-es-gyorsszurok.md) | Gyors dátumszűrő, azonosító/termékkeresés: B-001; nincs külön új üzleti követelmény. |
| S37 | [keszletmozgas-tesztek.md](keszletmozgas-tesztek.md) | Még vizsgálandó területek: tartós terhelés, szolgáltatást megkerülő írás, coverage-eszköz. B-036/B-056. |
| S38 | [keszletmutatok.md](keszletmutatok.md) | Fogalmak/ismeretlen állapot, pillanatkép/érték/teszthatár: B-036/B-054; korábbi PDF/C4 halasztás lezárva. |
| S39 | [keszletstatisztika-es-utanpotlas-pdf.md](keszletstatisztika-es-utanpotlas-pdf.md) | PDF-fázis/tördelés és tényleges futások: B-037/B-038/B-047. |
| S40 | [keszletstatisztika-es-utanpotlas.md](keszletstatisztika-es-utanpotlas.md) | Határok: nincs új történeti snapshot/automatikus beszerzés; későbbi PDF kész. B-055/B-047. |
| S41 | [listanezet-szabvany.md](listanezet-szabvany.md) | Közös lista/súgó/mezőszabvány; fenntartandó szabály, nem új fejlesztés. B-011/B-058. |
| S42 | [minositesi-munkalista.md](minositesi-munkalista.md) | Minősítési lista/szűrés/megerősítés/ellenőrzés: nincs önálló új halasztás; B-011/B-047. |
| S43 | [munkamenet-es-atiranyitasi-regresszio.md](munkamenet-es-atiranyitasi-regresszio.md) | Eredeti incidens/HTTP-láncok, Ha az eredeti hiba újra jelentkezik: B-045. |
| S44 | [navigacio.md](navigacio.md) | Navigáció/reszponzív javítások: nincs új vállalt halasztás; B-045/B-047/B-058. |
| S45 | [partnerek.md](partnerek.md) | Archívum/duplikáció/partneradat/seeder: B-030/B-059; aktuális scope S29–31, nem új törzsadatrendszer. |
| S46 | [partnerstatisztika-pdf.md](partnerstatisztika-pdf.md) | Nyomtatási ellenőrzés/korlátok, aggregáció: B-037/B-038/B-047/B-054. |
| S47 | [partnerstatisztika.md](partnerstatisztika.md) | Lekérdezések/korlátok: jelenlegi törzsadat, nincs történeti pénz/KPI. B-036/B-054. |
| S48 | [pdf-alairas-es-felso-sav-regresszio.md](pdf-alairas-es-felso-sav-regresszio.md) | Aláírás/felső sáv javítás és teszthatár: B-038/B-047; örökölt emoji később S01-ben javítva. |
| S49 | [pdf-elonezet-es-modulnavigacio.md](pdf-elonezet-es-modulnavigacio.md) | Ellenőrzési korlátok: natív PDF, több böngésző/képernyőolvasó. B-003/B-038; D4 zárás S01. |
| S50 | [pdf-es-riportok.md](pdf-es-riportok.md) | Technika, ellenőrzési módszer, dashboard-export és teljes PDF-leltár: B-026/B-037/B-038/B-055. |
| S51 | [pdf-riportok-egysegesitese.md](pdf-riportok-egysegesitese.md) | Korlátok/következő lépés: szinkron export/natív viewer/redirect. B-037/B-038/B-045; D5.5 S02-ben lezárt. |
| S52 | [raktarak.md](raktarak.md) | Raktár/riport/statisztika, C4/C kiegészítés: B-001/B-038/B-047; kapacitásfogalom megőrzendő. |
| S53 | [rekeszterheles-ellenorzes.md](rekeszterheles-ellenorzes.md) | Terhelési eltérés/tehermentesítés/audit/munkafelület: nincs új vállalt halasztás; B-011/B-030. |
| S54 | [szerepkorok-es-jogosultsagi-matrix.md](szerepkorok-es-jogosultsagi-matrix.md) | Karbantartás/mérési korlátok/A/B/C: B-036/B-047; RoleReference leíró katalógus marad. |
| S55 | [termekstatisztika-es-abc-elemzes.md](termekstatisztika-es-abc-elemzes.md) | UX/technikai korlátok, D5-re maradó PDF: B-036/B-047/B-054; ABC-PDF S56-ban kész. |
| S56 | [termekstatisztika-es-abc-pdf.md](termekstatisztika-es-abc-pdf.md) | Nyomtatás/korlátok: szinkron teljes scope, nincs sorcsonkolás. B-037/B-038/B-047. |
| S57 | [tooltip-es-mezovalaszto-hibajavitas.md](tooltip-es-mezovalaszto-hibajavitas.md) | Régi 79/80 és következő D4.2 javítás/futás: B-047; felső sávot elfogó layout-hiba nem maradt nyitva. |
| S58 | [torzsadatok-parhuzamos-szerkesztese.md](torzsadatok-parhuzamos-szerkesztese.md) | Hatókör/ellenőrzés: verziók, közvetlen SQL/hierarchiazár. B-040; új írás közös szolgáltatáson át. |
| S59 | [urlap-es-dialog-szabvany.md](urlap-es-dialog-szabvany.md) | Űrlapállapot/mentetlen adat/modal fókusz-close: B-003/B-011/B-062/B-065; szabvány, nem párhuzamos komponens. |
| S60 | [vezerlopult.md](vezerlopult.md) | Vezérlőpult/időszak/utánpótlás/demó/jogok: B-001/B-059; automatikus beszerzés nincs vállalva. |
| S61 | [visszaru-kezelese.md](visszaru-kezelese.md) | Visszáru/seeder/teszt: B-059/B-061; külön általános korrekciót nem helyettesít automatikusan. |
| S62 | [visszaru-minositese.md](visszaru-minositese.md) | Minősítés/történeti és üzleti határ/demo: B-030/B-055/B-059; számlázás/refund/javítási munkalap nem vállalt jövőbeli funkció. |
| S63 | [README.md](../README.md) | Telepítés/szerverkövetelmények/tesztfiókok/demó: B-009/B-034/B-035/B-059; rövid szerepkörszöveg nem írja felül a policy-t. |
| S64 | Jelen dokumentum, 1–17. és korábbi v1.1/18. | Eredeti kiadási koncepció/B-001–012 megőrzése; B-048–051/B-059/B-060; javaslat és intézményi bizonytalanság elkülönítve. |

**Olvasási kódbizonyítékok:** config/app.php, session.php, session_security.php, mfa.php; app/Auth/InventorySessionGuard.php; app/Support/SessionPresentation.php, SessionTimeouts.php; app/Services/SessionRegistry.php (find, terminationReason, activeQuery, ownPage, revokeOtherConfirmed, revokeOthersConfirmed); AppServiceProvider; routes/web.php, console.php; MfaReadiness/MfaEmergencyRecovery parancs; composer.json/package.json/deploy.sh és meglévő konkurenciafuttatók keresése. Ezek nem változtak. A repóban nem talált auth-session takarítás nem bizonyítja, hogy külső cron/backup nincs.

**Most nem ellenőrizhető:** a teljes történeti beszélgetés minden korábbi csatolmánya és azok eltérő verziói nem a repó dokumentumai; a hiányzó döntési bizonyítékot nem pótoljuk kitalált dátummal/jóváhagyással. A helyi séma/adatok, runtime-konfiguráció, éles grant/HTTPS/óra/log/SMTP/proxy/backup és restore-gyakorlat nem vizsgáltak ebben a körben. Nincs új CVE-minősítés, fizikai eszköz/nyomtató/segítő technológiás próba vagy hivatalos egyetemi előírásellenőrzés. A leltár az aktuális repó dokumentált feladatait konszolidálja, nem ígéri az el nem érhető múlt minden ötletének felderítését.

### 18.7 Kötelező folyamatos karbantartás

1. **Fázis előtt:** ezt a tervet és az érintett legfrissebb részjelentést áttekinteni; ág/HEAD/munkafa/fázisazonosító ellenőrzése. Kész kódot nem terv alapján újraépíteni.
2. **Hatókör:** megvalósítandó/kizárt funkció, követelmény kontra javaslat, üzleti/adatkezelési döntés és függőség. Sorrend/prioritás változása megnevezett eredettel/jóváhagyással kerüljön a tervbe.
3. **Munka közben:** minden új, még nem végrehajtott javítás/korlát/manuális vagy automatizált próba kapjon következő szabad B-azonosítót, forrást/fejezetet, státuszt/célfázist. Hiányzó prioritás/felelős/indok/elfogadás: „nincs rögzítve”, nem kitalált adat. Új döntés D-azonosítót kap.
4. **Halasztás:** mi maradt el, miért, hová került, mi az előfeltétel? Ha nincs célfázis: „célhely döntendő”. „Nem része” nem későbbi megrendelés; opcionális/döntési státusszal maradjon meg.
5. **Eredmény/korlát:** pontos parancs, verzió/fájlállapot, környezet, teljes/célzott, darabszám/hiba/skip/retry, első hibás és utolsó sikeres kör külön. Nem futott próba, valós hardver hiánya és manuális elfogadás maradjon látható. Tesztadat/helyi üzleti adatbázis határa megmarad.
6. **Lezárás:** B-státusz csak saját bizonyítékkal változik; implementáció/teszt/manuális/Git/telepítés külön. Lezárt sort nem törlünk, összevonásnál megtartott ID és minden eredeti forrás. B-012-höz hasonló gyűjtő nem szorozza meg a munkát.
7. **Következő lépés:** javasolt és jóváhagyott következő fázis, fennmaradó blokk/továbbvitt feladat egyértelmű. Új beszélgetés a legfrissebb fájlt használja; roadmap nem végrehajtási felhatalmazás.
8. **Verziózás:** minden érdemi fáziszárás/hatókörváltás után belső verzió/változásnapló: felvett/lezárt/összevont/pontosított tétel és forrás. Kisebb bizonyítékpontosítást is keltezett bejegyzés őrizzen. Állandó fájlnév: `docs/fejlesztesi-terv-es-kontextusatadas.md`; a felhasználó által már elvégzett átnevezést használjuk. Nincs párhuzamos központi terv vagy önkényes újabb átnevezés.
9. **Részletes docs:** a részjelentés őrzi a műszaki történetet/futásokat, a központi terv összekapcsolja őket. Régi történeti mondatokat nem kell mind átírni, de az eltérés/elsőbbség itt egyértelmű legyen. Új fájlnál a leltár bővítendő.
10. **Záróbeszámoló:** központi terv frissítése, új/lezárt/halasztott ID-k és következő lépés, vagy annak kimondása, hogy nincs új nyitott tétel. Kódos fázisnál a dokumentáció és tesztelt végállapot egyezése is ellenőrizendő.

### 18.8 Változásnapló és a korábbi konszolidáció zárása

- **v1.0 – történeti rekonstrukció:** eredeti koncepció, E–M részletes követelmények/kiadási út. Külön v1.0 állomány hiányában az eredeti dátumot nem állapítjuk meg utólag.
- **v1.1 – 2026.12.26.:** eredeti terv megőrzése, .3.1/.3.2 és B-001–012 első jegyzéke. Célzott, nem teljes visszamenőleges egyeztetés; túl általános kézi elfogadás/hiányzó források a v1.2-ben pontosítva.
- **v1.2 – 2026.12.26.:** 63 docs + README, összesen 64 dokumentum konszolidációja; olvasási kódbizonyítékok; hét státusz; megvalósítás/automatizálás/manuális/Git külön; .3.2 → .4.4 → .4.5 indokolt javaslat; B-001–012 megőrzése, B-013–065 felvétele; lezárt részfeladatok/összevonások nyoma; 12 döntési pont; teljes forrásleltár/karbantartási szabály. Intézményi/terjedelmi és régi telepítési számozási bizonytalanság megőrizve. Csak a központi dokumentum frissült; nincs implementáció vagy tesztfuttatás.

A v1.2 történeti dokumentációs záróellenőrzése sikeres volt: az akkori kezdő 1196 fájl SHA-256 összevetésében csak ez a központi terv tér el; nincs új vagy hiányzó más fájl. HEAD/ág/staging/config/.env változatlan. A git diff --check 0 kilépési kóddal sikeres; a még nem követett központi fájl külön whitespace-ellenőrzése is tiszta. A 65 egyedi B-azonosító, 12 D-döntés, 64 forrássor, helyi fájlhivatkozások, táblázati oszlopszámok és UTF-8 ellenőrzése sikeres. A korábbi alkalmazás-/tesztmódosítások nem e feladat új eredményei. Nincs commit/push/merge/ágváltás/csomagtelepítés/adatbázis-módosítás/screenshot-csomag/ZIP.

### 18.9 9/E.4.3.1 végleges dokumentációs lezárás – 2026.12.26.

**Minősítés: a szakasz commitolásra előkészített a vizsgált hatókörben.** Implementáció, dokumentált automatizált eredmények és a jelen feladatban megerősített kézi elfogadás összhangban van; a célzott kód/teszt/diff-összevetés új lezárási akadályt nem azonosított. Nem új hibakeresés, nem teljes alkalmazásos regresszió és nem éles kiadási jóváhagyás. **Commit/push/merge nem történt, Git-lezárás még nincs.** B-062 ezért Git-követésként Folyamatban marad.

A régi fájlnevet a felhasználó átnevezte; az átnevezett v1.2 tartalom megegyezett az előző feladat végállapotával. A Git mindkét korábbi/új nevet még nem követte a HEAD-ben, ezért most új fájlként jelenik meg, nem R-státuszú átnevezésként. Csak az új állandó fájl használható; párhuzamos terv nincs.

Git-kép: a005f43 HEAD, feature/adatvedelmi-es-biztonsagi-velegesites, nincs upstream; main és a helyileg ismert origin/main ugyanitt van (0/0). Teljes fájlfelbontásban 339 útvonal: 172 módosított, 1 törölt, 166 új; az alap status 317 összevont bejegyzése más számlálási mód. Staging üres. A munkafa nem csak .3.1: E1/E2/E3/E4.1/E4.2/E4.3 is benne van. A pontos 338 + 1 fájlos commitjavaslat és később futtatható PowerShell-parancsok az [S16 részletes lezárási dokumentumban](9-e-4-3-1-munkamenet-stabilizalas-es-bongeszokompatibilitas.md) találhatók.

Megmarad B-001 időzóna, B-002 retention/takarítás, B-003 fizikai érintés/virtuális billentyűzet/képernyőolvasó, B-004 valós alvás/ébredés, B-005 adminfelület, B-006 integráció, B-011 teljes biztonsági regresszió és az összes többi B/D tétel. Nem keletkezett új B- vagy D-azonosító. A .3.2 felmérése/implementációja nem kezdődött el.

- **v1.3 – 2026.12.26.:** felhasználói átnevezés átvezetése, .3.1 dokumentációs Lezárva státusz, a most megerősített kézi elfogadás és történeti teszthatárok; B-013 közölt zoomhatókörű lezárás, B-062 Git-követés; elfogadott .3.2 → .4.4 → .4.5 sorrend, változatlanul javasolt időzóna-architektúra. A 65 B-tétel és 12 D-döntés/részletes kiadási út hiánytalanul megmarad. Most csak a két kijelölt dokumentum változott, nincs alkalmazás-/teszt-/config-/DB-módosítás vagy új tesztfuttatás. A mostani Git/Markdown/hivatkozás/integritás ellenőrzés részletei S16 végleges lezárásában szerepelnek.
