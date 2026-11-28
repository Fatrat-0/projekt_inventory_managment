# Kategóriakezelés

Az adminisztrátorok és a managerek kereshető, lapozható listán kezelik a kategóriákat. A keresés több szót kapcsol össze ÉS feltétellel a kategória és közvetlen szülője nevében; a `%`, `_` és `!` karakter literális. Gépeléskor a közös keresőkomponens legfeljebb nyolc javaslatot ad, ékezetfüggetlen kereséssel. A javaslat pontos kategóriaazonosítót választ, azonos nevű kategóriáknál a szülő és az ID segít. Új szöveg gépelése megszünteti a korábbi pontos szűrést.

Fő- és alkategóriákra lehet szűrni. Asztalon az oszlopfejléc, kártyás nézetben a rendezésválasztó rendezi a teljes szűrt listát. A név, a két minimum és a közvetlen termék- és alkategóriaszám rendezhető. Azonos értéknél a kategóriaazonosító ad stabil sorrendet. A hiányzó minimum mindkét irányban a beállított értékek után jelenik meg. A javaslatok a szerverről, az aktuális szűrők alapján érkeznek. A lapméret 15/25/50/100, a már nem létező oldalszám az utolsó érvényes oldalra irányít. Hibás HTML-szűrők az alaplistára vezetnek hibaüzenettel, JSON-kérésnél 422 jár.

A teljes kategóriaútvonal látható a listában és a szülőválasztóban. A Termékek az ágban menüpont a meglévő terméklista kategóriaszűrőjét nyitja, amely a teljes leszármazotti ágat tartalmazza. A listában jelzett termék- és alkategóriaszám ezzel szemben kizárólag a közvetlen kapcsolatok darabszáma.

## Kereshető szülő és termékgyorsgomb

A létrehozó/szerkesztő űrlap szülőmezője a közös autocomplete-választót használja. Több szóval és ékezetek nélkül is kereshető a teljes kategóriaútvonal; a végén az ID segít azonos nevű kategóriák megkülönböztetésében. A kurzorbillentyűkkel és Enterrel, illetve egérrel is választható találat. A pusztán begépelt, ki nem választott szöveg nem érvényes szülő. A törlőgomb kiüríti a választást, így a kategória főkategória lesz. Üres, opcionális mezőben az Enter nem választja ki önkényesen az első találatot.

Önmaga, a teljes saját ág és minden már körkörös ősláncú kategória hiányzik a szülőjavaslatokból. A szerveroldali ellenőrzés változatlanul érvényes. Ha egy kiválasztott szülőt közben töröltek, az űrlaphiba után a választó figyelmeztet és nem enged automatikusan üres szülővel menteni: másik találatot kell választani vagy kifejezetten törölni a mezőt. Hibajavítás után az érvényes korábbi választás és a listakontextus megmarad.

A szerkesztőlapon a Termékek az ágban gyorsgomb a mentett kategória és minden leszármazott termékeinek számát mutatja. Készletsor nélküli, nulla és pozitív készletű termékek egyaránt beleszámítanak, minden termék egyszer. A szám a teljes ágra vonatkozik, nem csak a terméklista első oldalára. A gyorsgomb név szerint rendezett, kizárólag az ágra szűrt terméklistát nyit; a számláló és a terméklista közös kategóriabejárást használ. Üres ágnál is működő, nullás hivatkozás jelenik meg. Az űrlap még nem mentett módosításai nem részei a számlálónak. Új kategóriánál nincs ilyen gyorsgomb.

A szövegbevitel közbeni kompozíciós Enter (`isComposing`, illetve a régebbi 229-es billentyűkód) nem választ ki találatot. A normál Enter továbbra is kiválasztja a kijelölt találatot. Erre külön böngésző-regressziós teszt készült.

## Hierarchia és törlés

A saját kategória és összes leszármazottja nem választható szülőnek. A szerver ezt közvetlen PUT-kérésnél is ellenőrzi, tranzakción belül: a hierarchia aktuális sorait azonosítósorrendben zárolja, majd ellenőrzi és menti a módosítást. A szülő teljes ősláncát végigjárja: már korábban létrejött körkörös ághoz sem lehet új vagy meglévő kategóriát kapcsolni. A hibás kapcsolat megszüntetése továbbra is megengedett. A kategória létrehozása és törlése ugyanezt a zárolási sorrendet használja. Ez az alkalmazás kezelővégpontjainak védelme, nem adatbázis-szintű körtiltó constraint. A megjelenítési segéd egy korábban keletkezett körnél is véges bejárást használ.

Terméket vagy alkategóriát tartalmazó kategória nem törölhető a kezelőfelületen, illetve a DELETE-végponton. A gyermekeket és termékeket előbb át kell sorolni. A FK-védelem által jelzett késői termékkapcsolat érthető validációs hibává alakul, a tranzakció visszagördül. Az adatbázis meglévő `nullOnDelete` szülőkapcsolata nem változik: közvetlen modell-/adatbázistörlésnél továbbra is érvényes, a korábbi hierarchiateszt ezt külön ellenőrzi.

## Minimumok és visszatérés

A név legfeljebb 100 karakter, az opcionális minimumok 0 és 2147483647 közötti egész számok. Az üres minimum NULL, a 0 külön beállított érték. A jelenlegi üzleti számítás változatlan: a termékenkénti alapérték a közvetlen kategóriából jön, ha nincs termékszintű felülbírálás; nem öröklődik végig az ősökből. A kategóriaminimum a közvetlen termékek minden raktárból összesített készletére vonatkozik, nem a teljes leszármazotti ágra. Az űrlap ezt mindkét mezőnél jelzi.

Létrehozás, mentés és megszakítás megőrzi a lista szűrését, rendezését és lapozását, korlátozott méretű, titkosított, engedélyezett kulcsokat tartalmazó kontextussal. Külső visszatérési URL-t nem fogad el. Törlés után a pontos kategóriaszűrő és a lapozás törlődik, a többi feltétel megmarad. A Mentés gomb megakadályozza az ismételt beküldést; a böngésző visszaállított űrlapján a `pageshow` esemény visszaengedi a mentést, a mezők tartalmának törlése nélkül. Azonos nevek továbbra is megengedettek. A régi, üres `show` végpont és a két duplikált űrlapsablon megszűnt.

## Ellenőrzés

```powershell
php artisan test --filter=CategoryManagementTest
php artisan test --filter=CategoryQuickAccessTest
npm run test:browser -- categories.spec.js
```

A PHP-tesztek keresést, típus- és pontos szűrést, rendezést, lapozást, számlálókat, hierarchiautakat, körtiltást, validációt, törlésvédelmet, visszagördülést, kontextust és jogosultságokat ellenőriznek. A zárolási sorrendhez nem készült új kétfolyamatos MySQL-versenyhelyzetteszt. A böngészőtesztek elkülönített SQLite adatbázison futnak: javaslatválasztás, űrlaphiba javítása, szülőválasztás, rendezés, billentyűzetes menü, törlés megszakítása és mobilnézet. Nincs új migráció vagy seeder.
