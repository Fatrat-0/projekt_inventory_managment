# MFA – Beállítási életciklus és hibás munkamenetállapotok

Célzott újabb ellenőrzés a 9/E.4.2 előtt, a `feature/adatvedelmi-es-biztonsagi-velegesites` ágon. A felhasználó „MTA” megnevezését a közvetlen előzmények alapján MFA-ként értelmeztük. A korábbi módosítások megmaradtak. Nem változott a helyi üzleti adatbázis, jelszó, MFA-hitelesítő, helyreállítási kódkészlet, alkalmazáskulcs vagy `.env`. Nem történt commit, push, merge vagy ágváltás.

## Igazolt probléma: megszakított, bejelentkezett beállítás visszaállítása

Az önkéntes MFA-beállítást megszakító, már bejelentkezett felhasználó esetén a controller csak az `mfa.enrollment` adatot törölte. A Laravel session ID és a nyilvántartási kötés változatlan maradt. Egy korábban indult kérés késői sessionmentése visszaírhatta a régi beállítást. Az annak megfelelő, helyes kód beküldésével a már megszakított beállítás még aktiválható volt.

Az első tesztsegéd `actingAs()`-t használt, ami a Laravel in-memory guardját állítja, de nem készít valódi bejelentkezési payloadot. A replay ezért először már a hiányzó guard-hitelesítésnél elutasítást kapott. A tesztet valódi jelszavas belépésre javítva a hiba ténylegesen reprodukálódott: 200-as válasz, aktivált MFA és egy `mfa_enabled` esemény keletkezett a megszakított állapotból. A teszt nem támaszkodik pusztán a sessionmezők jelenlétére.

Ez az eset korábban már hitelesített saját munkamenetet, késői payload-visszaírást és a hozzá tartozó helyes kódot igényelt. Nem a TOTP algoritmusának vagy titkosításának megkerülése történt: a beállítás életciklusának szerveroldali lezárása hiányzott.

Javítás:

- A megszakítás közös `Mfa::cancel()` szolgáltatást használ.
- Függő belépésnél továbbra is visszavonja a meglévő `mfa_pending` rekordot és érvényteleníti a Laravel sessiont.
- Bejelentkezett felhasználónál friss user-zár és registry-ellenőrzés után regenerálja a session ID-t, majd ugyanazon publikus UUID kötését forgatja. Másik eszköz munkamenetét nem vonja vissza.
- Ez akkor is megtörténik, ha a megszakítás pillanatában még nincs elmentett enrollment: a később beérkező régi indítókérés sem hozhat vissza beállítást.
- A régi, visszaírt payload a régi kötés miatt nem használható aktiválásra. A jelenlegi, megújult belépés használható marad.
- A már korábban sikeresen aktivált MFA-t a megszakítás nem kapcsolja ki és nem törli a helyreállítási kódjait. Az aktiválás szabályos, korábbi commitját nem vonjuk vissza automatikusan.

## Hibás vagy örökölt állapotok kezelése

Szövegként tárolt, hiányos vagy hibás mezőtípusokat tartalmazó `mfa.pending` és `mfa.enrollment` értékeknél közvetlen tömbindexelés TypeErrorhoz/undefined-key hibához vezethetett. Az új regressziós készlet első futásában ezekből öt szerverhiba jelentkezett.

A szolgáltatás most a mezők elérése előtt ellenőrzi a struktúrát: felhasználó, verziók, időpontok, policy és a szükséges további stringmezők típusát. A hibás függő állapot törlődik; a hibás beállítás törlődik és magyar újrakezdési visszajelzést kap. Az egyszerűen hiányzó pending mező nem törli a meglévő, érvényes MFA-proofot.

Az `MfaState::valid()` nem tömb alakú proofot és nem egész számos időpontot sem fogad el. A normál, szerver által előállított proof változatlanul működik. Ez belső adatminőségi/fail-closed védelem: nem állítjuk, hogy a kliens szabadon szerkesztheti a szerver sessionadatait.

A TOTP, a helyreállítási kódok generálása/fogyasztása, a kódablak, a throttling és a jelszópolicy nem változott. Nem történt kriptográfiai algoritmuscsere, új függőség telepítése vagy adatbázisséma-módosítás.

## Új ellenőrzések

11 Laravel-eset:

- Valódi adatbázisos, hitelesített payload visszaírása és helyes kód beküldése megszakítás után.
- Megszakítás után beérkező régi, helyes jelszavas beállításindítás elutasítása.
- Három hibás pending és három hibás enrollment struktúra biztonságos eldobása.
- Két hibás proof-formátum elutasítása.
- Sikeres aktiválás után a megszakítás nem törli az MFA-t, annak verzióját vagy a tíz kódot.

Két új, külön folyamatot/PDO-kapcsolatot használó, barrieres MySQL-eset:

- `enrollment-cancel-save`: a megszakítás commitja után visszaírt teljes régi sessionadatból a helyes kóddal végzett aktiválás tiltott.
- `enrollment-cancel-start`: a megszakítás commitja után régi sessionből érkező, helyes jelszavas indítás tiltott.

Mindkét eset ellenőrzi az aktuális nyilvántartási rekord megmaradását, a régi kötés elutasítását, valamint az aktivált MFA és sikeres aktiválási audit hiányát.

Az új böngészős eset szerint a beállítás megszakítása után a jelenlegi belépés és a publikus UUID megmarad, míg a korábbi cookie-val külön környezetben megnyitott profil új belépést igényel. Képernyőkép/trace/ZIP nem készült.

## Fájlok

1. `app/Services/Mfa.php`
2. `app/Support/MfaState.php`
3. `app/Http/Controllers/Auth/MfaController.php`
4. `tests/Feature/Auth/MfaLifecycleEdgeTest.php` – új.
5. `tests/Concurrency/sessions.php`
6. `tests/Browser/session-registry.spec.js`
7. `docs/9-e-3-tobbtenyezos-hitelesites.md`
8. `docs/9-e-4-1-edge-case-ellenorzes.md`
9. Ez a jelentés: `docs/9-e-4-1-mfa-utolagos-ellenorzes.md` – új.

## Eredmények

| Ellenőrzés | Eredmény |
|---|---|
| Célzott Laravel MFA/session | 76 teszt, 530 assertion sikeres |
| Teljes Laravel-csomag | 1795 teszt, 23 282 assertion sikeres; 5:33,444 |
| Célzott Playwright: MFA, session-registry, account-security, auth-session, session-restoration | 47/47 sikeres; 4,1 perc; 0 újrapróbálkozás |
| MySQL munkamenet- és beállítási konkurencia | 21/21 sikeres, külön folyamatokkal/kapcsolatokkal |
| Meglévő MySQL MFA-konkurencia | 9/9 sikeres |
| Teljes üzleti MySQL-konkurenciacsomag | 244 sikeres ellenőrzés |
| PHP-szintaxis | 5/5 sikeres |
| Böngészőteszt JavaScript-szintaxisa | sikeres |
| Production build | sikeres, 4,37 s |
| `git diff --check` | sikeres |

A táblázat a végső kódon befejezett futások eredményeit mutatja. Az adatbázisos próbák kizárólag izolált SQLite- vagy saját, véletlen nevű MySQL-adatbázisokat használtak; a MySQL-adatbázisokat a futtatók eltávolították. Az ideiglenes diagnosztikai fájlok eltávolítva. A 9/E.4.2 nem indult el. A vizsgált esetekben nem maradt ismert kritikus MFA-életciklus- vagy konkurenciahiba.

## Korlátok

Az új felhasználói munkamenet-kezelő oldal, a szerepkörös időkorlát és a végleges retention-policy továbbra is külön szakasz. A jelen ellenőrzés nem a teljes alkalmazás összes Playwright-specifikációjának és nem az 570 tesztes MySQL-listanézetcsomagnak az újrafuttatása. A korábbi ilyen eredményeket nem számítjuk új futásnak.

Sessionforgatás után egy másik, korábban megnyitott űrlap elavult CSRF-tokenje újratöltést igényelhet; üzleti kérést nem küldünk újra automatikusan. Már elküldött válasz vagy letöltött dokumentum nem vonható vissza visszamenőlegesen. A korábban dokumentált egyszeri modulnavigációs inicializálási hiba okát ez az audit nem vizsgálta újra.

Új migráció és helyi adatbázismódosítás nem szükséges ehhez a javításhoz. Ha az eredeti `auth_sessions` migráció helyileg még nem futott, az továbbra is az eredeti átállás előfeltétele; itt azt sem alkalmaztuk a Laragon-adatbázisra.
