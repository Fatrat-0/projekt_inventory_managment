# Űrlapok, adatlapok és párbeszédablakok

Az egyszerű törzsadatűrlapok a feladathoz illő szélességet használják: a kategória, raktár és saját profil legfeljebb `max-w-3xl`, a csomagolási mezőket is tartalmazó termékűrlap `max-w-4xl`. A fuvartervező és a raktári munkalapok megtartják a nagyobb munkaterületüket. Az oldal címe egyszer jelenik meg; a rekord neve és azonosítója, valamint a visszatérés célja egyértelmű. A listaállapotot hordozó kontextust a vissza- és Mégse-hivatkozások megőrzik.

Új terméknél a kategóriaválasztó „Válassz kategóriát…” állapotból indul, az első kategóriát nem választja ki automatikusan. A kötelező választást a böngésző és a szerver is ellenőrzi. Hibás mentéskor a korábban kiválasztott kategória, szerkesztéskor a mentett kategória jelenik meg. A termékszerkesztés elsődleges művelete „Módosítások mentése”.

## Mezők és visszajelzések

- A látható mezőnek `for`/`id` kapcsolata vagy más megfelelő hozzáférhető neve van. A kötelező jelölés a mezőfelirat mellett jelenik meg, a mező `required` tulajdonsága közvetíti a követelményt. A felirat szövege nem változik a jelölés miatt.
- A mezőhibák az adott mező mellett láthatók; az `aria-invalid` és az `aria-describedby` a tényleges hibához kapcsolódik. A hosszú termékűrlap hibáinak összegzése a hibás mezőkre hivatkozik. A közös `operation-feedback` hibás űrlapmentésnél nem jelenít meg korábbi sikerüzenetet, akkor sem, ha a hibát az összegzés helyett másik komponens mutatja. Különálló műveleteknél a fogyasztó kifejezetten jelezheti a siker függetlenségét: a vezérlőpulton a sikeres elrendezésmentés visszajelzése megmarad egy hibás időszakszűrő mellett is.
- A szerveroldali validáció marad az irányadó. A nem érzékeny mezők `old()` értékei megmaradnak. Jelszót nem töltünk vissza. A profil jelszóhibái külön hibazsákot és egyedi mezőazonosítókat használnak.
- A nulla, az üres érték és az ismeretlen adat különbözik. A számmezők beküldött formátuma, a mértékegységek, a numerikus pontosság és az időzóna-kezelés nem változik a megjelenítés miatt.
- Siker: zöld, figyelmeztetés: sárga/narancs, hiba vagy veszélyes művelet: piros, folyamatban lévő művelet: lila/kék. A felirat és az érthető magyarázat a színtől függetlenül is közvetíti az állapotot. Üzleti korlátozás nem kizárólag eltűnő értesítésben szerepelhet.

## Egyszerű HTML-űrlapok mentése

A `formState` a termék-, kategória-, raktár- és sajátprofil-űrlapok hagyományos HTML-beküldését kezeli. Az aktuális adatokat a mentett alapértékekhez hasonlítja; a visszaállított mezők megszüntetik a mentetlenséget. Az egyenértékű decimális szövegeket összehasonlításhoz normalizálja, a beküldött értéket nem írja át és nem kerekíti. A kereshető kategóriaszülő-választó kiválasztási eseményét is követi. A beküldésből kizárt, letiltott mező nem okoz hamis mentetlenséget; a feltételes mezők állapotát az Alpine frissítése után is ellenőrzi. A jelszónál csak azt vizsgálja, hogy van-e beírt érték; érzékeny adatot nem ment böngészőtárba.

A `form-actions` a Mégse és az elsődleges lila gomb közös sora. A műveletspecifikus felirat megmarad. Mentetlen eltérésnél a böngésző saját navigációs figyelmeztetése védi az adatokat. Változatlan űrlapon és a saját mentés navigációjánál nincs figyelmeztetés. A beküldés ismétlése kliensoldalon tiltott; ez nem helyettesíti a szerver verzió- és tranzakciós ellenőrzését. A vissza-előre gyorsítótárból visszatérve a beküldési állapot visszaáll, a jelszómezők kiürülnek. A komponens eltávolítja saját eseménykezelőit.

## Párbeszédablakok és speciális munkafelületek

Az aktív párbeszédablakok natív `dialog` elemek: címhez kapcsolódnak, kezelik a fókuszt, az Escape-et és az alacsony ablakban szükséges görgetést. Az alkalmazásban nem használt régi `modal` komponenst nem kell a natív ablakok helyére bevezetni. A veszélyes művelet az érintett rekordot és a következményeket is megmutatja; az inaktiválás nem törlés.

A fiók inaktiválásának, újraaktiválásának és jelszólink-küldésének beküldése alatt a Mégse és az Escape nem zárhatja be az ablakot, nem oldhatja fel az ismételt beküldés tiltását. A folyamatban lévő állapot szövegesen is látható. Megszakításkor a fókusz a megnyitó vezérlőhöz tér vissza. A böngésző gyorsítótárából visszatérve az esetleg nyitva maradt fiókműveleti ablak bezárul és a helyi beküldési jelző visszaáll; ez nem állítja, hogy a korábbi szerveroldali művelet visszavonódott. Új műveletnél a szerver továbbra is ellenőrzi a rekord verzióját és az aktuális jogosultságot.

A partner duplikáció-ellenőrzése, a felhasználói jogosultságváltozások átnézése és ütközéskezelése, a manuális IN/OUT, visszáru és minősítés, Smart Putaway, kitárolás, átvétel, betárolás, belső áthelyezés, terhelésellenőrzés, járműkezelés és fuvarfeladás saját folyamatállapotai indokolt kivételek. Ezeket nem cseréljük le a hagyományos HTML-űrlapok segédjére. A 409, 422, dokumentált terhelési eltérés, elavult előnézet és bizonytalan hálózati eredmény jelentése változatlan; az ismétlés az eredeti műveletazonosítót használja.

## Elfogadási követelmények

Új vagy módosított felületnél szükséges a sikeres és hibás mentés, mezőmegőrzés, jelszó-visszatöltés kizárása, visszaállított értékek, ismételt beküldés, jogosultságok, visszanavigálás és billentyűzetes működés célzott ellenőrzése. Az érintett elrendezést 320, 375, 768, 1024, 1440, 1920 és 2048 CSS-pixelen, a párbeszédablakokat alacsony ablakban és nagyított szöveggel is ellenőrizni kell. Saját munkaterületi görgetés megengedett; indokolatlan teljes oldali túlcsordulás nem. Az üzleti megerősítések és a szerveroldali védelmek megőrzése kötelező.
