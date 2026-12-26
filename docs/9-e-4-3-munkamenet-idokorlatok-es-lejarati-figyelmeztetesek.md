# 9/E.4.3 – Munkamenet-időkorlátok és lejárati figyelmeztetések

> Következő célzott javítás: [9/E.4.3.1 – Stabilizálás és böngészőkompatibilitás](9-e-4-3-1-munkamenet-stabilizalas-es-bongeszokompatibilitas.md). Az alábbi eredeti felületleírást és teszteredményeket a későbbi szakasz pontosítja; a szerveroldali időkorlátok és tranzakciós védelem változatlanok.

A megvalósítás utáni többfüles/konkurencia-felülvizsgálat új eredményei az utolsó, „Kiegészítő audit” szakaszban szerepelnek. Az eredeti lezárási számok történeti eredményként megmaradnak; az aktuális lekérdezésszámok és a további javítások az auditnál találhatók.

## Hatókör és megőrzött működés

A fejlesztés az eredeti `feature/adatvedelmi-es-biztonsagi-velegesites` ágon készült, a korábbi, nem commitolt változtatások megtartásával. Nem készült új hitelesítési rendszer, adminisztrátori munkamenet-kezelő vagy időkorlát-beállító felület. Az üzleti készlet-, fuvar- és kapacitásszolgáltatások nem változtak. A helyi üzleti adatbázison nem futott migráció, seeder, reset vagy teszt; a `.env` nem változott.

## Előzetes audit

- Az `auth_sessions` UUID-rekordja már elkülöníti a Laravel-session technikai kötését és a nyilvános listahivatkozást. A `binding_digest`, az `access_version`, az MFA-verzió és policy ellenőrzése megmarad.
- Az `authenticated_at` az eredeti teljes hitelesítés időpontja: a korábbi `rotate()` csak hiányzó értéket állít be, nem írja felül az eredeti időpontot. Ezért alkalmas az abszolút élettartam alapjának. Új, jelszavas/MFA-s teljes bejelentkezés új rekordot és új kiindulópontot kap.
- A `login_at` a jelszavas belépés kezdete; ismeretlen eredet esetén továbbra is hiányozhat. Nem gyártunk hozzá utólag bejelentkezési időpontot.
- A `last_seen_at` a szerver által látott forgalom perces mintája. Korábban a `touch()` a háttérforgalomnál is megújította az `expires_at` értékét, és az érdemi aktivitás közelítése főként HTML/JSON megkülönböztetésen alapult. A `last_activity_at` az érdemi használatot jelzi, és az új működésben sem lesz a `last_seen_at` szinonimája.
- A Laravel-session tárolása és cookie-ja gördülő technikai élettartamú. Az eredeti konfiguráció 120 perc volt. A technikai élettartam minden sessiont használó kérésnél továbbgördülhet; ez önmagában nem jogosít hozzáférésre.
- A hitelesített HTML/JSON/pufferelt PDF-válaszokat az `EnsureActiveSession` kiküldés előtt is ellenőrzi. Az üzleti tranzakciók a meglévő `currentActor()`/`assertCurrent()` útvonalakon, friss zárolt adatokkal ellenőriznek. A zárolási sorrend változatlan: felhasználó, majd munkamenet és az adott üzleti rekordok.
- Az egyedi/tömeges visszavonás, a jelszó- és MFA-műveletek ugyanazt a nyilvántartást és visszavonási epochot használják. A 9/E.4.2 friss újrahitelesítése, közös korlátozása, egyszer használható kódjai és modal-életciklusa megmaradnak.
- A meglévő read-access háttérellenőrzés fókusz/visszalépés körül lekérdez, de nem jelent érdemi aktivitást. Az alkalmazásban nincs újonnan bevezetett automatikus üzleti POST-újraküldés. Az új aktivitáskezelés sem vezet be ilyet.

## Központi időkorlátok

A szabályok kizárólag a `config/session_security.php` fájlban találhatók; a függő MFA határideje a meglévő `config/mfa.php` beállításából származik.

| Globális szerepkör | Inaktivitás | Abszolút élettartam |
| --- | --- | --- |
| Adminisztrátor | 15 perc | 8 óra |
| Vezető | 30 perc | 12 óra |
| Dolgozó | 60 perc | 12 óra |

Az inaktivitási figyelmeztetés 120, az abszolút figyelmeztetés 300 másodperccel korábban indul. A függő MFA továbbra is 300 másodperces. A korlátozott fiókbeállítás nem kap teljes élettartamot: a meglévő kezdeti időbélyeg és legfeljebb 300 másodperc korlátozza. Ismeretlen szerepkör, hiányzó teljes hitelesítési/aktivitási idő vagy jövőbeli ilyen időbélyeg esetén a rendszer nem enged megengedőbb hozzáférést. A raktárválasztás és a helyi tagság nem módosítja a globális szerepkör időkorlátját.

A határidő elérésekor a rekord már érvénytelen (`<= now`). A mérvadó idő a szerveré. A tényleges lejárat a szerepkör szerinti inaktivitási határidő, az eredeti teljes hitelesítésből számolt abszolút határidő és a már meglévő technikai `expires_at` közül a legkorábbi. A technikai korlát figyelembevétele megakadályozza egy korábban már lejárt rekord újraélesztését.

## Adatmodell és átállítás

**Nincs új migráció vagy új adatbázismező.** A két határidőt a közös `SessionTimeouts` külön számítja a már rendelkezésre álló időbélyegekből. Az `expires_at` az elfogadott aktivitáskor az új inaktivitási/abszolút határidőre korlátozódik. A listanézet SQL-predikátumai a még nem frissített régi rekordokra is alkalmazzák az eredeti időpontokból számolt szabályokat. Nem csak a megjelenített lapot szűrjük, így nincs N+1 rekordlekérés.

A meglévő elsődleges/egyedi indexek és a `(user_id, revoked_at, last_seen_at)`, illetve `expires_at` indexek megmaradnak. A saját munkamenetlista továbbra is felhasználói hatókörű, adatbázisban lapozott és teljes halmazon számolt.

A telepítés nem ír vissza új kiinduló időpontot. Egy régi adminisztrátori rekord 15 perc inaktivitás vagy az eredeti teljes belépéstől számított 8 óra után azonnal új belépést igényelhet. A hiányos vagy időben nem megbízható teljes rekord szintén új belépést igényel. Lejárt/visszavont rekordot sem aktivitás, sem ID-/CSRF-megújítás nem aktiválhat újra. A régi, ismeretlen `login_at` értékű korlátozott rekord legfeljebb a meglévő `last_activity_at` időpontjától számolt rövid korlátot használja, teljes hitelesítést nem nyer belőle.

Az alkalmazás bootoláskor legalább a leghosszabb abszolút élettartam plusz egy perc értékre emeli a Laravel technikai tárolási/cookie-élettartamát. Ez az alapbeállításokkal 721 perc. A meglévő, ennél hosszabb technikai beállítást nem rövidíti. A központi nyilvántartás rövidebb határideje minden védett kérésre érvényes; a még létező cookie vagy régi session-payload nem engedély. A cookie-, binding-, CSRF-, MFA- és epoch-védelem megmarad, nincs „Emlékezz rám”.

## Aktivitás és végpontok

| Kérés/interakció | Érdemi aktivitás? | Kezelés |
| --- | --- | --- |
| Főablak HTML-navigációja, kézi oldalfrissítés, HTML-listalapozás | Igen | A meglévő központi `touch()` rögzíti a szerver idejét |
| Kezdeményezett üzleti POST/PATCH/DELETE | Igen | Érvényes kezdeményezőnél a meglévő tranzakciós védelem előtt; később újra ellenőrizendő |
| Keresés, szűrés, kliensoldali lapozás, tényleges űrlapkitöltés | Igen | Közös, adatértékeket nem küldő aktivitásjelzés |
| Kézi PDF-megnyitás/letöltés | Igen | A valódi kattintás aktivitásjelzés; közvetlen, felhasználói navigáció is számíthat |
| PDF-iframe, fetch, beágyazott előnézet, automatikus újrarajzolás | Nem | `Sec-Fetch-Dest`/JSON/riport besorolás; nem hosszabbít |
| `business-read.status`, értesítés- és egyéb JSON-háttérlekérés | Nem | Legfeljebb `last_seen_at` mintavétel |
| `GET /munkamenet/allapot` | Nem | Olvasási célú határidő- és állapotellenőrzés, `private, no-store` |
| `POST /munkamenet/aktivitas` | Igen, ha elfogadható | Hitelesítés, CSRF, kéréskorlátozás, friss tulajdonosi zárolás, aktuális scope |
| A fenti POST `continue: true` értékkel | Kifejezett folytatás | Nem akadályozza a normál jelzések perces összevonása; a HTTP-korlát megmarad |
| `mfa.*`, belépési/kijelentkezési útvonalak | Nem keepalive | A saját hitelesítési és megszűnési szabályaik érvényesek |
| Puszta egérmozgatás, timer, nyitott fül, más önálló belépés | Nem | Nincs aktivitásjelzés |

A kliens csak valódi `input`, `change` és releváns kattintási esemény után jelez. Nincs mezőérték, billentyű, jelszó, MFA-kód, készletadat vagy kliensoldali időbélyeg a kérésben. A normál jelzések legfeljebb körülbelül percenként kerülnek továbbításra; a következő ritkítási pontig egyetlen függő jelzés marad. Új interakció nélkül nem keletkezik folyamatos keepalive. Az állapotlekérés és az aktivitás külön metódus és szolgáltatásművelet. A háttérlekéréseket kiszolgáló végpont nem léptethet korlátozott rekordot teljes állapotba.

A végpontok a meglévő `SessionRegistry::ownAction()` hitelesítési feltételeit és zárolási sorrendjét használják. A frontend küldte scope a nyilvántartásból képzett, nem hitelesítésre szolgáló oldalkontextus. Az eltérő scope 409-et ad; az új cookie-val rendelkező régi oldal nem hosszabbíthatja és nem veheti át az új teljes bejelentkezést. A tényleges jogosultság továbbra is a szerveroldali cookie-, kötés-, epoch- és MFA-vizsgálatból származik.

A friss belépés függő MFA-fázisa legfeljebb öt perc. Ha egy már korábban teljesen hitelesített belépés kerül ismét függő MFA-állapotba, ez az öt perc is az eredeti abszolút határidőre korlátozódik. Az ötperces átmenet nem adhat további időt az eredeti abszolút plafonon túl; ilyenkor az ok abszolút lejárat, nem új MFA-élettartam. A listaszámlálás ezt az esetet is figyelembe veszi.

## Felületi állapotok és modal-prioritás

- Normál állapotban nincs állandó számláló a navigációban.
- Inaktivitási figyelmeztetéskor a közös native modal jelenik meg: „Hamarosan lejár a munkameneted”, visszaszámlálással, Kijelentkezés és Munkamenet folytatása művelettel. Esc, háttérkattintás, fókusz vagy puszta modal-megjelenés nem hosszabbít és nem tünteti el a figyelmeztetést.
- Sikeres folytatás csak elfogadott szerverválasz után zárja be az ablakot. Nem kér jelszót/MFA-t egy még érvényes teljes munkamenethez, nem változtatja az abszolút határidőt, és megőrzi a környező űrlapadatokat.
- Abszolút figyelmeztetéskor a cím „Hamarosan újra be kell jelentkezned”. Tiszta abszolút módban a Vissza a munkához csak tudomásulvétel: az abszolút határidőig visszafogott sáv marad. Az összevont módban a Munkamenet folytatása valódi, szerver által ellenőrzött idle-megújítás. A Kijelentkezés a meglévő CSRF-védett logoutot használja; a következő belépéshez a teljes korábbi MFA/fiókkapu is szükséges.
- A korábbi tényleges lejárat az elsődleges, egyezéskor az abszolút korlát. Ha mindkettő közelít, a folytatás korlátját a szöveg külön jelzi.
- Nyitott üzleti/PDF/biztonsági modal vagy folyamatban lévő beküldés mellett a figyelmeztetés sávként vár. Nem kéri másik modal bezárását, nem törli annak titkos mezőit és nem hoz létre versengő fókuszcsapdát. A meglévő `securityDialog` késői close-kezelése megmarad.
- Bizonytalan folytatásnál nincs optimista hosszabbítás és nincs automatikus ismételt POST. A nyitott modalban is elérhető az állapotellenőrzés.
- A tényleges/előre jelzett lejárat után az új műveletek felületi blokkolást kapnak. A szerver ettől függetlenül elutasítja a lejárt írást/olvasást/PDF-et. A korábban megkezdett tranzakció eredményéről nem állítjuk, hogy biztosan visszagördült: kiküldés előtti lejárat esetén a válasz ezt bizonytalanként jelzi, új belépés utáni ellenőrzést kérve.

A saját Munkamenetek és eszközök oldal három összesítője, lapozása és visszavonási ablakai megmaradtak. A jelenlegi kártya után új Munkamenet-biztonság kártya mutatja a szerepkörös korlátokat, az inaktivitási és abszolút határidőt. Az inaktivitási érték sikeres szerverellenőrzés után frissül. Az időzóna a szerver konfigurációja. A „végső lejárat” az abszolút plafon; az alatta lévő szöveg egyértelművé teszi, hogy az inaktivitási határidő korábbi lehet.

## Több fül, hálózat és idő

A `BroadcastChannel` és annak storage-event tartaléka csak koordinációs jelzést továbbít. Nincs cookie, session-ID, CSRF, binding digest, MFA-adat vagy üzleti adat az üzenetben. A fogadó szerverellenőrzést kér, nem az üzenetből fogad el hosszabbítást. Más scope üzenete nem módosítja az oldalt. A scope-ellenőrzés miatt régi fül és késői válasz nem veheti át az új belépést.

A periodikus állapotlekérést alaphelyzetben egy látható fül vezeti, Web Locks segítségével. Ha ez nem érhető el, rövid koordinációs bérlet használható helyi tárban; ez nem aktivitási előzmény, és nem jogosultság. A tartalék bérlet írása ritkított, a háttérbe kerülő/elhagyott fül feladja azt. Storage nélküli környezetben minden látható fül legfeljebb a konfigurált perces ütemben kérdezhet. A hálózati koordináció rendelkezésre állása sosem feltétele a szerveroldali lejáratnak.

Az elfogadott aktivitás változásjelzést küld a többi fülnek; a fogadók szerverrel ellenőrzik. Ez valódi határidőváltozásnál okozhat egyszeri többlet-GET-et, nem minden másodpercben és nem a teljes munkamenetlistára. Külön böngészőprofil/inkognitó önálló nyilvántartási rekordot használ.

A számláló a szerver időpontjához rögzített monoton kliensidőből számol; nem `Date.now()` egyszerű levonásából. A falióra és monoton idő nagy eltérése, fókuszba visszatérés, online esemény és BFCache-visszatérés új állapotellenőrzést indíthat. Ez nem aktivitás. A kérésgeneráció, megszakítás és scope-vizsgálat kizárja a késői válasz felülírását. Pagehide után a függő kérés, busy-állapot és koordinációs bérlet rendeződik; a visszatérés nem ragad le régi pending állapotban. Hálózati hiba nem bizonyít sem hosszabbítást, sem visszavonást. A CSRF-/oldalkontextus-változás frissítést kér, nem vesz át automatikusan új hitelesítési adatot.

## Biztonsági események és tranzakciók

Az észlelt lejárat a már meglévő felhasználói zárolás alatt egyszer zárja le a rekordot és ír `session_expired` eseményt. Az ok `idle_timeout`, `absolute_timeout`, `mfa_timeout` vagy nem megbízható eredetnél általános `expired`. Nem írunk minden állapotlekérésről vagy aktivitásjelzésről auditot. A normál logout, távoli visszavonás és biztonsági változás meglévő eseményei és okai megmaradnak. A passzív listázás önmagában nem zárja le az összes lejárt rekordot; az adott belépés észlelt lejárata naplózódik, legfeljebb egyszer.

A login oldali okot szerveroldali állapot és flash adja, nem URL-paraméter. A védett GET biztonságos visszatérési célja megmarad, POST nem kerül újrajátszásra. A JSON/PDF-elutasítás 401-es, megfelelő JSON-tartalmú választ kap; egy lejárt PDF nem jelentkezési HTML-t kap PDF-ként. Normál HTML-navigáció új loginra irányul. A függő MFA lejáratát a közös kapu már a kód elfogadása előtt észleli és naplózza.

| Biztonsági művelet a megtartott aktuális munkameneten | Új abszolút kezdet? |
| --- | --- |
| Session-ID/CSRF megújítása | Nem |
| Érzékeny művelet újrahitelesítése | Nem |
| Saját jelszócsere megtartott aktuális belépéssel | Nem |
| MFA bekapcsolás/csere/kikapcsolás | Nem |
| Helyreállítási kódok újragenerálása | Nem |
| Más munkamenet egyedi/tömeges visszavonása | Nem |
| Teljes új jelszavas és szükség esetén MFA-s bejelentkezés | Igen |

A meglévő felhasználó→munkamenet zárolási sorrend megmarad. A perces kliensjelzések és a kifejezett folytatás a közös felhasználói zárolás alatt érvényesítik a friss határidőt. A normál `touch()` feltételes írása a régi időbélyeget, a bindingot, epochot és a visszavonás hiányát is ellenőrzi; elavult snapshot nem írhat vissza régebbi aktivitást vagy érvényességet.

Az ismeretlen/jövőbeli, nem megbízható kiinduló időpontnál általános megszűnési okot közlünk, nem állítunk kitalált inaktivitási vagy abszolút lejáratot. A bejelentkezés során a teljes élettartamot kizárólag a meglévő jelszavas belépés és a teljes MFA-ellenőrzés hozhatja létre; az új aktivitásvégpont nem belépési útvonal.

## Teljesítménymérések

Azonos izolált Laravel-fixture-rel, bindings naplózása és helyi adatok használata nélkül:

| Végpont | Előzetes mérés | Új mérés |
| --- | ---: | ---: |
| Profil | 11 lekérdezés | 11 |
| Terméklista | 14 | 14 |
| Vezérlőpult | 29 | 29 |
| Saját munkamenetoldal | Külön előzetes mérés nem készült | 17 |
| Állapotlekérés | Új végpont | 8 |
| Kifejezett aktivitás | Új végpont | 9 |

A normál központi kérésút lekérdezésszáma nem nőtt. Az időkorlát-végpontok nem kérnek üzleti tagság-/készletprojekciót, mert kizárólag a saját hitelesítési rekordot szolgálják ki. A nyolc/kilenc lekérdezés tartalmazza a központi belépési/kiküldési ellenőrzést és a rövid, zárolt szolgáltatásműveletet is. Sikertelen/lejárt kéréskor további, egyszeri lezárási és auditlekérdezés szükséges.

Nincs másodpercenkénti szerveroldali számláló. Az egy másodperces kliensoldali rajzolás normál esetben legfeljebb percenként egy vezetői állapot-GET-et eredményez. Új interakció nélkül nincs aktivitás-POST. Folyamatos gépelésnél a jelzések összevontak, nem billentyűnkénti írások. A navigációk és valódi üzleti kérések saját elfogadási időpontjukat írhatják; a `last_seen_at` mintavétel marad perces. A többfüles és űrlapjelzési ütem regressziós ellenőrzései külön szerepelnek a tesztek között.

A kétfüles böngészős forgalmi próba egy szimuláltan esedékessé tett állapotellenőrzési periódusban **1 állapot-GET-et és 0 aktivitás-POST-ot** mért; a szerveroldali inaktivitási határidő változatlan maradt. Ez időzítő- és vezetőválasztási regressziós mérés, nem hosszú távú production terheléspróba. A JavaScript-egységteszt az új interakció nélküli önálló POST-ismétlés hiányát és a perces összevonást is ellenőrzi.

## Tesztek és feltárt regressziók

A részletes végső számok a lezárási szakaszban szerepelnek. A korábbi szakaszok eredményeit nem írjuk felül.

Az első széles Laravel-futásban a naptári/idempotencia tesztek több órás vagy napos időugrása a régi belépést jogszerűen érvénytelenítette. Az üzleti elvárásokat megtartva a szimulált időpontban új tesztbejelentkezést készítettünk. A régi MFA/PDF elutasítások új, központi lezárási/loginüzenet-szemantikáját pontos státusz- és üzenetellenőrzés váltotta fel, nem a jogosulatlan hozzáférés engedélyezése.

A felületi próbák során javítottuk az Alpine/Blade `@session` direktívával ütköző eseménynevet, a modalon belüli állapotellenőrzés komponenskörnyezetét és a pagehide után megmaradó busy-állapotot. Az eredeti PDF-preferencia-próbák a másodpercenként frissített koordinációs bérletet is észlelték. A megoldást javítottuk: Web Locks vezetőválasztás, ritkított tartalék bérlet; a PDF/listapreferenciák változatlanságának elvárását megtartottuk. A megszűnés miatti egyedi redirect kezdetben elveszítette az érvényes GET visszatérési célját; a meglévő biztonságos guest-redirecttel ez is helyreállt.

Külön ellenőriztük a localhoston kívüli helyi HTTP-s használatot is: a koordináció a már meglévő UUID-segéd tartalék ágát használja, ha a `crypto.randomUUID` nem érhető el. A tartalék tesztben a BroadcastChannel, Web Locks és randomUUID egyszerre is hiányzik. A figyelmeztetés alapértelmezett fókusza a folytatás/tudomásulvétel, nem a kijelentkezés, így egy folyamatban lévő billentyűzetes adatbevitel nem kerül véletlenül a veszteséges műveletre. A késői fókuszcallback csak még nyitott ablakra hathat.

## Telepítés, visszaállítás és kézi próba

Új migráció és külső függőség nem szükséges. A frontend új buildet igényel. Ha az alkalmazás konfigurációja cache-elt, a szokásos telepítési konfigurációfrissítés szükséges (`php artisan config:clear`, majd a telepítési rend szerint `config:cache`). Route-cache használatánál az új végpontok miatt `php artisan route:clear` is szükséges, majd a telepítési rend szerint új cache készíthető. A próbálkozáskorlátozási adatokat tartalmazó alkalmazáscache törlése ehhez nem szükséges. Régi konfigurációs cache hiányzó új policyja nem ad megengedő alapértéket; az artisan konfigurációfrissítés ettől még elindítható. A helyi `.env` módosítása nem szükséges és nem történt meg.

Meglévő belépések tömeges törlése nem szükséges. A fenti átállítás miatt egyes régi/hiányos rekordok új belépést igényelnek. A nyitott oldalakat az új buildhez frissíteni kell; az újonnan kiadott technikai session-cookie a következő szabályos válasznál áll be. Visszaállításkor nincs visszagörgetendő séma. Az új szabályok miatt már lezárt rekordok maradjanak lezártak; ezeket ne állítsd vissza régi session-adatból. A korábbi kódra visszaállás a szerepkörös korlátok védelmének elvesztését jelentheti.

Régi kódra történő biztonságos visszaállítás előtt tervezett karbantartásban a meglévő központi visszavonási szolgáltatásokkal új bejelentkezést kell megkövetelni a korábbi munkamenetektől. Az új policy szerint már lejárt, de még nem észlelt rekordot sem szabad a régi, lazább szabállyal újra érvényesnek tekinteni. Ezt a tömeges karbantartási műveletet nem hajtottuk végre a helyi adatbázison.

A kézi próba a valódi Laragon-adatok érintése nélkül indítható:

```powershell
node tests/Browser/run.mjs --manual-timeouts
```

Ez saját ideiglenes SQLite-adatbázist, session-/cache-/view-tárat és app-kulcsot készít. A cím `http://127.0.0.1:8019/login`; ha a port foglalt, ugyanebben a terminálban például `$env:INVENTORY_BROWSER_PORT='8021'` használható az indítás előtt. A próba adminfiókja `warehouse-admin@example.test`, kizárólag ehhez a tesztkörnyezethez tartozó jelszava `browser-test-password`. Csak ebben az izolált tesztrouterben rövidülnek a határok: 3 perc inaktivitás, 8 perc abszolút élettartam, az eredeti 2/5 perces figyelmeztetésekkel. Nincs production tesztvégpont vagy böngészőből állítható lejárat. Ctrl+C vagy a terminálba írt `stop` + Enter leállítja a szervert és eltávolítja az ideiglenes adatokat. A helyi Laragon-cookie és adatbázis külön marad. A próbamód indítását, valódi HTTP-s tesztbejelentkezését, 180/480 másodperces szerverválaszát és szabályos leállítását külön ellenőriztük; ez nem állítás a felhasználó helyi vizuális elfogadásáról.

Kézi ellenőrzés:

1. Jelentkezz be, nyisd meg a Munkamenetek és eszközök lapot, ellenőrizd a rövidített Munkamenet-biztonság kártyát. A valódi alkalmazásban természetesen a 15/30/60 perces, 8/12 órás értékeknek kell látszaniuk.
2. Kezdj el egy űrlapot kitölteni, várj legalább egy percet interakció nélkül. Az inaktivitási figyelmeztetés maradjon meg Esc-re is. A folytatás ne kérjen jelszót, és ne törölje a piszkozatot.
3. Nyiss második fület ugyanebben a böngészőben. A sikeres folytatás után az ottani figyelmeztetés is rendeződjön szerverellenőrzéssel. Más böngészőprofil/inkognitó külön belépését ne hosszabbítsa.
4. Új körben ne folytasd: 3 perc érdemi inaktivitás után új belépés kell, megfelelő üzenettel. Nyitva hagyott tab és háttérállapot-lekérés ne tartsa életben.
5. Az abszolút próbánál rendszeresen dolgozz/folytass. A belépéstől számított 3. perc körül már az abszolút figyelmeztetés is esedékes, korábbi idle esetén összevont módban két számlálóval és megújító folytatással; korábbi vagy azonos abszolút határnál tiszta abszolút módban. Nyugtázás vagy sikeres összevont folytatás után maradjon sáv; 8 perc után aktív használat mellett is új teljes belépés kell.
6. Próbálj hosszabb gépelést, keresést/szűrést, PDF-et, nyitott biztonsági modalt, hálózatmegszakítást és folytatási hibát. Ellenőrizd az állapotellenőrző gombot a modalon belül is; ne legyen automatikus üzleti újraküldés.
7. Próbálj vissza/előre navigációt, háttérbe helyezést, alvásból visszatérést, kijelentkezést a másik fülön és új belépést egy régi nyitott űrlap mellett. Régi oldal kérjen ellenőrzést/frissítést; ne vegye át automatikusan az új belépést.
8. Ellenőrizd a 320/375/768/1024/1280/1440/1920 px szélességet, az alacsony ablakot, a két oldalsávállapotot, billentyűzetet és a tényleges böngészőzoomot. A CSS-alapú nagyítás nem bizonyítja önmagában a valódi zoomot.

Az automatizált próbák nem helyettesítik a felhasználó helyi vizuális és munkafolyamat-elfogadását. Üzleti piszkozatok automatikus/tartós mentése nem része a fejlesztésnek; lejárat vagy explicit új belépés után adatvesztés lehetséges. Ahol a meglévő form-state megbízhatóan ismeri a módosított állapotot, a korai kijelentkezés ezt jelzi. A hálózati bizonytalanságot új belépés utáni állapotellenőrzéssel kell rendezni, nem automatikus POST-ismétléssel.

## Érintett fájlok

Összesen **42 fájl** érintett ebben a fázisban. Ez nem a munkakönyvtár teljes, korábbi fázisokat is tartalmazó Git-változáslistája.

Alkalmazás és konfiguráció (16):

- `config/session_security.php` – új központi szabályok.
- `app/Support/SessionTimeouts.php` – új, közös határidőszámítás/besorolás.
- `app/Services/SessionRegistry.php` – ellenőrzés, aktivitás, projekció, számlálás és egyszeri lejárati naplózás.
- `app/Providers/AppServiceProvider.php` – technikai tárolási élettartam összehangolása.
- `app/Http/Controllers/SessionTimeoutController.php` – saját állapot/aktivitás.
- `app/Http/Middleware/EnsureActiveSession.php` – belépés, függő MFA, kivétel és válaszkiküldés védelme.
- `app/Http/Middleware/BusinessReadContext.php` – üzleti adatot nem adó saját végpontok külön kezelése.
- `bootstrap/app.php` – megbízható megszűnési üzenetek, biztonságos GET-visszatérés, JSON/PDF és bizonytalan eredmény.
- `routes/web.php` – két védett végpont.
- `resources/views/components/modal.blade.php` – automatikus, nem elrejthető figyelmeztetési mód a közös komponensben.
- `resources/views/components/session-timeout.blade.php` – közös magyar figyelmeztetés és sáv.
- `resources/views/layouts/app.blade.php` – integráció.
- `resources/views/profile/sessions.blade.php` – Munkamenet-biztonság kártya.
- `resources/js/app.js` – komponensregisztráció.
- `resources/js/components/session-timeout.js` – kliensállapot, aktivitás, koordináció és időkezelés.
- `resources/js/components/form-state.js` – meglévő módosított állapot jelzése, mezőértékek továbbítása nélkül.

Tesztek és izolált futtatók (22):

- `tests/Feature/SessionTimeoutTest.php`
- `tests/Feature/SessionRegistryTest.php`
- `tests/Feature/ProfileSessionsTest.php`
- `tests/Feature/SessionQueryCountTest.php`
- `tests/Feature/Auth/MfaTest.php`
- `tests/Feature/LogisticsListingTest.php`
- `tests/Feature/MovementListingTest.php`
- `tests/Feature/PartnerArchiveAndDuplicatesTest.php`
- `tests/Feature/ProductAnalysisPdfTest.php`
- `tests/Feature/ReportPdfTest.php`
- `tests/Feature/MovementReturnTest.php`
- `tests/Feature/ReturnQualityTest.php`
- `tests/Feature/ShipmentDispatchTest.php`
- `tests/Feature/ShipmentPlanningTest.php`
- `tests/Feature/TransferIntentWorkflowTest.php`
- `tests/Concurrency/listings.php`
- `tests/Concurrency/sessions.php`
- `tests/Browser/session-timeout-fixture.php`
- `tests/Browser/session-timeout.spec.js`
- `tests/Browser/run.mjs`
- `tests/Browser/router.php`
- `tests/JavaScript/session-timeout.test.mjs`

Dokumentáció (4):

- `docs/9-e-4-3-munkamenet-idokorlatok-es-lejarati-figyelmeztetesek.md`
- `docs/9-e-4-1-munkamenet-architektura-es-visszavonas.md`
- `docs/9-e-4-2-sajat-munkamenetek-es-eszkozok.md`
- `docs/9-e-3-tobbtenyezos-hitelesites.md`

A UUID-koordináció a már meglévő `transfer-intent-submission.js` segédet használja újra; az a fájl nem változott. Nincs új migráció, párhuzamos hitelesítési/foglalási rendszer vagy külső csomag.

## Lezárási eredmények

Az alábbiak a 9/E.4.3 során ténylegesen újrafuttatott csomagok; nem korábbi fázisok átvett eredményei.

| Csomag | Eredmény |
| --- | --- |
| Teljes Laravel, a végleges backenddel | 1853 sikeres, 23708 assertion, 284,65 másodperc |
| Széles érintett Playwright-futás, 19 specifikáció, retry nélkül | 163/163 sikeres, 11,7 perc |
| Az új időkorlát-specifikáció végső teljes futása, HTTP-tartalék/fókusz/forgalom próbákkal | 12/12 sikeres, 43,5 másodperc |
| Izolált MySQL-listanézet/statisztika/PDF regresszió | 570 sikeres, 9612 assertion |
| Új időkorlátok MySQL-en | 23 sikeres, 127 assertion |
| Saját munkamenetlista/újrahitelesítés MySQL-en | 32 sikeres, 236 assertion |
| Új lejárati MySQL-konkurenciacsomag | 16/16 sikeres |
| Teljes meglévő munkamenet-konkurenciacsomag | 38/38 sikeres |
| MFA-konkurenciacsomag | 9/9 sikeres |
| Token-/jelszó-/aktiválási konkurenciacsomag | 9/9 sikeres |
| Jogosultsági konkurencia A/B/C | 13/13, 6/6, 9/9 sikeres |
| Készletmutató-/PDF-pillanatkép-konkurencia | 9/9 sikeres |
| Teljes üzleti MySQL-konkurenciacsomag | 244/244 sikeres |
| JavaScript-egységtesztek | 22/22 sikeres |
| Production build | Sikeres, 2,20 másodperc; `app-BZA32yi4.js` |
| Módosított PHP/JavaScript szintaxis és `git diff --check` | Sikeres |

A széles Playwright-futás még 11 időkorlát-esetet tartalmazott; az utólag hozzáadott forgalmi próba és a végső HTTP-/fókuszjavítás a teljes új specifikáció külön 12-es futásában is sikeres. A 19 specifikációban összesen **164 különböző eset** szerepel, a két fenti futás átfed, ezért a 163 és 12 nem adható egyszerűen össze. A teljes alkalmazás összes Playwright-specifikációja nem futott le; az alkalmazásszintű teljes futás a 9/E.4.5 feladata marad.

A széles specifikációk: `account-security`, `auth-session`, `mfa`, `module-navigation-pdf`, `navigation`, `partner-analysis-pdf`, `pdf-preview-layout`, `pdf-reports`, `product-analysis-pdf`, `profile-layout`, `profile-sessions-ui`, `profile-sessions`, `session-registry`, `session-restoration`, `session-timeout`, `stock-analysis-pdf`, `user-access`, `user-management`, `warehouse-pdf`. A futtató a production buildet használta, nem a helyi Vite/HMR szervert. Trace, videó és képernyőképek készítése nem része az új specifikációnak vagy az átadásnak.

A 16 új MySQL-versenyhelyzet: aktivitás a pontos lejárati határon, egyedi visszavonás, tömeges visszavonás, logout, szerepkörváltozás, fiókinaktiválás, párhuzamos normál aktivitás, párhuzamos kifejezett folytatás, lejárat jelszóellenőrzés közben, üzleti zárolásra váró lejárt írás, PDF-generálás közbeni lejárat, kiküldés előtti lejárat, ID-megújítás a lejárat után, régi session-payload visszaírása, párhuzamos egyszeri lejárati audit és korábban teljes belépés függő MFA-fázisának abszolút lejárata. A készlet és az eredeti hitelesítési időpont is ellenőrzött maradt.

A végső technikai ellenőrzés nem állítja a felhasználó helyi vizuális/manuális elfogadását sikeresnek. Fennmaradó korlát: valódi böngészőzoom és valós eszközalvás kézi próbája, egyes régi/hiányos rekordok szükséges új belépése, hálózati eredménybizonytalanság és az automatikus piszkozatmentés szándékos hiánya. A munkamenetoldalhoz nem készült külön előzetes lekérdezésszám-mérés, csak új mérés; az eredeti három reprezentatív végpont előtt/után mérése azonos fixture-rel történt.

A vizsgált hatókörben nem maradt ismert, reprodukált biztonsági vagy működési hiba. Az új feltételek tesztelése nem írta felül a korábbi üzleti elvárásokat. Az izolált MySQL-adatbázisokat és böngészős runtime-okat a futtatók eltávolították; a saját diagnosztikai naplók, Playwright-kimenetek és újragenerált geometriai JSON-ok takarítása megtörtént. A production build az alkalmazás használatához megmarad. Nincs átadandó képernyőkép vagy ZIP.

Nem történt commit, push, merge vagy ágváltás. A helyi üzleti adatbázison nem futott migráció, seedelés vagy teszt, a `.env` és a helyi Vite/HMR-beállítás nem változott. A felhasználó saját új kézi elfogadása még hátravan. A fejlesztés a 9/E.4.3 határán megállt; a 9/E.4.4 és 9/E.4.5 nem indult el.

## Kiegészítő audit: több fül, folytatás és párhuzamos kérések

A felhasználó külön kérésére újabb célzott ellenőrzés készült a 9/E.4.4 megkezdése előtt. Három reprodukált problémát javítottunk:

1. **Zárolásra váró aktivitásfrissítés.** A korábbi feltételes UPDATE a várakozás előtt kötötte be a `now()` értékét. Emiatt az SQL `expires_at > régi_időpont` feltétele a zárolás után is teljesülhetett, pedig a rekord közben lejárt. Külön MySQL/PDO-folyamatokkal a javítás előtt az eredmény `accepted, revived` lett: a `find()` ismét érvényesnek látta a lejárt belépést. A normál, érdemi `touch()` megújítás most felhasználói megosztott, majd munkamenetsori kizárólagos zárolás alatt friss rekordot olvas; a lejáratot a várakozás után ellenőrzi. Az epoch, binding, fiókállapot és feltételes írás védelme megmarad. A passzív háttérforgalom továbbra sem hosszabbít. A végleges versenytesztek előre commitolt, közeli lejárattal és valós időben tartott zárolással ellenőrzik külön a felhasználói és munkamenetsori várakozást; lejárt belépésből nem lesz újra érvényes rekord.
2. **Későn befejeződő régi hibaválasz.** A hibaág a válasz fejlécénél ellenőrizte a kérésgenerációt, de az aszinkron JSON-dekódolás után már nem. Így egy régi 401/419 hibaválasz lezárhatta az időközben sikeresen folytatott oldalt, vagy hibásan elavultnak jelölhette. A generációellenőrzés most a hibatörzs feldolgozása után is megtörténik. Hiányzó/null hibamessage nem rejti el a tényleges hitelesítési elutasítást; magyar általános megszűnési üzenetet kapunk.
3. **Elvesző másikfül-jelzés saját kérés közben.** A saját folytatás/aktivitás busy-állapotában érkező koordinációs jelzést a korábbi `verify()` eldobta. Elveszett saját válasz esetén így a másik fül már sikeres hosszabbítása nem frissült megfelelően. A jelzések most egyetlen függő ellenőrzéssé állnak össze. A saját kérés lezárulta után legfeljebb egy olvasási állapotlekérés következik; nincs automatikus POST-újraküldés. Elhagyott/megsemmisített komponens és megváltozott kérésgeneráció esetén a késleltetett ellenőrzés sem indulhat újra.

A szerepkörös időkorlátok, az abszolút plafon, az MFA- és visszavonási szabályok nem változtak. Nem készült új végpont, migráció vagy külső függőség. A felhasználói és munkamenetsori zárolási sorrend a meglévő rendet követi. A zárolt pillanatban még érvényes, azonos munkameneten elfogadott aktivitás természetesen továbbra is meghosszabbíthatja a közös inaktivitási határidőt; egy másik, önálló belépését nem.

Érintett fájlok ebben a felülvizsgálatban:

- `app/Services/SessionRegistry.php`
- `resources/js/components/session-timeout.js`
- `tests/Concurrency/sessions.php`
- `tests/JavaScript/session-timeout.test.mjs`
- `tests/Browser/session-timeout.spec.js`
- ez a dokumentum.

A két új böngészős regresszió valódi szerveres aktivitás után enged el régi hibatörzset, illetve két böngészőfüllel és elveszett saját válasszal ellenőrzi a másik fül folytatásának feldolgozását. A JavaScript-próbák az elavult hibaválaszt, a busy alatti összevonást, a null hibaválaszt és a megsemmisítés utáni késői callbacket is lefedik. Az új MySQL-próbák nem SQLite-zárszimulációk: külön folyamatok, külön PDO-kapcsolatok és valós várakozás használatos.

### Friss teljesítménymérés

| Végpont | Előző megvalósítás mérése | Javítás utáni mérés |
| --- | ---: | ---: |
| Profil | 11 | 13 |
| Terméklista | 14 | 16 |
| Vezérlőpult | 29 | 31 |
| Saját munkamenetoldal | 17 | 19 |
| Állapotlekérés | 8 | 8 |
| Kifejezett aktivitás | 9 | 9 |

A két további olvasás az érdemi megújítás friss felhasználói és munkamenetsori zárolt olvasása. Ez szükséges a bizonyított várakozási versenyhelyzet megszüntetéséhez; nem N+1 költség. Az állapotlekérés, az aktivitásjelzések ritkítása és a háttérforgalom hálózati üteme nem változott.

### A felülvizsgálat tényleges teszteredményei

A következő csomagok ebben a kiegészítő auditban ténylegesen újrafutottak. A korábbi 9/E.4.3 táblázat nem helyettesíti ezt az új ellenőrzést.

| Ellenőrzés | Az audit eredménye |
| --- | --- |
| Teljes Laravel-csomag | 1853 sikeres, 23708 assertion, 356,36 másodperc |
| Új időkorlát-specifikáció célzott böngészős futása | 14/14 sikeres, 57,8 másodperc |
| Széles érintett Playwright-csomag, 19 specifikáció, retry nélkül | 166/166 sikeres, 12,8 perc |
| JavaScript-egységtesztek | 26/26 sikeres |
| Izolált MySQL-listanézet/statisztika/PDF regresszió | 570 sikeres, 9612 assertion |
| Időkorlátok MySQL-en | 23 sikeres, 127 assertion |
| Saját munkamenetlista/újrahitelesítés MySQL-en | 32 sikeres, 236 assertion |
| Kibővített lejárati MySQL-konkurenciacsomag | 18/18 sikeres |
| Teljes meglévő munkamenet-konkurenciacsomag | 38/38 sikeres |
| MFA-konkurenciacsomag | 9/9 sikeres |
| Jogosultsági konkurencia A/B/C | 13/13, 6/6, 9/9 sikeres |
| Készletmutató-/PDF-pillanatkép-konkurencia | 9/9 sikeres |
| Teljes üzleti MySQL-konkurenciacsomag | 244/244 sikeres |
| Production build | Sikeres, 2,47 másodperc; `app-Caj4d4oJ.js` |
| PHP-/JavaScript-szintaxis és `git diff --check` | Sikeres |

Az újabb ellenőrzés nem a teljes alkalmazás minden Playwright-specifikációjának futtatása: a 9/E.4.5 teljes integrációs ellenőrzése külön feladat marad. A 9/E.4.4-et nem kezdtük el. A helyi üzleti adatbázison nem futott migráció, seedelés vagy teszt; a `.env`, a Git-ág és a korábbi módosítások megmaradtak. Nem történt commit, push vagy merge.

A széles futás ugyanazt a 19 specifikációt tartalmazta, mint az eredeti lezárás; az időkorlát-specifikáció immár 14 esetes. A 166-os eredmény egyetlen végső teljes érintett futásból származik, a 14-es célzott eredménnyel átfed, ezért nem adhatók össze. A production build, a szintaxisellenőrzés és a diff-ellenőrzés is sikeres. A vizsgált esetekben nem maradt további reprodukált hiba; a korábban felsorolt kézi zoom-/valós eszközalvás-próbák és a 9/E.4.5 teljes alkalmazásszintű böngészős ellenőrzése továbbra is külön feladat.

Az új diagnosztikai naplók és Playwright-kimenetek, valamint az újragenerált geometriai/mérési JSON-ok eltávolításra kerültek. Az izolált MySQL-adatbázisokat és böngészős runtime-okat a futtatók takarították; az alkalmazás production buildje megmarad. Nincs új képernyőkép vagy ZIP.


## 9/E.4.3.1 véglegesítés – átfedő figyelmeztetések és üzenettípusok

A legutóbbi manuális ellenőrzés után a megjelenítés három módot használ: csak idle; két számlálós összevont figyelmeztetés, ha a megújítás érdemben kitolja a hozzáférést; illetve csak abszolút figyelmeztetés megújítógomb nélkül. Azonos határidőnél az abszolút mód az irányadó. Az idle és az összevont modalon kizárólag Kijelentkezés és Munkamenet folytatása választható; az abszolút modalon Kijelentkezés és Vissza a munkához. Az utóbbi csak nyugtáz és törli a korábbi, még el nem küldött aktivitási jelzést. Az explicit megújítás után nincs azonnali abszolút modal-újranyitás; a nyugtázott végső határidőt kompakt számláló mutatja. Új, valóban aktuálissá váló inaktivitási veszély figyelmeztethet ismét.

A hitelesítési események explicit success/info/warning/error típust adnak, közös színekkel és ikonokkal. A lejárati újrabelépés kék, a login-CSRF sárga; a sikeres műveletek zöldek, a hibás hitelesítési adat piros. A szerveres szabályok és a biztonságos login-helyreállítás változatlanok.

Az aktuális állapotgépet, a korábbi és új üzenettípusok teljes listáját, a teszteredményeket és a 17 pontos kézi elfogadást a [stabilizálási dokumentum aktuális működése](9-e-4-3-1-munkamenet-stabilizalas-es-bongeszokompatibilitas.md#aktuális-működés-a-legutóbbi-kézi-ellenőrzés-után) tartalmazza; az irányadó a korábbi kör történeti eredményeihez képest.


Végleges ellenőrzési összefoglaló: Laravel **1871/1871**, 23 799 assertion; JavaScript **38/38**; Firefox **69/69**; WebKit **69/69**. A széles Chromium 25 specifikációja **220/221**, egy `ERR_NO_BUFFER_SPACE` környezeti navigációs megszakítással; az érintett teljes profilspecifikáció ezután önállóan **4/4**, a külön állapot-/login-zárókör **27/27**. Ez nem egyben hibamentes teljes Chromium-futás. MySQL időkorlát **23/23**, saját session **32/32**, lejárati/visszavonási konkurencia **18/18** és **38/38**, MFA és token **9/9–9/9**. Production build, szintaxis és diff-ellenőrzés sikeres. A pontos ismétlések, kezdeti hibák és kézi korlátok a stabilizálási dokumentum végén szerepelnek.


A legutóbbi felületi javítás a munkamenet-biztonsági kártyán a szerver meglévő `effective` határidejét és annak indokát is megjeleníti. A közös `SessionPresentation` az első HTML-hez és a JSON-frissítésekhez is `YYYY.MM.DD. HH:mm` szöveget ad; a kliens nem használ eltérő lokalizált formázót. A tárolt időpontok és konfigurált időzóna változatlanok. A legfrissebb teszteredmények és kézi elfogadás a stabilizálási dokumentum elején szerepelnek; az itt korábban felsorolt 1871-es és egyéb számok az előző kör történeti eredményei.


A legutóbbi felületi javítás automatizált eredményei: teljes Laravel **1882/1882** (23 844 assertion), teljes JavaScript-egységtesztkészlet **41/41**; kilenc teljes érintett Playwright-specifikáció **85/85 Chromium**, **85/85 Firefox** és **85/85 WebKit**, egy workerrel, motoronként sorban, retries=0. A később pontosított profil-tesztsegédek külön célzott ellenőrzése és a korábbi sikertelen/megszakított körök részlete a stabilizálási dokumentum aktuális fejezetében szerepel; ezeket nem tüntetjük fel teljes csomag-újrafutásnak. MySQL időkorlát **23/23**, saját session **32/32**, lejárati/visszavonási konkurencia **18/18** és **38/38**, MFA és token **9/9–9/9**. A build és szintaxisellenőrzés sikeres. A natív zoom, fizikai alkalmazásváltás és a manuális elfogadás a felhasználó ellenőrzésére vár.


A véglegesített belépési tesztsegéd további ellenőrzése külön Chromium **11/11** és Firefox **11/11**; ezeket nem tüntetjük fel újabb teljes 85-ös futásként. A profil-elrendezési segéd külön Chromium-köre **4/4**. A WebKit végleges teljes 85-ös köre már a pontosított segédekkel készült. A `.env`, konfigurációs fájlok, HEAD, ág és staging integritását a kör eleji állapottal összevetettük; nincs új függőség, migráció vagy normál üzleti adatbázismódosítás.
