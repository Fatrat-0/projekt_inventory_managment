# Közös tooltip- és mezőválasztó-hibajavítás – 9/D.4.1

## Igazolt hiba és reprodukció

A Hozzáférések oldalon a kötelező raktármező jelölőnégyzete letiltott. A közös `listing-columns.js` a panel nyitásakor az első engedélyezett inputot vagy gombot fókuszálta. Emiatt az első vezérlő az információs gomb lett. A `context-help` fókuszeseménye azonnal megnyitotta a súgót; a megőrzött fókusz pedig megakadályozta a késleltetett bezárást. Ez táblázatos és kártyás nézetben egyaránt reprodukálható volt.

A javítás előtti két böngészős regresszió mindkét nézetben hibázott. A rögzített eseménysorrend: panelnyitás → súgónyitás → információs ikon fókusza. Nem teleport vagy késleltetett megjelenítési időzítő okozta a hibát: a komponens natív manuális popovert és 120 ms-os bezárási türelmi időt használ.

A kezdőfókusz javítása után külön próba bizonyította a második hibautat: a panel alatt álló mutatóra újracélzott esemény megnyithatta a súgót tényleges mutatómozgás nélkül.

Reprodukció: Felhasználók → Hozzáférések → Táblázatos nézet → oszlopválasztó, illetve Kártyás nézet → Mezők. A panel puszta megnyitása után nem szabad súgónak megjelennie. A második esetben a bezárt panel információs ikonjának későbbi helyén álló mutató mellett billentyűzettel kell megnyitni a panelt.

## Közös javítás

- `resources/js/components/listing-columns.js`: a kezdőfókusz mezővezérlőre kerül; az információs gombok továbbra is szerepelnek a normál Tab-sorrendben.
- `resources/js/components/context-help.js`: hovernyitás csak valódi pointermozgásból; érintés továbbra is külön kattintási művelet. A szülő nyitásakor és zárásakor törlődik a súgó állapota és időzítője. Rejtett szülőből nem nyitható súgó. A bezárási türelmi idő a trigger és a súgó tényleges hoverállapotát is figyelembe veszi.
- `resources/views/components/context-help.blade.php`: pointeresemények és explicit blur-kezelés; fókusz-, kattintás- és Escape-támogatás megmarad.
- `tests/Browser/column-help-lifecycle.spec.js`: nyitási reprodukció, álló mutató, blur, hoverelhető tartalom, súgóváltás, Escape, Tab/Space, preferenciamegőrzés és visszaállítás, nézetváltás, érintés, görgetés, átméretezés, komponenseltávolítás és modulszintű mátrix.

Egyszerre egy súgó lehet nyitva. A szándékosan fókuszált ikon továbbra is megnyitja, az Escape először a súgót, másodszor a mezőválasztót zárja. A kattintással vagy érintéssel rögzített súgó újabb aktiválással, külső kattintással vagy Escape-pel zárható. A súgóba át lehet vinni a mutatót. Szűk helyen egy nyitott súgó ideiglenesen takarhat további vezérlőket; a bezárása után azok elérhetők.

## Ellenőrzési hatókör

A nyitási mátrix 24 útvonalon ellenőrzi a táblázatos és kártyás választókat: készlet, készlethiányok, készletmozgások, korábbi átmozgatás- és szállítmánylista, igények, járművek, kitárolás, átvétel, betárolás, belső áthelyezések, termékek, termékstatisztika, ABC-elemzés, kategóriák, kategóriastatisztika, raktárak, raktári tárhelyek, terhelésellenőrzések, raktári áthelyezések, partnerek, partnerstatisztika, felhasználók és hozzáférések.

A Hozzáférések kártyamező-választójának súgópozíciója és görgetése 320, 375, 768, 1024, 1440, 1920 és 2048 px szélességen ellenőrzött. Külön próba vizsgálja a 24 px-es gyökérbetűméretet, alacsony ablakot és nyitott súgó melletti átméretezést. Az átméretezés miatti fókuszvesztés szabályosan bezárhatja a panelt; ekkor a súgó sem maradhat nyitva. A komponenseltávolítási próba csak a tesztoldal DOM-ját módosítja.

A tesztfuttatások elkülönített tesztadatbázist használnak. Üzleti logika, készletszámítás, jogosultság, adatmodell és preferenciaazonosító nem változott. A teljes alkalmazásszintű zárófuttatás a 9/D.5 feladata; ez a célzott frontendjavítás nem igényel új MySQL-konkurenciafuttatást.

## Tényleges záróeredmények

- Laravel: `ContextHelpAndChartsTest`, `MasterListUxTest`, `ProductAnalysisRenderingTest`, `AccessOverviewTest` – **25 sikeres teszt, 229 ellenőrzés**.
- Laravel: `ProductAnalysisTest`, `StockAnalysisTest`, `PartnerAnalysisTest` – **44 sikeres teszt, 445 ellenőrzés**. Összesen **69 teszt, 674 ellenőrzés**.
- Playwright: `column-help-lifecycle`, `context-help`, `listing-columns`, `access-overview`, `product-analysis`, `stock-analysis`, `partner-analysis` – **54/54 sikeres**, újrapróbálkozás nélkül. Ebben a hét új életciklusteszt is szerepel.
- Kiegészítő Playwright: `listing-standard`, `listing-column-position` – **25 sikeres, 1 hibás**. Az önálló, részletes eseménynaplós ismétlés ugyanazt a hibát adta.
- Production build: sikeres. `git diff --check`: sikeres.

### A 9/D.4.1 lezárásakor fennmaradó elrendezési probléma

A `tests/Browser/listing-column-position.spec.js:100` próba **320 × 256 px** ablakban, **24 px** gyökérbetűmérettel a Készlet oldalon már a `Kártyás nézet` gomb megnyomásánál elakad. A Playwright eseménynaplója szerint a `data-app-topbar` fejléc és annak navigációs elemei elfogják a kattintást. A mezőválasztó ekkor még meg sem nyílt, tehát ez a futás nem a tooltip vagy a nyitott panel hibáját bizonyítja. A felső navigáció elrendezését ebben a célzott javításban nem módosítottuk, a teszt elvárásait sem gyengítettük. A probléma a későbbi alkalmazásszintű UX-zárásra marad.

A végső két kapcsolódó böngészős készlet együttes eredménye így **79 sikeres / 1 hibás teszt**, nem hibamentes teljes alkalmazásfuttatás. A futásokhoz a `--trace off --retries 0` kapcsolók tartoztak; átadandó képernyőkép vagy ZIP nem készült. Commit, push, merge, ágváltás és a helyi üzleti adatbázis módosítása nem történt.

## Első megjelenítés és reszponzív navigáció – 9/D.4.2

### A felvillanás bizonyított oka

A natív popover már a felső rétegbe kerülhet és kirajzolódhat, mielőtt az aszinkron `toggle` eseményben meghívott `changed()` és `position()` lefutna. A kezdeti inline stílusban `inset: auto` szerepelt, kiszámított `left` és `top` nélkül. Az első nyitásnál ezért nem volt korábbi pozíció sem, amelyet a böngésző ideiglenesen használhatott volna.

A javítás előtti `column-first-paint.spec.js` mindkét nézetben rögzített **látható requestAnimationFrame-mintát x=0, y=0, left=auto, top=auto**, elhelyezési jelölés nélkül. Táblázatos nézetben a nyitógomb ekkor x=1371, y=628 helyen volt, kártyás nézetben x≈1225, y=427 helyen. Ez nem csupán a végső pozíció ellenőrzése: a hibás kezdeti renderállapot ténylegesen bekerült a képkockanaplóba. A két új teszt a javítás előtt hibázott. A szülőre épülő natív popover működik, nem teleport; fix megjelenítési időzítő nem szerepelt a folyamatban.

### Pozicionálás és fókusz sorrendje

1. A panel csak `data-positioned` jelöléssel látható. Enélkül `visibility: hidden`, tehát továbbra is mérhető. Bezárva a korábbi `display: none` szabály érvényes.
2. A közös `beforetoggle` kezelő minden nyitás és zárás kezdetén törli ezt a jelölést. Újranyitáskor így a korábbi pozíció sem villanhat fel.
3. A nyitott állapotra érkező `toggle` kezelő szinkron kiszámítja az aktuális méreteket, rendelkezésre álló helyet és a felül/alul/viewport elhelyezést.
4. A koordináták beállítása után ugyanabban a JavaScript-hívásban megadja a láthatósági jelölést; ezután kerül fókusz a megfelelő engedélyezett mezővezérlőre.

Nincs új várakozási idő, megjelenítési animáció vagy késleltetett újranyitás. A mezőmódosítás utáni meglévő `nextTick` pozicionálás bezárt panelnél továbbra is azonnal visszatér. A gyors dupla aktiválás regressziója ellenőrzi, hogy két képkockával később sem nyílik újra a bezárt panel.

### A navigációs probléma és javítása

A felső sáv `position: sticky` működése alacsony ablakban is megmaradt. A 320 px szélességen több sorba törő modulnavigáció és a 24 px-es gyökérbetűméret mellett a fejléc a 256 px magas ablak jelentős részét elfoglalta. A lista műveleti gombja görgetéskor is a rögzített fejléc mögé került, és a fejléc elfogta a kattintásokat.

A közös CSS legfeljebb **30rem ablakmagasságnál** normál oldalfolyamba helyezi a fejlécet (`position: relative`). A teljes navigáció az oldallal együtt görgethető; modul nem tűnik el és nem kerül levágó belső konténerbe. Normál ablakmagasságnál a korábbi sticky dizájn marad. A közös app-shell a tényleges rögzített magassághoz igazítja a `--app-topbar-height` értékét: görgethető fejlécnél 0, sticky fejlécnél a mért magasság. Magasságfüggő médiaváltáskor az ablak resize eseménye is frissíti ezt, akkor is, ha a fejléc saját mérete nem változott. A hozzáadott eseménykezelő a komponens megszűnésekor leválik.

### Érintett fájlok és célzott bizonyítékok

- `resources/js/components/listing-columns.js`: előkészítés, pozicionálás utáni megjelenítés és fókusz.
- `resources/views/components/listing-columns.blade.php`: közös `beforetoggle` bekötés.
- `resources/css/app.css`: mérhető, rejtett kezdeti panel és alacsony ablakhoz tartozó navigációs szabály.
- `resources/js/components/app-shell.js`: tényleges sticky magasság követése és resize-kezelő takarítása.
- `tests/Browser/column-first-paint.spec.js`: rAF- és fókuszeseménynapló; frissítés utáni első és ismételt nyitás, egér/Enter, gyors zárás; Készlet és Termékek táblázatos/kártyás paneljei hét szélességen, felső/alsó nyitógombbal és valódi oldalgörgetéssel. A görgetési tartományt csak a teszt DOM-jában létrehozott térközök biztosítják, üzleti adat módosítása nélkül.
- `tests/Browser/responsive-topbar.spec.js`: a 320 × 256 px / 24 px navigációs próbafolyamat modulváltással, mezőválasztóval és mobil főmenüvel; hét normál szélesség, vízszintes túlcsordulás hiánya és magasságváltási offset.
- `tests/Browser/navigation.spec.js`: a termékszerkesztőn a 9/D.2 óta meglévő Terméklista/Statisztika/ABC-elemzés modulmenü név szerinti ellenőrzése. A régi teszt ezen az oldalon még nulla modulmenüt várt; ez az elvárás elavult volt. A fejléc száma, az aktuális főmenüpont, az oldalcím és a működő visszahivatkozás ellenőrzése megmaradt. A termékfülek akadálymentes nevét és az aktív Terméklista állapotot is ellenőrizzük. A 320 × 256 px-es hibát reprodukáló régi teszt változatlan.

A korábban hibás `listing-column-position.spec.js:100` változtatás, kényszerített kattintás és kihagyás nélkül sikeres lett a célzott futásban. A 9/D.4.1 hét életciklustesztje és 24 útvonalas mátrixa ugyanebben a futásban sikeres. A teljes első célzott készlet **13/13**, a kibővített képkocka- és navigációs készlet **4/4** sikeres.

### A 9/D.4.2 végleges záróeredménye

- Kapcsolódó Laravel: **104 sikeres teszt, 980 ellenőrzés**. Az előző fázis hét érintett tesztosztálya és az `AppNavigationTest` együtt futott.
- Kapcsolódó Playwright: **94/94 sikeres, 4,8 perc**, egyben futtatva, újrapróbálkozás nélkül. A készlet: `column-first-paint`, `responsive-topbar`, `navigation`, `column-help-lifecycle`, `context-help`, `listing-columns`, `listing-column-position`, `listing-standard`, `access-overview`, `product-analysis`, `stock-analysis`, `partner-analysis`.
- Az első bővített futásban 93 sikeres teszt mellett az elavult termékmenü-elvárás hibázott. A név szerinti pontosítás célzott ellenőrzése sikeres, ezt követően az egész 94 tesztes készletet ismét lefuttattuk; a fenti 94/94 a végleges futás eredménye.
- Production build és `git diff --check`: sikeres.

A megfigyelt látható képkockákban megszűnt a hibás kezdőpozíció. A korábbi 320 × 256 px / 24 px hiba javítva; a 9/D.4.1 interakciós és preferenciavédelmei sikeresek. Az ellenőrzött hatókörben nem maradt ismert regresszió. Ez a kapcsolódó csomag eredménye, nem a teljes alkalmazás zárófuttatása. A teljes Laravel/Playwright és MySQL-konkurenciaellenőrzés továbbra is a 9/D.5 feladata.

Az üzleti logika, készletszámítás, jogosultságok és PDF-előállítás változatlan. Nem történt migráció, függőség- vagy konfigurációmódosítás, illetve helyi Laragon üzleti adatbázis-írás. A korábbi munkakönyvtár-módosítások megmaradtak. Nem történt commit, push, merge vagy ágváltás. A meglévő navigációs tesztek által automatikusan előállított ideiglenes képeket eltávolítottuk; átadandó képernyőkép vagy ZIP nincs.
