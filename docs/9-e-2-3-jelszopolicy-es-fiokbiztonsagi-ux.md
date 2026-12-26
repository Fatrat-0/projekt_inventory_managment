# 9/E.2.3 – Jelszópolicy és fiókbiztonsági UX

> A jelszóoldal kétoszlopos kerete és a közös policyből táplálkozó statikus útmutató: [9/E.3.2](9-e-3-2-profiloldalak-vizualis-velegesitese.md). A dinamikus mezővalidáció és a jelszópolicy változatlan maradt.

> 2026.12.18.: a profil saját jelszóűrlapja a `/profile/jelszo` aloldalra került. A mező-, erősségmérő- és policy-működés megmaradt. Az új profilnavigáció és a kapcsolódó regressziók: [9/E.3.1](9-e-3-1-profilnavigacio-es-mfa-ux.md).

Dátum: 2026.12.16. Ág: feature/adatvedelmi-es-biztonsagi-velegesites. Kiinduló HEAD: a005f43820ff3556c0cd788ce1db8ccfb4e5532f. A korábbi E.1–E.2.2 munkafát megőriztük; nincs commit, push, merge vagy ágváltás.

## Kiinduló észrevétel: adminisztrátori ideiglenes jelszó

A módosítás előtti, tényleges POST /users útvonalat hívó PasswordPolicyTest bizonyította: a rövid ideiglenes jelszó mezőhibát kapott, nem készült felhasználó, és a jelszó nem került old inputba. A második előzetes teszt igazolta, hogy link módban a beküldött rövid jelszót figyelmen kívül hagyta a szerver, a fiók pedig aktiválásra váró maradt. Eredmény: 2 teszt / 10 assertion sikeres. A korábbi UserController Password::defaults minimuma tehát működött; nem bizonyult megkerülhetőnek. Az űrlap már mutatott minimumtájékoztatást, de az előzetes visszajelzéseket, a maximumot és az összes útvonal közös kezelését tovább kellett egységesíteni.

## Végleges közös policy

A PasswordPolicy a határértékek egyetlen forrása. A PasswordValue szerveroldali szabály a teljes jelszót ellenőrzi. Az új jelszó minimuma 15, maximuma 1024 Unicode-kódpont. Nincs kötelező nagy-/kisbetű, szám vagy speciális karakter; ékezet, Unicode, szóköz, beillesztés és jelszókezelő engedélyezett. Nincs önkényes erősségpontszám vagy indok nélküli időszakos csere. A helyi gyengejelszó-ellenőrzés minden új, kézzel választott jelszóra érvényes.

A rules() új jelszóhoz, az existingRules() meglévő jelszó ellenőrzéséhez használható. Utóbbi nem követel minimumot és nem kér tiltólistás megfelelést. A hibás típus, érvénytelen UTF-8 és túl hosszú bemenet még a költséges hashvizsgálat előtt megáll; a bail miatt további hashfeltétel sem fut le. A hibaüzenetek magyar nyelvűek.

Útvonalak:

| Művelet | Közös ellenőrzés |
|---|---|
| Adminisztrátori ideiglenes jelszó | UserController → PasswordPolicy; UserAccess::create közvetlen hívásnál is ellenőriz |
| E-mailes kiadás | A jelszómezők inaktívak, a szerver kizárja őket; nem ismert, CSPRNG-alapú belső kezdőérték készül, a választott jelszót később ellenőrzi |
| Első kötelező és saját profilbeli jelszócsere | PasswordController → közös szabály; a friss aktor zárolása és a jelenlegi jelszó ismételt ellenőrzése megmarad |
| Aktiválás és forced_password | AccountActionController és a tranzakciós AccountActions::redeem is közös szabályt használ |
| Normál brokerreset | NewPasswordController → közös szabály; a token- és verziókötés megmarad |
| Bootstrap CLI | inventory:create-admin → közös szabály és rejtett, nem trimelő kérdés |
| Login, friss megerősítés, force-modal és e-mail-csere megerősítése | Csak meglévő jelszó ellenőrzése; nincs új-jelszó minimum vagy tiltólista |

A fiktív factory-, seeder- és konkurenciafixture-ök nem éles jelszókiadási felületek, közvetlen modell-/hashhasználatuk elkülönítve megmarad. Seedert vagy helyi adatbázis-módosítást nem futtattunk.

Minden választott új jelszó explicit Argon2id hashként kerül a modellbe. Ez azt az esetet is kezeli, amikor a választott plaintext véletlenül egy érvényes hash alakját ölti: a modell hashed castja nem tekintheti azt már feldolgozott értéknek. A jelszó teljes tartalmára ekkor is új hash készül. Az éles Argon-paraméterek változatlanok: 65536 KiB, time=3, threads=1.

## Unicode, szóköz és kompatibilitás

A szerver mb_strlen(..., UTF-8), a kliens Array.from(value).length alapján számol, nem UTF-8 bájtok vagy UTF-16 kódegységek alapján. Az érvényes Unicode ékezetes, kombináló és astral karakterekre ugyanazt a kódpontmodellt használja; ez nem graféma-/láthatóbetű-szám. Nincs HTML minlength/maxlength korlát, amely UTF-16 szerint hibásan csonkíthatna vagy tilthatna.

A password/current_password/password_confirmation mezők a Laravel TrimStrings kivételei maradnak. A választott titkot nem trimeljük és nem NFC-normalizáljuk a tárolás vagy login előtt. A HTTP-teszt a kezdő/záró szóközök tényleges hashbeli megőrzését és az eltérő NFC/NFD titkok különbözőségét is ellenőrzi.

A CLI-nél egy külön auditált eltérés volt: a Laravel secret() által készített Symfony Question alapból trimmable. A közös secretQuestion most setTrimmable(false), rejtett bekérés és tiltott látható fallback beállítást használ. A parancs így sem vágja le a szélső szóközöket; teszt védi a konfigurációt és a továbbadott választ. A valódi interaktív terminál rejtett bevitelének működése a telepített konzol támogatásától is függ.

A NIST NFC-ajánlását nem vezettük be hallgatólagosan meglévő credentialökre: ehhez verziózott feldolgozási stratégia és kompatibilitási átállás kellene. NFC és Unicode case-fold kizárólag a helyi tiltólista összehasonlítási másolatán fut; a hashbe az eredeti titok kerül. A Normalizer meglévő intl/Symfony-polyfill támogatás, nem új csomag.

A korábbi rövidebb jelszóval továbbra is be lehet lépni, akkor is, ha az ma már új jelszóként tiltott lenne. A bcrypt ellenőrzés megmarad. A 72 bájtnál nem hosszabb, hitelesített régi bcrypt jelszó a szokásos úton Argon2id-re frissül. A 72 bájtnál hosszabb jelölt régi bcrypt-hashnél nem frissül automatikusan: a bcrypt nem igazolhatja a suffixet, ezért annak automatikus teljes jelszóként tárolása észrevétlen kompatibilitás-változás lenne. Az InventoryUserProvider csak ezt az örökölt esetet hagyja változatlanul; a teljes új jelszót kifejezett jelszóváltás rögzíti. A régi bcrypt korlátját ez nem szünteti meg; dokumentált örökölt korlát marad, tömeges kizárás nélkül.

## Helyi tiltólista: forrás, licenc és lefedettség

Forrás: [SecLists – xato-net-10-million-passwords-100000.txt](https://github.com/danielmiessler/SecLists/blob/c205c36a445bff37f8e58a9ec829105cd4975c58/Passwords/Common-Credentials/xato-net-10-million-passwords-100000.txt).

Rögzített commit: c205c36a445bff37f8e58a9ec829105cd4975c58. A repository [MIT licence](https://github.com/danielmiessler/SecLists/blob/c205c36a445bff37f8e58a9ec829105cd4975c58/LICENSE) helyben is szerepel a resources/security/SecLists-LICENSE.txt fájlban. A beszerzés HTTPS-en történt, kizárólag a nyilvános forrás és licenc letöltésével. Felhasználói jelszó nem ment külső szolgáltatáshoz.

A 100000 sorból a policy 15..1024 kódpontos tartományában 70 különálló teljes érték marad. Ezek NFC/case-fold összehasonlítási lenyomatai, nem nyers jelszavak kerülnek a 4550 bájtos helyi common-passwords.sha256 fájlba. A rövid elemeket a minimum eleve kizárja; a teljes százezres állomány nem töltődik be futáskor.

- Forrás SHA-256: 1472aafa2561df5e3293aee252aee3ca660c12b399a283cf808bb01b39be388b.
- Származtatott artifact SHA-256: c6588765ed9e4d42b1bed74006e06a5e00fb371b39b9068b65df6bed782aacf5.
- A manifest tartalmazza a forrást, pinelt verziót, elemszámot, licenc- és tartalmi ellenőrzőösszegeket.

Ez gyakori jelszavak korlátozott helyi részhalmaza. Az egyes sorokhoz nem áll rendelkezésre hiteles, külön breach-attribúció; nem állítjuk, hogy minden elem bizonyítottan kompromittált, vagy hogy a lista minden kiszivárgott jelszót felismer. HIBP-integráció és teljes kompromittáltjelszó-lefedettség nem készült.

Kiegészítő szűk szabályok kizárólag a teljes értékre:

- 1–3 kódpontos motívum teljes ismétlése;
- ismert egyszerű ciklikus növekvő/csökkenő számsorok, ábécé- és billentyűsorok teljes mintája;
- a dokumentált alkalmazás-/alapértelmezett névtövek egyszerű, legfeljebb tíz számjegyes toldalékkal és legfeljebb két végső !?. jellel. Tövek: készletkezelő, keszletkezelo, inventory(-app), inventoryapp, password, jelszó/jelszo, admin/administrator, rendszergazda, changeme, default, welcome, letmein, qwerty.

Nem tiltjuk egy szó részleges előfordulását egy hosszú, megfelelő jelmondatban. Ezek nem karakterösszetételi előírások. A mezőhiba túl gyakori vagy ismerten gyenge jelszóról beszél, nem állít konkrét kompromittálódást.

A PasswordBlocklist lusta, folyamaton/kérésen belül újrahasznált halmazt készít; nincs jelszójelölteket tároló cache, napló vagy adatbázis. A jelölt lenyomata csak a pillanatnyi teljesérték-keresésben él. A fájl hiánya/olvashatatlansága és az első betöltéskor sérült hash új jelszónál biztonságos magyar mezőhibát okoz, a régi login működését nem tiltja. A readiness művelet újra betölti és ellenőrzi az állományt. Tartós worker/deploy esetén újraindítás és readiness ellenőrzés szükséges, nem szabad korábbi memóriabeli listára hagyatkozni.

Ellenőrzés: `php artisan inventory:password-policy-check` (csak olvasó). A tool `python tools/update-password-blocklist.py` a helyi lenyomatot és licencet ellenőrzi; `--download` ugyanazt a pinelt forrást reprodukálja, és eltéréskor nem írja felül az állományt. Verziófrissítéshez külön forrás-/licencfelülvizsgálat, manifest-, kódba rögzített digest-, artifact- és dokumentációfrissítés, majd regresszió szükséges. Nincs automatikus runtime-letöltés. A repository meglévő globális eol=lf szabálya biztosítja a bájtalapú ellenőrzéshez szükséges sorvégeket.

## Közös jelszómező és generálás

A password-input Blade és password-field Alpine komponens a loginon, megerősítésen, ideiglenes jelszónál, első cserénél, aktiválásnál, normál/biztonsági resetnél, profilban, force-modalban és e-mail-cserénél használatos. A mező-ID-k, label-kapcsolatok, autocomplete, named error bagek és leíró hivatkozások megmaradtak. A gomb típusa button, billentyűzettel vezérelhető, az állapot és megnevezés hozzáférhető, a fókusz a mezőbe tér vissza. A láthatóság kezdetben rejtett és nem tartós preferencia.

Új jelszónál a közös PHP-konfigurációból jön a minimum/maximum. Szöveg és ikon jelzi a hossz és megerősítés állapotát; üresen semleges a stílus. A kliens nem állít tiltólistás megfelelést vagy önkényes erősségpontszámot. A beillesztés, input/change/fókusz és oldalletöltési frissítés támogatott; a jelszókezelők normál autocomplete folyamata megmarad. Meglévő jelszó mezőjén nincs új-jelszó követelménylista.

E-mailes aktiválás az ajánlott alapértelmezés, ha van megfelelő levelező. Itt a jelszómezők rejtettek/inaktívak, a szerver az injektált értékeket is kizárja. Az alternatív ideiglenes jelszó mód kötelező első cserét és fennmaradó e-mail-hitelesítést jelent.

A 24 karakteres generálás Web Crypto getRandomValues-t és rejection samplinget használ. Nincs Math.random és nincs indokolatlan modulo-torzítás. Az ASCII-készletből néhány könnyen összetéveszthető jel kimarad. A két mező kitöltődik, szerkeszthető marad, és a szerver a generált titokra is ellenőrzi a policyt. A kiadási mód váltása és a visszaállított oldal törli a feleslegessé vált jelszóértékeket és láthatósági állapotot.

Másolás csak külön felhasználói kattintásra történik. Secure contextben Clipboard API, hiány/tiltás esetén helyi, azonnal eltávolított textarea-alternatíva próbálkozik; ha az is tiltott, megjelenítés és kézi kijelölés/másolás marad. A státusz nem tartalmazza a jelszót. A helyi HTTP-origin képességeit ugyanazon http://inventory-app.test originen, route-intercepttel teljesen elkülönített dokumentumban ellenőriztük: secureContext=false, getRandomValues elérhető, a generált hossz 24. Így nem kellett az üzleti kiszolgálón műveletet végezni. Ez Chrome-mérés, más böngészőknél a képességellenőrzés és a kézi alternatíva szükséges.

Nincs localStorage/sessionStorage/URL/analitika vagy szerveroldali visszatöltés. Mentés után a hashből nincs adminisztrátori visszaolvasás. Az operációs rendszer vágólapelőzményeinek törlését az alkalmazás nem garantálhatja. Az automatizált másolási próbák stubot használnak, nem írták át a felhasználó tényleges rendszer-vágólapját.

## E-mailes kontextus és visszajelzés

A meglévő SecurityMessage HTML/plain-text sablon maradt, a layoutot és külső erőforrás nélküli lila arculatot nem terveztük újra. A felhasználó által közölt 95%-os Mailpit HTML Check eredmény kézi megfigyelés, nem most újramért vagy minden kliensre érvényes garancia.

A token purpose változatlan. Külön, kizárólag hiteles szerveroldali hívásból érkező initial/continuation/neutral kontextus választ szöveget:

| Kezdeményezés | Tárgy/cím |
|---|---|
| Új adminisztrátori meghívás | Új fiók aktiválása |
| Nyilvános vagy adminisztrátori újrameghívás | Fiókaktiválás folytatása |
| Új force-reset | Kötelező biztonsági jelszóváltoztatás |
| Forced link nyilvános vagy adminisztrátori újraküldése | Biztonsági jelszóbeállítás folytatása |
| Normál reset | Jelszó visszaállítása |
| Adminisztrátori jelszósegítség | Jelszóbeállító hivatkozás |
| Címigazolás / címcsere | E-mail-cím megerősítése / Új e-mail-cím megerősítése |

A folytató levél nem állít új fióklétrehozást vagy új adminisztrátori hozzáférés-visszavonást. A nyilvános igénylést nem nevezi bizonyítottan a tulajdonos kezdeményezésének. A context HTTP-mezőtől nem függ. A tokenoldalon, ahol a történeti forrás nem állapítható meg megbízhatóan, semleges célhoz illő cím látszik; ehhez nem kellett új tokentípus vagy mező.

Az aktiválás, forced beállítás, címigazolás és címcsere külön, a tényleges redeem-eredményből származó sikerüzenetet kap. A normál reset és saját jelszócsere is pontos szöveget használ. Egyik sem ígér teljes üzleti hozzáférést a fennmaradó e-mail-feltételek előtt. A nyilvános helyreállítás válasza továbbra is azonos, feltételes. Az SMTP-átvételt nem nevezzük garantált kézbesítésnek.

A login rövidült: logo/cím és visszajelzés, mezők, emlékezés, elsődleges gomb, helyreállítás, rövid általános segítség. Nincs állapotlekérdező nyilvános felület. A közös sikerjelzés státuszszerepet, szöveget és ikont használ.

Az új B folyamat egy tényleges navigációs hibát talált: az e-mail-igazolás újraküldése a Laravel back() és a korábbi JSON-hozzáféréspróba miatt /read-access címet állíthatott be böngészős célként. A controller most explicit verification.notice oldalra, átmeneti hozzáféréssel használható régi fióknál profile.edit oldalra tér vissza. Az eredeti üzleti intended URL-t nem írja felül. Külön Laravel- és teljes böngészős regresszió igazolja. Ez nem bizonyítja a korábbi ERR_TOO_MANY_REDIRECTS incidens eredeti okát.

## Teljesítménymérés

A tools/password-policy-benchmark.php kizárólag testing + SQLite :memory: környezetben fut. A minta nem használ felhasználói jelszót és nem ír adatbázist. 500 ismétléses validáció és három Argon-hash külön mérve:

| Mérés | Helyi eredmény |
|---|---|
| Lista inicializálása | 0,8943 ms |
| PHP-heap növekmény a listához | 28952 bájt |
| Normál új-jelszó validáció átlaga | 0,0858 ms |
| 1024 kódpontos validáció átlaga | 0,1370 ms |
| Hibás típus / túl hosszú bemenet átlaga | 0,0398 / 0,0440 ms |
| Argon2id átlaga, 65536 KiB, time=3 | 80,1888 ms |

A PHP-heap nem tartalmazza megbízhatóan az Argon natív 64 MiB allokációját; a mért PHP peak 24036720 bájt, külön értelmezendő. Ez fejlesztői gépes minta, nem éles terhelési garancia. Az éles költségparaméterek nem csökkentek; csak az izolált PHPUnit/MySQL fixture-ök korábbi tesztparaméterei alacsonyabbak. Az éles terhelésmérés és rate-limit hangolás E.5/üzemeltetési feladat marad.

## Tesztelés és záróeredmények

Új PasswordPolicyTest: 18 tartós eset. Új SecurityMailContextTest: 4 eset, a tíz valós szolgáltatási kontextus HTML/text vizsgálatával. Új password-policy Playwright-spec: mező, Unicode, generálás, másolás és a HTTP-origin. A meglévő account-security spec A/B/D folyamattal bővült; C/E és a többi session-/jogosultsági regresszió megmaradt. A látható szövegekhez igazított szelektorok nem változtatnak üzleti elvárást vagy timeoutot/retryt. A korai három böngészős tesztprobléma két pontos gombnév- és egy UTF-8-as route-fixture eltérés volt; a tényleges B navigációs hibát külön javítottuk.

| Ellenőrzés | Végleges eredmény |
|---|---|
| Teljes Laravel / SQLite | **1675 teszt, 22 236 assertion; siker**, 4:33.152 |
| Érintett Playwright, 15 spec egybefüggően | **110/110 sikeres, 5,4 perc**, retry nélkül, trace off |
| Izolált MySQL-regresszió | **570 teszt, 9606 assertion; siker**, 3:50.588; saját adatbázis törölve |
| Token/force-reset/újralink-konkurencia | **9 sikeres valódi MySQL-versenypróba** |
| A/B/C jogosultsági konkurencia | **13 / 6 / 9 sikeres** |
| Külön PDF-regresszió | **176 teszt, 4315 állítás sikeres**, 1 perc 43,910 másodperc |
| Utolsó célzott policy/mail/user csomag | **48 teszt, 537 assertion; siker** |
| Production build | **Vite 7.3.8, 117 modul; sikeres**, 1,76 másodperc |
| PHP-szintaxis és migrációk | **72 PHP-fájl, 0 hiba**; a korábbi migrációk hash-e változatlan |
| `git diff --check` | Sikeres |

A teljes Laravel- és az egybefüggő böngészős zárófutás elsőre sikerült. A korai célzott próbák kisebb fixture/szelektor eltéréseit a fenti napló külön ismerteti.

A build és a böngészőfutás nem volt párhuzamos. A csomagok átfednek, számaik nem összegezhetők független lefedettségként. A teljes alkalmazásszintű Playwright továbbra is E.9 feladat. A közös tranzakciós üzleti aktorellenőrzés és állapotszemantikája nem változott, ezért az általános 244-es üzleti konkurenciacsomagot nem ismételtük; a token- és A/B/C csomagok sikeresen lefutottak.

## Helyi teendők, korlátok és referenciák

Nincs új migráció, Composer-/NPM-függőség vagy .env/Mailpit-beállítás. A már alkalmazott migrációk érintetlenek. A frontend build szükséges és elkészült. Cache-elt telepítésnél a szokásos config/view cache frissítés fontos az új provider miatt; a helyi konfigurációt nem módosítottuk. Ellenőrzésre a readiness parancs és a frissített adminisztrátori űrlap használható.

Kézi smoke: alapértelmezett e-mailes mód; ideiglenes generálás/mutatás/másolás és módváltási törlés; rövid és gyenge titok elutasítása; megfelelő saját jelszó és fennmaradó e-mail-igazolás; új meghívó kontra folytatás Mailpitben; profilcsere és régi session; régi jelszóval login. Jelszókezelőnél és a saját böngésző clipboardjogainál külön helyi próba ajánlott. A vágólapelőzmények, a Windows/Linux interaktív terminál és minden külső jelszókezelő teljes kompatibilitása nem automatizáltan tanúsított.

A korábbi token-, current e-mail-, access_version-, egyszeri beváltási, cooldown-, élőlink-védelmi, commit utáni SMTP- és utolsó-admin garanciák megmaradtak. Nincs új outbox; az E.2.2-ben dokumentált folyamatleállási/időzítési maradékkockázat megmarad. A tiltólista lefedettsége korlátozott, a régi bcrypt 72 bájtos korlátja pedig explicit jelszóváltásig fennmarad. Nincs tömeges jelszócsere vagy fiókzárolás.

Referencia: [NIST SP 800-63B-4 végleges kiadás](https://pages.nist.gov/800-63-4/sp800-63b.html), különösen a hossz, kódpontok, blocklist és NFC-ajánlás; [OWASP Authentication Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html), jelszóhossz, jelmondatok és gyakori jelszavak helyi szűrése. A megvalósítás nem hivatalos NIST-megfelelőségi tanúsítás.

Az MFA megkezdése a sikeres záróellenőrzések és kézi próba után lehetséges, de ebben a szakaszban nem készült MFA vagy eszközkezelési helykitöltő.


## Érintett fájlok teljes listája a 9/E.2.3-ban

- `app/Auth/InventoryUserProvider.php`
- `app/Http/Controllers/Auth/AccountActionController.php`
- `app/Http/Controllers/Auth/ConfirmablePasswordController.php`
- `app/Http/Controllers/Auth/EmailVerificationNotificationController.php`
- `app/Http/Controllers/Auth/NewPasswordController.php`
- `app/Http/Controllers/Auth/PasswordController.php`
- `app/Http/Controllers/UserController.php`
- `app/Http/Middleware/RequireRecentAccountPassword.php`
- `app/Http/Requests/Auth/LoginRequest.php`
- `app/Http/Requests/ProfileUpdateRequest.php`
- `app/Notifications/AccountActionLink.php`
- `app/Providers/AppServiceProvider.php`
- `app/Rules/PasswordValue.php`
- `app/Services/AccountActions.php`
- `app/Services/PasswordLinks.php`
- `app/Services/UserAccess.php`
- `app/Support/PasswordPolicy.php`
- `app/Support/PasswordBlocklist.php`
- `app/Support/SecurityMessage.php`
- `config/auth.php`
- `resources/js/app.js`
- `resources/js/components/password-field.js`
- `resources/js/components/user-form.js`
- `resources/security/common-passwords.sha256`
- `resources/security/password-list-manifest.json`
- `resources/security/SecLists-LICENSE.txt`
- `resources/views/components/password-input.blade.php`
- `resources/views/components/auth-session-status.blade.php`
- `resources/views/auth/account-action.blade.php`
- `resources/views/auth/confirm-password.blade.php`
- `resources/views/auth/first-password.blade.php`
- `resources/views/auth/login.blade.php`
- `resources/views/auth/register.blade.php`
- `resources/views/auth/reset-password.blade.php`
- `resources/views/auth/verify-email.blade.php`
- `resources/views/profile/partials/update-password-form.blade.php`
- `resources/views/profile/partials/update-profile-information-form.blade.php`
- `resources/views/users/create.blade.php`
- `resources/views/users/show.blade.php`
- `routes/console.php`
- `tests/Feature/Auth/PasswordPolicyTest.php`
- `tests/Feature/Auth/SecurityMailContextTest.php`
- `tests/Feature/Auth/AccountSecurityUxTest.php`
- `tests/Feature/Auth/RecoveryNavigationTest.php`
- `tests/Browser/password-policy.spec.js`
- `tests/Browser/account-security.spec.js`
- `tests/Browser/user-access.spec.js`
- `tools/password-policy-benchmark.php`
- `tools/update-password-blocklist.py`
- `docs/9-e-2-3-jelszopolicy-es-fiokbiztonsagi-ux.md`
- `docs/9-e-2-fiokaktivalas-es-jelszobiztonsag.md`
- `docs/9-e-2-1-fiokbiztonsagi-regresszio-es-ux.md`
- `docs/9-e-2-2-hozzaferes-helyreallitasa-es-auth-navigacio.md`

A regisztráció régi, nem routolt sablonjának jelszómezője is a közös komponenst használja; nyilvános regisztrációs útvonal nem jött létre. A teljes munkafa további eltérései a korábbi megőrzött fejlesztések részei. A kizárólag sorvégben eltérő 21 érintetlen nézet eredeti bájtjait csak normalizált tartalmi azonosság ellenőrzése után állítottuk vissza.


## 2026. december 16. – Kézi ellenőrzés utáni véglegesítő UX-finomítás

Az előző fejezetek a 9/E.2.3 első változatának mérését és döntéseit őrzik. Az alábbi kiegészítés a kézi próba után kért, végleges működést írja le; felülírja az erősségmérő korábbi hiányára és az állandó követelménylistára vonatkozó leírást.

### Kézi és regressziós megállapítások

A működő generálás, megjelenítés, másolás és szerveroldali tiltólista mellett túl sok állandó technikai szöveg szerepelt. A nyilvánvalóan tiltott érték csak beküldés után kapott visszajelzést, a kiadási mód váltásakor megmaradhatott a már irreleváns jelszóhiba, a megerősítés nem foglalta össze a kiadás módját. A levelekből hiányzott a lejárt hivatkozás utáni következő lépés.

Ezeket a közös password-input/password-field, user-form és SecurityMessage komponensekben javítottuk. Nincs új hitelesítési architektúra, adatbázismódosítás vagy MFA. Egy régi profilteszt elvárását két lépésre bontottuk: előbb igazolja a helyi blokkolást és a javítható mezőérték megőrzését, majd a böngészős validáció szándékos megkerülésével továbbra is bizonyítja a szerver elutasítását és a titok visszatöltésének hiányát.

A konzolos levélkészítéshez a helyreállítási URL nem függ webes útvonaltérképtől: a meglévő AuthOrigin ellenőrzi a konfigurált alkalmazáscímet. Külön regresszió üres webes útvonaltérképpel is ellenőrzi a HTML- és text-levél renderelhetőségét. A tokenverseny-runnerhez kifejezett APP_ENV=testing és MAIL_MAILER=array szükséges; ezek futtatási környezeti változók, nem .env-módosítások.

### Dinamikus követelmények és erősség

- Üresen rövid, semleges jelmondatjavaslat jelenik meg. Gépelés közben Unicode-kódpontok szerint frissül a minimumhossz.
- A felső korlát 924 karaktertől válik láthatóvá; 1024-nél elérési jelzés, fölötte mezőhiba jelenik meg. Nincs HTML maxlength vagy csonkolás.
- Az egyezés csak két nem üres mezőnél látható. A technikai szóköz-, Unicode- és tiltólista-magyarázat nem foglal állandó helyet.
- A négy szöveges fokozat: Nagyon gyenge (piros), Gyenge (narancs), Közepes (sárga), Erős (zöld). A 0/1 zxcvbn-pont az első fokozat; a 2/3/4 pont a következő három. Négy szegmens egészíti ki a feliratot.
- Az erősség kizárólag tájékoztatás. Alacsony pont önmagában nem érvényteleníti a mezőt. Sem biztonságot, sem kompromittálódásmentességet nem ígér.
- A mérő csak új jelszómezőnél indul. Login és meglévő jelszó megerősítése nem tölt be szótárat vagy mérőt.

A rögzített függőségek: @zxcvbn-ts/core 4.3.0, @zxcvbn-ts/language-common 4.2.0 és @zxcvbn-ts/language-en 4.1.2. Forrás: https://github.com/zxcvbn-ts/zxcvbn . A csomagok MIT-licencet deklarálnak; a forráslicenc konkrét revíziója f85444e5abd102b197bd2959880766de8dbaab3e. A közös szótár Mark Burnett nyilvános korpuszát és EFF-szólistát, az angol szótár az OPUS/OpenSubtitles 2024 ODC-BY forrását használja. Az eredeti NOTICE-ok és licencek a resources/security/zxcvbn könyvtárban, a terjesztendő összefűzött licenc/attribution a public/licenses/password-strength.txt fájlban maradnak meg, a tranzitív fastest-levenshtein licencével és a SecLists licencével együtt. Nincs külön magyar nyelvi szótár; a magyar jelmondatok becslése emiatt korlátozott.

A telepítés 5 csomagot adott hozzá, más csomagot nem frissített. Az npm audit az új csomagoknál nem jelzett ismert sérülékenységet. A teljes meglévő fejlesztői függőséggráfban 4 jelzés marad: concurrently/shell-quote (2 kritikus besorolású bejegyzés), follow-redirects (magas), postcss-selector-parser (közepes). Ezeket ez a célzott UX-fázis nem javította; a teljes biztonsági lezárásnál külön felülvizsgálat szükséges. A mérő nem használ külső API-t, CDN-t, egyedi async matchert vagy hálózati jelszóellenőrzést.

### Nyilvános kliensoldali policy

A password-client-data.json a szerver mind a 70 nyilvános bejegyzését tartalmazza teljesérték-ellenőrzésre, nyilvános case-fold kiegészítésekkel. A klienslista összes bejegyzésének SHA-256 halmaza pontosan a szerver rögzített artifact-hashét adja. Az egyszerű ismétlési, ciklikus és teljesérték-alapértelmezett szabályok mindkét oldalon azonosak, Unicode decimális számjegyekkel és valódi teljesérték-lezárással. A két implementációhoz tartós regresszió tartozik, beleértve a záró újsort és a beágyazott szavak elfogadását.

Reprodukálás: python tools/build-password-client-data.py --download. A script kizárólag a már rögzített, ellenőrzőösszeggel igazolt nyilvános SecLists-forrást tölti le, nem fogad jelszóargumentumot. Letöltés nélküli futtatása a kliens/szerver listaazonosságot ellenőrzi. Ez ugyanaz a korlátozott gyakori-jelszó lista, nem teljes kiszivárgottjelszó-adatbázis.

A helyben biztosan felismert policy-hiba a mezőn jelenik meg, és a natív űrlapvalidáció megállítja a megerősítő modal megnyitását. A beírt érték helyben javítható marad. A kliensellenőrzés megkerülhető; a végleges szerveroldali 15–1024 Unicode-karakteres policy, tiltólista és jogosultsági ellenőrzés változatlanul kötelező. Szerverhibánál a nem érzékeny adatok megmaradnak, jelszó nem kerül old inputba vagy látható visszatöltésre. A hibás új-jelszó mező fókuszt kap.

### Állapotok, megerősítés és levelek

A generáló és másoló gomb a meglévő neutral gombstílust használja. A rövid állapot 6 másodperc után, szerkesztéskor vagy kiadási mód váltásakor törlődik. A késői másolási válasz nem írhat vissza régi állapotot. Az e-mailes módra váltás törli a jelszómezőket, kapcsolódó hibákat és jelzéseket, de a név-, e-mail-, szerepkör- és tagsághibák megmaradnak.

A megerősítő modal név, e-mail, globális szerepkör, kiadási mód és raktári tagságok összefoglalását mutatja. E-mailes kiadásnál aktiváló hivatkozást ígér, ideiglenes jelszónál az első belépéskori saját jelszóbeállítást jelzi. A titok nem jelenik meg benne. A modalból mentéskor is ellenőrizzük az űrlap aktuális érvényességét.

Mindkét levélváltozatban megmaradt az elsődleges műveleti gomb és a 60 perces alapértelmezés. A lejárati tájékoztatás után másodlagos, token és személyes adat nélküli helyreállítási link szerepel az aktiváló, folytató, normál reset, adminisztrátori és forced-password levelekben. Az e-mail-hitelesítés bejelentkezés utáni újraigényléshez, az e-mail-csere a saját profilhoz irányít. Korlátozott fióknál rendszergazdai segítséget jelez; egyik GET-link sem bocsát ki tokent vagy old fel korlátozást.

### Teljesítmény és betöltés

A Vite külön chunkot készít a nyilvános klienspolicyhoz és külön helyi Web Worker fájlt a mérőhöz. A worker csak az érintett új-jelszómező kitöltésekor töltődik be, 180 ms késleltetéssel; nincs szótárbetöltés a normál loginon. A worker kimenete csak sorszám, pontszám, részlegesség és futásidő, nem jelszó vagy szótártalálat. A késői eredményt sorszám védi, ürítéskor/komponensbontáskor a worker leáll.

A becslés legfeljebb az első 100 Unicode-karakterre történik külön szálon, erről hosszú értéknél felirat tájékoztat. A tényleges jelszó nem csonkul: a hossz és a policy ellenőrzése a teljes értékre történik, legfeljebb 1024 karakterig. Az estimator belső 200 UTF-16 egységes korlátja 100 asztrális karaktert is befogad. Ez nem igazolja a maradék rész erősségét.

A tools/password-client-benchmark.mjs csak rögzített szintetikus mintát használ, és csak méreteket/időket ír ki. A mérés 20 ismétlésének eredménye:

| Hossz | Átlag | Maximum |
|---|---:|---:|
| 24 karakter | 0,67 ms | 4,91 ms |
| 100 karakter | 1,22 ms | 2,47 ms |
| 1024 karakter (korlátozott becslés) | 0,96 ms | 1,16 ms |

A Node-folyamat egyszeri import/szótár-előkészítése 190 ms volt; ez nem böngészős UI-szálmérés és nem tartalmaz hálózati letöltési időt. A nyilvános adatfájl 7373 bájt. A production klienspolicy chunk 5,48 kB (gzip 2,79 kB), a worker 1678,27 kB (gzip 842 834 bájt); a fő JS 380,43 kB (gzip 117,23 kB). A szótár jelentős első betöltés, de lusta és külön szálon marad. Lassabb mobilon a betöltés és a becslés tovább tarthat. A workerhiba nem akadályozza a szerveroldali mentést, magyar tájékoztatás jelzi a becslés hiányát.

A teljesérték-alapú helyi tiltólista/mintaellenőrzés 500 ismétlésének átlagos költsége 24/100/1024 karakternél 0,037 / 0,041 / 0,136 ms volt (maximum 3,88 / 0,36 / 0,27 ms). Ez a teljes értéket vizsgálja, nem a becslés 100 karakteres mintáját. A mérések reprezentatív szintetikus minták, nem univerzális késleltetési garanciák.

### Érintett fájlok ebben a kiegészítésben

- resources/js/components/password-field.js, password-policy-client.js, password-strength.js, password-strength.worker.js és user-form.js.
- resources/views/components/password-input.blade.php és resources/views/users/create.blade.php.
- app/Support/SecurityMessage.php, resources/views/emails/security.blade.php és security-text.blade.php.
- package.json, package-lock.json; resources/security/password-client-data.json; resources/security/zxcvbn/*; public/licenses/password-strength.txt.
- tools/build-password-client-data.py és tools/password-client-benchmark.mjs.
- tests/Feature/Auth/PasswordPolicyTest.php, SecurityMailContextTest.php; tests/Browser/password-policy.spec.js, account-security.spec.js; tests/JavaScript/password-policy.test.mjs.
- Ez a dokumentáció. A munkafa további eltérései a megőrzött korábbi fejlesztések részei.

### Végleges ellenőrzési eredmények

| Ellenőrzés | Végleges eredmény |
|---|---|
| Teljes Laravel | 1679 teszt, 22 486 állítás; siker, 5:09.318 |
| Érintett Playwright, 15 spec egybefüggően | 114/114 sikeres, 5,6 perc; retry nélkül, trace off |
| Izolált MySQL | 570 teszt, 9606 állítás; siker, 4:09.790; saját tesztadatbázis törölve |
| Token/force-reset/helyreállítási verseny | 9 sikeres |
| A/B/C jogosultsági konkurencia | 13 / 6 / 9 sikeres; saját tesztadatbázisok törölve |
| Teljes PDF/munkalap szűrés (Pdf vagy Worksheet) | 178 teszt, 4371 állítás; siker, 2:09.286 |
| Node klienspolicy/erősség regresszió | 2 sikeres |
| Production build | Sikeres, 3,30 másodperc |
| Módosított PHP-fájlok szintaxisa | 3 fájl, 0 hiba |
| Migrációk | Kiindulási hash-ekkel azonosak, 0 eltérés |
| git diff --check | Sikeres |

A PDF-csomag tágabb szűrést használ az előző fázis 176 tesztjénél. A korábbi szűkebb 137-es részhalmaz is sikeresen lefutott; a csomagok átfednek, számaik nem összegezhetők.

Az első egybefüggő böngészős futás 112 sikeres és 2 hibás tesztet adott. Mindkettő a korábbi szerverig beküldést elváró teszt volt; ezek most a helyi védelmet és a megkerült szerveroldali ellenőrzést is vizsgálják. A két módosított teszt külön 2/2 sikeres. A későbbi egybefüggő zárófutás eredménye a fenti táblázatban szerepel. A teljes alkalmazásszintű Playwright továbbra is a 9/E.9 része. Nem készült képernyőkép, trace vagy ZIP. A korábbi jelszó-, token-, munkamenet- és jogosultsági garanciák megőrzése a célzott és teljes regressziók tárgya; az MFA ebben a fázisban nem kezdődött meg.


### Lezárás és kézi teendők

A teljes és célzott futások alapján a korábbi jelszó-, token-, munkamenet- és jogosultsági garanciák megmaradtak. A 9/E.3 MFA fejlesztése ezen az alapon megkezdhető, de ebben a fázisban nem implementáltuk. A teljes alkalmazásszintű böngészős audit és a négy meglévő npm audit-jelzés rendezése külön feladat marad, az éles biztonsági lezárás részeként.

Kézi próbaként érdemes ellenőrizni a frissített új-jelszó mezőt a ténylegesen használt böngészőben, a másolás visszajelzését mobileszközön, valamint egy tesztlevél másodlagos helyreállítási hivatkozását. A teszt nem garantálja az operációs rendszer vágólaptörténetének vagy minden levelezőkliensnek a működését. Az alkalmazás továbbra sem menti vagy naplózza a megadott jelszójelölteket.

A saját ideiglenes böngészős kimeneteket és a hibás első futás diagnosztikai logját eltávolítottuk. Nem készült commit, push, merge vagy ágváltás; a korábbi munkafa megmaradt. Nem módosult .env, Mailpit-konfiguráció, helyi üzleti adatbázis vagy meglévő migráció.


## 2026. december 16. – Elrendezésstabilitás és felhasználólétrehozási UX véglegesítése

Ez a dátumozott kiegészítés a korábbi történeti eredményeket megőrzi. Kizárólag közös frontendállapot, Blade-elrendezés, CSS és tartós regressziós tesztek változtak. Nem változott jelszópolicy, hash, tiltólista, worker-algoritmus, tokenélettartam, fiókállapot vagy szerveroldali jogosultsági/tranzakciós szabály; új függőség sem került be.

### Bizonyított hibaok és reprodukció

A kiinduló állapotot az akkori production builddel, saját SQLite-adatbázison, fiktív felhasználókkal, Chrome alatt mértük. Képernyőkép vagy trace nem készült. A jelszómező initje input/change/focusin/focusout eseményre közös refresh ágat futtatott. Az ág azonos értéknél is új sorszámot készített, törölte a score értéket, majd 180 ms után új munkát küldött a workernek. A score=null mellett az x-show elrejtette a mérő teljes blokkját. A munkafolyamat eredménye visszahozta a blokkot. Ez nem pusztán a debounce-idő hibája: az értékváltozás ellenőrzésének hiánya és a dokumentumfolyamból kivett mérő okozta a magasságváltást. Az auth-layout sm:justify-center beállítása a teljes kártyát is újraközépre igazította.

Az első jelszócsere 1024×900-as nézetében puszta focusout eseménynél a jelszómező felső koordinátája 457 → 474 → 457 px, a megerősítő mezőé 611 → 594 → 611 px volt. A form magassága 386 → 352 → 386 px-re változott. Nem történt gépelés vagy szándékos görgetés. Az új változat ugyanilyen mérésében a jelszómező 364 → 364 → 364 px, a megerősítő 566 → 566 → 566 px, a form magassága 458 → 458 → 458 px maradt. A helyfenntartás miatt az üres/átmeneti állapot valamivel magasabb, de a becslés változása nem mozgatja a vezérlőket.

### Állapotkezelés és stabil visszajelzések

A worker és a zxcvbn-pontozás változatlan. A komponent helyi, átmeneti closure-változóban hasonlítja össze az aktuális értéket az utoljára látott értékkel. Nincs tartós tárolás vagy jelszólenyomat-cache; ürítéskor/resetnél és komponensbontáskor az összehasonlítási állapot is kiürül. Az azonos érték melletti fókuszváltás, change vagy szemgomb nem készít új becslést. A ténylegesen módosult, akár azonos hosszúságú jelszókezelős értéket a következő input/change/focus esemény észleli.

Valódi változáskor pending=true, score=null lesz, ezért a korábbi eredmény nem látszik az új jelszó eredményeként. A mérő helye viszont megmarad: négy szürke szegmens és „Becsült erősség: Számítás folyamatban…” szerepel. Üresen „Még nincs jelszó”, hiba esetén „Nem érhető el” jelenik meg ugyanott. Érvényes eredménynél a korábbi négy fokozat és szín tér vissza. A sorszámvédelem, 180 ms debounce, lusta workerbetöltés és felszabadítás megmaradt. Az eredmény megfelelő időpontját a kliens kizárólag a sorszámhoz köti; a késői eredmény nem írja felül az ürített vagy új állapotot.

A password-feedback-slot CSS Grid egyetlen cellájában a visszajelzés és egy aria-hidden, láthatatlan helyfenntartó áll. A helyfenntartó szöveg CSS-pseudoelemként csak a szükséges tördelési helyet adja, a képernyőolvasó számára nem ismétli meg a tartalmat. Nincs merev height vagy overflow:hidden: a nagyított vagy kivételesen hosszú tartalom növelheti a helyet. A követelmény/policyhiba/mérő az első mező alatt, az egyezés kizárólag a megerősítő mező alatt szerepel. A generálási/másolási notice is kapott természetesen tördelődő helyfenntartást.

A 100 karakter fölötti részleges becslés ténye külön, fenntartott sorban marad látható; az algoritmus és teljesérték-alapú policy változatlan. Az 1024-es határ továbbra is csak 924 karaktertől válik láthatóvá. A becslés tájékoztató jellegét rövid hozzáférhető szöveg és title jelzi.

### Validáció és auth-kártyák

Nem használtunk novalidate-ot és nem kapcsoltuk ki a constraint validation működését. Az új-jelszó és megerősítő komponens invalid eseménye csak az érintett saját mező natív buborékját állítja meg; a validitás hibás marad, az alkalmazás magyar mezőhibát/egyezésjelzést és aria-invalid állapotot ad. A legelső ténylegesen hibás input/select/textarea kap fókuszt. A név, e-mail, jelenlegi jelszó és többi kötelező mező eredeti ellenőrzése megmarad, beleértve a billentyűzetes beküldést. A modal mentéskor újraellenőrzi a formot; hiba esetén bezár, és a hibás mezőre tér vissza. Alacsony erősségpont önmagában továbbra sem tilt.

A guest-layout csak a password-setup attribútummal jelölt aktiváló/forced, reset- és első jelszócsere-oldalakon kapott stabil felső igazítást (mobilon 1,5 rem, sm-től 2,5 rem), legfeljebb 32 rem széles kártyával. A normál login megőrizte a régi függőleges középre igazítását és 28 rem szélességét. Az aktiváló oldalon a duplikált 15 karakteres/jelmondatos magyarázat megszűnt. A logo és kártya helyét külön geometriai teszt figyeli. A természetes függőleges görgetést nem tiltjuk.

### Felhasználólétrehozás és tényleges töréspont

Az új felhasználó munkaterülete legfeljebb 78 rem (alap betűmérettel 1248 CSS-pixel) széles. A rendelkezésre álló munkaterületre inline-size container query vonatkozik: legalább 58 rem (928 CSS-pixel) tényleges tartalmi szélességnél jelenik meg két oszlop. Ezt nem a teljes viewport szabja meg, ezért a sidebar és a nagyított gyökérbetűméret is helyesen befolyásolja. A régi felhasználószerkesztő megmaradt a korábbi keskenyebb munkaterületen.

Bal oldalon fiókadatok és globális szerepkör, jobb oldalon az első bejelentkezés és kiadási mód szerepel. A két kártya felül igazodik, a jobb oldali módváltás nem tolja el a bal oldali mezőket. A két jelszómező a jobb kártyán egymás alatt található. A raktári tagságok külön teljes szélességű szakaszt kaptak; keresés, helyi szerepkörök, eltávolítás és üzleti jelentés megmaradt. A DOM és olvasási/fókuszsorrend: fiókadatok és szerepkör → kiadás → tagságok → mentés.

A kétszeres „Globális szerepkör” címből csak a szükséges mezőcímke maradt, az egyetlen szerepkörválasztóhoz saját label kapcsolódik, felesleges, azonos nevű fieldset-csoport nélkül. A címsor és visszalink közös, tördelődő fejlécet kapott. A mentési sáv csak ezen a munkafelületen tapad az alsó szélre; normál dokumentumfolyambeli helyét megőrzi. 639 pixel alatti szélességnél és 600 pixel alatti magasságnál statikusra vált, így keskeny vagy billentyűzettel alacsony nézetben természetesen görgethető. Nincs globális sticky-footer rendszer. A modal fiókkiadási összefoglalója nem változott, jelszót továbbra sem tartalmaz.

### Előtte–utána mérések

Azonos fiktív adatokkal, tagság nélküli, üresen hagyott nem érzékeny mezőkkel, már befejezett erősségbecslés mellett, nyitott asztali oldalsávval:

| Viewport | Mód | Régi formmagasság | Új formmagasság | Régi szükséges görgetés | Új szükséges görgetés |
|---|---|---:|---:|---:|---:|
| 1920×1080 | E-mailes | 819 px | 575 px | 0 px | 0 px |
| 1920×1080 | Ideiglenes jelszó | 1037 px | 718 px | 130 px | 0 px |
| 1536×864 | E-mailes | 819 px | 575 px | 128 px | 0 px |
| 1536×864 | Ideiglenes jelszó | 1037 px | 718 px | 346 px | 0 px |
| 1440×900 | Ideiglenes jelszó | 1037 px | 718 px | 310 px | 0 px |
| 1366×768 | Ideiglenes jelszó | 1037 px | 754 px | 442 px | 119 px |

A kitöltött ideiglenes jelszavas form a három nagyobb nézeten 319 pixellel, mintegy 30,8%-kal rövidebb. A teljes egyszerű űrlap mindkét kiadási módban elfér 1920×1080, 1536×864 és 1440×900 mellett, nyitott és összecsukott oldalsávval is. A kisebb és mobilos nézeteken a szükséges természetes görgetés megmarad. A 1366×768, 1280×720, 1024×768, 768×1024 és 390×844 nézeteket is ellenőrizzük; a hosszú tagságok és nagyított szöveg jogosan növelhetik a magasságot. Mobilos virtuális billentyűzet tényleges eszközpróbáját a desktop-emuláció nem helyettesíti.

### Tartós regressziók és érintett fájlok

A password-layout.spec.js boundingClientRect mérései legfeljebb 2 CSS-pixeles eltérést engednek a normál üres/pending/eredmény, első karakter, gyors és lassú gépelés, fókusz/blur, szemgomb, egyezés, ürítés, generálás és másolási notice állapotok között. Külön vizsgáljuk a késleltetett valódi workereredményt, lassú workerbetöltést és workerhibát; a köztes pending állapotot is megmérjük. A kártya, logo, mezők, mérő, beküldőgomb és scrollY is része az összehasonlításnak. A természetes módváltást/kivételes hosszú hibát és szövegnagyítást külön kezeljük.

A reszponzív teszt 8 viewport × 2 oldalsávállapot × 2 kiadási módját, hosszú nevű raktárak több tagságát, 125% és 200% gyökérbetűméretet, vízszintes túlcsordulás hiányát és a mentőgomb elérhetőségét ellenőrzi. A kliensállapot-unitok az azonos érték fókuszeseményeit, régi sorszámú eredményt, ürítést és natív buborék megakadályozását is vizsgálják. A korábbi policy-teszt egyezési ellenőrzése most a megerősítő mezőhöz kapcsolódó elemre mutat, az elvárás változatlan.

Érintett fájlok ebben a kiegészítésben:

- resources/js/components/password-field.js és user-form.js.
- resources/views/components/password-input.blade.php és resources/views/layouts/guest.blade.php.
- resources/views/auth/account-action.blade.php, first-password.blade.php és reset-password.blade.php.
- resources/views/users/create.blade.php és resources/css/app.css.
- tests/Browser/password-layout.spec.js és password-layout-fixture.php (új, tartós, kizárólag izolált környezetben futó tesztek).
- tests/Browser/password-policy.spec.js és tests/JavaScript/password-field-state.test.mjs.
- Ez a dokumentáció. A méréshez használt két ideiglenes baseline-spec eltávolításra került.

### Zárófutások

| Ellenőrzés | Ebben a kiegészítésben mért eredmény |
|---|---|
| Kliensoldali unitok | 6/6 sikeres (2 korábbi policy/erősség + 4 új állapotkezelési és kompatibilitási teszt) |
| Célzott geometria és jelszófunkciók | Első futás: 13 sikeres / 1 helykihasználási hiba; javítás után a két külön reszponzív/mérési teszt is sikeres |
| Érintett Playwright, 16 spec egybefüggően | 121/121 sikeres, 16 spec, 6,8 perc; retry nélkül, trace off |
| Teljes Laravel | 1679 teszt, 22 486 assertion; siker, 5:02.151 |
| PDF- és munkalapregresszió | 178 teszt, 4371 assertion; siker, 2:19.921 |
| Production build | Sikeres, 2,89 másodperc |
| PHP-szintaxis | Az új izolált fixture hibamentes; a Blade-felületeket a teljes Laravel és böngészős csomag is rendereli |
| Migrációk | Kiindulási hash-ekkel azonosak, 0 eltérés |
| git diff --check | Sikeres |

A célzott helykihasználási teszt ténylegesen 19 pixeles asztali görgetést talált. A címsor, a hidden inputoktól független form-grid és a kártyák függőleges térközeinek javítása után az eredeti legfeljebb 2 pixeles elvárás változatlanul teljesül. Nem lazítottuk a geometriai küszöböt. A korábbi klienspolicy-spec két szöveges szelektorát az egyezés megerősítő alá helyezése miatt módosítottuk; a jelentésük változatlan.
 A teljes alkalmazásszintű Playwright továbbra is 9/E.9. Az izolált MySQL-, token- és A/B/C üzleti konkurenciacsomagokat ebben a tisztán felületi kiegészítésben nem ismételjük: a szerveroldali validáció, aktorállapot, jogosultság és tranzakció változatlan, az előző dátumozott szakasz sikeres eredményei történeti eredmények maradnak. Nem történt függőségfrissítés vagy e-mail-sablonmódosítás.


### Manuális teendők és következő fázis

A frontend build elkészült; a változás friss oldalbetöltéssel ellenőrizhető. Nincs új migráció vagy konfigurációs teendő. Érdemes egy tényleges mobilon, virtuális billentyűzettel is kipróbálni a fókuszt és görgetést; a végzett Chrome-asztali viewport- és szövegnagyítási tesztek ezt nem helyettesítik.

A mostani felületi változtatásokban a zárótesztek után nem maradt ismert, javítatlan hiba. A korábbi négy npm audit-jelzés és a teljes 9/E.9 alkalmazásszintű böngészős ellenőrzés külön feladat marad. A változatlan jelszó-, token-, munkamenet- és jogosultsági garanciákra támaszkodva a 9/E.3 MFA fejlesztése megkezdhető, de ebben a fázisban nem kezdődött meg.


Az első teljes elrendezési Playwright-futás 119 sikeres és 2 hibás tesztet adott. Egy ténylegesen fölösleges új kliensoldali mismatch-tiltást eltávolítottunk: az egyezés visszajelzése és aria-invalid jelölése megmarad, de a korábbi confirmed szerveroldali szabály szemantikája változatlan. A másik esetben az azonos nevű fieldset és select kétértelmű címkét eredményezett; az egyetlen vezérlő körüli fölösleges fieldset divre cserélése megtartja a mező saját, egyértelmű címkéjét. A két korábbi regresszióteszt elvárásait nem lazítottuk és nem módosítottuk.


A javítások utáni egybefüggő 121/121-es futás az új hét geometriai/reszponzív tesztet és az összes korábbi érintett auth-, profil-, felhasználókezelési és navigációs specifikációt is tartalmazta. Nem csak célzott újrafuttatás történt. A build és a böngészőfutás nem volt párhuzamos. Az összes normál, azonos viewporton vizsgált köztes geometriai állapot teljesítette a legfeljebb 2 CSS-pixeles eltérésre vonatkozó változatlan elvárást.

A saját ideiglenes baseline-specifikációk, nyers mérési JSON-ok, sikertelen első futások diagnosztikai logjai és a böngészős kimenetkönyvtárak eltávolításra kerültek. A tartós regressziós tesztek megmaradtak. Nem készült commit, push, merge vagy ágváltás; a HEAD továbbra is a005f43 a feature/adatvedelmi-es-biztonsagi-velegesites ágon. A korábbi módosítások, üzleti adatbázis, Mailpit-postafiók, konfiguráció és migrációk érintetlenek.


## 2026. december 17. – MFA előtti célzott edge case felülvizsgálat

Az aktuális ág feature/adatvedelmi-es-biztonsagi-velegesites, HEAD a005f43 maradt. A korábbi módosításokat megőriztük; ebben a körben kizárólag két frontendkomponens és azok regressziói változtak. Nem változott a szerveroldali fióklétrehozás, jelszópolicy, hash, tiltólista, jogosultság, token, munkamenet vagy adatbázisséma. Nem készült új függőség vagy MFA-funkció.

### Reprodukált hibák

Négy új regressziós unitot először a változatlan kódon futtattunk: mind a négy hibát igazolta, miközben a négy korábbi állapotkezelési unit sikeres maradt.

1. A refresh minden form-input eseménynél törölte a requiredError állapotot, akár másik mezőt szerkesztettünk. Ráadásul a customValidity beállítása a törlés előtt történt, így eltűnhetett a látható hiba, miközben a mező egyedi validációs hibája még megmaradt. BFCache-visszaállításkor sem állt minden prezentációs hibajelzés semlegesre.
2. A workereredmények sorszámot ellenőriztek, de a worker.onerror nem vizsgálta a worker azonosságát. Egy már megszüntetett példány késői hibája a helyette létrehozott workert is leállíthatta.
3. Ha a jelszókezelő esemény nélkül cserélte az input értékét egy folyamatban lévő becslés alatt, a válasz az aktuális sorszámhoz tartozhatott, mégis a korábbi értékről szólt. A fókuszváltás előtti érkezésnél ezért hibásan megjelenhetett a régi becslés.
4. A Clipboard API késői elutasítása után a helper az input pillanatnyi értékét olvasta ki a tartalék másoláshoz. Közben szerkesztett/generált jelszónál vagy módváltásnál ez már másik érték lehetett. Az állapotjelzés sorszámvédelme önmagában nem akadályozta meg ezt a műveletet; két átfedő másolás állapota is keveredhetett.

### Célzott javítások

- A szükséges mezőhiba csak az adott mező tényleges értékváltozásakor törlődik, még a validitás újraszámítása előtt. Másik mező szerkesztése nem tünteti el. Explicit módváltási reset és BFCache-helyreállítás semlegesíti a prezentációs hibákat és a becslés elérhetetlenségi jelzését.
- A worker üzenete és hibája egyaránt ellenőrzi a komponens életciklusát és az aktív worker példányát; a sorszámellenőrzés továbbra is megmarad. A debounce feladat is ellenőrzi, hogy még aktuális-e.
- A feladat elküldése és az eredmény elfogadása előtt összehasonlítjuk a mező aktuális értékét a komponens átmeneti megfigyelt értékével. Eltéréskor új refresh indul, a régi eredmény nem jelenik meg. Nincs polling, tartós jelszótárolás vagy lenyomat-cache.
- A másolási helper opcionális isCurrent ellenőrzést kapott. Elavult kérésből nem indul tartalék másolás, nem fókuszál át a régi inputra és nem tér vissza frissként kezelhető státusz. Minden új másolási művelet külön revíziót kap; komponensbontáskor és mód-/értékváltáskor az előzők érvénytelenné válnak. A helper korábbi, második argumentum nélküli használata kompatibilis marad.

A böngészőnek már átadott natív vágólapírás nem vonható vissza utólag. A javítás az elavult alkalmazásoldali folytatást, új érték véletlen tartalék másolását és régi státusz visszaírását akadályozza meg; az operációs rendszer vágólaptörténetét nem kezeli.

### Ellenőrzések és hatókör

Az új password-edge-cases.spec.js valódi böngészőben ellenőrzi a késve elutasított másolást szerkesztés és módváltás után, két átfedő másolást, megszüntetett worker késői hibáját 390×844-es mobilnézetben, esemény nélküli jelszókezelős cserét pending állapotban, valamint a kötelező hiba megőrzését és BFCache utáni törlését. A korábbi geometriai, nagyítási és fióklétrehozási tesztek megmaradtak.

Érintett fájlok ebben a körben:

- resources/js/components/password-field.js
- resources/js/components/user-form.js
- tests/JavaScript/password-field-state.test.mjs
- tests/Browser/password-edge-cases.spec.js (új, tartós regresszió)
- Ez a dokumentáció.

| Ellenőrzés | Eredmény |
|---|---|
| Négy új hiba bizonyítása a javítás előtt | 4 új unit hibás, 4 korábbi sikeres |
| Kliensoldali unitok a javítás után | 10/10 sikeres |
| Célzott edge/geometria/policy Playwright | 19/19 sikeres, 58,6 másodperc, retry nélkül |
| Teljes érintett Playwright, 17 spec egybefüggően | 126/126 sikeres, 6,2 perc; retry nélkül, trace off |
| Teljes Laravel | 1679 teszt, 22 486 assertion; siker, 4:25.507 |
| Production build | Sikeres, 2,88 másodperc |
| git diff --check | Sikeres |

A teljes alkalmazásszintű Playwright továbbra is 9/E.9. Az izolált MySQL-, token- és A/B/C konkurenciacsomagokat, valamint a külön PDF-csomagot ebben a kizárólag frontendállapotot módosító körben nem ismételtük. A teljes Laravel-csomag természetesen a korábbi PDF- és üzleti regressziókat is tartalmazza; az előző szakasz külön csomageredményei történeti eredmények maradnak. Nem történt üzleti adatbázis-, .env-, Mailpit- vagy migrációmódosítás, sem commit/push/merge/ágváltás.


A négy igazolt hibát a végleges ellenőrzésben már nem lehetett reprodukálni; további új hibát az ellenőrzött folyamatokban nem találtunk. Az új regressziók mellett a teljes érintett böngészős csomag és a teljes Laravel-csomag is sikeres. Ez nem a teljes alkalmazásszintű 9/E.9 futás eredménye. A korábbi npm audit-jelzések külön felülvizsgálati feladatok maradnak.

Helyileg a friss build betöltéséhez oldalfrissítés szükséges; migráció vagy konfigurációs teendő nincs. Az MFA következő fázisa megkezdhető, de itt még nem kezdtük el. A saját ideiglenes böngészős kimeneteket, nyers reszponzív mérési állományt és a javítás előtti hibás unitfutás diagnosztikai logját eltávolítottuk. A tartós tesztek és a titkot nem tartalmazó végleges eredménylogok megmaradtak. Nem készült commit vagy push, a Git-ág és a HEAD változatlan.


## 2026. december 17. – Felhasználói űrlapok és raktári jogosultsági mátrix

### Felmérés és változatlan jogosultsági határok

A UserController::form a létrehozás, a meglévő fiók szerkesztése, az adatlapról indított tagságszerkesztés és az assign_warehouse hozzárendelési kontextus közös belépési pontja; mind a users/create nézetet használja. Ezek ugyanazt a warehouse-membership-editor Blade-komponenst kapták. A külön raktári munkatárslista WarehouseCoworkerController::__invoke olvasási szerződés, raktárvezetői/helyi felügyeleti határral; azt nem alakítottuk jogosultságszerkesztővé. Az adatlap és a teljes hozzáférési áttekintés változatlan maradt.

A szerepkörnevek és leírások a WarehouseMembership::ROLES és ROLE_DESCRIPTIONS, az együttes képességek a meglévő CAPABILITIES + userForm.capabilitiesFor forrásból származnak. Nincs második jogosultsági modell, új öröklési vagy precedenciaszabály, illetve automatikus szerepkörkijelölés. A szerveroldali szerepkör-, tagsági, utolsó-admin-, tranzakciós és fiókbiztonsági szabályok nem változtak.

### Felső kártyák és reszponzív töréspont

A meglévő inline-size konténer és legfeljebb 78 rem (alap betűmérettel 1248 CSS-pixel) széles munkaterület megmaradt. Legalább 58 rem (928 CSS-pixel) tényleges tartalmi szélességnél a két frakcióoszlop azonos szélességű, align-items:stretch igazítású: a magasabb kártya adja a közös sor magasságát. Nincs rögzített height vagy kitöltő tájékoztatás. Keskenyen egy oszlop és természetes kártyamagasság marad. A megfelelő asztali állapotokban a felső/alsó igazítás, szélesség és magasság eltérése legfeljebb 2 CSS-pixel a tesztben.

A meglévő fiók szerkesztése is ugyanazt a széles munkaterületet és kártyastílust használja. Ott a fiókadatok kártyája teljes szélességű; új fiókkiadási mezők nem jelennek meg. A korábbi jelszókezelési tájékoztatás, biztonsági műveletek és megerősítés megmaradtak. A raktári tagságok mindig teljes szélességű szakaszt kapnak.

### Egyetlen szerkeszthető mátrix

A közös komponens megfelelő konténerszélességnél Raktár / Igénylő / Kitároló / Átvevő / Felügyelő / Műveletek oszlopokat mutat. A négy szerepköroszlop 7 rem széles, hogy a magyar fejléc és hozzáférhető információs gomb se fedje a szomszédját. A név teljesen kiírva, szükség esetén tördelve szerepel. A címkével ellátott checkboxok közvetlenül a meglévő membership.roles tömböt szerkesztik, azaz a tárolandó szerepköröket, nem az effektív képességekből visszakövetkeztetett állapotot.

Mobilon ugyanennek a DOM-nak a sorai kártyákká alakulnak, két szerepköroszloppal; 359 pixel alatti viewporton egy oszlopra törnek. Nincs második inputkészlet vagy külön állapot. A mezőnevek és a szerver payloadja változatlan; adminisztrátori célszerepkörnél a korábbi readonly checkboxok mellett kizárólag egyszer szerepelnek a kiválasztott rejtett mezők. A teszt FormData alapján is ellenőrzi a duplikált beküldés hiányát és az egyedi DOM ID-ket.

A fejléc kiválasztott raktárszáma, keresője és alapértelmezésben összecsukott közös szerepkörsúgója egyetlen szakaszban található. A keresés és duplikációszűrés a korábbi autocompletePicker, availableWarehouses és add metódust használja. A súgó központi modellleírásokat jelenít meg; native details/summary révén billentyűzettel és érintéssel is nyitható. A fejléc rövid információs gombjai a meglévő közös context-help komponenst használják, nem pusztán title/hover segítséget.

A soronként nyitható részlet a meglévő együttes jogosultságokat és átfedési jelzéseket mutatja. Nyitottsága a warehouse_id kulcshoz kötődik, eltávolításkor csak a törölt raktár nyitottsága törlődik. Másik sor eltávolítása vagy mobilnézetre váltás nem nyit másik raktárt és nem veszít szerepkört. A leírás kifejezetten a kijelölt helyi szerepkörök alapján szól, a fiókállapot és további feltételek korlátját is jelzi. Adminisztrátornál a korábbi „lefokozás után” értelmezés megmaradt.

### Validáció, akadálymentesség és megerősítés

A szerepkör nélküli raktári sor figyelmeztetése mindig látható, az összecsukott részleten kívül. A mentési sáv külön megadja a hiányos tagságok számát, ezért érthető a letiltott mentés oka. Szerepkört nem választunk automatikusan. Súgó és részlet megnyitása nem módosít adatot vagy dirty állapotot; tényleges hozzáadás/eltávolítás/role-változás igen.

Minden checkbox teljes, egyértelmű nevet kap (raktárnév – szerepkör), a rövid leírás közös súgóhoz kapcsolódik. Az ARIA table/rowgroup/row/cell és columnheader szerkezet egyetlen inputkészletet használ; a részletsor aria-colspan=6, a nyitógomb aria-expanded és aria-controls jelzést ad. A mobilos mezőknél a rövid vizuális szerepkörfelirat is megjelenik. A kattintható címkék és gombok legalább 44 pixel magasak. A név és felirat tördelhet, nem csonkoljuk.

A meglévő megerősítő modal most létrehozásnál és szerkesztésnél is külön, teljes listában mutatja minden kiválasztott raktár nevét és tényleges szerepköreit, az érintetlen tagságokat is. A változáslista és hozzáférési delta megmarad. Nagy listánál a modal természetesen görgethető; a tíztagságos teszt minden nevet ellenőriz, és ténylegesen méri a görgethető tartalmat. Jelszó továbbra sem kerül a modalba.

### Azonos adatokon mért helyigény

1536×864-es nézet, nyitott oldalsáv, e-mailes kiadás; ugyanazok a fiktív hosszú raktárnevek, mind a négy helyi szerepkör kijelölve. Az új változat részletei és közös súgója alapértelmezésben zárva vannak, de az információ elérhető marad. A régi kártyák minden definíciót és jogosultsági összesítőt ismételtek.

| Tagság | Régi tagságszakasz | Új tagságszakasz | Csökkenés | Régi teljes form | Új teljes form |
|---|---:|---:|---:|---:|---:|
| 1 | 558 px | 230 px | 328 px (58,8%) | 981 px | 653 px |
| 2 | 932 px | 287 px | 645 px (69,2%) | 1355 px | 710 px |
| 5 | 2150 px | 458 px | 1692 px (78,7%) | 2573 px | 881 px |
| 10 | 4180 px | 743 px | 3437 px (82,2%) | 4603 px | 1166 px |

A sokraktáras form továbbra is természetesen görgethető; a változatlan, oldalra korlátozott alsó mentési sáv megmarad. Nem értünk el méretcsökkenést kisebb betűkkel, levágott nevekkel, rejtett másodpéldányokkal vagy törölt jogosultsági információval.

### Tesztelés közben javított integrációs részletek

Az első összeillesztésnél a natív fieldset/legend és a korábbi úszó legend-stílus konfliktusa túlcsordulást és a kereső opcióit takaró felületet okozott. A tagságszakasz szemantikus, címmel ellátott section lett; a checkboxok címkéi és a táblázat ARIA-szerkezete megmaradt. Ezután ugyanazon 1536-as nézet scrollWidth értéke 1546 helyett 1536 lett, a keresés ismét kattintható. Az eredeti túlcsordulási és funkcionális elvárásokat nem lazítottuk. A régi tesztek szerepkörcélzása a teljes új hozzáférhető névre/rowgroup-ra mutat, a jogosultsági részlet ellenőrzéséhez pedig előbb valóban megnyitja azt.

A régi nagyított layouttesztben két nem létező szerepkóddal létrehozott szintetikus állapotot a központi modell tényleges dispatch_operator és receiving_operator kódjára javítottuk. A működési és geometriai elvárásai változatlanok. Egy új PHP-teszt kezdetben csak a lista-visszatérési contextben adta át a hozzárendelési raktárt; az eredeti API szerint ez külön assign_warehouse paraméter, ezért a tesztet ehhez a változatlan szerződéshez igazítottuk. A szervert nem módosítottuk a teszt kedvéért.

Egy további regresszió bizonyította, hogy egy félbehagyott raktárkeresés globális adminisztrátori módra váltás után rejtve maradt, mégis blokkolta a böngészős validációt. A közös autocomplete komponens opcionális disabledWhen feltételt kapott; ezt kizárólag a tagságszerkesztő használja az adminisztrátori állapotban elrejtett segédkeresőre. A tényleges tagságok és szerepkörök megmaradnak, visszaváltáskor az eredeti keresés és kiválasztási validáció ismét érvényes. Az új böngészős teszt a javítás előtt hibás, utána sikeres volt. Más keresők alapértelmezett működése változatlan.

Az első teljes, 142 esetből álló futás 141 sikeres és egy hibás tesztet adott. Az egyetlen hiba a régi hozzárendelési teszt elavult DOM-célzása volt: a jelölőnégyzetet a rejtett azonosító közvetlen szülőjében kereste. A célzás most a raktárazonosítóval megjelölt sorra és a teljes szerepkörcímkére mutat. A valódi mentés és a hozzáférési számláló ellenőrzése változatlan maradt; a célzott újrafuttatás 1/1 sikeres, 14,0 másodperc.

### Érintett fájlok

- resources/views/components/warehouse-membership-editor.blade.php (új közös komponens).
- resources/views/components/autocomplete-picker.blade.php (opcionális, kizárólag kliensoldali letiltási feltétel).
- resources/views/users/create.blade.php.
- resources/js/components/user-form.js és resources/css/app.css.
- tests/Browser/membership-matrix.spec.js és membership-matrix-fixture.php (új tartós tesztek).
- tests/Browser/password-layout-fixture.php, password-layout.spec.js és user-management.spec.js.
- tests/Browser/user-module-usability.spec.js (a meglévő hozzárendelési mentést ellenőrző teszt sorcélzása).
- tests/Feature/WarehouseMembershipEditorTest.php (új).
- Ez a dokumentáció.

A password-field, strength worker, policy, központi jogosultsági definíciók, controllerek és szolgáltatások nem változtak. Nem készült migráció, függőségfrissítés, MFA, commit, push vagy ágváltás; a korábbi munkafa megmaradt.

### Záróellenőrzés

| Ellenőrzés | Eredmény |
|---|---|
| Kliensoldali unitok | 10/10 sikeres |
| Új mátrix regressziói | Első öt eset 5/5 sikeres, 19,9 másodperc; az utólag hozzáadott adminisztrátori segédkereső-regresszió külön 1/1 sikeres |
| Korábbi szerkesztési/geometriai célzott futás | 15/15 sikeres |
| Közös editor és változatlan írási határ új Laravel-regressziói | 2/2 sikeres, 22 assertion |
| Teljes Laravel, a végleges módosításokon újrafuttatva | 1681 teszt, 22 508 assertion; siker, 5:15.953 |
| Érintett Playwright, 19 spec egybefüggően | 143/143 sikeres, 8,0 perc; retry nélkül, trace off; mind a hat új mátrixesettel |
| Production build | Sikeres, 2,40 másodperc |
| git diff --check és az új PHP-fájlok szintaxisa | Sikeres |

Az egybefüggő böngészős csomag a vezetői olvasási jogosultságok specifikációját is tartalmazza; ez a korábbi 17 spec mellé az új mátrixszal együtt 19 specifikáció. A teljes alkalmazásszintű Playwright továbbra is a 9/E.9 része. Külön MySQL-/token-/A/B/C konkurencia és külön PDF-futás nem indult, mert sem szerveroldali feltétel/tranzakció, sem PDF-et érintő közös layout nem változott; a teljes Laravel és a meglévő böngészős PDF-előnézettesztek továbbra is részei a regressziónak. A történeti csomageredményeket nem írtuk felül.

A végső, egybefüggő 143/143-as futásban az új hat mátrixteszt mellett a javított hozzárendelési teszt is sikeres. A build a böngészőfutás előtt lezárult. Nyolc viewporton, mindkét oldalsávállapottal és fiókkiadási móddal, valamint 125%/200% szövegnagyítással ellenőriztük a kezelhetőséget. A felső kártyák és a korábbi jelszómező geometriai toleranciáját nem lazítottuk. A mentett szerepköröket tényleges mentéssel és visszaolvasással is ellenőriztük.

Ebben a felületi fázisban nem maradt ismert, javítatlan hiba az ellenőrzött folyamatokban. Tíz vagy több tagság, nagyított szöveg és mobil esetén a természetes görgetés szándékos; tényleges mobilos virtuális billentyűzetet az asztali viewportteszt nem helyettesít. A teljes 9/E.9 alkalmazásszintű futás és a korábban dokumentált npm audit-jelzések külön feladatok maradnak. Az MFA nem kezdődött meg.

A saját ideiglenes mérési specifikációkat, nyers JSON-okat, sikertelen futások diagnosztikai kimeneteit és böngészős eredménykönyvtárakat eltávolítottuk; a tartós tesztek és végső eredménylogok megmaradtak. A migrációk kezdő hashértékeihez képest nincs eltérés. Nem változott a helyi üzleti adatbázis, .env vagy Mailpit; nem történt commit, push, merge vagy ágváltás. A HEAD a005f43 maradt. Friss oldalbetöltésen kívül nincs új migrációs vagy konfigurációs teendő.

## 2026. december 17. – A mátrix utolsó vizuális regressziója

### Reprodukálhatóság és hibaok

A kiinduló production builden, izolált SQLite-adatbázissal, fiktív raktárakkal végzett próba bizonyította a dupla fókuszjelzést. Négy egymást követő egérkattintásnál a checkbox helyesen váltott, a fókuszt megtartotta, és a :focus-visible állapota hamis volt. Ennek ellenére a checkboxon a forms plugin focus árnyéka (fehér 2 px és indigó 4 px), a befoglaló címkén pedig a focus-within:ring-2 külső árnyéka is megjelent. A két jelzés ténylegesen látható volt az ideiglenes, fiktív adatokat tartalmazó kivágaton.

A felhasználó által leírt, csak vékony alsó vonalként visszamaradó renderelési maradványt a headless Chrome ebben a környezetben nem reprodukálta. A dupla fókuszkeret igazolt; a ritka vonalmaradvány Chromium/GPU-újrarajzolási eredete csak feltételezés, nem bizonyított hibaok. DOM- és CSS-állapotból nem állítjuk annak képpontszintű megszűnését. A sorokon nincs ezt indokoló transition, a jelölők ugyanazok a DOM-elemek maradnak; nincs szükség Alpine-állapotcserére vagy újrarenderelésre.

A részletnyitó méretváltozása szintén reprodukálható volt: 1536×864-es nézetben a „Részletek bezárása” felirat miatt a gomb szélessége 73,30-ról 131,19 pixelre, a fő sor magassága 56-ról 100 pixelre nőtt.

### Célzott végleges megoldás

A változás a közös mátrix Blade-komponensére és saját CSS-osztályaira korlátozódik. A címke focus-within gyűrűje és a checkbox külön focus gyűrűje helyett egyetlen, 2 pixeles outline jelenik meg a teljes címkén, kizárólag input:focus-visible állapotnál. A forms plugin inputfókusz-árnyékát és outline-ját csak ezen mátrixcímkén belül semlegesítjük. Billentyűzetes használatkor jól látható jelzés marad, forced-colors módban rendszer-Highlight színnel. Egérrel nincs fölösleges keret; engedélyezett checkbox fölött visszafogott háttérszín jelzi a kattintható területet. Nem változott a legalább 44 px-es címke, nincs blur, időzített újrarajzolás, oldalfrissítés vagy duplikált markup.

A részletnyitó állandó „Részletek” feliratot és az aria-hidden SVG nyíl 180 fokos irányváltását használja. Az aria-expanded, aria-controls és raktárnévvel kiegészített hozzáférhető címke megmaradt. Az asztali műveletoszlop 11 helyett 12 rem széles, hogy a nyíl mellett az Eltávolítás is elférjen. A javított builden a gomb nyitva és csukva is 89,30 px széles, a fő sor 56 px magas, az eltávolítás helyzete változatlan. Mobilon a természetes tördelés megmaradt.

### Hozzáférés-újraellenőrzés

A read-access.js nem változott, és nincs összekötve a mátrix checkbox- vagy részletállapotával. A meglévő mechanizmus a háttérből/visszalépési cache-ből visszatéréskor ellenőriz; hálózati hiba esetén szándékosan elrejti a korábbi adatokat. Egy új regresszió szimulált hálózati hibával előidézte a „A hozzáférés nem ellenőrizhető” panelt, ellenőrizte a fő tartalom és felső sáv rejtettségét, majd sikeres újrapróbálással a jogos nézet és a piszkozat helyreállását. Ez a szándékos biztonsági állapot reprodukciója, nem bizonyíték spontán alkalmazáshibára. A korábbi átirányítási incidenssel nem találtunk bizonyított kapcsolatot; az ellenőrzést nem gyengítettük.

### Érintett fájlok és tesztelés

- resources/views/components/warehouse-membership-editor.blade.php: egyetlen fókuszjelzéshez igazított címke és stabil részletgomb.
- resources/css/app.css: kizárólag mátrixra korlátozott fókusz-/hover-stílus és műveletoszlop.
- tests/Browser/membership-matrix.spec.js: ismételt egérkapcsolás, billentyűzetes fókusz/Tab/Shift+Tab/Space, mobil, disabled állapot, stabil részletgomb/geometria, változatlan mentett szerepkörök.
- tests/Browser/business-read-authorization.spec.js: hálózati hiba miatti fail-closed állapot és újrapróbálás tartós regressziója.
- Ez a dátumozott dokumentáció; a korábbi történeti eredmények változatlanok.

| Ellenőrzés | Eredmény |
|---|---|
| Kiinduló production build diagnosztikája | Dupla keret és 56 → 100 px sormagasság reprodukálva; külön vonalmaradvány nem reprodukálható |
| Javított build diagnosztikája | Egérrel nincs ring/outline, fókusz megmarad; részletnyitásnál 56 → 56 px és azonos gombszélesség |
| Célzott mátrix + olvasási jogosultság Playwright | 14/14 sikeres, 49,5 másodperc, retry nélkül |
| JavaScript-unitok | 10/10 sikeres |
| Production build | Sikeres, 4,22 másodperc; a böngészőfutás előtt lezárult |
| Teljes Laravel | 1681 sikeres teszt, 22 508 assertion, 6:00.284 |
| Érintett Playwright, 20 specifikáció, egybefüggően | 151/151 sikeres, 7,5 perc; retry nélkül, trace off |
| git diff --check | Sikeres |

A teljes alkalmazásszintű Playwright továbbra is 9/E.9. Külön MySQL-/konkurencia- vagy PDF-csomag nem indult, mert sem szerveroldali üzleti/jogosultsági működés, sem PDF-felület nem változott. A kapcsolódó böngészős PDF-előnézetek, geometriai és korábbi fiókbiztonsági regressziók a teljes érintett csomagban szerepelnek. A teljes Laravel a meglévő backendteszteket futtatja, memóriában lévő SQLite-tal. A korlátozott folyamatban a Windows is_readable a létező autoload és más fájlok esetén hamis volt; a PHPUnit emiatt még bootstrap előtt megállt. A változatlan konfigurációval, fájlolvasást engedő futtatási környezetben indított teljes csomag elindult; nem módosítottunk jogosultságot vagy konfigurációt a teszt kedvéért.

Az első teljes böngészős futás 133 sikeres és 18 hibás esetet adott, 10,5 perc alatt. A hibák pontosan két környezeti csoportba estek: kilenc oldalkivonat a meglévő „A jelszóellenőrzés jelenleg nem érhető el” hibát tartalmazta, a másik kilencnél a külső PDF-szövegolvasó indítása spawnSync pdftotext UNKNOWN hibával állt meg. A jelszólista resources/security/common-passwords.sha256 fájlja a korlátozott folyamatban is_readable=false, a fájlolvasást engedő környezetben true eredményt adott, tartalmának kiírása nélkül. A fail-closed jelszóvalidációt nem változtattuk meg. Az azonos 151 esetből álló teljes csomagot új, izolált SQLite-adatbázissal, saját tesztlevelezővel és külön porton újraindítottuk a fájlokat olvasni és a külső szövegolvasót indítani képes környezetben. Nem lazítottunk tesztelvárást vagy időkorlátot; a sikertelen első futást nem számítjuk sikeres ellenőrzésnek.

A megismételt teljes, egybefüggő 151/151-es futás az első kör mind a 18 hibás esetét is sikeresen ellenőrizte, változatlan alkalmazáskóddal és tesztelvárásokkal. A korábbi nyolc viewportos, két oldalsávállapotos, két kiadási módos és 125%/200% szövegnagyításos ellenőrzések is sikeresek; a 2 CSS-pixeles geometriai elvárás változatlan. Az új regresszió külön megkülönbözteti a CSS-fókuszállapotot a tényleges képpontszintű rendereléstől.

Az ellenőrzött működés szempontjából a 9/E.2.3 lezárható. Az eredeti ritka vonalmaradvány itt nem reprodukálható, ezért annak végleges megszűnését nem minősítjük bizonyítottan javítottnak. A helyi kézi ellenőrzéshez a friss build betöltése után ugyanabban a böngészőben többször ki- és be kell kapcsolni a Felügyelő jelölőt, majd Tab/Shift+Tab/Space használattal ellenőrizni az egyetlen látható fókuszjelzést, és nyitni/zárni a Részleteket. Új migráció vagy konfigurációs teendő nincs. Ha az eredeti vonal továbbra is jelentkezik, annak böngésző-/grafikus környezetfüggő vizsgálata külön, célzott folytatást igényel; most nincs erre bizonyíték.

A fiktív adatokkal készített két ideiglenes kivágatot, a diagnosztikai specifikációt, a sikertelen futás kimeneteit, a nyers mérési fájlokat és a saját böngészős eredménykönyvtárakat eltávolítottuk. A tartós tesztek és titkot nem tartalmazó végső eredménylogok megmaradtak. A korábbi munkafa, a helyi üzleti adatbázis, .env, Mailpit, migrációk és függőségek nem változtak ebben a fázisban. Nincs commit, push, merge, ágváltás vagy MFA-fejlesztés; az ág feature/adatvedelmi-es-biztonsagi-velegesites, HEAD a005f43 maradt.

## 2026.12.17. – Továbblépés a 9/E.3 MFA-fázisra

Az MFA külön fejlesztésként épül a fenti jelszópolicyra, stabil mezőkre és fiókbiztonsági állapotokra: [9/E.3 dokumentáció](9-e-3-tobbtenyezos-hitelesites.md). A korábbi teszteredményeket nem írja felül. A közös mező/worker/másolás működése nem kap új üzleti jelentést; az MFA saját autholdalai és titokmentes hibái a meglévő komponenseket használják. A nem reprodukált vonalmaradványt és korábbi átirányítási incidenst az MFA-fejlesztés sem minősíti javítottnak.
