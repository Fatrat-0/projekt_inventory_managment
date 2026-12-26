# 9/E.3.1 – Profilnavigáció és kétlépcsős hitelesítési felület

> A [9/E.4.2](9-e-4-2-sajat-munkamenetek-es-eszkozok.md) negyedik, **Munkamenetek és eszközök** füllel bővíti a profilt. A közös keret, Továbbiak menü és az eredeti három oldal megmarad. Az alábbi háromfüles leírás a korábbi szakasz történeti állapota.

> A következő vizuális finomítás, az új szélességmérések és regressziós eredmények: [9/E.3.2 – Profiloldalak vizuális véglegesítése](9-e-3-2-profiloldalak-vizualis-velegesitese.md). Az itt szereplő korábbi tesztszámok történeti eredmények.

Dátum: 2026. december 18. Ág: `feature/adatvedelmi-es-biztonsagi-velegesites`. A 9/E.3 utóellenőrzésének 1744 előtti alapja 1736 Laravel-teszt és 188 érintett Playwright-eset volt; a feladatleírásban szereplő 1731/186 az ezt megelőző történeti eredmény.

## Kiindulás és cél

A személyes adatok, a jelszó és az MFA egyetlen hosszú profiloldalon szerepeltek. A beállítás helyesen működött, de a kézi kulcs alapból látszott, a kódlista szövegmezőnek tűnt, a hitelesítési módot pedig jelölőnégyzet választotta. A cél az önálló, áttekinthető aloldalak és a követhető biztonsági folyamat kialakítása volt, az üzleti és hitelesítési szabályok megtartásával.

A meglévő, 221 tételes munkafát megőriztük. A helyi üzleti adatbázison nem futott migráció, seeder, törlés vagy adatmódosítás. A felhasználó meglévő hitelesítője érintetlen maradt. Nincs commit, push, merge vagy ágváltás; a `.env`, `APP_KEY` és Mailpit nem változott.

## Profilstruktúra és útvonalak

| Nézet | Útvonal | Útvonalnév |
|---|---|---|
| Személyes adatok | `/profile` | `profile.edit` |
| Jelszó módosítása | `/profile/jelszo` | `profile.password` |
| Kétlépcsős hitelesítés | `/profile/ketlepcsos-hitelesites` | `profile.security` |

A régi `/profile` és `profile.edit` megmaradt, a fiókmenü Profil hivatkozása erre vezet. Mindhárom nézet önálló GET-oldal, közvetlen címmel, megfelelő lapcímmel és egy H1 címmel. Nincs kliensoldali álfül vagy görgetési hivatkozás. A lapcím a saját nézet nevét mutatja; nincs önmagára mutató „vissza a profilhoz” szülőhivatkozás.

A személyesadat-űrlap, e-mail-igazolási jelzések, függő e-mail-csere és visszavonása a Személyes adatok oldalon maradtak. A jelszóoldal a változatlan `update-password-form`, `passwordField` és `formState` komponenseket használja. Megmaradt a megjelenítés/elrejtés, a helyi tiltólista, a dinamikus követelmény, az erősségmérő, a megerősítés és a szerveroldali policy.

A sikeres és hibás saját jelszócsere a jelszóaloldalra tér vissza. A kötelező első jelszócsere külön útvonalon marad. A személyes adat validációs hibája a személyes oldalra kerül. Az MFA-műveletek elkülönített `mfaCodes`, `mfaDisable` és `mfaAdmin` hibazsákokat használnak. A jelszó és a faktor soha nem kerül szerveroldali mező-visszatöltésbe.

## Közös felső navigáció

A `profile-layout` a meglévő `module-navigation` és `topbar-action` komponenseket használja. A menüpontok közös forrása `AppNavigation::PROFILE_TABS`. Ugyanez a címkészlet szolgálja a lapcímeket. Az eredeti felső sáv, gyorskereső, feladatjelző és fiókmenü megmaradt.

Keskeny ablakban a meglévő Továbbiak/kompakt menü veszi át a hivatkozásokat; az aktív nézet ott is azonosítható. A közös navigáció algoritmusa nem kapott profilra írt másolatot. A későbbi 9/E.4 és 9/E.6 új, valóban megvalósított aloldalai ide bővíthetők, de most nincs hozzájuk üres fül vagy útvonal.

## MFA-kezelőfelület

Inaktív állapotban semleges jelvény, rövid ismertető, alkalmazáspéldák és bekapcsolási művelet látszik. Aktív állapotban négy kártya jelenik meg:

1. Állapot, beállítási időpont, hitelesítési mód és esetleges kötelező policy.
2. Hitelesítő alkalmazás cseréje és elveszett készülék esetére szóló tájékoztatás.
3. Az aktuális MFA-verzió fel nem használt helyreállítási kódjainak száma.
4. Veszélyes műveletek, illetve a kötelező policy miatti kikapcsolási tilalom.

Három vagy kevesebb kódnál figyelmeztetés, nullánál külön hangsúlyos tájékoztatás jelenik meg. Ez nem új biztonsági korlátozás. A számláló nem adja vissza a kódok értékeit. A beállítás folyamatban jelzést a szerveroldalon érvényes enrollment adja; hitelesítőcserénél az Aktív jelzés is megmarad. A rendszer nem állítja, hogy ismeri a telefon vagy a hitelesítő alkalmazás típusát.

## Megerősítő ablakok és protokoll

A meglévő `x-modal` opcionális natív `dialog` változatot kapott. Az eredeti, nem natív változat alapértelmezése és működése megmaradt. Ugyanezt a változatot használja a kódújragenerálás, a kikapcsolás és az adminisztrátori helyreállítás. A böngésző biztosítja a modalitást és a fókuszcsapdát; bezáráskor a megnyitó gomb kapja vissza a fókuszt.

A `securityDialog` a meglévő POST-végpontokra küldi az űrlapot. A kontrollerek az AJAX-kérésre JSON-t is tudnak válaszolni: sikeres regeneráláskor kizárólag az aktuális válaszban adják át az új kódokat, kikapcsolás/helyreállítás után biztonságos belső célcímre irányítanak. A hagyományos HTML POST-válaszok is megmaradtak. Ez felületi válaszformátum-bővítés, nem új hitelesítési vagy kódkezelési szolgáltatás.

A kódok csak az aktív oldal memóriájában/DOM-jában élnek, nem kerülnek flashbe, sessionbe, localStorage-ba vagy sessionStorage-ba. A JSON-válasz is `private, no-store` és `no-referrer` védelmet kap. A kódos modal bezárása friss GET-oldalra tölti vissza az állapotot és a számlálót.

A beküldés idejére a művelet zárolt, a modal várakozást jelez. Húsz másodperc után a kliens megszakítja a várakozást és bizonytalan kimenetelt jelez. Ez nem vonja vissza a szerveren esetleg már végrehajtott műveletet. Ilyenkor nincs automatikus újrabeküldés, a felület az állapot ellenőrzését kéri. Késői válasz nem töltheti vissza a titkokat egy elhagyott vagy visszaállított lapra.

Validációkor a megfelelő ablak marad nyitva. Bezáráskor a jelszó, a faktor, a módválasztás és a tudomásulvétel törlődik. A megjelenített, tehát szövegtípusra váltott jelszó is törlődik, és visszavált rejtett módba. A biztonsági ellenőrzéseket a modal nem kerüli meg.

Az adminisztrátori ablakban változatlanul szükséges az indok, a külön igazolt személyazonosság, a megerősítés és a friss saját hitelesítés. A célfiók kulcsa, QR-kódja, jelszava vagy helyreállítási kódjai nem jelennek meg.

## Háromlépéses beállítás és bejelentkezés

A lépések nem kattintható ugrópontok: Azonosítás → Hitelesítő párosítása → Kódok mentése. A kijelzett lépést a tényleges szerveroldali válasz határozza meg. A hitelesítőcsere az első lépésben továbbra is friss második tényezőt kér.

A QR-kód helyben készül, középre rendezve. A kézi kulcs a „Nem tudod beolvasni a QR-kódot?” részben, csak olvasható mezőben jelenik meg. A másolás a meglévő `copyPassword` biztonságos másolási megoldását használja, semleges visszajelzéssel és a helyi HTTP-hez szükséges tartalékkal. Megmaradt az SHA-1 / 6 számjegy / 30 másodperc beállítás. Az összecsukás vizuális védelem; a kulcs a beállítóválasz része marad.

A kódok nem szerkeszthető, monospace listába kerülnek. A lista a tényleges rendelkezésre álló hely szerint egy- vagy kétoszlopos; a kódok egészben olvashatók. Másolás és külön kezdeményezett szövegfájl-mentés elérhető. Nincs automatikus letöltés. A befejező gomb az új biztonsági aloldalra vezet; nem állítjuk, hogy a tényleges mentést ellenőrizni tudjuk.

A bejelentkezési felületen külön hitelesítőalkalmazás- és helyreállításikód-nézet van, más felirattal és mezővel. A módváltás mindkét korábbi mezőt törli és az új mezőre helyezi a fókuszt. Nem indít új challenge-et, nem hosszabbít lejáratot és nem nulláz kéréskorlátot. A két kódtípust ugyanaz a komponens kínálja a megerősítő ablakokban is.

A hatjegyű mező egyetlen szövegmező, numerikus mobilbillentyűzettel és `one-time-code` kitöltési jelzéssel. Megőrzi a kezdő nullát, engedi a beillesztést, nincs automatikus beküldés és észrevétlen csonkolás. A hosszabb érték javítható marad, de nem érvényes. A helyreállítási kód külön, a tényleges formátumához tartozó mezőt használ.

## Lejárat és bizalmas adatok

A visszaszámláló a válasz szerveroldali lejáratából és szerveridejéből indul, majd az eltelt időt méri; nem a munkaállomás falióráját tekinti hitelesnek. Újratöltéskor ugyanaz a szerveroldali határidő érvényes. A hátralévő másodpercek nem kerülnek folyamatos képernyőolvasós bejelentésbe. Lejáratkor érthető üzenet és biztonságos újrakezdés jelenik meg; a backend továbbra is önállóan elutasítja a lejárt folyamatot.

Az ötperces folyamat és a hitelesítőben változó kód érvényessége két külön dolog. Az időzítő nem hosszabbít, nem aktivál és nem módosít hitelesítőt.

A `pagehide` törli a QR-t, a kézi kulcsot, a kódokat és a faktorbevitelt. Visszaállított cache-oldalon külön tájékoztatás jelzi a bizalmas tartalom törlését. Az egyszeri kódok nem kérhetők vissza a profil GET-oldaláról. A tudatosan készített saját fájl és a rendszer vágólaptörténete továbbra is a felhasználó védett tárolásának kérdése.

## Megtartott biztonsági invariánsok

Nem változott a TOTP-algoritmus, a titkosított tárolás, a kódok száma, az érvényesség, a rate limit, a policy vagy a tranzakciós zárolási sorrend. A kód egyszer használható, a végleges session csak commit és friss fiókellenőrzés után jön létre. A csere megszakítása megtartja a régi hitelesítőt; a sikeres csere és újragenerálás visszavonja a megfelelő régi adatokat/munkameneteket.

Az új profilutak nem kapnak middleware-kivételt. Az auth-, aktívsession-, jelszó-, e-mail-, MFA- és jogosultsági kapuk változatlanok. A kötelező policy szerveroldali kikapcsolási tilalma megmaradt. A helyi kötelező policy-t nem kapcsoltuk be. Új migráció és függőség nem készült; a korábbi Composer/npm auditjelzések nem tekinthetők rendezettnek.

## Tesztek és vizuális ellenőrzés

A `ProfileNavigationTest` a három nézet saját tartalmát, lapcímét/navigációját, cache-védelmét és a vendég-, részleges MFA-, kötelező jelszó-, e-mail- és MFA-kapukat ellenőrzi. Az MFA feature-tesztek a JSON-választ, az elkülönített modalhibákat, a titkok flashből kizárását és a kódszámlálót is ellenőrzik. A korábbi integritási tesztek megmaradtak.

A kibővített MFA Playwright-spec valódi aloldalakat és böngészőtörténetet, hét szélességet mindkét oldalsávállással, modal/fókusz/mezőtörlés működést, hálózati hibát, kezdő nullát, módváltást, kéréskorlátot, lejáratot, teljes hitelesítőcserét, kódmásolást és tényleges letöltést ellenőriz. A képkészítés csak külön opt-in tesztjelzővel érhető el; normál tesztfutás nem készít képeket.

A böngészős környezet alapból kérésenként új array cache-t használt. A kéréskorlát több kérésen átívelő tesztjéhez csak ebben az izolált próbában file cache kapcsolható be. A valódi környezet cache-beállítása nem változott. A fixture a futtató által létrehozott átmeneti SQLite-adatbázist ellenőrzi és más adatbázison megtagadja a működést.

A 17 vizuális állapot: személyes adatok; jelszó; inaktív/aktív MFA; azonosítás; QR-párosítás; kézi kulcs; kódmentés; újragenerálás; kikapcsolás; mobil profil; mobil menü; mobil modal; modalhiba; hitelesítőkódos és helyreállítási belépés; kötelező beállítás. Mindegyiknél 1920, 1440, 1280, 1024, 768, 390 és 320 px szélességen futott geometriai ellenőrzés. A képek asztali és 320 px-es nézeteket mutattak; a végső képeken a bizalmas adatok takarva voltak.

A vizuális áttekintés alapján nőtt a kódok betűmérete, a lista rendelkezésre álló helyhez igazodó oszlopszámot kapott, és a mobilmodal margója/paddingje csökkent. Javult a módváltás utáni fókusz, a láthatóvá tett jelszó törlése és a visszaállított oldal titokmentes tájékoztatása. A fejlécből eltűnt az önmagára mutató szülőhivatkozás.

Az első célzott böngészős futás 9/10 volt: egy valós módváltási fókuszhiba miatt. A következő 15/17 két tesztfuttatási problémát mutatott: a fent említett array cache-t és egy még folyamatban lévő visszanavigálás túl korai olvasását. A célzott következő futás 18/18 lett. Az első teljes Laravel-futás 1742 tesztből két korábbi, egyoldalas profilra írt elvárás miatt hibázott. A következő hosszú futás alatt bevezetett menü-konstans a már betöltött PHP-osztály és az új sablon keveredését okozta egy tesztben; ezt friss folyamatban, befagyasztott forrásokkal újrafuttattuk. Ezeket a futásokat nem minősítjük hibátlan teljes futásnak.

| Ellenőrzés | Eredmény |
|---|---|
| Teljes Laravel, friss folyamatban, befagyasztott forrásokkal | **1744 sikeres teszt, 22 938 assertion**, 4:12.154 |
| Érintett Playwright + PDF/munkalap, 25 spec | **196/196 sikeres**, 9,8 perc, egybefüggően, retry és trace nélkül |
| A végső frontendbuild után külön teljes MFA/profil Playwright-spec | **18/18 sikeres**, 1,7 perc; nem hozzáadandó az előző sorhoz |
| Izolált vizuális/geometry próba | **1/1**, 17 állapot × 7 szélesség, 17 kitakart ideiglenes kép |
| Célzott MFA + profil + jelszó Laravel | **67 teszt / 442 assertion** |
| Friss navigáció / profil / UserAccess / FormUx célzott csomag | **49 teszt / 464 assertion** |
| JavaScript-unitok | **13/13 sikeres** |
| MySQL MFA-konkurencia | **9/9 sikeres** |
| MySQL token/helyreállítási konkurencia | **9/9 sikeres** |
| MySQL A – írási jogosultságok | **13/13 sikeres**, kontrollesettel együtt |
| MySQL B – olvasási pillanatképek | **6/6 sikeres** |
| MySQL C – vezetői/katalógus pillanatképek | **9/9 sikeres** |
| MySQL készletmutató/PDF-pillanatképek | **9/9 sikeres** |
| MySQL listanézeti regresszió | **570 teszt / 9606 assertion**, sikeres |
| Production build | **sikeres**, 2,40 másodperc |
| PHP-szintaxis és `git diff --check` | **sikeres** |

A széles böngészős csomag után a modal fókusz-visszaállításának és megszűnéskori kérésmegszakításának kis javítása új buildet kapott. Ezzel az összes érintett MFA/profil-esetet újrafuttattuk; az utolsó két böngészős sort nem állítjuk ugyanannak a buildnek a teljes alkalmazásszintű futásaként. A 196-os futás a teljes érintett 25 specifikáció, nem az alkalmazás összes Playwright-tesztje; az alkalmazásszintű végső futás továbbra is 9/E.9.

A végső profilteszt 1280 és 320 px szélességen 20 px-es gyökérbetűmérettel is ellenőrzi a túlcsordulást és a modulmenü/jobb oldali vezérlők szétválasztását. Ez nagyított szöveges próba, nem a böngésző natív zoomkezelőjének vagy valódi képernyőolvasó szoftverének automatizált tesztje. A Windows böngészőfelületét csak megfigyeltük; a helyi üzleti oldalon nem végeztünk műveletet.

Az általános 244-es üzleti MySQL-csomagot ebben a szakaszban nem futtattuk újra: nem változott közös session-, actor-, tranzakciós vagy hozzáférés-ellenőrzési algoritmus. A kötelező hét izolált részcsomag mind nulla exitkóddal végzett és eltávolította saját adatbázisát. A keretrendszer tesztkörnyezetének Windows-fájlolvasási korlátai miatt a PHP/böngészős futtatók megfelelő helyi futtatási jogosultsággal dolgoztak, ugyanazon izolációs védelmek mellett.

A vizuális próba titkot is mutató képeit az automatikus jóváhagyás elutasította. A végső képek a QR-t, kulcsot, kódértékeket és jelszómezőket kitakarják; ez az elrendezési és geometriai ellenőrzést nem akadályozza. A megvizsgált ideiglenes képeket, hibás futási könyvtárakat, tesztletöltéseket és nyers mérési fájlokat eltávolítottuk. Nincs végleges képcsomag, ZIP vagy valódi fióktitkot tartalmazó átadandó állomány.

Az automatizált technikai ellenőrzések alapján a 9/E.3.1 lezárható. Ez nem élesüzemi tanúsítás. A helyi kézi próba és a már dokumentált üzemeltetési/audit-korlátok megmaradnak; 9/E.4 ezek ismeretében megkezdhető.

## Érintett fájlok

Alkalmazás:

- `app/Http/Controllers/ProfileController.php`, `app/Http/Controllers/Auth/PasswordController.php`, `app/Http/Controllers/Auth/MfaController.php`.
- `app/Http/Requests/ProfileUpdateRequest.php`.
- `app/Support/AppNavigation.php`, `app/Support/AccountState.php`, `app/Support/MfaState.php`.
- `app/Models/UserAccessEvent.php`, `app/Notifications/MfaChanged.php`, `app/Services/Mfa.php` – felhasználói szövegezés; az eseményazonosítók és algoritmusok megmaradtak.
- `app/Http/Middleware/EnsureActiveSession.php`, `app/Http/Middleware/RequireRecentAccountPassword.php`, `app/Providers/AppServiceProvider.php` – felhasználói szövegezés.
- `bootstrap/app.php` – lejárt MFA-HTML-POST célja/szövege; nincs újrajátszás.
- `routes/web.php`.
- `resources/views/profile/edit.blade.php`, `profile/password.blade.php`, `profile/security.blade.php`, `profile/partials/mfa.blade.php`.
- `resources/views/components/profile-layout.blade.php`, `modal.blade.php`, `mfa-credentials.blade.php`, `mfa-code-input.blade.php`, `mfa-code-mode.blade.php`, `mfa-code-list.blade.php`, `mfa-steps.blade.php`, `mfa-countdown.blade.php`, `icon.blade.php`.
- `resources/views/auth/mfa-setup.blade.php`, `mfa-challenge.blade.php`, `mfa-codes.blade.php`; `resources/views/users/show.blade.php`; `resources/views/layouts/guest.blade.php`.
- `resources/js/app.js`, `resources/js/components/mfa-ui.js`, `mfa-sensitive-page.js`.

Tesztek:

- `tests/Feature/ProfileNavigationTest.php`, `tests/Feature/AppNavigationTest.php`, `tests/Feature/FormUxTest.php`, `tests/Feature/Auth/MfaTest.php`, `tests/Feature/Auth/PasswordUpdateTest.php`.
- `tests/Browser/mfa.spec.js`, `mfa-fixture.php`, `router.php`, `password-layout.spec.js`, `form-dialog-ux.spec.js`, `account-security.spec.js`.
- `tests/JavaScript/mfa-ui.test.mjs`.

Dokumentáció: ez a fájl, `docs/9-e-3-tobbtenyezos-hitelesites.md`, `docs/9-e-2-3-jelszopolicy-es-fiokbiztonsagi-ux.md`, `docs/navigacio.md` és `docs/pdf-elonezet-es-modulnavigacio.md` kapcsolódó hivatkozásai. A tesztlogok és ideiglenes buildfájlok figyelmen kívül hagyott futási adatok, nem szállítandó forrásfájlok.

## Helyi kézi próba és korlátok

1. Töltsd újra a friss buildet, majd a fiókmenüből nyisd meg a Profilt. Próbáld ki a három felső fület, a közvetlen címeket, a Vissza/Előre gombot és a keskeny Továbbiak menüt.
2. A személyes adatok/e-mail módosítása a meglévő megerősítést használja. A jelszó saját aloldalán ellenőrizhetők a követelmények és a mezők. Éles saját adat módosítása nem szükséges a puszta felületi ellenőrzéshez.
3. A jelenleg már beállított saját hitelesítőd továbbra is használható. A kártyán az Aktív állapot és a megmaradt kódok száma látszik, a régi kulcs/kódérték nem kérhető vissza.
4. Nyisd meg és szakítsd meg a megerősítő ablakokat; Tab/Shift+Tab/Esc használattal ellenőrizd a fókuszt. A gombok valódi, hozzáférést visszavonó műveletek: saját fiókon csak akkor véglegesítsd őket, ha tényleg ez a célod.
5. Saját ellenőrzött tesztfiókon próbálható a háromlépéses beállítás/csere, a valódi telefonos QR-beolvasás és az elkülönített kódmentés. A hitelesítő és a kódok hiánya továbbra is ellenőrzött helyreállítást igényel.
6. A saját böngésző natív nagyítását és a használt képernyőolvasó tényleges bemondását külön kézi ellenőrzésként is érdemes kipróbálni. Az automatikus geometriateszt és ARIA-ellenőrzés nem helyettesít minden operációsrendszer-/böngészőkombinációt vagy segítő technológiát.

A modalok és módváltások JavaScriptet használnak. A biztonságot továbbra is a szerveroldali POST-ellenőrzés garantálja; a natív dialog modern böngészőt igényel. A külső hálózati hiba után bizonytalan eredményt nem állítjuk automatikusan sikertelennek vagy sikeresnek. A fájl valódi elmentését nem tudjuk bizonyítani. A korábbi függőségi auditok és az éles üzemeltetés HTTPS/óra/mentési előfeltételei változatlanul külön feladatok.

A 9/E.4 számára az önálló profilútvonalak, közös lapkeret és bővíthető menükészlet készen áll. Munkamenet- vagy eszköznyilvántartás, megbízható eszköz, passkey és biztonsági előzményoldal ebben a szakaszban nem készült.
