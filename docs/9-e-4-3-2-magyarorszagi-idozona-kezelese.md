# 9/E.4.3.2/A – Magyarországi időzóna: műszaki felmérés és terv

**Aktuális állapot: felhasználóilag véglegesen lezárva, 2026.12.29., v1.13.** A felhasználó jóváhagyta a továbblépést és elfogadta a dokumentált böngészős korlátokat. Ez általános lezárási döntés, nem egyenként közölt új manuális teszteredmény. B-001/B-067/B-066 Lezárva, D-001 Elfogadva; az állandó UTC és a funkcióbefagyasztás megmarad. A Git-commit/push/main-merge még felhasználói művelet. A legfrissebb állapot a dokumentum végi felhasználói végleges lezárás; az A–C.1 fejezetek saját dátumuk szerinti történeti eredmények, nem új tesztfuttatások vagy most érvényes engedélykérések. A korábbi hibás/kihagyott böngészős eredmények változatlanok.

**II. szakaszban igazolt Git-utókövetés (2026.12.29.):** az időzónaág commitja **2586adc**, main-merge **bda1100** (GitHub PR #64); a korábbi „Git-lezárás hátravan” bejegyzések az akkori állapotot őrzik. Az időzónaszakasz felhasználói és Git-lezárása kész. Aktuális munka feature/kiadas-elotti-velegesites, HEAD bda1100; legfrissebb projektállapot a központi terv **v1.14 / 18.20**. Az időzóna-implementáció nem változott, az elfogadott korlátok miatt nem indult új vizsgálat.

2026.12.26. Kizárólag olvasási felmérés és dokumentáció. Implementáció, konfigurációváltás, migráció, cache-ürítés és regressziós futás nem történt.

## Git és bizonyítékhatár

Tiszta munkafa/üres staging volt a kezdetkor. Aktuális ág feature/idozona-kezeles, HEAD ac999f41c3875a2c7e574c31733e24cfe4501ac9; main ugyanitt, main...HEAD 0/0. A c96a714 „MFA és seassion kezelés” commitot az ac999f4 #63 merge integrálta. Tehát az előző dokumentumok „Git-lezárás még nincs” állítása történeti, a mérföldkő már Gitben is rögzített. A felhasználó egy összevont commitot választott, nem a korábbi kétcommitos javaslatot. A helyileg ismert origin/main is ezt a mergét követi; hálózati ellenőrzés nem történt. A központi terv kiinduló verziója v1.3, e felmérés után v1.4.

A konfiguráció, runtime, kódkövetkeztetés és történeti feltételezés külön bizonyítékszint. Az aktuális konfiguráció nem igazolja önmagában a régi importok/seederek/DB-írások időjelentését. Nem olvastunk személyes rekordokat, nem hoztunk létre próraadatot.

## Környezet és a keretrendszer működése

| Terület | Ellenőrzött tény / korlát |
|---|---|
| Laravel konfiguráció | config/app.php timezone = UTC, nem APP_TIMEZONE környezeti változóból olvas. Egy .env APP_TIMEZONE sor önmagában itt nem állítja át az alkalmazást. |
| PHP CLI | Külön php -r lekérdezéssel UTC. A telepített Laravel LoadConfiguration::bootstrap a config app.timezone értékével hívja a date_default_timezone_set műveletet. Web-SAPI/php.ini külön runtime-igazolás még szükséges. |
| Windows | Get-TimeZone: Central Europe Standard Time, alap UTC+01:00; DST-képes szabály, nem a PHP/DB automatikus időzónája. Nem változott. |
| MySQL-kapcsolat config | config/database.php nem ad timezone opciót. A telepített MySqlConnector csak meglévő timezone kulcs esetén tesz ilyen kapcsolati beállítást. A tényleges DB global/session/system érték külön runtime-kérdés. |
| Carbon | ListingDates és dashboard mutálható Illuminate Support Carbon, elemzések/PlanningTime CarbonImmutable. copy/avoidMutation megtartandó; zónakonverzió nem módosíthatja mellékhatással az eredeti határidőt. |
| Eloquent tárolás | HasAttributes::fromDateTime formázza az értéket getDateFormat szerint; Connection::prepareBindings DateTime értéket szintén formáz, nem végez univerzális automatikus UTC-konverziót. A helyi Carbon-objektum átadása önmagában nem biztosít UTC SQL-literált. |
| Eloquent olvasás | datetime/immutable_datetime castok, created_at/updated_at automatikus date mezők; a zóna nélküli SQL-szöveget a környezeti értelmezés befolyásolja. fromDateTime/serializeDate eltérő szerződés. |
| JSON | HasAttributes::serializeDate Carbon/CarbonImmutable toJSON-t használ; szolgáltatások gyakran explicit toISOString-et adnak. Ez UTC/Z időpillanatot adhat, de a hibásan értelmezett SQL-időpillanatot nem javítja meg. Egyedi formázott mezők és JSON-snapshotok külön leltározandók. |
| SessionPresentation | dateTime a config app.timezone szerint formáz Y.m.d. H:i alakban; kezdeti HTML és későbbi JSON presentation közös. A formátum már megfelelő, jelenleg UTC-kijelzés, nem magyar helyi konverzió. |
| JavaScript | new Date explicit Z/offset időpillanattal biztonságosan értelmezhető; offset nélküli szöveg böngészőzónától függhet. Több Intl formatter explicit Budapest, warehouse-load-check.js viszont nem ad timeZone-t. A hu-HU locale nem időzóna. |

A MySQL TIMESTAMP a kapcsolati zóna szerint konvertálhat íráskor/olvasáskor, DATETIME zóna nélküli naptári érték. UTC app + nem UTC DB session ezért önmagában nem igazolt egységes UTC-tárolás. A történeti TIMESTAMP és DATETIME sorokra külön provenance szükséges; puszta megjelenített óraeltérés nem bizonyít hibát vagy javítási eltolást. SQLite teszt ezt a MySQL-sajátosságot nem modellezi.

## Mezők és fogalmak

| Fogalom | Meglévő példák / szabály |
|---|---|
| Abszolút időpillanat | created_at/updated_at; auth_sessions login/authenticated/mfa/last_seen/last_activity/expires/revoked; users email_verified/deactivated/mfa_confirmed; account_actions expires/consumed; tokenek; audit occurred_at; fuvarok/feladatok indítás/lezárás/feladás/átvétel/betárolás/mérés. UTC-normalizált szerződés javasolt. |
| Üzleti határidő időpillanatként | transfer_intents.requested_arrival_at és shipments.planned_departure_at; DATETIME, a UI magyar naptári bemenetből explicit offsetet küld. |
| Önálló helyi üzleti dátum | transfer_intents.requested_arrival_date DATE. Nem konvertálható automatikusan UTC éjféllé. A datetime és a date-only mód külön marad. |
| Időtartam / számláló | Idle/absolute/restricted másodpercek, MFA timestep, friss hitelesítés, limiter TTL. Nem helyi óra, DST-től nem nyúlhat/rövidülhet. |
| Unix-idő | sessions.last_activity; cache/cache_locks.expiration; jobs reserved/available/created_at; MFA clock/timestep, kliens/server epochok. Nem szabad kézi +1/+2 órát adni hozzájuk. |
| JSON-ba mentett időpont | ShipmentDispatch snapshot, ShipmentPlanOperation/ShipmentReceipt/putaway result és hasonló idempotens eredmény; explicit ISO dátumok és történeti pillanatképek. Nem globális szövegcserével javítandók. |
| Megjelenített szöveg | SessionPresentation, Blade format, PDF, értesítő, Intl output. Nem tárolási vagy jogosultsági formátum. |

A migrációs deklarációk teljes időmező-leltára lent szerepel, a timestamps rövidítés created_at+updated_at párt jelent. Az ismételt Schema::table/change történeti átállás, nem új mező. A migráció nem azonos a ténylegesen telepített sémával. Külön TIME deklaráció nem került elő; DATE-ként a requested_arrival_date szerepel. useCurrent például workflow/audit és failed_jobs mezőnél adatbázisóra-függést jelent. Default CURRENT_TIMESTAMP, timestamp vs datetime és kapcsolat-zóna együtt vizsgálandó.

## Érintett működés és igazolt következetlenségek

| Terület / fájlcsalád | Mostani jelentés / tervezett érintettség |
|---|---|
| ListingDates; átmozgatás/fuvar/feladat listák | App-időzónából képzett dátumhatárok. Már >= kezdő és < következő nap van; ezt megőrizve kell budapesti határból UTC-t képezni. |
| MovementListing | Normál lista UTC, partner_analysis=1 esetén Budapest nap. Ugyanaz a date_from/date_to más tartományt jelenthet a két belépési útban. Presetek Carbon::today app-zónából. |
| DashboardOverview | now/asOf app-zóna, startOfDay; SQL DATE(created_at) csoportosítás. A WHERE határ javítása önmagában nem teszi magyarrá a napi csoportokat. |
| ProductAnalysisController/PartnerAnalysisController, ProductAnalytics/PartnerAnalytics | Már Budapest szerinti helyi nap/UTC lekérdezési határ és napi/heti/havi bucket. Ezt újrahasználni, nem visszaváltani app-UTC napokra. |
| Készlet-, termék-, partner-, kategória/raktár adatok | Eseményidők és auditok megjelenítése érintett. Jelenlegi fizikai készlet/kapacitás nem új időfüggő egyenleg, nem vezetünk be történeti készlettáblát. Rendezés az eredeti időpillanaton, nem formázott szövegen történjen. |
| Fuvar/igény időbevitel | PlanningTime::parse offset nélküli API-t UTC-ként kezeli; planning-time.js datetime-local inputot Budapestként old fel, explicit offsetet ad. Nulla/két találat esetén elutasítja a DST-problémás percet. Nem hiányzó funkció, szerződése megőrzendő. |
| Raktári munkafelületek | picking/receiving/putaway/shipment JS többnyire explicit Budapest; terhelésellenőrző formatter böngészőzóna-függő. Blade-ben explicit Budapest és sima format egyaránt van. |
| PDF/nyomtatás/export | ReportPdfController több helyen now(Budapest) exportidőt ad, számos más PDF/Blade saját formatot használ. Exportidő, üzleti szűrő és eseményidő külön egységesítendő, az adatscope nem változik. Valódi CSV csak tényleges route esetén kerüljön a végrehajtási leltárba, nem feltételezünk új exportot. |
| Auth/session/MFA/token/limiter/audit | Epoch és eltelt másodperc a védelmi alap; megjelenítés külön. Remember-me ki van vezetve, nem újra bevezetendő időzónás eszközfunkció. AccountActions/PasswordLinks/Mfa/SessionRegistry/UserAccessEvent és friss hitelesítés lejáratai változatlanul ellenőrzendők. |
| Üzemeltetés | Laravel queue/cache/failed_jobs struktúra és logging config létezik. Saját automatikus auth-session cleanup/backup scheduler még nincs igazolva; E7/I/K későbbi tételek, nem most áttervezett létező jobok. Külső cron/backup időzónája ismeretlen. |

Mai/elmúlt 7/30 nap/aktuális hónap preset létezik; tegnap/aktuális hét/év általános listapresetet nem azonosítottunk. Heti/havi aggregáció létezik a statisztikában. A teszttervben a tegnapi/hét/év határ ettől még értelmes közös időszak-segédpróba, nem új gomb megrendelése.

## Javasolt architektúra, még jóváhagyásra vár

| Szempont | A: app UTC + közös üzleti/megjelenítési zóna | B: app Budapest + külön UTC tárolási védelem |
|---|---|---|
| Tárolás/Eloquent | Meglévő írási alaphoz közelebb; helyi határokat explicit utc-ra konvertálni kell. DB session külön igazolás/beállítás szükséges. | now és model timestamp helyi lehet; UTC DB session önmagában nem konvertálja a PHP-ból formázott helyi sztringet. Minden írási/cast/binding ág auditja szükséges. |
| Biztonság/történet | Kisebb szemantikai változás az epoch/UTC alapban; történeti bizonytalanságot ez sem oldja meg. | Több implicit parse/timestamp/read változik egyszerre, nagyobb régiadat/session/audit regressziós felület. |
| Napok/UI/admin | Közös Budapest interval és presenter szükséges, új adminlista erre épülhet. | Sok implicit nap lokálissá válik, de vegyes explicit UTC/JS/PDF nem javul automatikusan. |
| Karbantartás/teszt | Explicit két fogalom; lint/review és közös helper kell a szórt zónasztringek helyett. | Látszólag egyszerűbb config, ténylegesen szélesebb storage-szabvány/cast megoldás. |
| Telepítés | CLI/web/worker app UTC, DB kapcsolat UTC csak előzetes adatvizsgálat után, IANA üzleti zóna/tzdata ellenőrzés. | Szintén DB/tzdata, plusz minden writer garantált normalizálása. |

**A változat javasolt**, nem pusztán kevesebb config miatt, hanem mert elkülöníti az időpillanatot a helyi üzleti naptártól, és védi a már stabil auth/írási alapot. Nem felhasználónként választható zónarendszer. Új közös üzleti/display konfiguráció (Europe/Budapest) és szűk helper/presenter javasolt; SessionPresentation újrahasználható. Az app UTC maradna. DB-kapcsolat +00:00 opció csak történeti TIMESTAMP-hatásvizsgálat után vezethető be; ebben a fázisban semmit nem állítottunk át.

A magyar napból először helyi kezdőpont és következő helyi nap kezdete készül, majd mindkettő külön UTC-konverzió: [kezdő, következő_kezdő). Nem UTC kezdő +86400, nem endOfDay tizedes-pontosságra támaszkodás. SQL WHERE column >= ? AND column < ? indexbarát; nem minden sor CONVERT_TZ/DATE függvényen szűrendő. Csoportosításnál külön döntés: meglévő PHP-bucket újrahasználása vagy kontrollált DB időzónatábla/expresszió méréssel; MySQL és SQLite paritás szükséges, nincs korlátlan nyers mozgásbetöltés.

## DST és regressziós terv

- 2026-01-15 08:00Z → 09:00 Budapest; 2026-07-15 08:00Z → 10:00; július 15. 22:30Z → július 16. 00:30. Magyar formátum továbbra is 2026.01.05. 08:03.
- Március 29. helyi nap UTC-határa március 28. 23:00Z → március 29. 22:00Z: 23 óra. Helyi 02:30 nem létezik; 00:59:59Z → 01:59:59+01, 01:00Z → 03:00+02.
- Október 25. helyi nap október 24. 22:00Z → október 25. 23:00Z: 25 óra. Helyi 02:30 két időpillanat (00:30Z és 01:30Z). Javasolt a meglévő UI-elutasítás megőrzése; explicit offsetes API csak érvényes szerződés alapján. Ne a Carbon automatikus normalizálása válasszon csendben időpillanatot.
- Hónap/évhatár, szökőnap, éjfél előtti/utáni esemény, kezdő befoglalva/vég kizárva, DATE változatlan, két őszi azonos helyi perc sorrendje. Ambiguus kijelzésnél részletes időzónajel/offset megfontolandó, nem a már elfogadott alapformátum önkényes átírása.
- Laravel unit: presenter/interval/DST/parse; feature: lista–diagram–PDF egyezés, szerepkörös scope, érvénytelen input és dátum nélküli állapot.
- Izolált MySQL: UTC és eltérő session-zóna a teszt saját kapcsolataiban, TIMESTAMP/DATETIME/defaultok/cast/JSON körbeírás és meglévő adatos migrációs próba. SQLite külön regresszió, nem MySQL-bizonyíték. Indexterv/lekérdezésszám és nagy adatos aggregáció mérendő.
- JS-unit: explicit ISO és planning-time DST, presenter nincs böngészőzónára utalva. Playwright Chromium/Firefox/WebKit × UTC/Budapest/America-New_York, ugyanazon időpillanat azonos magyar kijelzés és dátumszűrő.
- Biztonsági regresszió: változatlan epoch/idle/abszolút/MFA/TOTP/timestep/fresh-auth/token/limiter TTL, renew nem indítja újra az abszolút időt, több fül/offline/késői válasz/dirty/spinner/fókusz/scroll. Az adatbázis-lejáratrögzítés marad észlelési idő, nem visszadátumozás.
- Manuális: web + CLI/worker külön runtime; fuvar datetime és date-only input, naptári preset, dashboard/elemzés/PDF, normál/budapesti zónától eltérő eszköz. Valós DST-t izolált órával modellezni, nem a gép/app normál óráját állítgatni. Fizikai/a11y próbák B-003/B-004 alatt megmaradnak.

## Implementációs felbontás – most nincs végrehajtás

| Rész | Cél/fájlok/változtatás | Függőség és kockázat | Elfogadás/automatizált és kézi próba |
|---|---|---|---|
| B – Történeti/kapcsolati bizonyítás | DB global/session/system, tényleges séma/defaultok, import/seed/korábbi környezet és ismert időpontú esemény provenance. deploy/config dokumentáció. | Adatgazdai bizonyíték; timestamp session-váltás látható órát tolhat. | Read-only előtte/utána minták izolált másolaton; nincs üzleti adatkorrekció. Kézi adatgazdai egyeztetés. |
| C – Közös alap | Új üzleti/display config és idősegéd; SessionPresentation bővítése; szükség esetén database.php connection timezone. | Architektúra jóváhagyása és B eredménye. | Unit: explicit instant/DATE/interval/DST/NULL; web és CLI ellenőrzés. Nincs időtartamváltozás. |
| D – Lekérdezések | ListingDates, MovementListing, DashboardOverview; analysis controllerek és Product/PartnerAnalytics közös határai. | C; bucket és where nem keverhető. | Izolált MySQL/SQLite peremadatok, indexterv/N+1; UI-lista/diagram/riport darabszám egyezés. |
| E – Megjelenítés és input | Blade/PDF/export/e-mail; warehouse-load-check és többi Intl; planning-time/PlanningTime megtartott offset-szerződés. | C/D, teljes alábbi fájlleltár szerinti átvezetés. | Három motor/eltérő zónák, kezdeti HTML–JSON egyezés, PDF szöveg és kézi munkafolyamat. Számítás/rangsor/jog nem változik. |
| F – Integráció/telepítés | Releváns auth/üzleti/PDF tesztek, cache/worker/tzdata/deploy runbook. | C–E és provenance. | Célzott, majd indokolt teljes csomag, MySQL-konkurencia; történeti adatok változatlanok, készlettranzakciók semlegesek. Éles configváltoztatás külön utasítás. |

Nem indokolt automatikus séma- vagy adatmigráció az alap megjelenítési/napkezelési feladathoz. Ha történeti hiba bizonyított, külön korrekciós terv/mentés/izolált próba/jóváhagyás szükséges. A JSON-idempotens történeti válaszok és auditesemények utólagos átírása nem alapértelmezett megoldás.

## Döntések és továbbvitt feladat

D-001 továbbra is nyitott: A/B architektúra jóváhagyása, történeti források és DB-session változtatás hatása. Offset nélküli API-t nem szabad hallgatólagosan Budapestként újraértelmezni; meglévő UTC-szerződés és date-only mód maradjon. Csoportosítás módja teljesítménymérés alapján. Nincs új felhasználói időzónaválasztó vagy hiányzó presetgomb követelmény.

B-001 Folyamatban: A felmérés elkészült, implementáció nincs. Új B-066: történeti időbélyegek/DB-kapcsolati zóna igazolása és esetleges külön adatkorrekciós döntés, Ellenőrizendő. Ezt az A jelentés nem zárja le a jelenlegi app-configból. A korábbi 65 tétel/12 döntés megmarad; B-062 Git-lezárás a c96a714/ac999f4 bizonyítékával lezárható. E4.4/E4.5 és B-002/003/004/007/011 nem e felmérésben teljesült.

**Az implementáció előkészíthető, de automatikusan nem kezdhető el:** architektúra-jóváhagyás és a DB/történeti bizonyíték rendezése szükséges. Nincs most regressziós futás/build/telepítés. Csak két dokumentum módosítása engedélyezett.

## Migrációs időmező-leltár (forrás, nem runtime séma)

| Migráció és sor | Deklaráció |
|---|---|
| 0001_01_01_000000_create_users_table.php:18 | `$table->timestamp('email_verified_at')->nullable();` |
| 0001_01_01_000000_create_users_table.php:21 | `$table->timestamps();` |
| 0001_01_01_000000_create_users_table.php:27 | `$table->timestamp('created_at')->nullable();` |
| 0001_01_01_000002_create_jobs_table.php:44 | `$table->timestamp('failed_at')->useCurrent();` |
| 2026_03_03_131338_create_categories_table.php:17 | `$table->timestamps();` |
| 2026_03_03_131408_create_warehouses_table.php:18 | `$table->timestamps();` |
| 2026_03_03_131412_create_products_table.php:23 | `$table->timestamps();` |
| 2026_03_03_150311_create_stocks_table.php:25 | `$table->timestamps();` |
| 2026_03_03_150323_create_inventory_movements_table.php:22 | `$table->timestamps();` |
| 2026_03_21_181204_create_partners_table.php:20 | `$table->timestamps();` |
| 2026_03_23_145111_create_inventory_transfers_table.php:28 | `$table->timestamps();` |
| 2026_10_28_120000_add_movement_audit_and_requests.php:22 | `$table->timestamps();` |
| 2026_10_28_170000_create_shipments.php:19 | `$table->timestamp('started_at')->nullable();` |
| 2026_10_28_170000_create_shipments.php:20 | `$table->timestamp('finished_at')->nullable();` |
| 2026_10_28_170000_create_shipments.php:21 | `$table->timestamps();` |
| 2026_10_28_170000_create_shipments.php:29 | `$table->timestamp('received_at')->nullable();` |
| 2026_10_28_170000_create_shipments.php:30 | `$table->timestamps();` |
| 2026_10_28_170000_create_shipments.php:40 | `$table->timestamps();` |
| 2026_10_28_170000_create_shipments.php:49 | `$table->timestamps();` |
| 2026_10_30_120000_add_archived_at_to_partners_table.php:12 | `$table->timestamp('archived_at')->nullable()->index();` |
| 2026_11_04_120000_add_return_quality_control.php:33 | `$table->timestamps();` |
| 2026_11_07_120000_add_warehouse_locations_and_capacity.php:21 | `$table->timestamps();` |
| 2026_11_07_120000_add_warehouse_locations_and_capacity.php:32 | `$table->timestamps();` |
| 2026_11_07_130000_create_warehouse_placement_requests.php:14 | `$table->timestamp('created_at');` |
| 2026_11_08_100000_add_warehouse_storage_systems.php:28 | `$table->timestamps();` |
| 2026_11_11_120000_create_product_packagings_table.php:21 | `$table->timestamps();` |
| 2026_11_12_100000_create_warehouse_memberships_table.php:16 | `$table->timestamps();` |
| 2026_11_12_101000_create_transfer_intents_table.php:20 | `$table->dateTime('requested_arrival_at');` |
| 2026_11_12_101000_create_transfer_intents_table.php:27 | `$table->timestamps();` |
| 2026_11_12_102000_create_transfer_workflow_events_table.php:19 | `$table->timestamp('occurred_at')->useCurrent();` |
| 2026_11_13_100000_make_transfer_intent_arrival_optional.php:28 | `$table->dateTime('requested_arrival_at')->nullable($nullable)->change();` |
| 2026_11_13_100000_make_transfer_intent_arrival_optional.php:40 | `$table->dateTime('requested_arrival_at')->nullable($nullable)->change();` |
| 2026_11_14_100000_create_transfer_stock_reservations_table.php:20 | `$table->timestamp('reserved_at');` |
| 2026_11_14_100000_create_transfer_stock_reservations_table.php:22 | `$table->timestamp('released_at')->nullable();` |
| 2026_11_14_110000_create_warehouse_transfer_tasks_table.php:25 | `$table->timestamp('started_at')->nullable();` |
| 2026_11_14_110000_create_warehouse_transfer_tasks_table.php:26 | `$table->timestamp('completed_at')->nullable();` |
| 2026_11_14_110000_create_warehouse_transfer_tasks_table.php:27 | `$table->timestamps();` |
| 2026_11_14_111000_create_warehouse_transfer_allocations_table.php:28 | `$table->timestamp('performed_at');` |
| 2026_11_15_090000_add_transfer_intent_shipment_planning.php:14 | `$table->dateTime('planned_departure_at')->nullable();` |
| 2026_11_15_090000_add_transfer_intent_shipment_planning.php:27 | `$table->dateTime('assigned_at');` |
| 2026_11_15_090000_add_transfer_intent_shipment_planning.php:29 | `$table->dateTime('detached_at')->nullable();` |
| 2026_11_15_090000_add_transfer_intent_shipment_planning.php:48 | `$table->dateTime('occurred_at');` |
| 2026_11_15_100000_add_shipment_cargo_preparation.php:22 | `$table->timestamps();` |
| 2026_11_15_100000_add_shipment_cargo_preparation.php:33 | `$table->dateTime('occurred_at');` |
| 2026_11_15_100000_add_shipment_cargo_preparation.php:58 | `$table->dateTime('confirmed_at')->nullable();` |
| 2026_11_15_100000_add_shipment_cargo_preparation.php:59 | `$table->timestamps();` |
| 2026_11_15_100000_add_shipment_cargo_preparation.php:70 | `$table->dateTime('confirmed_at');` |
| 2026_11_15_110000_add_shipment_dispatch_and_transit.php:11 | `Schema::table('warehouse_transfer_tasks', fn (Blueprint $table) => $table->dateTime('dispatched_at')->nullable());` |
| 2026_11_15_110000_add_shipment_dispatch_and_transit.php:25 | `$table->dateTime('dispatched_at');` |
| 2026_11_15_110000_add_shipment_dispatch_and_transit.php:46 | `$table->timestamps();` |
| 2026_11_15_120000_add_shipment_receiving.php:22 | `$table->dateTime('received_at');` |
| 2026_11_15_130000_add_shipment_receipt_putaway.php:34 | `$table->dateTime('placed_at');` |
| 2026_11_20_100000_create_manual_receipt_batches_and_putaways.php:19 | `$table->dateTime('closed_at')->nullable();` |
| 2026_11_20_100000_create_manual_receipt_batches_and_putaways.php:20 | `$table->timestamps();` |
| 2026_11_20_100000_create_manual_receipt_batches_and_putaways.php:48 | `$table->dateTime('placed_at');` |
| 2026_11_20_110000_create_warehouse_relocations_table.php:39 | `$table->dateTime('relocated_at');` |
| 2026_11_23_100000_create_warehouse_load_verifications.php:33 | `$table->dateTime('measured_at');` |
| 2026_11_24_090000_add_requested_arrival_date_to_transfer_intents.php:12 | `$table->date('requested_arrival_date')->nullable();` |
| 2026_11_24_120000_add_account_access_state_to_users_table.php:12 | `$table->timestamp('deactivated_at')->nullable();` |
| 2026_11_24_130000_add_user_management_and_access_events.php:21 | `$table->timestamp('occurred_at');` |
| 2026_12_15_000002_create_account_actions.php:17 | `$table->timestamp('expires_at');` |
| 2026_12_15_000002_create_account_actions.php:18 | `$table->timestamp('consumed_at')->nullable();` |
| 2026_12_15_000002_create_account_actions.php:20 | `$table->timestamps();` |
| 2026_12_17_000001_add_multi_factor_authentication.php:12 | `$table->timestamp('mfa_confirmed_at')->nullable();` |
| 2026_12_17_000001_add_multi_factor_authentication.php:22 | `$table->timestamp('used_at')->nullable();` |
| 2026_12_18_000001_create_auth_sessions.php:17 | `$table->timestamp('login_at')->nullable();` |
| 2026_12_18_000001_create_auth_sessions.php:18 | `$table->timestamp('authenticated_at')->nullable();` |
| 2026_12_18_000001_create_auth_sessions.php:19 | `$table->timestamp('mfa_at')->nullable();` |
| 2026_12_18_000001_create_auth_sessions.php:23 | `$table->timestamp('last_seen_at');` |
| 2026_12_18_000001_create_auth_sessions.php:24 | `$table->timestamp('last_activity_at')->nullable();` |
| 2026_12_18_000001_create_auth_sessions.php:25 | `$table->timestamp('expires_at');` |
| 2026_12_18_000001_create_auth_sessions.php:30 | `$table->timestamp('revoked_at')->nullable();` |

## Megjelenítési és feldolgozási fájlleltár

A formázási/parse minták teljes forráskeresési találatlistája; egy találat nem automatikusan hibás és nem mind változtatandó. Különösen a toLocaleString számformázás nem dátumkezelés. A végrehajtási review szűri a szükséges sorokat.

- `app/Http/Controllers/ExportController.php`: 47, 67, 107, 149
- `app/Http/Controllers/InventoryMovementController.php`: 308
- `app/Http/Controllers/InventoryTransferController.php`: 252
- `app/Http/Controllers/PartnerAnalysisController.php`: 33, 34
- `app/Http/Controllers/ProductAnalysisController.php`: 39, 40
- `app/Models/ManualReceiptBatch.php`: 36
- `app/Models/ShipmentReceiptPutaway.php`: 52
- `app/Models/Vehicle.php`: 49, 50
- `app/Models/WarehouseLocation.php`: 124
- `app/Queries/DashboardOverview.php`: 48, 81
- `app/Queries/MovementListing.php`: 135
- `app/Queries/PartnerAnalytics.php`: 55
- `app/Queries/ProductAnalytics.php`: 65, 69, 72
- `app/Services/PutawayTaskListing.php`: 52
- `app/Services/SessionRegistry.php`: 351, 352, 353, 355
- `app/Services/ShipmentCargoPreparation.php`: 173, 196
- `app/Services/ShipmentDispatchService.php`: 62, 113, 117
- `app/Services/ShipmentPlanningService.php`: 476, 477, 482, 512
- `app/Services/ShipmentPlanReader.php`: 108, 180, 217, 218, 229, 231, 251
- `app/Services/ShipmentPlanReadiness.php`: 44
- `app/Services/ShipmentReceiptPutawayReader.php`: 41
- `app/Services/ShipmentReceiving.php`: 191, 196, 202
- `app/Services/ShipmentReceivingReader.php`: 273, 313, 355, 356, 365, 377
- `app/Services/TransferStockReservationService.php`: 156
- `app/Services/TransferWorkflowOperations.php`: 126
- `app/Services/VehicleRegistry.php`: 184
- `app/Services/WarehouseCapacity.php`: 387, 389
- `app/Support/ListingDates.php`: 31
- `app/Support/PdfPresentation.php`: 13
- `app/Support/PlanningTime.php`: 20
- `app/Support/ProductAnalysisPresentation.php`: 45, 53, 59
- `app/Support/ProductPdfPresentation.php`: 33, 34
- `app/Support/SessionPresentation.php`: 14
- `app/Support/StockQuantity.php`: 7, 9
- `app/Support/StockStatisticsCharts.php`: 17, 32
- `app/Support/StockValue.php`: 21
- `app/Support/TransferIntentDisplay.php`: 43, 46
- `app/Support/WaitingDuration.php`: 21
- `app/Support/WarehouseStatisticsReport.php`: 44, 50, 69, 78, 80
- `resources/views/categories/analytics.blade.php`: 3, 13
- `resources/views/categories/form.blade.php`: 6
- `resources/views/categories/master-minimums.blade.php`: 2, 3
- `resources/views/categories/minimum-progress.blade.php`: 6, 8
- `resources/views/categories/statistics-cell.blade.php`: 3, 4, 5, 7
- `resources/views/categories/statistics-details.blade.php`: 6, 7, 9, 11
- `resources/views/categories/statistics-status.blade.php`: 2
- `resources/views/categories/statistics.blade.php`: 36
- `resources/views/components/dashboard-list.blade.php`: 36
- `resources/views/components/dashboard-panel-header.blade.php`: 6
- `resources/views/components/mfa-countdown.blade.php`: 6
- `resources/views/components/operation-status-filters.blade.php`: 6
- `resources/views/components/page-toolbar.blade.php`: 4
- `resources/views/components/session-time.blade.php`: 4
- `resources/views/components/stock-distribution.blade.php`: 7
- `resources/views/dashboard/activity.blade.php`: 29, 30, 31, 61, 67
- `resources/views/dashboard/category-row.blade.php`: 2, 3, 4
- `resources/views/dashboard/chart-days.blade.php`: 4, 17, 18
- `resources/views/dashboard/movement-row.blade.php`: 3, 5
- `resources/views/dashboard/product-row.blade.php`: 4, 9, 10
- `resources/views/dashboard/replenishment-row.blade.php`: 5, 7, 13
- `resources/views/dashboard/stock-summary.blade.php`: 5, 7
- `resources/views/dashboard/tasks.blade.php`: 4, 6, 13, 14, 16, 23, 24, 31
- `resources/views/dashboard/transfer-row.blade.php`: 3, 6
- `resources/views/dashboard/warehouse-row.blade.php`: 4, 10
- `resources/views/dashboard.blade.php`: 7
- `resources/views/layouts/tasks.blade.php`: 9, 10
- `resources/views/movements/cards.blade.php`: 10, 11
- `resources/views/movements/confirm-scrap.blade.php`: 8
- `resources/views/movements/index.blade.php`: 12, 13, 89, 94
- `resources/views/movements/quality.blade.php`: 4, 5, 40, 41
- `resources/views/movements/return-history.blade.php`: 10, 16, 17
- `resources/views/movements/return.blade.php`: 13, 16, 17, 35
- `resources/views/movements/show.blade.php`: 34, 36, 43, 44, 61, 71, 72, 104
- `resources/views/partners/statistics-field.blade.php`: 12, 15, 17
- `resources/views/partners/statistics.blade.php`: 6, 19, 25
- `resources/views/pdf/category-details.blade.php`: 7, 36, 39, 41, 46
- `resources/views/pdf/category-minimums.blade.php`: 12, 13
- `resources/views/pdf/category-statistics.blade.php`: 4
- `resources/views/pdf/chart-legend.blade.php`: 5, 11
- `resources/views/pdf/intents.blade.php`: 7
- `resources/views/pdf/inventory.blade.php`: 96, 104, 112, 113, 121, 125
- `resources/views/pdf/loading-plan.blade.php`: 9, 15
- `resources/views/pdf/manifest.blade.php`: 10, 31, 33
- `resources/views/pdf/movements.blade.php`: 82, 155, 156
- `resources/views/pdf/partner-statistics.blade.php`: 9, 15, 26, 34
- `resources/views/pdf/picking.blade.php`: 6, 9
- `resources/views/pdf/product-analysis.blade.php`: 4, 5
- `resources/views/pdf/product-flow.blade.php`: 13
- `resources/views/pdf/putaway.blade.php`: 4, 7
- `resources/views/pdf/quality.blade.php`: 5, 7, 15
- `resources/views/pdf/receiving.blade.php`: 4, 6
- `resources/views/pdf/replenishment.blade.php`: 7, 17, 26
- `resources/views/pdf/shared-header.blade.php`: 2, 6
- `resources/views/pdf/stock-shortages.blade.php`: 15, 16
- `resources/views/pdf/stock-statistics.blade.php`: 6, 13, 30
- `resources/views/pdf/stock.blade.php`: 13, 15, 18, 25, 27
- `resources/views/pdf/transfer.blade.php`: 34
- `resources/views/pdf/warehouse-inventory.blade.php`: 29, 33, 40, 42
- `resources/views/pdf/warehouse-statistics.blade.php`: 4
- `resources/views/products/abc.blade.php`: 5, 12
- `resources/views/products/analysis-field.blade.php`: 9, 12, 16, 26, 29
- `resources/views/products/chart-tooltip.blade.php`: 4
- `resources/views/products/flow-chart.blade.php`: 17, 30
- `resources/views/products/index.blade.php`: 213, 232, 245, 252, 279, 287, 323, 342, 356, 363
- `resources/views/products/show.blade.php`: 15, 18, 23, 24, 31, 33, 37
- `resources/views/products/statistics.blade.php`: 9, 19
- `resources/views/profile/partials/mfa.blade.php`: 15
- `resources/views/quality-returns/index.blade.php`: 13, 14, 18, 47, 51, 55, 68, 75, 78
- `resources/views/shipments/index.blade.php`: 10, 66
- `resources/views/shipments/plan-receiving.blade.php`: 17, 19
- `resources/views/shipments/plan.blade.php`: 56
- `resources/views/shipments/receiving.blade.php`: 14, 15
- `resources/views/shipments/show.blade.php`: 30, 41, 45
- `resources/views/stock/availability-analysis.blade.php`: 12, 16
- `resources/views/stock/availability.blade.php`: 4, 6, 24
- `resources/views/stock/cards.blade.php`: 13
- `resources/views/stock/index.blade.php`: 16, 22
- `resources/views/stock/minimum.blade.php`: 8
- `resources/views/stock/quarantine.blade.php`: 2
- `resources/views/stock/replenishment.blade.php`: 4, 7, 10
- `resources/views/stock/shortage-field.blade.php`: 10, 13, 20
- `resources/views/stock/statistics.blade.php`: 20, 23
- `resources/views/stock/table.blade.php`: 17
- `resources/views/transfer-intents/index.blade.php`: 11, 88
- `resources/views/transfer-intents/preparation.blade.php`: 3
- `resources/views/transfer-intents/show.blade.php`: 107, 136
- `resources/views/transfers/cards.blade.php`: 10, 11
- `resources/views/transfers/index.blade.php`: 13, 34, 36
- `resources/views/transfers/show.blade.php`: 11, 12, 36, 41
- `resources/views/users/cards.blade.php`: 16
- `resources/views/users/index.blade.php`: 18, 67
- `resources/views/users/show.blade.php`: 21, 22, 70, 110
- `resources/views/warehouse-picking/index.blade.php`: 12
- `resources/views/warehouse-putaway/index.blade.php`: 11, 91
- `resources/views/warehouse-putaway/show.blade.php`: 45, 48, 49
- `resources/views/warehouse-receiving/index.blade.php`: 8, 9
- `resources/views/warehouse-relocations/index.blade.php`: 8, 55
- `resources/views/warehouse-relocations/show.blade.php`: 4, 20
- `resources/views/warehouses/index.blade.php`: 34, 47
- `resources/views/warehouses/load-checks/index.blade.php`: 8
- `resources/views/warehouses/local-stock.blade.php`: 16, 19
- `resources/views/warehouses/locations/capacity-summary.blade.php`: 12
- `resources/views/warehouses/locations/system-capacity.blade.php`: 5
- `resources/views/warehouses/product-count.blade.php`: 2, 5
- `resources/views/warehouses/show.blade.php`: 30, 31, 33, 70
- `resources/views/warehouses/statistics-chart.blade.php`: 18, 21
- `resources/views/warehouses/statistics.blade.php`: 41
- `resources/views/warehouses/transit.blade.php`: 6
- `resources/js/components/activity-chart.js`: 28
- `resources/js/components/movement-form.js`: 29
- `resources/js/components/planning-time.js`: 1, 5, 10, 11, 18
- `resources/js/components/putaway-stock-caption.js`: 5, 9
- `resources/js/components/session-timeout.js`: 18
- `resources/js/components/shipment-plan-cargo.js`: 20, 21, 38
- `resources/js/components/shipment-plan-create.js`: 30, 31
- `resources/js/components/shipment-plan-detail.js`: 8, 118, 119, 120, 132, 133
- `resources/js/components/shipment-plan-vehicle.js`: 27
- `resources/js/components/transfer-intent-create.js`: 37
- `resources/js/components/transfer-intent-decision.js`: 3, 161, 165, 166
- `resources/js/components/transfer-putaway.js`: 119, 385
- `resources/js/components/vehicle-registry.js`: 195, 196, 239
- `resources/js/components/warehouse-load-check.js`: 4, 84, 85, 89
- `resources/js/components/warehouse-picking-task.js`: 4, 95, 103, 191
- `resources/js/components/warehouse-putaway.js`: 8, 96, 100, 185, 186, 187, 188, 189
- `resources/js/components/warehouse-receiving.js`: 4, 83, 87
- `resources/js/components/warehouse-relocation.js`: 233, 234, 235, 236

## Tényleges runtime-lekérdezés és korlát

A csak olvasó PHP-bootstrap eredménye: PHP CLI bootstrap előtt UTC, utána UTC; app.timezone UTC; config cache nem aktív; driver mysql. A SELECT @@global.time_zone / @@session.time_zone / @@system_time_zone, NOW()/UTC_TIMESTAMP() és az information_schema időmező-lekérdezés kapcsolatellenőrzése nem sikerült. Hibastacket/kapcsolati adatot nem közlünk. Ez nem igazolt DB-konfigurációs hiba, és nem bizonyít UTC vagy Budapest szervert. Web-SAPI és tényleges DB global/session/system, telepített séma/defaultok és régi adatok jelentése továbbra is Ellenőrizendő. Újrapróbálás csak elérhető Laragon-adatbázis mellett, olvasási céllal; most nincs automatikus szolgáltatásindítás vagy konfigurációcsere. A migrációs leltár emiatt nem minősül élő sémaleltárnak.

## Modellcast és JSON forrásleltár

- `app/Models/AuthSession.php`: 17
- `app/Models/ManualReceiptBatch.php`: 16
- `app/Models/ManualReceiptPutaway.php`: 24
- `app/Models/Partner.php`: 22
- `app/Models/Shipment.php`: 20
- `app/Models/ShipmentAssignmentCargo.php`: 15, 16
- `app/Models/ShipmentCargoConfirmation.php`: 18
- `app/Models/ShipmentDispatch.php`: 16
- `app/Models/ShipmentIntentAssignment.php`: 19
- `app/Models/ShipmentPlanOperation.php`: 17
- `app/Models/ShipmentReceipt.php`: 19
- `app/Models/ShipmentReceiptPutaway.php`: 26, 28, 29
- `app/Models/ShipmentStop.php`: 11
- `app/Models/TransferIntent.php`: 36
- `app/Models/TransferStockReservation.php`: 29
- `app/Models/TransferWorkflowEvent.php`: 19
- `app/Models/User.php`: 198, 202, 204, 205
- `app/Models/UserAccessEvent.php`: 43
- `app/Models/Vehicle.php`: 50
- `app/Models/VehicleOperation.php`: 17
- `app/Models/WarehouseLoadVerification.php`: 88
- `app/Models/WarehouseMembership.php`: 55
- `app/Models/WarehouseRelocation.php`: 25, 26
- `app/Models/WarehouseTransferAllocation.php`: 27
- `app/Models/WarehouseTransferTask.php`: 34

A három UTC→Budapest példa és a március 29./október 25. 23/25 órás nap számítása a telepített PHP DateTimeZone szabályaival külön, adatbázis nélküli olvasási számításban ellenőrzött. Ez nem alkalmazásos regressziós tesztfutás.

## A.1 – Adatbázis-időzóna és történeti időbélyegek célzott utóellenőrzése

**Aktuális eredmény: a felhasználói visszajelzést követő ismétlés sikeres.** A korábbi 2002-es eredmény az elkülönített parancsfuttatásra vonatkozott, nem a Laragon-adatbázis általános elérhetetlenségére. A részletes, felülíró eredmény lent, a „Sikeres ismétlés” alfejezetben szerepel. Az alábbi sikertelen első kísérlet történeti nyomként marad meg.

2026.12.26. Ez az aktuális kiegészítés; az A felmérés eredményei történeti bizonyítékként megmaradnak. Kizárólag két dokumentum aktualizálása történt, implementáció nélkül.

### Környezet, kapcsolat és igazolhatóság

Ág feature/idozona-kezeles, HEAD ac999f41c3875a2c7e574c31733e24cfe4501ac9. Már a feladat elején módosított volt a központi terv, és nem követett az A jelentés; ezeket megőriztük. Staging üres, HEAD/ág nem változott. A felmérés előtti munkafát nem nevezzük most tisztának.

Két CLI ellenőrzés: PHP bootstrap előtt UTC, Laravel bootstrap után UTC; app.timezone UTC; configurationIsCached=false. Ez tényleges CLI-runtime, nem csak konfigurációolvasás. Web-SAPI időzóna a meglévő korlátok mellett nem igazolt: nincs nyilvános diagnosztikai végpont/phpinfo, újat nem hoztunk létre. Egy HTTP login/sajátprofil-kérés sessiont írhatna, és a HTML-dátum nem bizonyítja önmagában a webes PHP alapzónát; ezért ilyen próbát nem használtunk runtime-bizonyítékként.

A Laravel tényleges mysql kapcsolatán indított, kizárólag SELECT vizsgálat **kapcsolatfelépítési hibával** végződött: Illuminate Database QueryException, illesztőprogram-kód **2002**. Ez kapcsolati/transzport kategória; önmagában nem bizonyít hibás jelszót, hiányzó sémát, rossz időzónát vagy leállított szolgáltatást. Hostot/portot/fióknevet/jelszót/nyers hibaszöveget nem közlünk. Szolgáltatást nem indítottunk/leállítottunk, beállítást nem változtattunk. Nem ismételgettük újabb kapcsolatokkal a sikertelen üzleti adatbázisos vizsgálatot.

| Kért runtime-bizonyíték | A.1 eredmény |
|---|---|
| DB típus/verzió | A konfigurált driver mysql; a tényleges szerver típusa/verziója kapcsolat nélkül nem igazolt. |
| global.time_zone / session.time_zone / system_time_zone | Nem lekérdezhető a kapcsolatfelépítési hiba miatt; nem állítjuk sem SYSTEM-nek, sem UTC-nek. |
| NOW / UTC_TIMESTAMP / CURRENT_TIMESTAMP és különbség másodpercben | Nem kaptunk eredményt. Nincs bizonyított aktuális offset vagy éves DST-következtetés. |
| SYSTEM tényleges jelentése | Nem állapítható meg. A Windows alap UTC+01 beállítása nem bizonyítja a DB session zónáját vagy a szerver éves szabályát. |
| CONVERT_TZ téli/nyári név szerinti példa | Nem kaptunk eredményt, nem NULL-válasz. Emiatt az időzónatáblák hiányát sem állítjuk igazoltnak. |
| information_schema időmezők/default/EXTRA/pontosság | A lekérdezési terv elkészült, eredménye nincs; a migrációs leltár nem élő sémabizonyíték. |
| Triggerek és adatbázisoldali időgenerálás | Nem ellenőrizhető; a triggerlistához nem jutottunk el. Nem állítjuk, hogy nincs trigger vagy ON UPDATE CURRENT_TIMESTAMP. |

A tényleges séma és migráció eltérései tehát **nem minősíthetők sem egyezőnek, sem eltérőnek**. Az A függelékében felsorolt TIMESTAMP/DATETIME/DATE és useCurrent deklarációk forráskódbizonyítékok maradnak; tényleges DATETIME_PRECISION, COLUMN_DEFAULT és EXTRA újra lekérdezendő elérhető adatbázis mellett. A metaadatkérdések nem értek el sikeres szerveroldali eredményt; üzleti rekordot emiatt nem olvastunk.

### Történeti provenance: mit igazol és mit nem a kód?

A git log --all a config/app.php és config/database.php fájlokra az induló 2d6828d konfigurációs bevezetést mutatta; az induló, a005f43 és c96a714 app-config egyaránt UTC-t deklarál. Ez a Gitben követett konfiguráció folytonossága; nem a régi futásidejű config-cache/.env/PHP/DB session vagy kézi SQL-író bizonyítéka.

Az elérhető korábbi 0dc38c1 InventoryService egyes idempotens műveleti sorai created_at/updated_at mezőit now()-ból írták. A jelen DatabaseSeeder now()-ból származtatott és visszadátumozott mozgásokat is készít; a ShipmentCargoDemoSeeder Budapest addDay 08:00 explicit offsetes indulási adatot ad. A jelen PlanningTime/TransferIntentService az explicit offsetes értéket UTC-re normalizálja, date-only értéket külön kezel. A szolgáltatás megbízható konzolos import/előzmény hívásokat is megenged; ebből nem következik teljes, dokumentált importprovenance. Nem azonosítottunk független, pontos UTC bekövetkezési idővel igazolt helyi üzleti rekordot. Egy commit dátuma vagy generált demoidő nem azonos a rekord valós eseményidejével.

| Bizonyítékkategória | A.1 megállapítás |
|---|---|
| Igazolt UTC-konvenció | Forrás/API szinten: Git app-config UTC; jelen PlanningTime explicit UTC normalizálása és szolgáltatások ISO/Z szerializálása. **Nem jelenti az összes tárolt rekord igazolt UTC-időpillanatát.** |
| Igazolt helyi konvenció | UI/üzleti szerződés: Budapest datetime-local feloldás és requested_arrival_date önálló helyi dátum. Nem bizonyított helyi idejű DATETIME-adathalmaz. |
| Kódból valószínűsíthető | App UTC mellett now()-ból írt DATETIME szöveg UTC-civil értéknek szánt; Eloquent/SQL binding nem ad külön zónát. A tényleges régi process-config nem ismert. |
| Nem igazolható történeti adatok | Import/kézi SQL/korábbi runtime és DB session; független időforrás nélküli rekordok. A DB nem elérhető, nincs validált mintarekord. |
| Esetleges vegyes eredet | now()-ból képzett esemény, visszadátumozott demó, explicit offsetes tervezés, TIMESTAMP SQL-default és megbízható konzolos írás eltérő forrású lehet. Vegyes fizikai hibát nem bizonyítottunk. |

TIMESTAMP különösen érzékeny a DB sessionre: ha a PHP UTC-t formázott, de a DB helyi civil időként értelmezte a literált, a belső időpillanat eltérhet a szándéktól, miközben az ugyanazon zónájú visszaolvasás szövege látszólag helyes. DATETIME nem végez ilyen sessionfüggő időpillanat-konverziót; attól a szöveg eredeti zónája még bizonytalan. A kódból nem szabad egyik csoport összes sorát helyesnek vagy hibásnak minősíteni.

### Későbbi UTC-kapcsolat hatása – elemzés, nem végrehajtott kísérlet

| Terület | Várható kockázat / ellenőrzés |
|---|---|
| Meglévő TIMESTAMP olvasás | Más sessionzónában ugyanaz a tárolt időpillanat más civil szövegként jelenhet meg; helyi/UTC eltérés DST és rekordidőpont szerint. Nem jelent automatikus fizikai adatváltozást. |
| Meglévő DATETIME/DATE olvasás | A DB session önmagában nem alakítja UTC-re a DATETIME szöveget vagy a DATE dátumot. Eloquent parse/presenter ezt külön befolyásolja. |
| Új írás / created_at / updated_at | UTC app-literál + igazolt UTC kapcsolat célkonzisztens lehet; minden külső/import writer és nem UTC Carbon érték ellenőrzendő. |
| DB-default és trigger | CURRENT_TIMESTAMP/default/ON UPDATE értékét a típus és kapcsolat együtt határozza meg; DATETIME default helyi civil értéke sessionváltáskor megváltozhat. Triggerek most ismeretlenek. |
| Auth-session/lejárat/audit | TIMESTAMP olvasási eltolás epoch/parszolási határt módosíthat, téves aktív/lejárt minősítést okozhat. Emiatt nem állítható át teszt nélkül a tényleges kapcsolat. Idle/absolute/MFA/token másodpercekhez nem adunk offsetet. |
| Fuvartervezés | DATETIME tervezett indulás/érkezés explicit UTC-szerződését és JSON-pillanatképeit megőrizni; a session váltás nem általános adattisztítás. |
| Dátumszűrő/diagram | Helyi napból külön UTC kezdő/vég szükséges. TIMESTAMP paraméterek DB-értelmezése is ellenőrizendő, nem elég egy presenter javítása. |

**Most nem történt SET time_zone, ideiglenes sessionváltás, próbatábla/próbarekord vagy globális DB-módosítás.** Későbbi izolált MySQL-mátrix: kizárólag eldobható sémában UTC és Budapest/offset session, téli/nyári TIMESTAMP és DATETIME, PHP UTC literál, explicit UTC cast, CURRENT_TIMESTAMP/default/ON UPDATE és reprezentatív trigger, újraolvasás más kapcsolaton, JSON/snapshot. DATE változatlan; auth epoch/lejárat/aktív query és üzleti UTC tartomány ugyanazt az elvárt időpillanatot adja. Az eredmény nem írhat vissza a Laragon-adatbázisba. Név szerinti zóna támogatását előbb SELECT CONVERT_TZ segítségével igazolni; NULL nem keverhető kapcsolati hibával.

### Migrációs és implementációs döntés

Az **A architektúra továbbra is megfelelő, előzetesen kiválasztott** irány: app/PHP UTC, külön Budapest üzleti/presenter alap, változatlan időtartamok/DATE. Végleges jóváhagyás még nincs.

Nincs igazolt általános adatkorrekciós vagy sémamigrációs igény. Hiányos bizonyítékból nem következik, hogy minden adat hibás; ugyanígy az UTC configból sem, hogy minden adat helyes. Megjelenítés és helyi időszak egységesítése önálló fejlesztési cél. A kapcsolati UTC opció szükségességét a valós sessionérték és az izolált teszt dönti el. Ha már UTC, pusztán explicit dokumentálás/rögzítés lehet; ha más, külön átállási terv kell.

A történeti bizonytalanság **nem akadályoz minden fejlesztést**. Külön jóváhagyással előkészíthető a közös, explicit időpillanatra épülő presenter/üzleti zóna konfigurációja és tiszta interval helper, valamint az izolált unit-/integrációs tesztek. A tényleges DB-kapcsolati zóna váltása, meglévő nyers időmezők újraértelmezése és bármely adatkorrekció továbbra is blokkolt a szükséges bizonyíték nélkül. Az éles listák új UTC-tartományának bekötése előtt is szükséges a tárolási/kapcsolati szerződés ellenőrzése.

Adatkorrekció előfeltétele: bizonyított eltérés, meghatározott rekordcsoport/forrás/időszak és DST-szabály, független referencia, mentés + izolált reprodukció, visszagörgetési/audit terv, külön felhasználói jóváhagyás. Nincs minden timestampre alkalmazott +1/+2 óra vagy tömeges JSON-átírás.

**B-066: Ellenőrizendő, nem Lezárva.** A.1 vizsgálat dokumentálhatóan lezárult a bizonyítékhatár megjelölésével, de a tétel tényleges DB/történeti elfogadási feltételei nem teljesültek. Nincs új duplikált B/D tétel. Következő: a Laravel által beállított adatbázis elérhetőségének üzemeltetői rendezése, majd ugyanazon read-only metaadatvizsgálat, ismert időpontú minimális minta és izolált MySQL-teszt. Web-SAPI-zóna meglévő biztonságos diagnosztika hiányában továbbra is nyitott.

**Minősítés: Meghatározott feltételekkel megkezdhető.** Ez a történeti adatot nem módosító, külön jóváhagyott közös alap és izolált tesztelőkészítés lehetőségét jelenti; nem engedély kapcsolati zónaváltásra/adatmigrációra. Az implementációhoz továbbra is külön jóváhagyás szükséges, most nem kezdődött el.

### Sikeres ismétlés – a futtatási környezet elkülönítése után

A felhasználó sikeres webes bejelentkezést és HeidiSQL-lekérdezést jelzett. Ugyanaz a telepített PHP és a Laravel tényleges alapkapcsolata a korlátozott parancsfuttatáson kívül azonnal sikeresen csatlakozott, konfigurációmódosítás nélkül. A korábbi 2002-es hiba tehát nem bizonyította az adatbázisszerver hibáját; a két futtatási környezet kapcsolati hozzáférése eltért. Nem volt szükség szolgáltatásindításra vagy hozzáférési adatok módosítására. A korlátozás pontos alacsony szintű hálózati szabályát nem azonosítottuk.

| Lekérdezés | Tényleges eredmény |
|---|---|
| VERSION() | MySQL 8.4.3 |
| @@global.time_zone | SYSTEM |
| @@session.time_zone | SYSTEM |
| @@system_time_zone | Central Europe Standard Time |
| NOW() / CURRENT_TIMESTAMP | 2026-12-27 00:32:56 |
| UTC_TIMESTAMP() | 2026-12-26 23:32:56 |
| TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) | 3600 másodperc |
| CONVERT_TZ UTC → Europe/Budapest, 2026-01-15 és 2026-07-15 | Mindkettő NULL |
| Rögzített offsetes kontroll, +00:00 → +01:00 / +02:00 | 08:00 → 09:00 / 10:00, sikeres |

A mérés a helyi naptár szerint december 27., UTC szerint december 26. A SYSTEM kapcsolat a méréskor helyi +01:00 civil időt használt. Ez önmagában nem igazolja az egész éves DST-viselkedést. A rögzített offsetes kontroll nem Budapest DST-szabályának bizonyítéka. A név szerinti konverzió jelenleg nem használható a vizsgált névpárral; az időzónatáblák hiánya vagy hiányos névadata valószínű, de azok tartalmát nem vizsgáltuk és nem töltöttük be. A két NULL most már tényleges szerverválasz, nem kapcsolati hiba.

**Élő séma:** 79 TIMESTAMP, 16 DATETIME és 1 DATE mező; TIME nincs. A TIMESTAMP/DATETIME pontosság mindenütt 0. Az egyetlen DATE a transfer_intents.requested_arrival_date. Két időmezőnek van CURRENT_TIMESTAMP alapértéke: failed_jobs.failed_at és transfer_workflow_events.occurred_at (EXTRA: DEFAULT_GENERATED). A többi vizsgált időmező alapértéke NULL; időmezőn ON UPDATE nincs. A migration-leltár reprezentatív szerződései egyeznek: auth_sessions időmezők TIMESTAMP, shipments.planned_departure_at és transfer_intents.requested_arrival_at DATETIME, requested_arrival_date DATE; a két useCurrent deklaráció a két SQL-alapértéknek felel meg. Ezekben eltérés nem mutatkozott; ebből nem állítunk teljes, minden más oszlopra/indexre kiterjedő sémaazonosságot.

**Triggerek:** 33 definíciót olvastunk az information_schema-ból. A meglévő üzleti integritás- és módosításvédelmi feltételeket tartalmazzák, a vizsgált törzsek nem generálnak és nem írnak át időbélyeget. Ez nem jelenti azt, hogy nincs trigger; a korábbi ismeretlen állapotot ez a metaadatvizsgálat feloldotta. A CURRENT_TIMESTAMP-generálás fent említett két oszlopdefaultban van.

**Történeti jelentés:** a tényleges kapcsolat jelenleg nem UTC, miközben az app/CLI UTC-t használ. Ez konkrét kompatibilitási kockázat a TIMESTAMP literálok és a sessionváltás körül. Nem bizonyítja automatikusan minden korábbi rekord hibáját, és nem jogosít tömeges adateltolásra. A sikeres ismétlés során csak metaadatot és SQL időfüggvényt olvastunk; felhasználói, munkamenet- vagy üzleti rekordot nem használtunk független eseménybizonyítékként. A történeti futásidejű beállítások és az egyes adatcsoportok tényleges UTC-pillanata továbbra is nyitott.

**Módosított döntési előfeltétel:** a kapcsolat elérhetőségét már nem kell üzemeltetési hibaként rendezni. Az ellenőrzést a megfelelő futtatási hozzáféréssel kell végezni. Következő: a leírt izolált MySQL-mátrix SYSTEM/+01:00 és UTC sessionnel (kizárólag későbbi, külön engedélyezett tesztadatbázison), külön TIMESTAMP és DATETIME utak, SQL-defaultból és PHP-now()-ból képzett időpillanatok, auth/lejárat/audit/tervezési hatások, valamint igazolt történeti eseményminta. A név szerinti SQL-konverzióra jelen állapotban nem építhetünk; a PHP Europe/Budapest konverzióját ettől külön kell kezelni.

B-066 **Ellenőrizendő** marad: a tényleges DB-zóna és időmező-metaadatok már igazoltak, a történeti és átállási feltételek még nem. A architektúra továbbra is előzetesen kiválasztott, minősítés **Meghatározott feltételekkel megkezdhető**; a kapcsolati UTC-váltás nem ártalmatlan konfigurációs pontosítás ebben a környezetben. Nincs implementáció, migráció, SET time_zone, adatírás vagy általános óratolási javaslat.


## B.1 – Központi időkezelési alapok és előkészített UTC-adatbáziskapcsolat

Ez a fejezet az aktuális implementációs állapot; az A/A.1 korábbi, jóváhagyásra váró megállapításai történeti nyomként maradnak meg. A felhasználó **elfogadta az A architektúrát**, és elengedte a seederből származó demonstrációs üzleti rekordok pontos történeti időbélyegeinek megőrzését. Nincs A.2 történet-visszafejtés, adatkorrekció, kompatibilitási réteg vagy általános óratolás. Az A.2 jövőbeli helyes működést igazoló MySQL-próbái B.1-ben valósultak meg. Ez nem engedély fiók/MFA/audit/session törlésére vagy a normál adatbázis újraseedelésére. Valódi üzleti adatok későbbi átállása külön proveniencia- és migrációs tervet igényelhet; itt ilyen migráció nem történt.

### Konfiguráció és aktiválási határ

- app.timezone és a Laravel által beállított PHP-zóna UTC marad.
- Új config/time.php: business_timezone és display_timezone egyaránt Europe/Budapest; nem felhasználói preferencia.
- config/database.php mysql és mariadb kapcsolatán a Laravel saját timezone opciója +00:00, ha a **DB_UTC_READY=true** aktiválási kapu nyitva van. Egyébként az opció NULL, a connector nem állít időzónát. A kapu csak bool true értékre nyílik; tetszőleges sztring nem aktiválja. Nem választható vele eltérő tárolási zóna.
- .env.example dokumentálja a false alapértéket. A normál .env változatlan. Az átállás még nem aktivált: a normál alkalmazáskapcsolat ellenőrzéskor továbbra is SYSTEM volt.
- A kapu azért szükséges, mert a konfiguráció közvetlen, feltétel nélküli módosítása már a következő HTTP-kéréskor átértelmezhetné a meglévő biztonsági TIMESTAMP mezőket. A jelen szakasz nem kapott engedélyt ezek automatikus visszavonására vagy módosítására.
- A DB_URL query paramétereit a Laravel felülírhatja a kapcsolati opciókra. Aktivált UTC mellett az eltérő timezone paramétert a konfiguráció magyar hibával elutasítja, nem engedi csendben felülírni a konvenciót.
- Nincs új connector, lekérdezésenkénti SET, globális MySQL/PHP/Windows-zónaváltás vagy MySQL-időzónatábla-telepítés. A MySQL pontos típusa ténylegesen tesztelt; a mariadb konfigurációs értéke tesztelt, külön MariaDB-szerver nem futott.

A normál app/CLI/queue a közös database.php-t használja; eltérő alkalmazásbeli egyedi PDO-connectort vagy külön írási kapcsolatot nem azonosítottunk. A cache/queue connection opciók a konfigurált Laravel-kapcsolat nevét választják. A meglévő konkurenciafuttatók saját, mysql konfigurációból származtatott kapcsolatokat készítenek; nem módosítottuk őket. Az izolált teszt külön új kapcsolattal, disconnect/reconnect után, új CLI-folyamatban és saját konfigurációcache-sel is +00:00-t igazolt. Nem állítunk tényleges normál queue-worker újraindítást vagy éles web-SAPI diagnosztikát.

### BusinessTime szerződés

Új app/Support/BusinessTime.php, immutable kimenetekkel:

| Művelet | Bemenet → kimenet |
|---|---|
| utc | DateTimeInterface vagy Unix másodperc → CarbonImmutable UTC; az eredeti objektum nem változik. |
| local | Ugyanilyen abszolút időpillanat → Europe/Budapest CarbonImmutable. |
| localToUtc | Már offsettel/időpillanattal rendelkező objektum → UTC; a helyi civil értéknek és offsetnek Budapest tényleges szabályával egyeznie kell. Tavaszi nem létező civil idő elutasítva; az őszi két érvényes offset két külön pillanat. |
| today | Opcionális referencia-időpillanat → aktuális budapesti Y-m-d dátum. |
| format | Objektum/Unix másodperc/null → 2026.01.05. 08:03 alak, előbb display_timezone konverzió; null alapértelmezése Nem ismert, felülírható megjelenítési helyettesítővel. |
| date | Szigorú, érvényes Y-m-d naptári szöveg → ugyanaz a DATE szöveg; nincs időzónaeltolás. |
| range | Két befoglaló helyi naptári dátum → start/end UTC objektumok; start befoglaló, end a záró dátumot követő helyi nap kizáró kezdete. Fordított/érvénytelen tartomány elutasítva. |
| period | today, yesterday, week, month, year + opcionális időpillanat → ugyanez a félig nyitott UTC-tartomány. Hétfői hétkezdet, helyi naptári műveletek; nincs 86400-as napfeltételezés. |

Nincs új, általános helyi dátum-idő sztringparser. A utc/local/format nem fogad el kétértelmű időzóna nélküli szöveget. A meglévő adatbázis UTC-szövegeket az integrációs határon kell egyértelmű UTC-objektummá alakítani. A meglévő PlanningTime parse és a planning-time.js explicit offsetes/DST-validációja változatlan maradt; a történeti offset nélküli API továbbra is UTC-szerződésű. A SessionPresentation/listák/riportok most nem váltottak át az új helperre: a közös alap B.2-ben veszi át a meglévő, szórt formázók feladatát, nem lesz két egymással versengő parser.

A SQL binding ellenőrzése igazolta: egy 10:00+02:00 Carbon önmagában 10:00 sztringként kerül a bindingba. BusinessTime::utc után ugyanaz az időpillanat 08:00 UTC. Ez **ismert keretrendszer-szerződés és integrációs követelmény**, nem globális Eloquent-javítással elfedett konverzió. A megfelelő beviteli határon kell normalizálni. Nem változott globális Eloquent-szerializáció, JSON/API időpont, ISO formátum vagy biztonsági epoch.

### Izolált MySQL és regressziós bizonyíték

Futtató: php tests/Integration/mysql-timezone.php. A meglévő konkurencia/listafuttatók mintáját követi: helyi kiszolgáló, saját inventory_time_test_<16 hex> név, CREATE csak új sémára, ismert tulajdonjogi flag, tényleges SELECT DATABASE() ellenőrzés. A PHPUnit bootstrap még a RefreshDatabase előtt ellenőrzi a tényleges saját mysql kapcsolatot és +00:00-t. Más tesztsémát/normál adatbázist nem töröl. Saját konfigurációcache külön véletlen nevű storage/framework könyvtárban keletkezik, finally ágban törlődik. A normál cache érintetlen.

A probe teszt TIMESTAMP, DATETIME és DATE körbeírást, Eloquent created_at/updated_at mezőket, Carbon/CarbonImmutable explicit UTC-normalizálást, JSON és belső TIMESTAMP epochot, CURRENT_TIMESTAMP defaultot, új kapcsolatot/újracsatlakozást, cache-elt CLI-bootstrapot, nyári éjfélhatárt és tavaszi/őszi UTC-tartományokat ellenőriz. Mindkét őszi 02:30 külön sor/időpillanat marad. A SYSTEM kontroll ugyanazon tesztsémában ír: 2026-01-15 08:00 TIMESTAMP → UTC-visszaolvasás 07:00, míg DATETIME 08:00 marad. Ez nem fizikai adatkorrekció és nem a normál régi adatok visszafejtése.

A két tényleges useCurrent mezőre külön BusinessTimeStorageTest készült: failed_jobs.failed_at és transfer_workflow_events.occurred_at kihagyott mezővel is a tényleges SQL-óra UTC-értékét kapja. Az általános queue database-uuids provider normál útja explicit Date::now()-t ír, a TransferWorkflowOperations log szintén alkalmazásidőt használ; ezeket az app UTC és UTC kapcsolat összhangja védi. A default a mezőt kihagyó írásokra marad tartalék. Nincs sémamódosítás vagy új migráció.

| Végleges ellenőrzés | Eredmény |
|---|---|
| Új időkezelési/konfigurációs/DST-biztonsági egység- és featuretesztek | A célzott SQLite-kör részei; nem külön összeadandó eredmény. |
| Célzott Laravel SQLite :memory: kör | 248/248 teszt, 1981 assertion; végleges futás sikeres. |
| Saját MySQL tárolási/kapcsolati próbák | 70 ellenőrzés sikeres. |
| Célzott Laravel MySQL biztonság/tervezés/igénykezelés | 214/214 teszt, 1850 assertion; végleges futás sikeres. |
| Munkamenet és MFA JavaScript-egységtesztek | 34/34, nincs skip/hiba. Többfüles késői válasz/folytatás/fókusz és szerverhatáridők is szerepelnek. |
| PHP-szintaxis | 9/9 új/módosított PHP-fájl hibamentes. |
| Böngésző/build | Nem futott új Playwright- vagy production build; nincs frontend-/templateváltozás B.1-ben. Nem állítunk teljes böngészős vagy teljes alkalmazásregressziót. |

A kezdeti új konfigurációs tesztben hiányzott az Application példány, a DST-session tesztből a már kötelező X-Session-Page scope fejléc; a teszt-előkészítés javult, az elvárás nem gyengült. A Windows cachepróba először drive-letter abszolút utat adott a Laravel relatív cacheút-kezelőjének; saját relatív cacheút oldotta meg. A korai MySQL PHPUnit-bootstrap teljes Laravel bootja idegen error/exception handler tulajdonlást okozott (185 risky): ezt a bootstrap a tényleges connector közvetlen ellenőrzésével javította; a végső futtató fail-on-risky kapcsolót is használ. A korai futásokat nem nevezzük hibamentesnek, és nem adjuk össze az ismétlésekkel.

### Biztonsági állapotok és használatba vételi protokoll

Valóban létező mechanizmusok: auth_sessions TIMESTAMP határidők és auditok; account_actions TIMESTAMP expires/consumed; password_reset_tokens TIMESTAMP created_at; Laravel sessions payloadban Unix-idők; MFA pending/setup/proof epochok és TOTP lépésszám; friss jelszó/MFA megerősítés epochjai. Remember-me az InventorySessionGuardban kifejezetten tiltott, nem kell egy nem létező recaller-rendszert átállítani. A signed URL-ek epoch alapú lejárata külön szerződés, nem civil dátum.

A normál kapcsolaton csak összesített, titokmentes SELECT történt. A vizsgált pillanatban 0 nem visszavont, jövőbeli expires_at értékű registry sor, 0 ilyen mfa_pending sor, 0 nem fogyasztott jövőbeli account_action és 0 elmúlt 60 perces broker sor volt. Ez **nem** bizonyítja minden böngészőpayload vagy később létrejött állapot hiányát, és nem átállási engedély. Az aktuális normál session.time_zone SYSTEM, a kapu zárva maradt. Nem vontunk vissza munkamenetet, nem töröltünk tokent, nem olvastunk session payloadot/MFA-titkot.

A régi SYSTEM alatt írt UTC-literal TIMESTAMP másként olvasható UTC kapcsolaton. Az adatbázis-defaultból és PHP-időből származó adatok eltérő eredete miatt nem kezeljük a régi biztonsági határidőket „elengedhető demóadatként”. A régi rekordokat nem értelmezzük át automatikusan, nem állítjuk helyre kézi óratolással. A jövőbeli UTC-s biztonsági állapotokat a célzott MySQL-regresszió igazolja, a régi állapotok használatba vételi kezelése külön előfeltétel.

**A következő lépések felhasználói végrehajtási/jóváhagyási pontok, most egyik sem történt meg:**

1. Válassz rövid, forgalommentes átállási ablakot. Még a régi kapcsolattal minden érintett fiók/böngésző lépjen ki; a saját munkamenetek meglévő kezelőjével zárja le a többi eszközét, és szakítsa meg a függő MFA/beállítási folyamatokat. Nem kell fiókot, beállított MFA-eszközt vagy naplót törölni.
2. A normál webes és CLI/queue írófolyamatok ne hozhassanak létre új régi konvenciójú állapotot az átállás alatt. A karbantartási ablak és worker-leállítás módját az üzemeltető választja; automatikusan nem indítottunk/leállítottunk szolgáltatást.
3. Az aktiválás előtt ismét ellenőrizendő a registry és a lejáró DB-tokenek állapota a régi kapcsolattal. Ha marad aktív állapot, ne nyisd ki a kaput: várd meg annak meglévő, szerveroldali lejáratát új kérések/megújítás nélkül, vagy külön engedélyezett, a meglévő szolgáltatásokon keresztüli célzott visszavonást/tokenérvénytelenítést kell választani. A broker és account action alap lejárata 60 perc, de a tényleges konfiguráció és rekord-határidő az irányadó; nem alkalmazunk mindenre találomra egyórás várakozást. Audit/fiók/MFA-adat tömeges törlése nem megoldás.
4. A feltételek teljesülésének külön felhasználói jóváhagyása után a normál .env-ben kézzel DB_UTC_READY=true. Ha konfigurációcache használatos, annak tudatos újragenerálása: php artisan config:cache. A régi konfigurációval futó hosszú életű CLI/queue folyamatokat kontrolláltan újra kell indítani; minden új alkalmazáskapcsolat +00:00 legyen. Nem a MySQL globális időzónáját kell átállítani.
5. Ellenőrizd a friss Laravel-kapcsolaton SELECT @@session.time_zone értékét (+00:00), majd új bejelentkezéssel a jelszó/MFA, aktivitás, folytatás és kijelentkezés működését. Korábbi munkamenet nem folytatható átállási igazolásként. Ha szükséges, lejárt link helyett a meglévő biztonságos újrakérési folyamatot használd. Csak sikeres ellenőrzés után nyisd újra a forgalmat.
6. Új UTC-adatok keletkezése után ne válts vakon vissza SYSTEM-re. Hibánál maradjon zárt a forgalom, külön javítási döntés szükséges. A kapu nem mindennapi időzónaváltó és nem automatikus rollback-eszköz.

A mai nulla darabszám nem helyettesíti a közvetlen átállás előtti ellenőrzést. A normál aktiválás a felhasználói jóváhagyásig blokkolt; a kész kód/izolált tesztek ettől használhatók B.2 fejlesztéséhez, de azt most nem kezdtük el.

### B.2 pontos integrációs lista – most nem végrehajtott feladat

| Terület | Konkrét fájlok / feladat |
|---|---|
| Termékstatisztika | app/Http/Controllers/ProductAnalysisController.php és app/Queries/ProductAnalytics.php: meglévő Budapest → UTC intervallumok és PHP-bucketek átvezetése BusinessTime-ra, változatlan ABC/forgalmi számítás. |
| Partnerstatisztika | app/Http/Controllers/PartnerAnalysisController.php és app/Queries/PartnerAnalytics.php: ugyanaz a közös intervallum/presenter, duplikált zónasztringek kivezetése. |
| Listák/dátumszűrők/mozgások | app/Support/ListingDates.php, app/Queries/MovementListing.php, app/Queries/TransferListing.php és a transfer/feladat-lista kontrollerek: Budapest naptári preset → indexbarát UTC >= / <; normál és partner_analysis belépés egyezzen. |
| Vezérlőpult | app/Queries/DashboardOverview.php és resources/views/dashboard.blade.php: helyi napok és csoportosítás egyezése; a sima SQL DATE(created_at) nem ad budapesti napot. Név szerinti SQL-konverzió most nem feltételezhető. |
| Session/audit HTML és JSON | app/Support/SessionPresentation.php, resources/views/profile/sessions.blade.php, resources/views/users/show.blade.php, app/Services/SessionRegistry.php és app/Queries/AccessOverview.php: megjelenítés közös helperrel, epoch/hitelesítési döntés változatlan. |
| PDF/nyomtatás/export | app/Http/Controllers/ReportPdfController.php, app/Http/Controllers/ExportController.php, resources/views/pdf/*.blade.php, resources/views/warehouses/inventory-pdf.blade.php: riportidő, eseményidő és szűrő külön fogalom; listával azonos Budapest intervallum. |
| Értesítés/e-mail | app/Notifications/AccountActionLink.php, app/Notifications/MfaChanged.php és resources/views/emails/{security,security-text,mfa,mfa-text}.blade.php: csak kijelzés konverziója, URL/TTL/epoch változatlan. |
| JavaScript/raktári felületek | resources/js/components/{warehouse-load-check,warehouse-picking-task,warehouse-receiving,warehouse-putaway,shipment-plan-detail,shipment-plan-cargo}.js: explicit Budapest Intl-konvenció közösítése; offsetes gépi időpontok és visszaszámlálók megőrzése. |
| Fuvar dátumbevitel | app/Support/PlanningTime.php és resources/js/components/planning-time.js: a működő DST/offset/API-szerződés megőrzése; csak indokolt központi zónakapcsolat. |
| Seederek | database/seeders/{DatabaseSeeder,ShipmentDemoSeeder,ShipmentCargoDemoSeeder,MovementAuditDemoSeeder,MovementReturnDemoSeeder,PartnerMovementDemoSeeder,ReturnQualityDemoSeeder,SmartPutawayDemoSeeder}.php: abszolút UTC vs helyi üzleti nap, DATE és eseménysorrend auditja; normál újraseedelés csak külön engedéllyel. |
| Későbbi ütemezés/retention | routes/console.php, config/queue.php és a később létrejövő feladatok: Budapest futási naptár vs UTC instant külön; meglévő B-002 és üzemeltetési tételek nem törölhetők. |

Az A jelentés részletes fájlleltára továbbra is az integrációs keresés alapja; a fenti lista konkrét kezdőpont és elfogadási scope, nem az összes régi dátumszöveg automatikus átírása. B.2-ben szükséges HTML/JSON/PDF/szűrő egyezés és releváns Chromium/Firefox/WebKit zónafüggetlen ellenőrzés. A natív zoom/fizikai alvás manuális korlátai megmaradnak a korábbi saját tételeiken.

### Átadás és minősítés

B.1 kód elkészült; új adatok UTC-tárolása az izolált MySQL-en igazolt; a központi alapok használhatók. A normál alkalmazás aktiválása a fenti biztonsági átállási protokoll és külön jóváhagyás nélkül nem végezhető el. B.2 külön feladatként megkezdhető a jóváhagyott B.1 után, most nincs elkezdve. B-001 Folyamatban; B-066 Folyamatban (történeti üzleti visszafejtés nem szükséges felhasználói döntés alapján, jövőbeli UTC bizonyított, normál biztonsági aktiválás nyitott); D-001 architektúra/demóadat-döntés elfogadva. Új B-067 a B.2 konkrét integrációs munkacsomag, B-001 alfeladata.

Módosított/új fájlok: .env.example; config/database.php; config/time.php; app/Support/BusinessTime.php; tests/Unit/BusinessTimeTest.php; tests/Unit/TimeConfigurationTest.php; tests/Feature/BusinessTimeSecurityTest.php; tests/Feature/BusinessTimeStorageTest.php; tests/Integration/mysql-timezone.php; tests/Integration/timezone-bootstrap.php; jelen dokumentum; docs/fejlesztesi-terv-es-kontextusatadas.md. Nincs más alkalmazásrefaktor, migráció vagy függőségmódosítás. Nincs commit/push/merge/staging/branchváltás. A korábbi dokumentummódosítások megmaradtak.


Végső munkakörnyezeti ellenőrzés: normál session.time_zone SYSTEM, app UTC, normál konfigurációcache nincs; saját inventory_time_test_<16 hex> sémából 0 maradt. A saját cachekönyvtárak eltűntek. SHA-256 összevetés szerint a normál .env változatlan; kizárólag a felsorolt 12 forrás/dokumentációs fájl változott/keletkezett, korábbi fájl nem törlődött. A 67 B-azonosító (köztük a korábbi 66) és 12 D-azonosító egyedi és hiánytalan, dokumentumlinkek érvényesek. git diff --check és git diff --cached --check hibamentes; az új, nem követett fájlok külön whitespace-ellenőrzése is kész. Ág/HEAD/staging változatlan, staging üres.


### B.1 célzott utóellenőrzés – UTC-átállás és munkamenet-határesetek

Az alábbiak a B.1 után végzett új ellenőrzés eredményei; a korábbi 248/214/70 eredmények az első implementációs kör történeti eredményei. B.2 nem kezdődött el, a normál aktiválási kapu zárva maradt.

**Bizonyított és javított konfigurációs hibák:**

1. A DB_URL első ellenőrzése csak a felső szintű timezone kulcsot vizsgálta. A Laravel olvasási/írási kapcsolati opciói (read[timezone], write[timezone], illetve több olvasó beágyazott beállítása) felülírhatták a +00:00-t. Három regresszió javítás előtt elbukott. A guard most rekurzívan minden timezone kulcsot ellenőriz, és a hibás skalár/tömb értéket is elutasítja. Az explicit +00:00 továbbra is engedett. Nincs lekérdezésenkénti SET vagy új connector.
2. A DB_URL ténylegesen átírhatja a drivert is. DB_CONNECTION=sqlite sablonnal, de mysql:// URL-lel létrejöhetett volna olyan MySQL-kapcsolat, amely nem örökli a mysql konfiguráció UTC-opcióját. Az új regresszió ezt is hibásnak találta. Aktivált UTC és MySQL/MariaDB URL esetén most kötelező a megfelelő DB_CONNECTION=mysql vagy mariadb; eltérésre magyar konfigurációs hiba keletkezik. A kapu zárt állapotának működése nem változott.

**Tesztharness-elkülönítés:** a MySQL PHPUnit-gyermek saját, adatbázisnévhez kötött APP_CONFIG_CACHE útvonalat kap, nem örökölhet normál alkalmazáscache-t. A bootstrap már kapcsolódás előtt elutasítja a hibás cacheútvonalat vagy egy ott meglévő cachefájlt. Ez egy lehetséges versenyablakot zár: egy másik folyamat által közben generált normál configcache nem terelheti a RefreshDatabase-t a normál adatbázisra. A normál cache-t nem hoztuk létre és nem módosítottuk, ilyen adatvesztés nem történt. Az új hibásútvonal-regresszió kapcsolódás nélkül teszteli az elutasítást.

**Cache és hosszú életű folyamatok:** a saját cache-elt CLI-folyamatok igazolták mindkét irányt. A false mellett generált cache true környezeti változóval is SYSTEM marad; a true mellett generált cache false környezeti változóval is +00:00 marad. A környezeti kapcsoló átírása önmagában nem aktiválás és nem rollback. Cache újragenerálás és minden régi processz kivezetése szükséges. A külön read PDO és write PDO új kapcsolatként és reconnect után is +00:00-t kapott.

**Vegyes régi/új folyamatok kockázata, tényleges izolált bizonyítékkal:** a +00:00 kapcsolaton írt 2026-07-15 09:00:00 TIMESTAMP határidő belső epochja mindkét kapcsolatban ugyanaz. A régi SYSTEM-olvasó viszont 11:00:00 szöveget ad vissza. Ha egy UTC app ezt a régi workerből származó szöveget UTC-ként értelmezi, 10:00Z-kor még érvényesnek látná a ténylegesen 09:00Z-kor lejárt tokenhatáridőt. Ez a valós AccountActions-szerű lejárat-összehasonlítás szemantikai kockázata, nem egy normál adatbázison végrehajtott tokenművelet. A session future-origin ellenőrzése önmagában nem védi az összes más lejáró tokent. Nem vezettünk be régi/új konvenciót párhuzamosan támogató réteget.

**Az átállási protokoll kötelező pontosítása:** az első új UTC-adat létrehozása ELŐTT álljon le minden régi konfigurációval futó webes író/olvasó és queue/CLI worker, a folyamatban lévő kérések is fejeződjenek be. A nulla aktív registry/token darabszám nem helyettesíti a folyamatok leállítását. Csak az új konfigurációcache-sel újraindult, +00:00 kapcsolattal ellenőrzött folyamatok engedhetők vissza; utána friss bejelentkezés szükséges. Normál környezetben ez most nem történt meg. Az aktiválás továbbra is B-066 szerinti felhasználói lépés; nem elég a DB_UTC_READY sor átírása működő régi workerek mellett.

**Munkamenet/MFA új regressziók:** tavaszi és őszi óraátállítás közbeni folytatás pontosan 900 valós másodperces idle-határt ad, az eredeti 28800 másodperces abszolút határt nem indítja újra. A maximális határ előtti utolsó másodpercben elfogadott folytatás a pontos határon már elutasított. Az MFA-challenge offsetváltáson át, a pontos 300. másodpercben is lejár, helyes aktuális TOTP sem fogadható el. A meglévő epoch/future-origin, régi oldal scope, visszavonás, késői aktivitás és többfüles JavaScript-regressziók szintén szerepeltek az újrafuttatott készletekben. A BusinessTime alapkonverzióiban további reprodukálható hibát nem találtunk; nincs új parser/presenter-integráció.

Aktuális célzott eredmények: SQLite Laravel 260/260, 2027 assertion; izolált MySQL 76 kapcsolati/tárolási ellenőrzés és 218/218 Laravel-teszt, 1888 assertion; session/MFA JavaScript 34/34. Öt ebben az utóellenőrzésben módosított PHP-fájl szintaxisa hibamentes. A teljes alkalmazás-/Playwright-regresszió és build nem futott, frontend nem változott. A konkurenciakör végleges eredménye az alábbi záró kiegészítésben szerepel; az átfedő futásokat nem adjuk össze.

Ebben az utóellenőrzésben érintett kód: config/database.php, tests/Unit/TimeConfigurationTest.php, tests/Feature/BusinessTimeSecurityTest.php, tests/Integration/mysql-timezone.php és timezone-bootstrap.php; valamint a két kijelölt dokumentum. B-001/B-066 Folyamatban, B-067 Tervezett, D-001 elfogadva; nincs új nyilvántartási tétel vagy megkezdett B.2.


B.1 utóellenőrzés záró kiegészítés: a meglévő sessions.php --timeouts kör UTC-aktivált saját kapcsolatokkal 18/18, a sessions.php visszavonási/belépési/újrahitelesítési konkurenciakör 38/38 sikeres. A kapcsoló csak e folyamatok környezetében volt true, a normál .env-ben nem változott. A saját inventory_time_test és inventory_session_test sémákból a végén 0 maradt; normál session.time_zone SYSTEM, app UTC, konfigurációcache nincs. Nincs normál munkamenet-visszavonás, újraseedelés, adatkorrekció vagy B.2 implementáció. A végső Git whitespace-/staging ellenőrzés hibamentes, az induló felhasználói módosítások megmaradtak.


## B.1 dokumentációs lezárás – aktiválás és felhasználói manuális elfogadás

**Minősítés: Lezárva, felhasználó által jóváhagyva.** A B.1 implementációja, célzott automatizált ellenőrzései, normál UTC-aktiválása és a kért manuális elfogadás teljesült. A teljes 9/E.4.3.2 szakasz még Folyamatban; B.2 integráció külön fejlesztési utasításra megkezdhető, de nincs elkezdve.

### Ténylegesen végrehajtott átállás

A felhasználó kijelentkezett, bezárta az alkalmazás böngészőfüleit és leállította a Laragon Apache-ot. A MySQL továbbra is futott. A csak olvasási átállás előtti ellenőrzés és az aktiválás előtti ismétlése 0 fennmaradó, jövőbeli lejáratú, vissza nem vont registry munkamenetet, 0 érintett érvényesnek tekinthető fiókműveleti/jelszó-visszaállítási tokent és 0 nem lejárt Laravel-munkamenetadatot talált. Nem maradt régi Apache/PHP/queue/scheduler/projekthez tartozó háttérfolyamat vagy bekapcsolt releváns ütemezett feladat. A nulla értékek az átállás ELŐTTI pillanatot írják le, nem a későbbi sikeres belépés utáni állapotot.

A felhasználó külön jóváhagyta az aktiválást. A normál .env fájlban kizárólag a DB_UTC_READY=true sor került beállításra, más környezeti változó változtatása nélkül. Konfigurációcache előtte sem volt, és szükségtelen új cache nem készült. A friss, tényleges Laravel-adatbáziskapcsolat kizárólag olvasási ellenőrzése az alábbiakat igazolta:

| Ellenőrzés | Aktiváláskor igazolt érték |
|---|---|
| DB_UTC_READY | true |
| Laravel app.timezone / PHP alkalmazás-időzóna | UTC / UTC |
| Üzleti és megjelenítési időzóna | Europe/Budapest / Europe/Budapest |
| Friss MySQL-alkalmazáskapcsolat | +00:00 |
| Új PDO-val, újracsatlakozás után | +00:00 |
| MySQL globális időzóna | SYSTEM, változatlan |
| NOW() és UTC_TIMESTAMP() | Azonos: az ellenőrzött lekérdezésben mindkettő 2026-12-27 02:11:12 (UTC-kapcsolat). |
| Konfigurációcache | Nincs; az aktiváláskor nem hoztunk létre. |

Az aktiválás nem módosított adatbázisrekordot, nem futtatott migrációt vagy seedert, nem végzett történeti adatkorrekciót, és nem vont vissza automatikusan munkamenetet. A MySQL globális, a Windows és a PHP környezeti alapbeállításai nem változtak. Az Apache-ot az aktiválási ellenőrzést követően **a felhasználó friss folyamatként újraindította**; ez az ő visszajelzése, nem az asszisztens által most elvégzett szolgáltatásindítás.

### Felhasználói manuális elfogadás – nem új automatizált futás

A jelen lezárási feladatban a felhasználó sikeresként igazolta:

- A bejelentkezési oldal betöltődését és a bejelentkezést.
- Az MFA-hitelesítést és a vezérlőpult betöltődését.
- A saját munkamenetek megjelenését és az alkalmazáson belüli navigációt.
- A kijelentkezést és az ismételt bejelentkezést.
- Az új munkamenet időbélyegeinek UTC-tárolását az általa ellenőrzött adatbázisnézetben.

A felhasználó által megtekintett új munkamenet állapota authenticated, a korábbi munkameneté logged_out, logout visszavonási indokkal. Nem rögzítünk fióknevet, munkamenet-azonosítót, tokent vagy más személyes/biztonsági adatot. A konkrét adatbázisnézetet és a böngészős próbákat ebben a dokumentációs lezárásban nem olvastuk/futtattuk újra; a bizonyíték forrása a felhasználó közlése. A sikeres manuális elfogadás a felsorolt B.1 folyamatokra terjed ki, nem a teljes B.2 megjelenítési/riportintegráció elfogadása.

### Megőrzött automatizált bizonyíték és fennmaradó feladat

A korábbi tényleges automatizált eredmények változatlanul megmaradnak: célzott SQLite Laravel 260/260, 2027 assertion; izolált MySQL 76 kapcsolati/tárolási ellenőrzés és 218/218 Laravel-teszt, 1888 assertion; session/MFA JavaScript 34/34; MySQL lejárati konkurencia 18/18 és visszavonási/belépési konkurencia 38/38; az utóellenőrzés öt érintett PHP-fájljának szintaxisa hibamentes. Ezek részben átfedő, célzott készletek, nem összeadandók és nem teljes alkalmazás-/Playwright-regressziók. Most új automatizált tesztkör, build vagy általános edge case-vizsgálat nem történt.

**B-066 Lezárva:** a tényleges DB-időzóna igazolt, a jövőbeli UTC-tárolás izoláltan tesztelt, a normál aktiválás jóváhagyott és végrehajtott, a régi folyamatok kivezetése és a felsorolt manuális elfogadás teljesült. A demó üzleti történeti pontosság visszafejtését a korábbi felhasználói döntés elengedte; nincs e címen további nyitott elfogadási feltétel. Biztonsági adatot nem tekintettünk elengedhető demóadatnak.

B-001 továbbra is Folyamatban a teljes időzóna-integráció lezárásáig. B-067 Tervezett, a következő B.2 munkacsomag, előfeltételei teljesültek; a fenti részletes B.2 fájl-/feladatlista változatlanul megmarad. D-001 továbbra is Elfogadva. A B.1 lezárása nem Git-commit vagy merge: feature/idozona-kezeles, HEAD ac999f41c3875a2c7e574c31733e24cfe4501ac9, üres staging és meglévő, még nem commitolt változtatások.

A **DB_UTC_READY ideiglenes aktiválási kapu eltávolítását a teljes 9/E.4.3.2 szakasz végleges lezárásakor felül kell vizsgálni**. Ez a B-001 végső lezárási ellenőrzőpontja, nem most végrehajtandó refaktor. A kapcsoló most megmarad és true; nem állítjuk vissza SYSTEM-re, nem távolítjuk el, és nincs automatikus rollback.

Ez a jelen lépés kizárólag a két kijelölt dokumentum frissítése. Alkalmazáskód, konfiguráció, .env, adatbázis, szolgáltatás, biztonsági időkorlát vagy staging nem módosult; nincs commit/push/merge/ágváltás és nincs B.2 implementáció. A szükséges Git whitespace-ellenőrzések a dokumentációs ellenőrzések részei, nem alkalmazástesztek.

## B.2 implementáció – alkalmazásszintű integráció

**2026.12.27. – Implementáció és célzott automatizált ellenőrzés kész, felhasználói manuális elfogadásra vár.** Ez nem a teljes 9/E.4.3.2 lezárása. B-001 Folyamatban, B-066 Lezárva, B-067 Folyamatban; D-001 Elfogadva. Központi terv: v1.8. A B.1 helper- és konfigurációs szerződése változatlan; a korábbi eredmények történeti bizonyítékok maradnak.

### Bekötött funkciók és megőrzött szerződések

| Terület | Konkrét megoldás |
|---|---|
| Listák és dátumgyorsszűrők | ListingDates::apply/presets a BusinessTime::today/range alapjára épül. Budapest-dátum befoglaló kezdete és a következő nap kizáró kezdete UTC-bindingként kerül SQL-be. A meglévő Ma/7 nap/30 nap/hónap preset jelentése megmarad. TransferListing és az eddig is ListingDates-t használó igény-/fuvar-/feladatlisták öröklik a javítást. |
| Mozgásnapló | MovementListing::query/datePresets közös segédre került. Normál és partner_analysis belépés azonos napot jelent; PDF ugyanazt a queryt használja. Rendezés, jogosultság és lapozás változatlan. |
| Termék- és partneranalitika | A kontrollerek helyi időszakát BusinessTime::date/today/range képezi; SQL előtt explicit UTC. A meglévő helyi dátumcímkék, napi/heti/havi bucket, ABC és forgalmi algoritmus megmarad. |
| Vezérlőpult | DashboardOverview::data előre kiszámított 7/30 Budapest-nap UTC-határaiból kötött paraméteres CASE kifejezést készít. A teljes időszakon indexbarát WHERE marad, SQL összesít; PHP legfeljebb 30 aggregált sort kap. Nincs DATE(created_at) UTC-nap szerinti téves csoportosítás, MySQL-zónatáblafüggés vagy nyers rekorddump. |
| Munkamenetek | SessionPresentation::dateTime a közös formázót használja; a meglévő SQL-string bemenet explicit UTC-ként értelmezett. SessionRegistry::timing csak a megjelenítési timezone-metaadatot adja Budapestként. HTML és dinamikus JSON-szöveg azonos. A registry, effektív lejárat, visszaszámlálás és jogosultsági döntés nem változott. |
| Audit és üzleti időpontok | A felhasználói audit, fiók/MFA-adatlap, mozgások, fuvarok, igények, raktári feladatok és terhelésellenőrzések látható időpontjai BusinessTime::format alapján készülnek. AccessOverview nem formáz saját időpontot; a tényleges megjelenítést a felhasználó-adatlap és SessionPresentation végzi. |
| PDF/export | ExportController és ReportPdfController emberi generálási időpontja közös helyi helper; a dátumos fájlnév is helyi nap. A közös PDF-fejléc/lábléc és eseménysorok ugyanazt a helyi időt adják, mint a felület. A mozgás részleteinek szükséges másodpercpontossága és az értelmes nullhelyettesítések megmaradnak. Gépi ISO/epoch/API-szerializáció nem változott. |
| Igényhatáridő | A PDF igénylista a már meglévő TransferIntentDisplay::requestedArrival függvényt használja: a requested_arrival_date önálló dátum, az explicit időpont budapesti megjelenítésű. Nem konvertálunk DATE értéket abszolút pillanattá. |
| JavaScript | Új egyszerű business-time.js: explicit megjelenítési zónás natív Intl, pontos Y.m.d. H:i szöveg. A szerver a layout meta mezőjében adja át a zónát. Hat meglévő komponens ugyanazt a formázót használja; hiányzó/érvénytelen/offset nélküli/DATE értékből nincs böngészőhelyi pillanat. Z/offset és másodperc/törtmásodperc támogatott, a szóközös explicit-offsetes alak T-re normalizált. |
| Tervezési bevitel | PlanningTime és planning-time.js változatlan maradt. Explicit offset, UTC-normalizálás, tavaszi rés és őszi kettősség korábbi szigorú szerződése megőrizve. |
| E-mail | AccountActionLink/SecurityMessage és MFA e-mail HTML/text sablonjai jelenleg nem közölnek abszolút időpontot, csak időtartamot vagy eseményleírást. Nem kellett mesterséges lejárati dátumot bevezetni. A 60 perces szöveg és tényleges UTC-lejárat összhangja a tavaszi óraváltáson tesztelt; valódi címzettnek nem ment levél. |

A normál DB_UTC_READY=true és UTC-kapcsolat változatlan. Nincs kézi +1/+2 óra, globális Eloquent/JSON-átírás, új függőség, migráció vagy új adatkezelési réteg. A BusinessTime::utc/local/localToUtc/format/today/date/range/period B.1 kódja nem változott.

### Seederek, ütemezés és retention

- Kizárólag DatabaseSeeder múltbeli demómozgásainak created_at-képzése változott: Budapest helyi naptári napból von le napokat/órákat, majd explicit UTC-t ad az Eloquent-írásnak. Az ismételt seed változatlanságát a meglévő teszt ellenőrzi.
- Az új determinisztikus próbák 2026.03.30. és 2026.10.26. referencia-pillanatokból, az óraátálláson keresztül képzett demóesemények UTC-tárolását és helyi megjelenítését ellenőrzik.
- ShipmentDemoSeeder, MovementAuditDemoSeeder, MovementReturnDemoSeeder, PartnerMovementDemoSeeder, ReturnQualityDemoSeeder és SmartPutawayDemoSeeder meglévő UTC-s szolgáltatásírásaihoz nem kellett hozzányúlni.
- ShipmentCargoDemoSeeder már explicit Budapest jövőbeli reggel 08:00 időpontot képez, offsetes értéket ad a PlanningTime normalizálásának; változatlan.
- routes/console.php ténylegesen nem tartalmaz aktív naptári Schedule-regisztrációt. A queue konfiguráció és a késleltetés/lejárat időtartam/Unix-idő szemantikája megmaradt. Retention-, backup- vagy új scheduler-funkció nem készült; B-002 és a későbbi tételek megmaradnak.
- Normál adatbázison seeder/migráció/adatkorrekció nem futott.

### Bizonyított és javított eltérések

1. A listák UTC-naphatárt, az analitika Budapest-naphatárt használt. A közös szűrés és mindkét belépési út végponttesztje most egyezik.
2. A dashboard WHERE és napi csoportosítás UTC-nap szerint működött. Most a 23/25 órás helyi napok is helyes SQL-bucketbe kerülnek.
3. A célzott regresszió külön megmutatta, hogy a dashboard mozgásnapló-hivatkozása a javított UTC-kezdőpont előző dátumát használta. A hivatkozás és az időszakfelirat is helyi dátumot kapott; a korábbi szigorú hivatkozás-elvárás újra teljesül.
4. A warehouse-load-check böngészőzónától függő formázását közös explicit zóna váltotta; a többi érintett raktári formázó is egységes lett.
5. A PDF igénylista nem a DATE-t is támogató meglévő határidő-presentert használta. Ez most a felülettel egyező megoldásra került.

A korábbi UTC-s megjelenítést/naphatárt elváró tesztadatok az új, kért szerződést követik; a készletintegritási és biztonsági elvárásokat nem gyengítettük.

### Tényleges célzott ellenőrzések

| Készlet | Végleges eredmény | Hatókör |
|---|---|---|
| Laravel SQLite | **354/354 teszt, 4125 assertion** | Kapcsolódó listák, dashboard, termék/partner elemzés és PDF, session megjelenítés, fuvartervezés/igény DATE, raktári munkalapok, seeder-regressziók és BusinessTime. |
| Laravel izolált MySQL | **216/216 teszt, 2330 assertion** | Új integrációs határpontok/SQL-bucket/PDF-szöveg és seeder teszt; dashboard/mozgás/analitika/session/export/PDF/fuvar/DATE célzott kör. |
| Meglévő MySQL-kapcsolati futtató előellenőrzése | **76/76** | Saját sémán UTC/tárolás/reconnect/cache guard; a fenti PHPUnit-számtól külön. |
| JavaScript | **38/38** | Közös formázó UTC/Budapest/New York alatt; meglévő session/MFA regresszió, PlanningTime frontend DST/offset-szerződés változatlansága. |
| Chromium | **6/6** | Három böngésző-időzóna; téli/nyári éjfél és őszi ismétlődő óra; HTML/JSON/shared JS/epoch egyezés; idle/absolute és többfüles folytatás. |
| Firefox | **6/6** | Azonos célzott készlet. |
| WebKit | **6/6** | Azonos célzott készlet. |
| Frontend production build | **Sikeres** | Vite 7.3.8, 126 modul, nincs új csomag. |

Ezek részben átfedő készletek, **nem összeadandók**. Teljes alkalmazás-Laravel/Playwright-konkurenciakör és általános edge case-vizsgálat nem futott; C-ben következik az engedélyezett záróhatókör szerint. A 94-es/352-es korábbi célzott futás és a 214-es korábbi MySQL-kör részfutás, a táblázat a végső bővített készlet.

Futtatási módok:
- SQLite: php vendor/phpunit/phpunit/phpunit --filter 'BusinessTime|DashboardOverviewTest|MovementListingTest|ProductAnalysis|PartnerAnalysis|SessionTimeoutPresentationTest|ProfileSessionsTest|ExportPdfTest|ReportPdfTest|WorksheetPdfTest|WarehouseInventoryPdfTest|ShipmentIntentLoadingPdfTest|LoadingPlanPdfOptionsTest|ShipmentPlanningTest|TransferIntentWorkflowTest|DatabaseSeederRepeatTest|ShipmentCargoDemoSeederTest|MovementAuditSeederTest|ReturnQualitySeederTest' --no-progress
- MySQL: php tests/Integration/mysql-timezone.php --business-time. A B.1 alapfuttatás régi filtere változatlan, az új kapcsoló csak a B.2 releváns készletét választja.
- JS: node --test tests/JavaScript/business-time.test.mjs tests/JavaScript/session-timeout.test.mjs tests/JavaScript/mfa-ui.test.mjs
- Böngésző: INVENTORY_BROWSER_ENGINE=chromium/firefox/webkit; node tests/Browser/run.mjs tests/Browser/business-time.spec.js tests/Browser/session-timeout.spec.js --grep 'session HTML|idle warning retains|absolute warning acknowledges|same browser session' --trace=off --retries=0. Motoronként külön ideiglenes környezet és helyi port.
- Build: npm run build.

Az új BusinessTimeIntegrationTest 14 esetében a referencia UTC-naphatárok független, rögzített értékek: tél, nyár, márciusi 23 óra, októberi 25 óra és évhatár. Start-1/start/end-1/end eseményekből az inkluzív/exkluzív szűrés, normál/partner_analysis egyezés, két analitika, tényleges PDF HTML időpont és dashboard SQL-nap ellenőrzött. Az őszi két 02:30 külön ISO/epoch marad. A seeder- és e-mail-próba ugyanebben a készletben van. A meglévő regressziók hónap-/heti-/havi és DATE-szemantikát is lefednek.

A böngészős futtató két indulási próbája a 8025-ös porton nem jutott kész állapotig, teszt nem futott; ezt nem számítjuk sikeres futásnak. Saját ideiglenes környezetben a 8028-as portot diagnosztikai próba igazolta, majd 8028/8029/8030 porton a fenti készletek sikeresen lefutottak. A normál Apache vagy a futtató izolációs védelme nem változott.

### Izoláció és változatlan normál környezet

SQLite: phpunit :memory:, array session/cache/mail. MySQL: a meglévő futtató kizárólag saját inventory_time_test_<véletlen> sémát hoz létre, bootstrap előtt ellenőrzi a tényleges sémát és +00:00 kapcsolatot; saját cache-útvonalat használ. A végén a saját séma/cache eltávolítása sikeres volt. A normál adatbázison nincs írás vagy seeder.

A böngészőfuttató saját inventory-browser-<véletlen> ideiglenes SQLite/storage környezetet és külön PHP-tesztfolyamatot indított, a végén leállította és eltávolította saját állományait. A normál Apache, MySQL globális és Windows időzóna érintetlen. Nem készült screenshot, videó, trace vagy ZIP. Az SMTP-mailer helyett teszt/fake levélkezelés működött.

A normál .env hash az induló B.2 állapottal azonos, DB_UTC_READY=true változatlan. B.1 meglévő módosításai megmaradtak, nincs új konfigurációcache a normál környezethez, nincs fiók/MFA/session-módosítás vagy normál visszavonás. Git HEAD/ág és staging változatlan.

### B.2 teljes módosított és új fájllista

A lista a B.2 indulásakor rögzített fájltartalmakhoz képesti változásokat tartalmazza; a már előtte meglévő B.1 konfiguráció/helper/tesztmódosításokat nem tulajdonítja B.2-nek. A két dokumentum is frissült.

- `app/Http/Controllers/ExportController.php`
- `app/Http/Controllers/PartnerAnalysisController.php`
- `app/Http/Controllers/ProductAnalysisController.php`
- `app/Http/Controllers/ReportPdfController.php`
- `app/Queries/DashboardOverview.php`
- `app/Queries/MovementListing.php`
- `app/Queries/PartnerAnalytics.php`
- `app/Queries/ProductAnalytics.php`
- `app/Services/SessionRegistry.php`
- `app/Support/ListingDates.php`
- `app/Support/SessionPresentation.php`
- `database/seeders/DatabaseSeeder.php`
- `docs/9-e-4-3-2-magyarorszagi-idozona-kezelese.md`
- `docs/fejlesztesi-terv-es-kontextusatadas.md`
- `resources/js/components/business-time.js`
- `resources/js/components/shipment-plan-detail.js`
- `resources/js/components/transfer-intent-decision.js`
- `resources/js/components/warehouse-load-check.js`
- `resources/js/components/warehouse-picking-task.js`
- `resources/js/components/warehouse-putaway.js`
- `resources/js/components/warehouse-receiving.js`
- `resources/views/components/mfa-countdown.blade.php`
- `resources/views/dashboard.blade.php`
- `resources/views/dashboard/activity.blade.php`
- `resources/views/dashboard/movement-row.blade.php`
- `resources/views/dashboard/tasks.blade.php`
- `resources/views/dashboard/transfer-row.blade.php`
- `resources/views/layouts/app.blade.php`
- `resources/views/layouts/guest.blade.php`
- `resources/views/movements/cards.blade.php`
- `resources/views/movements/index.blade.php`
- `resources/views/movements/quality.blade.php`
- `resources/views/movements/return-history.blade.php`
- `resources/views/movements/show.blade.php`
- `resources/views/partners/statistics-field.blade.php`
- `resources/views/pdf/intents.blade.php`
- `resources/views/pdf/loading-plan.blade.php`
- `resources/views/pdf/manifest.blade.php`
- `resources/views/pdf/movements.blade.php`
- `resources/views/pdf/picking.blade.php`
- `resources/views/pdf/putaway.blade.php`
- `resources/views/pdf/quality.blade.php`
- `resources/views/pdf/receiving.blade.php`
- `resources/views/pdf/shared-header.blade.php`
- `resources/views/pdf/transfer.blade.php`
- `resources/views/pdf/warehouse-inventory.blade.php`
- `resources/views/profile/partials/mfa.blade.php`
- `resources/views/quality-returns/index.blade.php`
- `resources/views/shipments/index.blade.php`
- `resources/views/shipments/plan.blade.php`
- `resources/views/shipments/receiving.blade.php`
- `resources/views/shipments/show.blade.php`
- `resources/views/transfer-intents/index.blade.php`
- `resources/views/transfer-intents/show.blade.php`
- `resources/views/transfers/cards.blade.php`
- `resources/views/transfers/index.blade.php`
- `resources/views/transfers/show.blade.php`
- `resources/views/users/cards.blade.php`
- `resources/views/users/index.blade.php`
- `resources/views/users/show.blade.php`
- `resources/views/warehouse-putaway/index.blade.php`
- `resources/views/warehouse-putaway/show.blade.php`
- `resources/views/warehouse-receiving/index.blade.php`
- `resources/views/warehouse-relocations/index.blade.php`
- `resources/views/warehouse-relocations/show.blade.php`
- `resources/views/warehouses/load-checks/index.blade.php`
- `resources/views/warehouses/show.blade.php`
- `tests/Browser/business-time.spec.js`
- `tests/Feature/BusinessTimeIntegrationTest.php`
- `tests/Feature/DashboardOverviewTest.php`
- `tests/Feature/LogisticsListingTest.php`
- `tests/Feature/MovementListingTest.php`
- `tests/Feature/SessionTimeoutPresentationTest.php`
- `tests/Integration/mysql-timezone.php`
- `tests/JavaScript/business-time.test.mjs`

### Manuális elfogadás és C lezárási feladat

1. Mozgásnapló egy helyi napra: felületi és PDF találatok, éjfél közeli esemény, gyorsszűrő és egyedi tartomány.
2. Dashboard 7/30 napos grafikon: helyi nap címkéje, kattintáskor megfelelő mozgásnapló-nap/időszak.
3. Termék- és partnerstatisztika: napi/heti/havi bontás, ABC-szűrés és PDF ugyanazt az időszakot mutassa.
4. Saját munkamenetek: kezdeti HTML és online/fókuszváltás utáni frissítés azonos magyar idővel; inaktivitási és maximális határidő érthető marad.
5. Felhasználói audit/MFA és raktári események, valamint PDF-jük: ugyanaz a helyi időpont, szükséges másodperc/nullhelyettesítés megmarad.
6. Fuvar/igény: helyi dátum-idő bevitel és önálló DATE határidő változatlan; nem szükséges normál seedelés vagy történeti korrekció.

C csak külön utasítás után indulhat: manuális visszajelzések értékelése, teljes szakasz arányos végső ellenőrzése, DB_UTC_READY ideiglenes kapu szükségességének felülvizsgálata, B-001/B-067 és dokumentáció végső lezárása. A kapu most nem került eltávolításra vagy false-ra; nincs automatikus SYSTEM-visszaállítás. 9/E.4.4 adminisztrátori munkamenet-kezelés nem kezdődött el. Implementációs blokkoló a sikeres célzott ellenőrzések után nem maradt; manuális elfogadás és C még nyitott. Nincs commit/push/merge/ágváltás vagy staging-módosítás.



### B.2 végleges műszaki záróellenőrzés

A végső munkafában 25 új/módosított, nem Blade PHP-fájl php -l ellenőrzése és 46 módosított Blade-sablon memóriában fordított PHP-kimenetének szintaktikai ellenőrzése sikeres volt. Ez a B.1 megőrzött fájljait is tartalmazó munkafára vonatkozik. A fordítás nem készített normál konfigurációcache-t, nem írt adatbázist. A végleges JS-kör a frontend PlanningTime DST/offset állításokkal együtt is 38/38.

A git diff --check és git diff --cached --check hibamentes. A központi táblázatban mind a B-001–B-067 és D-001–D-012 azonosító hiánytalanul megvan. Normál bootstrap/cache/config.php nincs, saját inventory-time tesztcache-könyvtár nem maradt. A .env tartalmi azonosságát az induló B.2 állapottal ellenőriztük; nincs benne B.2 módosítás. HEAD és ág változatlan, staging üres. A korábbi módosításokat nem állítottuk vissza és nem commitoltuk.


### B.2 célzott utóellenőrzés – dátumszűrők, dashboard és PDF-ek

A felhasználó kérésére, C megkezdése előtt további célzott hibakeresés történt. Két igazolt szerveroldali validációs hiányt javítottunk:

1. A termék-, ABC- és partneranalitikán a csak jövőbeli kezdőnappal küldött kérésben a hiányzó zárónap a mai budapesti nap lett. A BusinessTime::range kivétele az eddigi hosszhatár-ellenőrzés előtt futott, így 422 helyett 500 válasz született. A képernyő és a közös PDF-olvasó most a végleges, alapértékekkel kiegészített tartomány hibáját magyar mezőhibává alakítja. Ez azt az alsó határesetet is kezeli, amikor az 1000-01-01 zárónap alapértelmezett kezdőnapja már a helper által támogatott évtartomány elé esne.
2. A Laravel date_format önmagában átengedte például a 0000-01-01 értéket, amelyet a B.1 BusinessTime tudatosan elutasít. A ListingDates közös mezővalidációja most a BusinessTime::date szerződését is ellenőrzi, magyar hibaüzenettel. A MovementListing és a két analitikakontroller is ezt használja. A helper szerződése és a készletkezelési logika nem változott.

A két eredeti hiba külön reprodukciós tesztben 500-as válasszal bizonyított volt a javítás előtt. A regresszió normál és PDF-végpontokon ellenőrzi a 422-es mezőhibát.

További igazolt esetek:
- Egyoldali kezdő- vagy záródátum, téli/nyári/23 órás/25 órás/évhatári napon; a kezdőpont befoglaló és a végpont kizáró marad.
- Dashboard 7 és 30 napos ablaka, helyi 00:30-kor, UTC szerint előző napon; tavaszi/őszi átállást és évhatárt metsző időszak, helyi dátumú mozgásnapló-hivatkozás és Ma preset.
- A dashboard pontosan az asOf időpontig számol; az egy másodperccel későbbi esemény nem kerül a grafikonba.
- PDF-fejléc és fájlnév UTC december 31. 23:30-kor egyaránt a helyes budapesti január 1. 00:30 értéket használja. Az eredeti abszolút pillanat megmarad, nincs kettős eltolás.

Ezekben nem találtunk további termelési kódhibát. A LogisticsListingTest egyik régi adatnégyese még UTC-naphatárt várt: a március 1-jei szűréshez most a független 2026-02-28 23:00:00Z / 2026-03-01 23:00:00Z budapesti naphatárt használja, ugyanazzal a befoglalási elvárással. Nem állítottuk vissza a kért helyi-nap szemantikát UTC-re.

Az utóellenőrzésben érintett fájlok: ListingDates.php, MovementListing.php, ProductAnalysisController.php, PartnerAnalysisController.php, BusinessTimeIntegrationTest.php, LogisticsListingTest.php, az izolált mysql-timezone.php B.2 tesztfiltere és a két dokumentum. A BusinessTimeIntegrationTest most 26 esetet tartalmaz. Frontend vagy Blade production kód nem változott ebben az utóellenőrzésben; új build/böngészős futás emiatt nem szükséges, a korábbi eredményeket nem tüntetjük fel új futásként.

A MySQL --business-time kör a LogisticsListingTest és ReturnQualityListingTest kapcsolódó regresszióival bővült. A végleges eredmények az alábbi záró kiegészítésben szerepelnek. Nincs C-implementáció vagy általános alkalmazás-újratervezés, normál adatbázis/config/.env módosítás, új migráció/seeder vagy Git-művelet.


**Az utóellenőrzés végleges eredménye:** a kibővített célzott SQLite-készlet 393/393 teszt, 4527 assertion; izolált MySQL --business-time 255/255 teszt, 2732 assertion, plusz külön 76/76 meglévő kapcsolati/tárolási ellenőrzés. Nem összeadandó, részben átfedő készletek. A hét érintett PHP-fájl szintaxisa hibamentes. Mindkét git diff whitespace-ellenőrzés sikeres. A MySQL-futtató a saját sémát és cache-t eltávolította; normál konfigurációcache nincs, .env hash változatlan. Staging üres, HEAD/ág és a korábbi módosítások megmaradtak. Új böngészős vagy production build futás nem történt ebben a kizárólag backend/teszt módosításban. Nincs commit/push/merge/ágváltás. A felsorolt célzott esetekben nem maradt ismert hiba; ez nem állítás teljes alkalmazásregresszióról vagy felhasználói manuális elfogadásról.


## B.2.1 – Manuális visszajelzések javítása és jóváhagyott UX-bővítések

**2026.12.27. – v1.9; manuális elfogadásra vár, C nem indult el.** A három munkarész külön értelmezendő: valódi Enter-hiba; jóváhagyott 90 napos és üres dashboard UX; jóváhagyott, számított fuvarindulási késedelem. Nem új készlet-/szállítmányarchitektúra és nem általános regressziós szakasz.

### 1. A valódi Enter-hiba oka és javítása

A natív dátummező érvényes aktuális értéke már jelen volt a DOM-ban. Az implicit Enter a form első submit gombját, a kereső ikont aktiválta. listing-filters.js a submitter alapján csak a data-listing-filter-apply gombot tekintette alkalmazásnak, a formdata eseményben minden más elküldésnél az eredeti alkalmazott szűrőket írta vissza. Emiatt nem a dátumparszolás, nem a change esemény késése vagy SQL-időzóna okozta a hibát.

Javítás: a nyitott szűrőpanelben lévő aktív mezőből induló submit is alkalmazásnak számít. A natív mező aktuális FormData értéke marad meg. Az explicit keresés/rendezés továbbra is az alkalmazott szűrőket használja, a Mégse visszaállítja a vázlatot. A régi, submit-ciklus végén törölt állapotjelző megmaradt, nincs új időzítés, globális Enter-listener, kézi change esemény vagy kétszeri requestSubmit. A böngészős reprodukció a javítás előtt 2026-10-01 régi URL-t adott a natív nyíllal 2026-11-01-re szerkesztett kezdőnap helyett; javítás után átment.

Chromiumban/Firefoxban a teszt a szerverről betöltött date értéket tényleges fókusz/nyíl billentyűkkel szerkeszti, majd fókuszváltás nélkül Entert nyom. Külön kezdőnap, zárónap, mindkettő, egyszeri navigáció, Szűrés gombbal azonos eredmény, egyéb szűrők, hiányos natív dátum és Mégse ellenőrzött. A közös okot az átmozgatáslista második dátumpaneljén, és a kategórialista vázlat/keresés/rendezés elkülönítésével is ellenőriztük.

**Windows WebKit korlát:** a használt natív date input nem változtatta meg a dátumszegmenst a teszt nyílparancsaira, és a részleges badInput állapot sem hozható létre megbízhatóan Backspace-szel. A három natív szerkesztés+Enter és az egy hiányos szegmens teszt kifejezetten kihagyott, nem sikeresként jelentett. WebKitben az aktuális date érték és submitter nélküli natív requestSubmit út, a második lista, dashboard és késedelmi kártya átment. A valódi helyi dátumválasztó/billentyűzetes szerkesztés kézi ellenőrzésre marad.

### 2. Dashboard: 90 nap és kompakt üres állapot

- A DashboardController csak 7/30/90 napot enged; az alapértelmezés 7 marad. Érvénytelen diagram esetén a kiválasztott 90 napot is megőrzi a visszaállítás.
- Az aktuális budapesti nap és az előző 89 helyi naptári nap adja a 90 napot. DashboardOverview a meglévő BusinessTime helyi naphatárait köti UTC SQL CASE bucketekbe. Legfeljebb 90 aggregált sor és 270 CASE-paraméter; nincs nyers eseménybetöltés, naptári hétenkénti adatvesztés vagy MySQL-zónatáblafüggés.
- A mozgási időszak nem szűri az élő készletet, hiányokat, nyitott feladatokat vagy legutóbbi mozgásokat. Az asOf utáni események továbbra is kizártak.
- Mindkét diagram minden napi adatpontot megőriz. 90 napnál három tengelycímke és 1 pixeles oszlopköz; a napi hover/fókusz/hivatkozás és 90 soros részlettábla elérhető, mobilon sincs vízszintes oldaltúlcsordulás.
- Üres állapot: activitySummary.count === 0, nem nettó készletkülönbség. Az összesítők, választó, dátumtartomány és időszaki mozgásnapló-hivatkozás megmarad, nagy grafikon/részlettábla helyett kompakt üzenet. 7/30 napnál van „Utolsó 90 nap megtekintése”; 90 napnál nincs értelmetlen továbblépés. Nincs automatikus váltás.
- A CTA ugyanazt a dashboard-view updatePeriod mechanizmust használja, JS nélkül szabályos href. A form scope-ot is megőrzi. Az AJAX-váltás mindkét irányban kezeli a feltételes részlettábla hiányát; a nyitott részletek állapota megmarad, ahol a következő nézetben is van részlettábla.

### 3. Fuvarok: közös indulási késedelem

A meglévő állapotok: draft, in_transit, completed, cancelled. A tényleges időpont a meglévő ShipmentDispatch.dispatched_at; sem új állapot, sem mező, séma, scheduler vagy polling nem készült.

ShipmentDepartureDelay::describe közös presenter:
- Tervezett idő hiányában és cancelled állapotban nincs jelzés.
- Tényleges indulás nélkül kizárólag draft esetén, planned < asOf mellett piros „Késedelmes indulás”. Pontosan a tervpillanatban nincs késés.
- Tényleges indulás > terv esetén a támogatott, nem visszavont állapotokban borostyán „Késéssel indult”; az eltérés actual - planned, későbbi lista-lekéréskor sem növekszik.
- in_transit vagy completed tényleges indulás nélkül nem kap automatikusan aktuális késést. Egyenlő vagy korábbi tényleges indulás nem késedelmes.
- Epoch-másodperces különbségből egész perc/óra/nap felirat; egy percnél rövidebb eltérés külön megnevezve. Napoknál nap+óra, rövidebbnél óra+perc; nincs helyi óra kivonása, DST-rés/kettősség helyesen számított.

ShipmentPlanReader a meglévő eager-loaded dispatch kapcsolatot használja, egyszer rögzített asOf-fal. Azonos, escape-elt annotation kerül a közös Időpontok cellába/kártyamezőbe: ikon, szöveg és meglévő piros/borostyán színek. Az eredeti állapot/előkészítés megmarad, a mezőválasztó a teljes Időpontok mezőt a korábbi szabály szerint kezeli. Az algoritmus a listához kötött, nem végrehajtási vagy jogosultsági döntés.

### 4. Tényleges teszteredmények és határok

| Készlet | Végleges eredmény |
|---|---|
| SQLite Laravel: TimezoneUxTest, DashboardOverviewTest, ShipmentPlanningPagesTest, BusinessTimeIntegrationTest, ShipmentDepartureDelayTest | **75/75**, 924 assertion |
| Izolált MySQL --timezone-ux: TimezoneUxTest, DashboardOverviewTest, ShipmentPlanningPagesTest | **32/32**, 646 assertion |
| MySQL-futtató meglévő kapcsolati/tárolási védelmi köre | **76/76**, a Laravel-számtól külön |
| JS listing-filters és business-time | **5/5** |
| Chromium: új 8 UX + meglévő 4 dashboard/asynchronous és 1 kategóriavázlat eset | **13/13** |
| Firefox: új UX-készlet | **8/8** |
| Windows WebKit: új UX-készlet | **4 sikeres + 4 dokumentált kihagyás**, nem 8/8 |
| Frontend build | Sikeres, Vite 7.3.8, 126 modul |

A MySQL --business-time köztes kör 260/260 (2787 assertion) is sikeres volt; a későbbi --timezone-ux kör célzottabb, és a végleges 90 napos védelmi állításokat is tartalmazza. A készletek átfednek, nem összeadandók; teljes alkalmazásregresszió nem történt. B.1/B.2 korábbi eredményei történeti bizonyítékok maradnak.

A 90 napos teszt független UTC-kezdőpontokkal ellenőrzi a tavaszi/őszi átállást és évhatárt, a pontos kezdőpontot, 30 napnál régebbi bejövő/kimenő mennyiséget, az asOf kizárást és a helyi napi hivatkozásokat. Külön eset védi a nulla nettó, de létező mozgások diagramját. A késedelem-egységteszt rögzített tél/nyár/DST pillanatokkal, pontos egyezéssel, korai/időbeni/késői indulással, visszavonással, hiányzó pillanatokkal és történeti idő befagyásával dolgozik. Táblázat/kártya és mobilnézet is tesztelt.

A böngészős fixtureszkript csak a meglévő privát SQLite-futtató ellenőrzött adatbázisán használható. A saját demonstrációs timestampjei tudatosan unguarded model fixture-ként készülnek, mert a normál fillable mezők nem fogadják a created_at értéket; ez nem alkalmazásmódosítás vagy normál seeder-futtatás. A normál készlet-/fuvar-végrehajtási szolgáltatás nem változott.

A saját MySQL-séma/cache és böngészős runtime a végén eltávolítva. Normál DB/.env/config/session/fiók/MFA/biztonsági időkorlát/szolgáltatás érintetlen. DB_UTC_READY=true megmaradt. Az öt kép az új feladat kifejezett engedélye alapján, tesztadatokkal, az ignorált .runtime alatt készült; nem normál felhasználói rekordokból. Nincs ZIP vagy automatikus trace/videó.

### 5. B.2.1 érintett fájlok teljes listája

- `app/Http/Controllers/DashboardController.php`
- `app/Queries/DashboardOverview.php`
- `app/Services/ShipmentPlanReader.php`
- `app/Support/ShipmentDepartureDelay.php`
- `resources/js/components/dashboard-view.js`
- `resources/js/components/listing-filters.js`
- `resources/views/components/listing-record-value.blade.php`
- `resources/views/dashboard/activity.blade.php`
- `resources/views/shipments/index.blade.php`
- `tests/Browser/prepare-timezone-ux.php`
- `tests/Browser/timezone-ux.spec.js`
- `tests/Feature/DashboardOverviewTest.php`
- `tests/Feature/TimezoneUxTest.php`
- `tests/Integration/mysql-timezone.php`
- `tests/JavaScript/listing-filters.test.mjs`
- `tests/Unit/ShipmentDepartureDelayTest.php`
- `docs/9-e-4-3-2-magyarorszagi-idozona-kezelese.md`
- `docs/fejlesztesi-terv-es-kontextusatadas.md`


### 6. Izolált megjelenítési minták

- [Üres dashboard](../tests/Browser/.runtime/timezone-ux-empty-dashboard.png)
- [90 napos dashboard](../tests/Browser/.runtime/timezone-ux-90-days.png)
- [Aktuálisan késedelmes fuvar](../tests/Browser/.runtime/timezone-ux-current-delay.png)
- [Korábban késéssel indult fuvar](../tests/Browser/.runtime/timezone-ux-past-delay.png)
- [Késedelem mobilos kártyákon](../tests/Browser/.runtime/timezone-ux-delay-cards.png)

### 7. Kézi elfogadás és fennmaradó korlát

1. Saját mozgásnaplóban mindkét dátum szerkesztése és közvetlen Enter, Tab nélkül; chipek/találatszám/URL egyezése és egyszeri elküldés, hiányos dátum javítása, Mégse.
2. A használt WebKit/Safari natív dátumválasztójával külön billentyűzetes szerkesztés+Enter és hiányos bevitel; ezt a Windowsos automatizált kör nem bizonyította.
3. Üres 7/30 napból CTA-val 90-re váltás, régebbi mozgások megjelenése, üres 90 nap további CTA nélkül; oszlop/vonal, napi részletek és napra/időszakra mutató mozgásnapló-hivatkozás, mobilnézet.
4. Draft késedelmes és ténylegesen késve indult fuvar időpontjai/jelzései táblázatban és kártyán; utóbbinál időtartam nem növekszik frissítéskor.

A sikeres célzott esetekben nem maradt ismert alkalmazáshiba. A natív WebKit-interakció manuális ellenőrzése és az üzleti elfogadás nyitott; nem állítjuk hibátlannak a teljes alkalmazást. B-001/B-067 Folyamatban, B-066 Lezárva, D-001 Elfogadva; 67 B és 12 D megőrizve. DB_UTC_READY kapu felülvizsgálata továbbra is C-ben. A verzió v1.9; C/admin session fejlesztés, commit/push/merge/ágváltás/staging-módosítás nem történt. A felhasználói manuális elfogadásig megállunk.


**B.2.1 végleges műszaki ellenőrzés:** a 9 érintett PHP-fájl, a 4 JavaScript-forrás/teszt és a 3 Blade-sablon memóriában fordított PHP-kimenete hibamentes. Production build és célzott tesztek a fenti táblázat szerint sikeresek, a WebKit-kihagyások külön kezeltek. A git diff --check és git diff --cached --check hibamentes; staging üres, HEAD ac999f41c3875a2c7e574c31733e24cfe4501ac9, ág feature/idozona-kezeles. A normál .env induló hashével azonos, normál bootstrap/cache/config.php nincs, saját inventory-time tesztcache nem maradt. A központi tervben mind a 67 B- és 12 D-tétel megmaradt. Az öt kép létezését és az üres/90 napos/kártyás minta megjelenítését ellenőriztük; ezek szándékosan megőrzött, ignorált átadási állományok. Nincs commit/push/merge/ágváltás vagy normál adatbázis-módosítás.


### B.2.1 célzott utóellenőrzés – Enter, 90 napos hivatkozás/fókusz és késedelem

A felhasználó kérésére újabb, kizárólag a mostani fejlesztésekre irányuló ellenőrzés történt, C megkezdése nélkül. Két további, böngészőben reprodukált és javított UX-hiba:

1. **A 90 napos rövidhivatkozás célja diagramváltáskor megváltozott.** A dashboard-view syncUrl minden dashboardra mutató hivatkozás days értékét az aktuális 7/30 napra írta. A normál JS-kattintás a külön selectPeriod(90) miatt még működött, de maga a href már más időszakot jelentett. Az új data-dashboard-period attribútum jelzi az explicit célidőszakot: chart frissül, days=90 megmarad. A CTA a Ctrl/Meta/Shift/Alt műveleteket a szokásos linkkezelésnek hagyja; nem fog el minden kattintást.
2. **Billentyűzetes CTA után elveszett a fókusz.** Az aszinkron válasz a fókuszált linket tartalmazó activity-body elemet lecseréli, 90 napnál a link eltűnik. Most csak akkor kerül fókusz az Időszak választóra (görgetés nélkül), ha a csere pillanatában ténylegesen a lecserélt rész tartalmazta az aktív elemet. Ha a felhasználó várakozás közben másik vezérlőre vitte a fókuszt, azt nem veszi el. A referencia a valódi window.document, nem a válasz DOMParserrel létrehozott dokumentuma.

A két reprodukció javítás előtt Chromium és WebKit alatt is bukott: a href days=7 lett 90 helyett; az időszakválasztó inaktív maradt billentyűs váltás után. A javítás után minden végrehajtható célzott böngészős eset sikeres.

Az Enter-javításban nem találtunk új hibát: az explicit Keresés gomb kattintása az alkalmazott szűrőt használja a panel félbehagyott dátumvázlata helyett Chromiumban/Firefoxban/WebKitben is. A korábbi valódi natív dátumbillentyűs és hiányos-beviteli próbák megmaradtak. A késedelemszámítás termelési kódját nem kellett módosítani; további teszt igazolja az aktuálisan késedelmes draft fuvar egyórás eltérését mindkét DST-váltáskor, illetve az ismeretlen állapot jelzés nélküli kezelését. Ez nem új alkalmazási fuvarállapot.

| E kör tényleges célzott ellenőrzése | Eredmény |
|---|---|
| Laravel SQLite: ShipmentDepartureDelayTest, TimezoneUxTest, DashboardOverviewTest | **45/45**, 569 assertion |
| JS listing-filters + business-time | **5/5** |
| Chromium: új 12 UX-eset és 5 kapcsolódó korábbi regresszió | **17/17** |
| Firefox: új UX-készlet | **12/12** |
| Windows WebKit | **8 sikeres, 4 dokumentált natív dátumszerkesztési kihagyás** |
| Production build | Sikeres, Vite 126 modul |

A korábbi 75-ös és MySQL-készletek más, részben átfedő hatókörű történeti eredmények. Most új MySQL-futtatás nem történt: sem SQL, sem adatmodell, sem készlet-/fuvar-végrehajtási logika nem változott. Nem teljes alkalmazásregresszió. Új önálló képernyőkép-csomag vagy ZIP nem készült; az új UX-tesztek képkészítése ki volt kapcsolva. A bevont korábbi diagramregresszió saját explicit screenshot hívása a meglévő, izolált dashboard-line.png tesztképet frissítette. A korábbi öt engedélyezett minta megmaradt.

E kör módosított fájljai:
- resources/js/components/dashboard-view.js
- resources/views/dashboard/activity.blade.php
- tests/Browser/timezone-ux.spec.js
- tests/Unit/ShipmentDepartureDelayTest.php
- docs/9-e-4-3-2-magyarorszagi-idozona-kezelese.md
- docs/fejlesztesi-terv-es-kontextusatadas.md

Kézi ellenőrzés: üres 7/30 napnál diagramváltás után is 90 napra mutasson a rövidhivatkozás; billentyűs Enter-váltás után az Időszak választó kapjon fókuszt; közben tudatosan máshová vitt fókusz megmaradjon. A Windows WebKit natív dátumszerkesztési korlát változatlanul nyitott kézi tétel, nem sikeresként jelentett próba. B-001/B-067 Folyamatban, B-066 Lezárva, D-001 Elfogadva; v1.9 marad. Normál DB/.env/session/fiók/MFA/biztonsági időkorlát nem változott, saját böngészős környezetek takarítva. Nincs commit/push/merge/ágváltás vagy staging-módosítás; C nem kezdődött el.


## B.2.2 – Fuvarok igényszintű érkezési és menetidő-figyelmeztetései

**2026.12.27. – v1.10, implementáció/célzott ellenőrzés kész, manuális elfogadásra vár.** B.2.1-ben a felhasználó 20 sikeres manuális ellenőrzést igazolt. Ez felhasználói elfogadás, nem most végzett automatizált teszt. A négy Windows WebKit natív date-próba automatizálási korlátja továbbra is megmarad; az új érkezési tesztek sikere nem írja felül ezeket.

### Kiindulási eset és célzott modellfelmérés

A felhasználó közlése szerinti SZALL-000004 demonstráció: tervezett indulás 2026.11.16. 08:00, tényleges indulás 02:11, Úton, 2 megálló/3 igény, közel 42 nap elteltével. A korábbi indulás miatt a B.2.1 helyesen nem jelzett indulási késést. A mostani bővítés külön üzleti információ. A normál rekordot nem módosítottuk, nem futtattunk rá adatkorrekciót; az izolált tesztek saját fuvart hoznak létre.

| Adat / forrás | Tényleges jelentés és felhasználás |
|---|---|
| Shipment.planned_departure_at | Tervezett indulás; B.2.1 jelzése változatlan. |
| ShipmentDispatch.dispatched_at | A 2.0-s fuvar tényleges feladásának időpontja; ShipmentDispatchService ugyanakkor írja a started_at mezőt is. A lista ezt használja tényleges indulásként. |
| Shipment.finished_at | A fuvarfolyamat lezárási időpontja. Nem általános fizikai érkezés, nem helyettesítő adat a késedelemhez. |
| ShipmentStop.received_at | ShipmentReceiving::book akkor írja, ha a megálló összes tranzittétele átvett. Nincs külön stop-ETA vagy fizikai arrived_at. A már teljesített megálló nem ad új aktuális figyelmeztetést. |
| TransferIntent.requested_arrival_at | A felületen „Kért érkezési határidő”; opcionális konkrét UTC-pillanat. Nem a teljes fuvar ETA-ja. |
| TransferIntent.requested_arrival_date | Önálló DATE, a felület és TransferIntentService szerint a teljes magyar nap rendelkezésre áll. Ha kitöltött, elsőbbsége van; a régi requested_arrival_at kompatibilitási napvégi értékét nem használjuk külön határidőként. |
| ShipmentTransitItem.remaining_quantity/status | A ténylegesen feladott igényből még át nem vett mennyiség; részleges átvétel még teljesítetlen, 0 + received a teljes átvétel. |
| ShipmentReceipt.received_at + ReceiptItem.received_quantity | A tranzakciósan könyvelt átvétel ideje és mennyisége. A teljes mennyiséget igazoló bizonylatok legutolsó időpontja az igény teljes átvételi ideje. Nem bizonyított fizikai kamionérkezés. |
| Assignment.detached_at, Intent.status | Csak aktív hozzárendelés és approved igény vehető figyelembe. Cancelled/rejected/pending igény, leválasztott assignment és duplikált igény nem növeli a késedelmes darabszámot. |

Nincs a teljes fuvarhoz vagy megállóhoz általános tervezett érkezési mező, nincs külön fizikai érkezési időpont. Nem vezettünk le fuvar-ETA-t az utolsó megálló határidejéből, és nem használtuk az updated_at/finished_at mezőt érkezésként. A történeti jelzés ezért szándékosan igényszintű **„N igény késéssel átvéve”**, nem „a teljes fuvar késéssel érkezett”. Ezek az adatmodell nélkül nem megbízható állítások nem kerültek implementálásra; nincs új ETA-alrendszer vagy modellmódosítás.

Források: Shipment/ShipmentStop/ShipmentDispatch/ShipmentTransitItem/ShipmentIntentAssignment/TransferIntent/ShipmentReceipt/ShipmentReceiptItem modellek; TransferIntentService::create és a create űrlap; ShipmentDispatchService; ShipmentReceiving::book; ShipmentService örökölt receive folyamata; ShipmentPlanReader::plans és ShipmentPolicy::visiblePlans.

### Számított jelzések

A közös ShipmentArrivalWarnings::describe kizárólag olvasott, előre betöltött adatokkal dolgozik. ShipmentDepartureDelay::duration lett az újrahasznált időtartam-formázás; a korábbi indulási feltételek/feliratok megmaradtak.

1. **Hosszú ideje úton** (borostyán): tényleges, nem jövőbeli dispatch, in_transit állapot, hiányzó alkalmazható határidő a még teljesítetlen aktív igényeknél és szigorúan több mint 24 eltelt óra. A küszöb egyetlen helyen: ShipmentArrivalWarnings::LONG_TRANSIT_SECONDS = 24 * 60 * 60. Pontosan 24 óránál nincs jelzés. Ha minden ismert tranzittétel már átvett/lezárt, a pusztán elavult in_transit állapotból nem találunk ki új menetidő-problémát; tranzitadat nélküli történeti fuvarnál a valós dispatch és állapot még használható. Felirat például „41 nap 23 órája úton”, nem igazolt érkezési késés.
2. **N igény érkezési határideje lejárt** (piros): a fuvar úton van és tényleges indulása igazolt; a jóváhagyott, aktív igénynek van alkalmazható határideje; maradék mennyiség > 0, in_transit tétel és nem lezárt megálló. A túllépés szigorúan pozitív. Minden igény külön vizsgált, egy későbbi határidő nem takarja el a korábbi lejárt igényt. Egyetlen kompakt összesítés, egyedi igényszám és legnagyobb eltérés. Alkalmazható jövőbeli/éppen aktuális határidő mellett nincs pusztán 24 órás figyelmeztetés.
3. **N igény késéssel átvéve** (borostyán): az igény teljes tranzitmennyisége átvett, a receipt-SUM megegyezik a feladott mennyiséggel, receipt-MAX a feladásnál nem korábbi és a lekérésnél nem jövőbeli, és a tényleges teljes átvétel későbbi a határidőnél. MAX a teljes átvétel időpontja, nem a legutóbbi szerkesztés. Az eltérés a teljesítés után befagy, több részleges bizonylat nem számít több igénynek. Hiányzó/mennyiségében nem igazolt történeti adatból nincs ilyen jelzés.

DATE-határidő: BusinessTime::range(date,date)['end'], a következő budapesti nap kezdete UTC-ben. A márciusi 23 és októberi 25 órás nap így helyes. Az általános követelmény szerint pontosan a határpillanatban még nincs késedelmi figyelmeztetés; az első szigorúan későbbi pillanat már túllépés. DATE és konkrét timestamp együttes kitöltésekor a meglévő DATE-elsőbbség megmarad. PlanningTime szerződése változatlan. Hibás/nullás történeti naptári dátum nem normalizálódik kitalált határidővé, és nem okoz 500-as hibát.

Draft, cancelled vagy completed állapotban nincs aktuális érkezési/menetidő-jelzés; completed esetén igazolt átvételi történet megjelenhet. Hiányzó vagy jövőbeli tényleges indulásnál nincs figyelmeztetés. Negatív/inkonzisztens mennyiségnél nincs kitalált aktuális vagy történeti késés. Az indulási és érkezési információ független; aktuális probléma elöl, történeti indulási jelzés mellette/alatta megőrizve. Aktuális érkezési késés és hosszú menetidő ugyanarra a fuvarra nem jelenik meg párhuzamosan.

### Betöltés, megjelenítés és változatlan folyamat

ShipmentPlanReader csak az aktuális, lapozott oldal in_transit/completed rekordjaihoz tölti a tranzit-, igény- és megállókapcsolatokat; aktív assignment feltétellel. A részleges bizonylatok sorait nem tölti mind memóriába: receipt MAX/SUM az egyetlen tranzit-lekérdezés korrelált, indexelt projekciója, fuvar/megálló egyezési feltétellel. A mérésben 1 és 4 fuvar listázása azonos számú lekérdezés; nincs soronkénti rejtett Eloquent-lekérdezés a presenterben. A számítás egyszer rögzített listalekérési referenciát használ, nincs polling vagy valós idejű számláló.

Azonos annotáció az Időpontok oszlopban és a kártyamezőben, meglévő ikon/szín/escape-elt szöveg használatával. Az összesítés legfeljebb egy aktuális érkezési/menetidő-, egy történeti átvételi és a meglévő indulási információt adja, nem nagy panelt minden igényhez. A jogosultsági query, rendezés/lapozás, készletfoglalás/feladás/átvétel, állapotátmenet és naplózás nem változott. Nincs új szűrő, rendezés, dashboard-mutató, értesítés, adatbázismező, migráció, konfigurációs rendszer vagy ütemezés. A normál SZALL-000004 rekord érintetlen.

### Tényleges célzott ellenőrzések

| Készlet | Végleges eredmény |
|---|---|
| SQLite Laravel: új unit/feature, meglévő indulási, planning/pages, receiving és TimezoneUx | **69/69**, 864 assertion |
| Izolált MySQL --timezone-ux: új unit/feature, departure/planning/pages/TimezoneUx/dashboard | **85/85**, 1085 assertion |
| A MySQL-futtató meglévő kapcsolati/tárolási védelmi köre | **76/76**, külön a Laravel-tesztszámtól |
| Chromium: új 4 érkezési eset + meglévő indulási megjelenítés | **5/5** |
| Firefox / WebKit új érkezési esetek | Külön-külön **4/4** |
| Production build | Sikeres, Vite 7.3.8, 126 modul |

A készletek átfednek, nem összeadandók; teljes alkalmazásregresszió nem történt. Az új böngészős esetek nem a régi négy natív date-próba: azok automatizálási korlátja továbbra is fennáll.

Az első bővebb MySQL-futás 90 esetéből a régi ShipmentReceivingTest::test_late_receipt_failure_rolls_back_stock_transit_audit_and_versions SQLite-specifikus CREATE TEMP TRIGGER/RAISE szintaxisa hibát adott. A tesztet nem gyengítettük és nem módosítottuk: SQLite-on az egész osztály sikeres volt. A végleges MySQL-filter a támogatott, releváns körökre szűkült; az új MySQL feature-teszt valódi feladást és részleges/teljes átvételt is végrehajt. Nem állítunk sikeres 90-es teljes MySQL-kört vagy általános SQLite/MySQL tesztportabilitást.

Lefedés: <24h, =24h, >24h és többhetes menetidő; hiányzó/jövőbeli indulás; draft/completed/cancelled; konkrét határidő előtti/pontos/utáni pillanat; DATE 23/25 órás nap és évhatár; DATE-elsőbbség; duplikált igény; cancelled/rejected/pending és leválasztott assignment; lezárt megálló; részleges és teljes átvétel; több megálló és több határidő; történeti maximum befagyása; hiányos/nullás dátum, hiányzó/bizonyítatlan történeti átvétel; konstans lekérdezésszám. A valós integrációs folyamat végén mindhárom igény átvett és a fuvar completed; az összesített történeti késés később sem nő. Olvasási listázás előtti/utáni készletazonosság ellenőrzött.

Böngészők: táblázat és kártya azonos, nincs duplikált figyelmeztetés; hosszú menetidő, aktuális/történeti igényhatáridő, egyidejű indulás+érkezés; mobil 390 px és 20 px alapszöveg mellett nincs oldalszintű vízszintes túlcsordulás. Ez nagyobb szöveges megjelenítési próba, nem a fizikai operációsrendszer-/natív böngészőzoom teljes manuális igazolása.

### Izoláció és fájllista

A böngészős fixture a meglévő, valódi háromigényes/kétmegállós feladási fixture-t és ShipmentReceiving szolgáltatást használja, kizárólag a futtató által igazolt saját SQLite-on. Rögzített tesztóra, saját terv-/igényadatok, nincs normál rekordhoz hozzáférés. A Laravel SQLite :memory:, a MySQL saját véletlen nevű tesztséma és cache; takarítás mindkét MySQL-futás után és a böngészős körök végén sikeres. A normál .env/DB/session/fiók/MFA/biztonsági időkorlát/MySQL globális zóna/szolgáltatás nem változott. DB_UTC_READY=true megmaradt. Az öt kép a feladat kifejezett engedélye alapján, tesztadatokkal készült; nincs ZIP vagy automatikus trace/videó.

- `app/Support/ShipmentArrivalWarnings.php`
- `app/Support/ShipmentDepartureDelay.php`
- `app/Services/ShipmentPlanReader.php`
- `resources/views/shipments/index.blade.php`
- `tests/Unit/ShipmentArrivalWarningsTest.php`
- `tests/Feature/ShipmentArrivalWarningsTest.php`
- `tests/Integration/mysql-timezone.php`
- `tests/Browser/prepare-arrival-warnings.php`
- `tests/Browser/arrival-warnings.spec.js`
- `docs/9-e-4-3-2-magyarorszagi-idozona-kezelese.md`
- `docs/fejlesztesi-terv-es-kontextusatadas.md`


### Izolált képernyőképek

- [Hosszú ideje úton](../tests/Browser/.runtime/arrival-warning-long.png)
- [Lejárt igényhatáridők](../tests/Browser/.runtime/arrival-warning-current.png)
- [Késedelmesen átvett igények](../tests/Browser/.runtime/arrival-warning-history.png)
- [Indulási és érkezési jelzés együtt](../tests/Browser/.runtime/arrival-warning-both.png)
- [Mobilos kártya](../tests/Browser/.runtime/arrival-warning-mobile.png)

### Manuális elfogadás és fennmaradó korlát

1. A normál példafuvarnál nézd meg a számított menetidő-jelzést, amennyiben tényleges dispatch és még teljesítetlen, határidő nélküli állomány tartozik hozzá. Az indulási jelzés továbbra is helyesen hiányzik a korábbi indulás miatt.
2. Határidős, még át nem vett igénynél lejárt határidő; jövőbeli határidőnél 24 óra felett sincs puszta hosszú-meneti figyelmeztetés.
3. Részleges átvétel után még aktuális, teljes átvétel után rögzített történeti igényjelzés; több megállónál csak az érintett igények száma nőjön. Indulási jelzés megmarad.
4. Táblázat/kártya, mobil és a ténylegesen használt böngésző nagyítása. A korábbi négy natív WebKit date-eset korlátja külön, változatlanul nyilvántartott.

Teljes fuvarra vonatkozó ETA és külön fizikai érkezési idő nincs az igazolt adatmodellben; ezért ezekre nem generálunk állítólagos aktuális/történeti érkezési késést, és nem bővítjük önállóan a modellt. Nem készült ehhez új, indokolatlan B-/D-tétel. B-001/B-067 Folyamatban, B-066 Lezárva, D-001 Elfogadva; 67 B és 12 D megőrizve, verzió v1.10. B.2.1 felhasználói elfogadása rögzítve, B.2.2 manuális elfogadásra vár. A DB_UTC_READY kapu felülvizsgálata C feladata; C és 9/E.4.4 nem indult el. Nincs commit/push/merge/ágváltás vagy staging-módosítás.


**B.2.2 végleges műszaki záróellenőrzés:** 7 érintett PHP-fájl, a böngészős JS-teszt és a módosított Blade-sablon memóriában fordított PHP-kimenete szintaktikailag hibamentes. git diff --check és git diff --cached --check sikeres; staging üres, feature/idozona-kezeles, HEAD ac999f41c3875a2c7e574c31733e24cfe4501ac9. A normál .env az induló hashével azonos, bootstrap/cache/config.php nincs, saját inventory-time tesztcache nem maradt. A központi tervben 67 B és 12 D azonosító megmaradt. Az öt kép létrejött; a történeti és mobilos mintát vizuálisan is ellenőriztük. A képek szándékosan megőrzött, ignorált átadási fájlok, nem a normál adatbázis rekordjai. Nincs commit/push/merge/ágváltás vagy normál adatírás; a felhasználói manuális elfogadásig megállunk.

## C – Végső integrációs ellenőrzés és jóváhagyási határ

**2026.12.28. – v1.11.** A C szakaszt a felhasználó jóváhagyta. Ez a teljes, ac999f4 utáni, még nem commitolt időzóna-munkafára vonatkozó ellenőrzés, nem csupán a B.2.2 utolsó fájljaié. A DB_UTC_READY végleges kezelése külön felhasználói döntés marad; a kapcsolót és a normál konfigurációt e feladat nem változtatja meg. B-001/B-067 Folyamatban, B-066 Lezárva, D-001 Elfogadva. A 9/E.4.4 nem kezdődött el.

### Felhasználói bizonyíték, elkülönítve az automatizálástól

A B.1 aktiválás és a felsorolt login/MFA/session/navigáció/logout/újrabelépés, valamint az új munkamenet UTC-tárolása korábban elfogadott. B.2.1 saját hatóköre a felhasználó által igazolt 20 manuális ellenőrzéssel Lezárva. A C megrendelés szerint a normál alkalmazás felhasználói képe ezenfelül igazolja az SZALL-000004 hosszú menetidejét, az SZALL-000008 történeti igényátvételi késedelmét, az indulási és történeti átvételi jelzések együttes megjelenését és a korábbi aktuális indulási figyelmeztetések megmaradását. Ez felhasználói bizonyíték, nem most végzett saját böngészős próba. A képen nem látható B.2.2 eseteket nem minősítjük kézzel elfogadottnak; részleges/teljes átvételre, több megállóra, DATE/DST-határra és jogosultságra az automatizált tesztek adnak bizonyítékot.

### Teljes ág: leltár és kódáttekintés

Az ellenőrzött munkafában **110 forrás-/dokumentumútvonal: 86 módosított és 24 új**, nincs törölt forrás. Felbontás: 16 alkalmazás-PHP, 3 konfiguráció (.env.example, database.php, time.php), 9 frontend-JavaScript, 47 Blade, 32 teszt/futtató és 1 seeder, valamint 2 dokumentum. A tesztkategória a teszt-JavaScriptet/PHP-t is tartalmazza; ezek nem hozzáadandók a szintaxisellenőrzés nyelvi számaihoz.

A teljes, visszakereshető leltár a következő alfejezetben szerepel. A C-ben a meglévő MySQL-futtató zárófiltere, tíz meglévő tesztfájl előkészítése/elvárásai és a fuvarterv egy megjelenítési metódusa változott. A dinamikus tervezett indulás formázása most ugyanazt a közös formázót használja, mint a kezdeti HTML; az üzleti és biztonsági döntések nem változtak. A korábbi fájlok tartalma megmaradt. Új függőség, lockfájlváltozás, migráció vagy normál tesztútvonal nincs. A megváltozott alkalmazás/config/frontend/seeder fájlokban nincs dd/dump/console.log/debugger, setTestNow/travelTo vagy rögzített tesztóra, privátkulcs, illetve helyi titokbeállítás. A .env.example kizárólag a dokumentált aktiválási mintát tartalmazza, nem a helyi .env tartalmát.

### Időszemantika és kapcsolati ellenőrzés

- BusinessTime immutable időpillanatot ad; nem mutálja a kapott Carbont. A magyar naptári nap két külön helyi határból képzett [kezdő, következő nap) UTC-intervallum, nem 86400 másodperc. Tél/nyár, 23/25 órás nap, ismétlődő óra, év-/hónapváltás és szökőnap a meglévő független referenciaadatokkal újrafutott.
- A ListingDates közös, indexbarát UTC-bindingja és validációja a listák/PDF-ek belépési útjain egyezik. Az analitikai időszak, napi/heti/havi bucket és a dashboard 7/30/90 helyi napja nem keveredik az app UTC-napjával. A dashboard legfeljebb 90 aggregált sort kér; nincs soronkénti SQL DATE/név szerinti CONVERT_TZ függés vagy korlátlan nyers mozgásbetöltés. Az asOf utáni esemény kizárt.
- Blade/JS emberi idő Budapest, a gépi ISO/JSON/epoch változatlan. A megmaradt közvetlen format hívások a szükséges másodperc-, óra- vagy naptári dátumformátumot adják már konvertált objektumon. Az SQL-ből származó zóna nélküli timestamp explicit UTC-ként parszolt; a közös JS-formázó nem értelmezi azt böngészőhelyi időként. A DATE és a PlanningTime szigorú offset/DST-beviteli szerződése megmarad.
- A SessionRegistry egyetlen változása megjelenítési timezone-metaadat; a tényleges lejárat, MFA-, token-, limiter-, friss hitelesítési és visszavonási döntések UTC/epoch/eltelt idő alapján maradnak. A DST-közbeni megújítás nem indítja újra az abszolút élettartamot, a pontos határon lejárt challenge nem fogadható el.
- PDF-generálási idő, dátumos fájlnév, eseményidő és szűrőtartomány közös helyi szemantikát követ, az export ugyanazt az olvasót használja. Az értesítő levelek időtartamai és valódi UTC-lejáratai egyeznek, tesztlevélkezeléssel. A seeder-próbák kizárólag izolált DB-n futottak; a visszadátumozott mozgás helyi naptári képzés után UTC-ben íródik, a fuvar reggel 08:00 terve explicit offsetes marad.
- Az érkezési/indulási jelzések csak olvasó annotációk. A 24 órás küszöb tényleges eltelt idő; DATE elsőbbség, szigorú határidő-túllépés, részleges átvétel aktuális és teljes átvétel befagyó történeti jelzése, aktív hozzárendelés és konstans lekérdezésszám megmaradt. Nem készült kitalált fuvar-ETA vagy fizikai érkezési idő.

A normál alkalmazáskapcsolat **csak SELECT-tel**, friss CLI-bootstrapból ellenőrizve: DB_UTC_READY=true; app/PHP UTC/UTC; üzleti/megjelenítési zóna Europe/Budapest/Europe/Budapest; MySQL session +00:00; reconnect után +00:00; globális MySQL SYSTEM; NOW()=UTC_TIMESTAMP(); konfigurációcache nincs. Üzleti/fiók/session rekordot e próbához nem olvastunk vagy írtunk. Normál migráció, seeder, adatkorrekció, szolgáltatásállítás és biztonsági időkorlát-változás nem történt.

### DB_UTC_READY – külön jóváhagyásra előterjesztett döntés

| Változat | Következmény | Értékelés |
|---|---|---|
| A: explicit kapu változatlan | Hiányzó/false kapcsoló mellett a connector nem állít zónát; a vizsgált MySQL-en SYSTEM marad. A .env.example false új MySQL-telepítésnél külön aktiválást követel. | Az eredeti biztonságos egyszeri átállást szolgálta, de tartósan könnyen elfelejthető telepítési feltétel. |
| B: UTC alapértelmezés, kompatibilitási kapcsoló | Hiány esetén UTC, explicit false továbbra is visszaengedné a korábbi konvenciót. | Javít az új telepítésen, de megőrzi a két tárolási konvenció és a véletlen visszaállítás lehetőségét. |
| C: ideiglenes kapu eltávolítása | A mysql/mariadb konfiguráció mindig +00:00; az eltérő DB_URL timezone és beágyazott read/write opció továbbra is elutasítandó. | **Javasolt a szakdolgozati projekthez:** az elfogadott és már aktivált egyetlen UTC-konvenció egyszerűbb és új telepítésnél sem kapcsolható ki véletlenül. |

**A C változat ajánlás, nem végrehajtott módosítás.** Külön jóváhagyás után a config/database.php, .env.example és a kapus tesztek célzott átvezetése, cache/reconnect/read-write/URL regresszió és dokumentáció szükséges. A normál .env esetleg feleslegessé váló sorának törlése szintén külön engedélyezendő, most változatlanul true. Nem a globális MySQL-, Windows- vagy PHP-zóna módosítása a javaslat. A korábbi aktiválási protokoll történeti bizonyíték marad; az új UTC-adatok után SYSTEM-re visszatérés továbbra sem ajánlott rollback.

Az izolált futtató a jelenlegi implementációval mindkét cache-irányt, külön read/write PDO-kat és reconnectet igazolta. A false alatt létrehozott cache true env mellett is SYSTEM, a true alatt létrehozott cache false mellett is UTC; az env-sor önmagában nem írja át a már cache-elt/hosszú életű processzt. Ezt nem normál cache készítésével vagy worker-átállítással teszteltük.

### Feltárt eltérések és a javítás bizonyítéka

1. A teljes SQLite-kör első futása 1999 tesztből egy hibát jelzett a ShipmentDispatchTest::test_a_plan_that_expires_after_the_preview_requires_an_audited_update_without_rebooking_cargo esetben. A két HTML-assert még „2026. 11. 23. 15:23/15:24” formátumot várt. Az új közös, már kért forma „2026.11.23. 15:23/15:24”; az abszolút időpont nem változott. Mindkét független literált pontosítottuk, a teljes készlet-/verzió-/napló-/idempotencia-állítás megmaradt. Az egész osztály utána 26/26, 664 assertion; a teljes újrafuttatás 1999/1999, 24495 assertion.
2. A teljes Chromium-kör compact-layout.spec.js utolsó ellenőrzése „Profil” h1-et várt. A HEAD-ben lévő profile/edit és ProfileNavigationTest már „Személyes adatok” oldalt ír elő; ez régi tesztelvárás, nem új időzóna-alkalmazáshiba. A pontos címellenőrzés erre a tényleges címre változott; a teljes érintett próbafolyamat célzott újrafutása sikeres, a visszalinkek és az egyetlen h1 ellenőrzése változatlan.
3. Az első böngészős kör korlátozott fájlhozzáféréssel a jelszólista elérésén bukott, nem időzónán. Ugyanaz a force-reset SMTP/próba megfelelő hozzáféréssel, változatlan kódon sikeres lett. Az első kör megszakított, nem teljes/sikeres eredmény. A teljes csomag új, megfelelő hozzáférésű körben futott tovább, de a környezet újraindítása megszakította; ebből nincs végleges teljes eredmény. A javítások utáni új teljes futás külön három részben indult.
4. A fiókműveleti konkurenciafuttató első CLI-futása nem testing alkalmazáskörnyezetből indult, ezért a teszt array-mailert a mailAvailable helyesen nem engedte. Az app.env config átírása önmagában nem azonos a bootstrappolt app environmenttel. Explicit, csak folyamatra érvényes APP_ENV=testing / MAIL_MAILER=array / QUEUE_CONNECTION=sync mellett mind a kilenc versenypróba sikeres. Normál .env vagy alkalmazáspolicy nem változott.
5. A listing-columns.spec.js kilenc listatesztje minden nem GET kérést tiltott, így a már a HEAD-ben is meglévő normál munkamenet-aktivitást is hibának tekintette. A külön, változatlan elvárású diagnosztikai futás pontosan egy POST /munkamenet/aktivitas kérést és {continue:false} törzset igazolt, nem oszlopmentést vagy készletírást. A teszt most ezt a technikai kérést külön, szigorú metódus-/törzsasserttel ellenőrzi; minden más író kérés továbbra is tiltott. A GUI-, helyi preferencia-, fókusz-, geometria- és konzolhiba-állítások megmaradtak. Nem tiltottuk le az aktivitásjelzést, nem rövidítettük a tesztet és nem vezettünk be retry-t.

6. A module-list-sorting két próbája tesztelőkészítési hibát mutatott: a sikeres belépés után visszafelé állított tesztóra jövőben keletkezett sessiont eredményezett, amit a szerver helyesen elutasított. A rögzített idő most már belépés előtt érvényes. A valódi BFCache-próbát a Chrome BroadcastChannelOnMessage okkal kiléptette a cache-ből; csak e próba saját böngészőkörnyezetében a támogatott storage-fallbacket használjuk. A tényleges persisted-visszatérés továbbra is kötelező, és a session-ellenőrzés lezárását megvárjuk védett kattintás előtt. A teljes kilences spec sikeres. Ez nem garantálja, hogy a normál BroadcastChannel-útvonal minden navigációját a böngésző BFCache-ben tartja.
7. A partner-movements archiválási próbájában a jogosan törölt partner_id szűrő után a teljes csomag korábbi partnerei az első oldalról leszorították a vizsgált rekordot. Egyedi név szerinti keresés megőrzését és az exact ID törlését is ellenőrizzük; az archiválási/történeti elvárás megmarad. Célzottan sikeres.
8. A shipment-dispatch-workspace, shipment-planning és transfer-intents rögzített órás próbái ugyancsak belépés után tekerték vissza az órát. Két dátumhatáros intent-diagnosztika emiatt már az űrlapot sem érte el. A kezdeti tesztóra a bejelentkezés előtt beállított; a teszt közbeni szándékos előrelépések megmaradnak. Nem lazítottuk a session időbeli védelmét.
9. **Valódi megjelenítési regresszió:** a shipment-plan-detail.js formatPlannedDeparture metódusa a kezdeti Blade HTML egységes „2026.11.23. 15:24” alakja helyett dinamikus frissítéskor továbbra is „2026. 11. 23. 15:24” alakot adott. A pontosított browser-assert ezt bizonyította. A metódus a közös formatBusinessTime formázót hívja, az ismeretlen érték továbbra is „Nincs megadva”. A datetime-local szerkesztési konverzió és a mentett abszolút idő változatlan. Új build készült, a végleges regresszió e javítás után indult.

10. A teljes Chromium-kör session-timeout-finalization próbája három pontos literálban még 08:18-as helyi lejáratot várt a 08:03 UTC indulásra. A téli Budapest +01:00 és a változatlan 15 perces limit alapján a helyes érték 09:18. A tényleges kezdeti HTML ezt adta, és a Laravel SessionTimeoutPresentationTest már ezt várja. A három tesztliterál 09:18-ra javítva, az egyenlőségi/HTML/fókuszfrissítési ellenőrzés megmaradt. A teljes érintett browser-spec **11/11 sikeres**; a teljes harmadik shard új izolált futásban is elindult.

11. A stock-views minimumvázlat-próba ugyanazt a normál session-aktivitást tiltotta, mint a korábbi oszlopválasztóteszt. Változatlan írástilalmú, részletes diagnosztika pontosan POST /munkamenet/aktivitas, {continue:false} kérést igazolt. A teszt minden nem GET kérést gyűjt; az aktivitásnak pontos metódus/útvonal/törzs szerint kell egyeznie, minden más író kérés továbbra is tiltott. A szerkesztett minimum, Mégse, nézetváltás, mobil és konzolhiba összes assertionje megmarad. Az érintett teljes 222-es shard két külön DB-s, ellenőrzött alcsoportban újrafutott: **111/111 és 111/111 sikeres**.

12. A harmadik shard javítás utáni teljes újrafutásában a workspace.spec.js első esete egyszer /quality-returns oldalon 240 helyett 8 px vízszintes kezdőpozíciót mért. Az előző teljes shardban ugyanez az eset sikeres volt. Egyetlen további, az eredeti elvárásokat megtartó teljes workspace-spec diagnosztika **6/6 sikeres**, stílus-/szkripthálózati hiba nélkül. A gyökérok **nem bizonyított**; a CSS-betöltési pillanat csak feltevés, nem megállapítás. Nem gyengítettük a pontos geometriai assertet, nem adtunk hozzá retry-t/várakozást, nem írtuk át az elrendezést találomra. Az ideiglenes hálózati megfigyelő eltávolítva, a workspace.spec.js bájtpontosan visszaállítva, nem része a diffnek. A végleges teljes Chromium-eredmény ezért **699 sikeres + 1 hibás**, nem 700/700. Ez és a WebKit-fókuszeltérés a B-011 teljes regressziós és B-003 kézi eszköz-/fókuszellenőrzési keretében nyitott marad; nem nyitunk új fejlesztési szakaszt vagy új B-/D-azonosítót.

A feltárt termelési hiba megjelenítési eltérés; készlet-/jogosultsági vagy biztonsági alkalmazáshiba nem igazolódott e körben. Ez az ellenőrzött hatókörre vonatkozó állítás, nem teljes hibamentességi vagy független biztonsági auditminősítés.

### Tesztportabilitási korlát

A ShipmentReceivingTest::test_late_receipt_failure_rolls_back_stock_transit_audit_and_versions SQLite TEMP TRIGGER / RAISE(ABORT) segítségével a bizonylat végső lezárásakor injektál hibát, és a készlet/tranzit/audit/verziók teljes rollbackjét várja. MySQL-en ez a teszteszköz szintaktikailag nem használható; ez nem a ShipmentReceiving alkalmazáskód hibája. Az eredeti teszt változatlanul szerepelt a sikeres teljes SQLite-körben.

A C MySQL --final-regression szűrője ezt az egy nevesített SQLite-módszert zárja ki, az osztály többi átvételi esetét futtatja. A meglévő Concurrency/run.php „shipment receipt rolls back after a late movement failure” próbája saját MySQL SIGNAL triggerrel ellenőrzi a célkészlet, tranzit, fuvar-/megállóverzió, dispatch-snapshot, receipt/item és mozgás visszagörgetését, majd ugyanazon kulccsal sikeres újrapróbálást. Ez sikeres lett a 244-es körben. Nem azonos hibainjektálási pont a végső receipt-seal triggerrel, ezért nem nevezzük a SQLite-próba teljes motorfüggetlen másolatának. Általános portability-refaktor nem indult.

### C-ben ténylegesen futtatott regressziók

Az alábbi készletek átfednek, **nem összeadandók**; a korábbi A/B eredmények történeti bizonyítékok maradnak.

| Készlet | C eredmény / hatókör |
|---|---|
| Teljes elsődleges Laravel/PHP, SQLite :memory: | **1999/1999, 24495 assertion**, javítás utáni teljes kör; előtte egy elavult HTML-formátumelvárás hibázott. |
| Teljes JavaScript-unit | **52/52**, nincs kihagyás; üzleti formázás három zónával, session/MFA/fókusz/aszinkron regressziók. |
| Teljes elsődleges Chromium | **699 sikeres + 1 hibás / 700**, 95 spec; végleges részek: 248/248, 111/111, 111/111, 229 sikeres + 1 hibás. A részhalmazok uniója pontosan a teljes készlet. Nincs automatikus retry vagy kihagyás; a workspace geometriai eltérése nyitott. A külön 6/6-os diagnosztika nem teljes siker. |
| Firefox célzott | **51/51** (business-time, timezone-ux, arrival-warnings, session-timeout, mfa), külön profile-sessions **11/11**; nincs retry/kihagyás. |
| Windows WebKit célzott | **58 sikeres + 4 dokumentált natív dátumszegmens-kihagyás**, 62 tervezett eset; az előbbi öt spec és profile-sessions. Nincs retry; a requestSubmit kiegészítés nem helyettesíti a natív szerkesztést. |
| MySQL alap biztonsági/tervezési | **218/218, 1888 assertion**, a meglévő alapfilter. |
| MySQL --business-time | **260/260, 2800 assertion**, listák/analitika/dashboard/PDF/üzleti idő célzott köre. |
| MySQL --final-regression | **799/799, 9980 assertion**, az új zárófilter; teljes releváns időzóna, hitelesítés/session/MFA/token, készlet/foglalás, fuvar/átvétel, statisztika és PDF-kör. |
| MySQL kapcsolati/tárolási próba | **76/76** minden fenti saját sémás futás elején; nem három külön lefedettségként összeadandó. TIMESTAMP/DATETIME/DATE, default, mutable/immutable binding, JSON, URL/read-write/cache/reconnect. |
| MySQL konkurencia | sessions --timeouts **18/18**, sessions **38/38**, run.php **244/244**, mfa **9/9**, account-actions **9/9**; külön hatókörök és saját sémák. |
| Production build | **Sikeres**, Vite 7.3.8, 126 modul; a böngészők ezt a buildet használják, a normál hot fájlt nem. |
| Szintaxis | A végső teljes módosításkör **37 PHP + 47 memóriában fordított Blade + 23 JS** sikeres. A Blade-fordítás nem hozott létre normál view/configcache-t. |

Fő parancsok: php vendor/phpunit/phpunit/phpunit --no-progress; node --test tests/JavaScript/*.test.mjs; npm run build; php tests/Integration/mysql-timezone.php [--business-time / --final-regression]; php tests/Concurrency/sessions.php [--timeouts]; php tests/Concurrency/run.php; php tests/Concurrency/mfa.php; APP_ENV=testing MAIL_MAILER=array QUEUE_CONNECTION=sync php tests/Concurrency/account-actions.php (ezek csak az adott PowerShell-folyamat változói).

Böngészők: node tests/Browser/run.mjs --trace=off --retries=0 a teljes Chromium-kör (a végső újrafutás --shard=1/3, 2/3 és 3/3, három külön port/DB/output); Firefoxhoz INVENTORY_BROWSER_ENGINE=firefox, a felsorolt öt spec, majd külön profile-sessions.spec.js; WebKithez INVENTORY_BROWSER_ENGINE=webkit, a hat spec. Mindegyiknek saját ideiglenes DB/storage, külön szabad loopback port és egy worker. A Firefox első argumentumlistájában szereplő nem létező session-devices.spec.js nem adott tesztet; a tényleges visszavonási lefedést a külön 11-es profile-sessions kör igazolja. A korrigált compact-layout eset külön Chromium-futása 1/1; nem teljes újrafuttatás.

### Az első végigfutott teljes Chromium-kör

A végső frontendbuild utáni első teljes háromrészes kör ténylegesen befejeződött: **248/248**, **221 sikeres + 1 hibás**, **229 sikeres + 1 hibás**, összesen **698 sikeres, 2 hibás / 700**. A két hiba a fent bizonyított session-timeout-finalization elavult helyi időpontja és a stock-views normál aktivitáskérést tiltó elvárása. Ez a teljes, de nem hibátlan futás nem azonos a korábbi környezet-újraindításkor megszakadt körrel.

A javított első shard változatlanul felhasználható; a második teljes shard két 111-es, a harmadik teljes shard 230-as izolált újrafutásának eredményét az alábbi záróösszesítés rögzíti. A CLI JSON-jegyzék ellenőrzése szerint a teljes háromrészű felosztás pontosan a 95 fájl 700 tesztesetét adja, a második shard két alcsoportjának uniója pedig pontosan ugyanaz a 222 eset. Nincs kimaradás vagy kétszer számolt eset.

### Kiegészítő böngészős eredmény a C megjelenítési javítása után

A három időzített shipment-dispatch-workspace eset Firefoxon **3/3 sikeres**, az új egységes dátumliterálokat és a mentés/újrapróbálás/lejárat ellenőrzését is beleértve. WebKitben az első futás **2 sikeres, 1 hibás**: a mobil feladási dialógusból az indulásszerkesztőre váltás utáni toBeFocused állítás hibázott a harmadik esetben. A dátum-/készlet-/szerveróra-állítás nem ezen a ponton hibázott. A változatlan eset új, külön izolált diagnosztikai futása **1/1 sikeres**. Ez nem alakítja az első háromtesztes futást hibátlanná: időszakos, egyelőre nem bizonyított gyökerű WebKit-fókuszeltérés maradt. A fókuszkezelő metódus a HEAD-hez képest változatlan; ebből önmagában nem következtetünk az okára. Nem lazítottuk az assertiont, nem használtunk automatikus retry-t, nem indult általános dialógus-refaktor.

### Izoláció, fennmaradó döntés és manuális zárópróba

A Laravel elsődleges DB memóriabeli SQLite; a MySQL-futtatók saját, véletlen nevű sémát ellenőriznek migráció/törlés előtt. Az időzóna-futtató saját configcache-útvonalat használ és eltávolítja azt. A böngészők saját ideiglenes SQLite/storage és PHP-tesztfolyamattal futnak, normál Apache-ot nem indítanak/állítanak le. Valódi e-mail nem ment: fake/array vagy kizárólag loopback SMTP-sink szerepelt. A C saját időzóna-configcache-ének maradéka nincs. Az information_schema olvasás ugyanakkor egy 2026.11.15-én létrehozott, 39 táblás inventory_race_test_* sémát is mutatott: ezt nem tudtuk a mostani C-futáshoz kötni, ezért nem töröltük és nem állítjuk, hogy a gépen minden korábbi tesztséma eltűnt. A C saját futtatói a saját sémáik törlését jelezték. A korábbi tíz engedélyezett, ignorált átadási kép mind létezik és megmaradt; ZIP vagy külön új képcsomag nem készült. A teljes régi regressziók saját explicit screenshot hívásai meglévő ignorált tesztképeket frissíthetnek; ezt nem nevezzük képkészítés nélküli futásnak.

Végső kézi javaslat: egy éjfél körüli mozgás és PDF azonos napra; 7/30/90 diagram napi/időszaki hivatkozás; DATE-határidős részleges, majd teljes átvétel és történeti jelzés; saját session HTML/frissítés; ténylegesen használt natív dátumválasztó+Enter és nagyított mobil/kártya. A Windows WebKit négy automatizálási korlátja és a korábbi fizikai/nyomtatási/a11y tételek megmaradnak, nem új kiadási findingok és nem automatikusan elfogadottak.

Az összes szükséges műszaki próba és a kapcsolódöntés lezárásáig **B-001/B-067 Folyamatban**. B-066 Lezárva, D-001 Elfogadva. Commit-/merge-érettség véglegesítése csak a C összesítés és a DB_UTC_READY külön jóváhagyása után. Nincs Git staging/commit/push/merge/ágváltás/reset/stash. A dokumentumfrissítés nem engedély a következő .4.4 implementációjára.

### Végső műszaki minősítés és Git-átadás

A végső 700-as Chromium-készlethez a változatlan 248-as első rész, a javított második rész két 111-es alcsoportja és a javított 230-as harmadik rész tartozik. A saját külön adatbázisokban futó részek aktuális eredménye **248 + 111 + 111 + 229 sikeres, 1 hibás**. A .last-run.json állapotok az első háromnál passed/üres failedTests, a negyediknél failed/egy azonosító; a konzol ugyanazt igazolja. A javított session- és stock-tesztek a teljes megfelelő részükben átmentek. A workspace külön 6-os diagnosztikáját nem számoljuk bele a teljes 700-as sikerbe. Az eredeti 698/2, a megszakított korábbi futás, a célzott 11/11 és a diagnosztikai 6/6 külön bizonyíték marad.

A normál .env induló hashével egyezik, normál configcache nincs. A négy végleges rész, a korábbi teljes részek és a diagnosztikák saját PHP-szervere leállt; az 8051–8055 tesztportokhoz tartozó router-folyamatok száma 0. Az aktuális folytatás befejezett futtatói eltávolították a saját ideiglenes adatbázis-/storage könyvtárukat. A gépen maradt **16 korábbi inventory-browser-* könyvtár**, 2026.11.15.–2026.12.28. 02:57 UTC létrehozási időkkel, az aktuális folytatás futásainál korábbról. Ezek tulajdonosi kapcsolatát nem lehetett biztosan ehhez a folytatáshoz kötni, ezért nem történt általános TEMP-törlés. A korábbi, 39 táblás MySQL-tesztséma ugyancsak megmaradt. Ezek nem követendő projektfájlok; a takarítás nem jelentett normál DB-/session-/szolgáltatásmódosítást. A tíz korábban engedélyezett átadási kép létezik, megmaradt; új ZIP nincs.

A teljes munkafa **110 fájl: 86 módosított, 24 új**, nincs törölt forrás. Felbontás: 16 app-PHP, 3 config/minta, 9 frontend-JS, 47 Blade, 32 teszt/futtató, 1 seeder, 2 dokumentum. A workspace diagnosztikai változtatása nem maradt a forrásban. HEAD **ac999f41c3875a2c7e574c31733e24cfe4501ac9**, ág **feature/idozona-kezeles**, staging üres. Nincs commit/push/merge/ágváltás/reset/stash. Nincs új dependency/lock/migráció/normál route, követendő DB/cache/kép/trace/log/ZIP vagy normál .env. A végső git diff --check és git diff --cached --check egyaránt sikeres (0); az új forrásokban nincs trailing whitespace, az összes érintett UTF-8 fájlban nincs hibás helyettesítő karakter. A leltár pontosan mind a 110 tényleges útvonalat tartalmazza; 67 egyedi B- és 12 egyedi D-sor megmaradt.

| Terület | Minősítés |
|---|---|
| Időzóna-kezelés implementációja | Az ellenőrzött szerver-/SQL-/Blade-/JS-/PDF-szemantika megfelelő; a dinamikus indulásformátum eltérése javítva. |
| UTC-adatbáziskapcsolat | Normál fresh/reconnect +00:00 igazolt; app/PHP UTC, üzleti/megjelenítés Budapest; globális SYSTEM változatlan. |
| Biztonsági integráció | A felsorolt Laravel/MySQL/konkurencia és célzott böngészős hatókörben megfelelő. Nem független teljes biztonsági auditminősítés. |
| Üzleti funkciók | A releváns készlet/foglalás/fuvar/átvétel/statisztika/PDF regressziók sikeresek; üzleti szemantika változatlan. |
| Teljes alkalmazásregresszió | **Feltételes:** Laravel/JS sikeres; teljes Chromium 699/700, nyitott időszakos geometriai eltérés. WebKit kiegészítésben időszakos fókuszeltérés; 4 natív date-próba kihagyott. |
| Dokumentáció | v1.11, aktuális tényleges és történeti eredmények külön; 67 B és 12 D megőrizve. |
| DB_UTC_READY végleges döntése | C változat javasolt; külön felhasználói jóváhagyásra vár, nincs implementálva. |
| Commit-érettség | Még nem végleges: kapudöntés és az időszakos böngészős eredmények minősítése nyitott. |
| Merge-érettség | Még nem javasolt végleges lezárás; nincs hibátlan teljes böngészős bizonyíték és nincs kapujóváhagyás. |

B-001/B-067 **Folyamatban**, B-066 **Lezárva**, D-001 **Elfogadva**. A bizonyított időzónahiba javítva; új készlet-/jogosultsági/biztonsági kiadási akadály nem igazolódott az ellenőrzött hatókörben. Ez nem teljes hibamentességi állítás. A nyitott regressziós eltéréseket és a külön jóváhagyást a végső minősítés nem rejti el. A következő .4.4 fázis nem indult el; a felhasználó döntésére várunk.

### A teljes időzóna-munkafa fájlleltára (HEAD ac999f4 → C)

Az alábbi 110 útvonal a már korábban elkészült A/B változtatásokat is tartalmazza; nem mind C-ben újonnan írt fájl. Az ignorált build/runtime/képek és a normál .env nem commitolandó részei.

- `.env.example`
- `app/Http/Controllers/DashboardController.php`
- `app/Http/Controllers/ExportController.php`
- `app/Http/Controllers/PartnerAnalysisController.php`
- `app/Http/Controllers/ProductAnalysisController.php`
- `app/Http/Controllers/ReportPdfController.php`
- `app/Queries/DashboardOverview.php`
- `app/Queries/MovementListing.php`
- `app/Queries/PartnerAnalytics.php`
- `app/Queries/ProductAnalytics.php`
- `app/Services/SessionRegistry.php`
- `app/Services/ShipmentPlanReader.php`
- `app/Support/BusinessTime.php`
- `app/Support/ListingDates.php`
- `app/Support/SessionPresentation.php`
- `app/Support/ShipmentArrivalWarnings.php`
- `app/Support/ShipmentDepartureDelay.php`
- `config/database.php`
- `config/time.php`
- `database/seeders/DatabaseSeeder.php`
- `docs/9-e-4-3-2-magyarorszagi-idozona-kezelese.md`
- `docs/fejlesztesi-terv-es-kontextusatadas.md`
- `resources/js/components/business-time.js`
- `resources/js/components/dashboard-view.js`
- `resources/js/components/listing-filters.js`
- `resources/js/components/shipment-plan-detail.js`
- `resources/js/components/transfer-intent-decision.js`
- `resources/js/components/warehouse-load-check.js`
- `resources/js/components/warehouse-picking-task.js`
- `resources/js/components/warehouse-putaway.js`
- `resources/js/components/warehouse-receiving.js`
- `resources/views/components/listing-record-value.blade.php`
- `resources/views/components/mfa-countdown.blade.php`
- `resources/views/dashboard.blade.php`
- `resources/views/dashboard/activity.blade.php`
- `resources/views/dashboard/movement-row.blade.php`
- `resources/views/dashboard/tasks.blade.php`
- `resources/views/dashboard/transfer-row.blade.php`
- `resources/views/layouts/app.blade.php`
- `resources/views/layouts/guest.blade.php`
- `resources/views/movements/cards.blade.php`
- `resources/views/movements/index.blade.php`
- `resources/views/movements/quality.blade.php`
- `resources/views/movements/return-history.blade.php`
- `resources/views/movements/show.blade.php`
- `resources/views/partners/statistics-field.blade.php`
- `resources/views/pdf/intents.blade.php`
- `resources/views/pdf/loading-plan.blade.php`
- `resources/views/pdf/manifest.blade.php`
- `resources/views/pdf/movements.blade.php`
- `resources/views/pdf/picking.blade.php`
- `resources/views/pdf/putaway.blade.php`
- `resources/views/pdf/quality.blade.php`
- `resources/views/pdf/receiving.blade.php`
- `resources/views/pdf/shared-header.blade.php`
- `resources/views/pdf/transfer.blade.php`
- `resources/views/pdf/warehouse-inventory.blade.php`
- `resources/views/profile/partials/mfa.blade.php`
- `resources/views/quality-returns/index.blade.php`
- `resources/views/shipments/index.blade.php`
- `resources/views/shipments/plan.blade.php`
- `resources/views/shipments/receiving.blade.php`
- `resources/views/shipments/show.blade.php`
- `resources/views/transfer-intents/index.blade.php`
- `resources/views/transfer-intents/show.blade.php`
- `resources/views/transfers/cards.blade.php`
- `resources/views/transfers/index.blade.php`
- `resources/views/transfers/show.blade.php`
- `resources/views/users/cards.blade.php`
- `resources/views/users/index.blade.php`
- `resources/views/users/show.blade.php`
- `resources/views/warehouse-putaway/index.blade.php`
- `resources/views/warehouse-putaway/show.blade.php`
- `resources/views/warehouse-receiving/index.blade.php`
- `resources/views/warehouse-relocations/index.blade.php`
- `resources/views/warehouse-relocations/show.blade.php`
- `resources/views/warehouses/load-checks/index.blade.php`
- `resources/views/warehouses/show.blade.php`
- `tests/Browser/arrival-warnings.spec.js`
- `tests/Browser/business-time.spec.js`
- `tests/Browser/compact-layout.spec.js`
- `tests/Browser/listing-columns.spec.js`
- `tests/Browser/module-list-sorting.spec.js`
- `tests/Browser/partner-movements.spec.js`
- `tests/Browser/prepare-arrival-warnings.php`
- `tests/Browser/prepare-timezone-ux.php`
- `tests/Browser/session-timeout-finalization.spec.js`
- `tests/Browser/shipment-dispatch-workspace.spec.js`
- `tests/Browser/shipment-planning.spec.js`
- `tests/Browser/stock-views.spec.js`
- `tests/Browser/timezone-ux.spec.js`
- `tests/Browser/transfer-intents.spec.js`
- `tests/Feature/BusinessTimeIntegrationTest.php`
- `tests/Feature/BusinessTimeSecurityTest.php`
- `tests/Feature/BusinessTimeStorageTest.php`
- `tests/Feature/DashboardOverviewTest.php`
- `tests/Feature/LogisticsListingTest.php`
- `tests/Feature/MovementListingTest.php`
- `tests/Feature/SessionTimeoutPresentationTest.php`
- `tests/Feature/ShipmentArrivalWarningsTest.php`
- `tests/Feature/ShipmentDispatchTest.php`
- `tests/Feature/TimezoneUxTest.php`
- `tests/Integration/mysql-timezone.php`
- `tests/Integration/timezone-bootstrap.php`
- `tests/JavaScript/business-time.test.mjs`
- `tests/JavaScript/listing-filters.test.mjs`
- `tests/Unit/BusinessTimeTest.php`
- `tests/Unit/ShipmentArrivalWarningsTest.php`
- `tests/Unit/ShipmentDepartureDelayTest.php`
- `tests/Unit/TimeConfigurationTest.php`

## C.1 – Végleges UTC-konvenció és funkcióbefagyasztás

**2026.12.28. – v1.12, felhasználó által jóváhagyott C változat.** A fejlesztési funkciókészlet befagyasztva. A szakdolgozati célhoz elegendő funkcionalitás elkészült; új funkció csak külön kifejezett jóváhagyással készülhet. Stabilizálás, tényleges hibajavítás, dokumentáció, bemutathatóság és v1.0.0 kiadás marad. A szakdolgozat írása elsőbbséget élvez; vállalati üzemeltetési infrastruktúra kiépítése nem cél. A jelen feladat csak a központi I. ág-lezárási szakaszt hajtja végre, II–IV nem indult el.

### Minimális konfigurációs egyszerűsítés

- config/database.php: nincs aktiválási kapu; a mysql és mariadb timezone értéke állandó **+00:00**. A DB_UTC_READY hiánya, üres, false, true vagy tetszőleges régi értéke nem változtat ezen. Nincs helyettesítő kapcsoló.
- A DB_URL timezone-felülírási, beágyazott read/write és a MySQL URL-hez hibás SQLite-sablont tiltó védelmek állandóan érvényesek. Az eltérő zóna korai, magyar hibaüzenetet ad; az explicit +00:00 megengedett. A SQLite nem kap fiktív timezone opciót.
- .env.example: a régi változó és aktiválási megjegyzések helyett az állandó UTC-konvenció szerepel. README: csak az ehhez kapcsolódó telepítési megjegyzés változott; a teljes telepítési útmutató II. szakaszú felülvizsgálata most nem történt meg.
- TimeConfigurationTest: öt érték/hiány esetén ugyanaz a UTC-beállítás; a DB_URL- és cache-izolációs próbák a régi false mellett is megtartottak. timezone-bootstrap: a kapcsoló helyett a saját séma, DB/URL/cache-izoláció és a tényleges UTC-PDO marad a biztonsági feltétel.
- mysql-timezone.php: nincs folyamatlokális aktiválás. A saját új konfigurációcache hiányzó/false beállítással is UTC, a másik régi értékkel bootstrappolt cached folyamat és reconnect is +00:00. A normál configcache nem készült és nem módosult. Egy korábbi kódból származó cache-t a szokásos telepítési frissítéskor újra kell készíteni; a környezeti sor törlése önmagában nem írja át annak tartalmát.

A végleges konvenció: app/PHP **UTC**, MySQL/MariaDB alkalmazáskapcsolat **+00:00**, üzleti/megjelenítés **Europe/Budapest**, DATE önálló naptár, gépi időbélyeg abszolút pillanat, biztonsági időtartam tényleges eltelt idő. BusinessTime, készletlogika és biztonsági időkorlát nem változott.

A normál környezet csak SELECT ellenőrzése: config mysql/mariadb +00:00, friss MySQL session +00:00, disconnect/reconnect után +00:00, globális zóna SYSTEM, NOW()=UTC_TIMESTAMP(), app/PHP UTC/UTC, business/display Europe/Budapest/Europe/Budapest; configcache nincs. A normál .env hashével igazoltan változatlan. Nem történt normál rekordírás, migráció, seeder, történeti korrekció vagy szolgáltatásállítás.

### Korlátozott böngészős vizsgálat – eredeti elvárások megőrizve

**Geometria:** a munkafelület szélességváltása, 240 px desktop margója, oldalsáv össze-/kinyitása és az űrlapok méretei a teljes workspace.spec.js-ben változatlan assertet kaptak. A diagnosztika csak sikertelen stílus-/szkriptkéréseket, illetve sikertelen teszt esetén készültséget, computed CSS-t és aktuális geometriát jegyzett volna fel, titok/mezőérték nélkül. A teljes spec **6/6 sikeres**, majd az érintett első eset **5/5 előre rögzített ismétlése sikeres**, --retries=0. Az eredeti hiba tehát ebben a C.1-ben **0/6** célzott előfordulás; nincs új bizonyíték CSS-hibára vagy mérési versenyhelyzetre. A 8 px korábbi mérés gyökérokát nem állítjuk bizonyítottnak. Nem került be várakozás, enyhébb geometriai határ vagy UI-refaktor. A meglévő explicit képkészítés a diagnosztikában ki volt hagyva, minden ellenőrzés megmaradt.

**WebKit-fókusz:** a feladási dialógus close → indulásszerkesztő DOM-frissítés → $nextTick focus sorrendjét, valamint a natív focusin/close és a következő képkocka aktív elemét vizsgáltuk. A teljes shipment-dispatch-workspace.spec.js-ben az eredeti problémás eset sikeres volt; utána ugyanezen eset **5/5 előre rögzített ismétlése sikeres**, --retries=0. Ez az eredeti fókuszeltérésre **0/6** előfordulás. Nem igazolható, hogy natív fókusz-visszaállítás vagy az alkalmazás időzítése okozta a korábbi egyszeri eltérést. Nem módosult a dialógus/fókusz alkalmazáskód.

**A teljes WebKit-spec tényleges eredménye 6 sikeres, 2 hibás / 8.** A két hiba további, a C-ben csak Chromiumon futtatott járműtörzs-próbákban jelentkezett: a járműszerviz/újraaktiválási munkafolyamat 150 másodperces időtúllépése, illetve a főszkript szándékos visszatartása mellett elvárt rejtett szűrőgomb láthatósága (eredeti helyek: 746. és 926. sor). Ezek nem az eredeti indulásszerkesztő-fókuszpróba hibái. Nem gyengítettük az elvárásokat és nem nevezzük a teljes WebKit-specet sikeresnek. C.1 szűk hatóköre miatt nem indult új jármű-/lista-UI hibakeresési szakasz; gyökérokuk és tényleges felhasználói hatásuk nem igazolt. A C teljes elsődleges Chromium-készletében ezek az esetek sikeresek voltak. Ez nem igazol teljes Safari/WebKit-támogatást.

A diagnosztikai megfigyelők és a kép-kihagyás után mindkét meglévő tesztfájl az induló bájtjaival visszaállítva: a workspace továbbra sem része a diffnek, a shipment-dispatch-workspace összes korábbi C-módosítása megmaradt. Nem maradt új konzolnapló vagy diagnosztikai hook a commitolandó forrásban.

**Arányos minősítés:** a két eredeti, nem reprodukálható, nem kritikus jelenség dokumentált korlátként elfogadható a szakdolgozati demonstrációhoz. A felhasználói hatás az előző egyszeri hibák alapján lehetséges átmeneti elrendezési/fókuszeltérés; adatvesztés, kettős könyvelés vagy jogosultságkerülés nem igazolódott e próbákból. A két új WebKit-speceltérés szintén külön dokumentálandó, nem az időzónakezelés bizonyított üzleti hibája. A bemutatót a teljes regresszióval ellenőrzött elsődleges Chrome-környezetben javasolt tartani, rövid saját kézi ellenőrzéssel. A dokumentált korlátok elfogadását a felhasználó adja meg; nem tanúsítunk általános hibamentességet. Nem indokolt emiatt határozatlan idejű új funkció-/auditciklus vagy az időzónaág technikai nyitva tartása.

### C.1 tényleges célzott regresszió

| Készlet | Eredmény |
|---|---|
| SQLite konfiguráció/bootstrap és BusinessTime unit/storage/security | **50/50, 203 assertion** |
| Izolált MySQL kapcsolati/tárolási kör | **76/76**; TIMESTAMP/DATETIME/DATE, default, SQL/JSON, külön read/write PDO, UTC-cache és reconnect |
| Izolált MySQL meglévő session/MFA/token/auth/tervezési alapfilter | **218/218, 1888 assertion** |
| Teljes érintett Chromium workspace-spec | **6/6** |
| Eredeti geometriai eset ismétlése | **5/5**, nincs automatikus retry |
| Teljes érintett WebKit fuvarspec | **6 sikeres, 2 hibás / 8**, a fenti két további járműtörzs-próbában |
| Eredeti WebKit fókuszeset ismétlése | **5/5**, nincs automatikus retry |
| C.1 szintaxis | **4 PHP** és a **2 visszaállított browser-JS** hibamentes |

Az eredmények átfednek, nem összeadandók. Parancsok: php vendor/phpunit/phpunit/phpunit --filter 'TimeConfigurationTest|BusinessTimeTest|BusinessTimeStorageTest|BusinessTimeSecurityTest' --no-progress; php tests/Integration/mysql-timezone.php; node tests/Browser/run.mjs tests/Browser/workspace.spec.js --trace=off --retries=0; ugyanaz --grep 'list pages use the full' --repeat-each=5; INVENTORY_BROWSER_ENGINE=webkit mellett shipment-dispatch-workspace.spec.js teljes spec, majd --grep 'dispatch checks the server clock' --repeat-each=5. Külön saját 8061/8062 loopback port, saját DB/storage, egy worker futtatónként.

A friss konfiguráció hiányzó változóval történő betöltését a közvetlen config-unitfolyamat, a valódi UTC-PDO-t/cache-t pedig az új saját MySQL-séma igazolja. Ez nem a II. szakasz teljes friss telepítési/demóseeder-próbája, azt most nem végeztük el. A korábbi C teljes Laravel 1999/1999, JS 52/52 és MySQL záró 799/799 **történeti, felhasznált bizonyíték**, most nem újrafuttatott teljes készlet. A teljes Chromium korábbi **699/700** eredménye is változatlanul megmarad. A négy natív WebKit-dátumbeviteli kihagyás nem lett sikeressé minősítve. Frontend alkalmazáskód nem változott C.1-ben, ezért a C sikeres production buildjét használjuk; nem indult új build vagy teljes regresszió indokolatlanul.

### Funkcióbefagyasztás, kiadási besorolás és átadás

A központi terv **v1.12**: jól látható állandó funkcióbefagyasztás és négylépéses befejezési útiterv. A korábbi 67 B és 12 D azonosító megmaradt; minden B-sor egyedi C.1 besorolást/indokot kapott. Elkülönítve: lezárt funkciók, I. jelen ág lezárása, II–III. v1.0.0 minimum, IV. dolgozat/bemutató, valamint szakdolgozat utáni funkcióötletek és dokumentált korlátok. A hiányzó admin sessionkezelés, biztonsági központ, vonalkód, kiosztás, téma/mértékegység/pénznem és egyéb új funkció **Elhalasztva**, nem megvalósítva.

Igazolt kritikus biztonsági/adatvédelmi/jogosultsági/adatintegritási hiba továbbra is kiadási akadály. C.1-ben ilyen új hiba nem igazolódott. A történeti súlyos függőségjelzések (B-007) aktuális érintettsége a II. szakasz arányos minimális ellenőrzése, nem automatikusan elhalasztott javítás; most nem történt új általános függőségi audit. Valós személyes adatokkal éles üzleti felhasználást a dokumentáció nem minősít késznek. A többi nyitott tétel minimum dokumentáció/config, elfogadható korlát vagy opcionális fejlesztés, a megtartott egyedi indokok szerint.

**B-001 és B-067 műszaki hatóköre Lezárva**, B-066 Lezárva, D-001 Elfogadva, kiegészítve az állandó UTC döntésével. Ez nem Git-merge vagy a felhasználó helyett adott végső kézi elfogadás. A jelen I. szakaszból a rövid manuális próba, a dokumentált korlátok elfogadása és a felhasználói Git-művelet marad, nem új fejlesztési csomag.

Felhasználói minimum: töröld kézzel **csak a DB_UTC_READY=true sort** a normál .env-ből; az alkalmazás már nem használja. Nézd meg a bejelentkezést/MFA-t és saját munkameneteket, egy fuvar indulási időpontját és az ablakból szerkesztésre váltás fókuszát, valamint a széles listanézet és az oldalsáv helyes margóját. Ezek eredményét most nem állítjuk felhasználó által igazoltnak. A normál környezetben nincs konfigurációcache; nem készült új cache vagy migráció.

C.1 közvetlenül érintett fájlok: config/database.php; .env.example; tests/Unit/TimeConfigurationTest.php; tests/Integration/timezone-bootstrap.php; tests/Integration/mysql-timezone.php; README.md; a jelen dokumentum és docs/fejlesztesi-terv-es-kontextusatadas.md. Nincs új dokumentumcsalád vagy új tesztinfrastruktúra. A teljes ág korábbi C-leltára 110 útvonal, ehhez egyetlen újonnan módosított meglévő fájl, a README.md járul: **111 útvonal, 87 módosított és 24 új**, nincs törölt forrás. A korábbi fájlokat nem távolítottuk el.

A saját MySQL-séma/cache és böngészős runtime a futtatók végén eltávolítva. A korábban dokumentált 16 bizonytalan TEMP-könyvtár és régi MySQL-tesztséma érintetlen marad. Nincs új screenshot-csomag/ZIP, nincs normál rekord-/session-/fiók-/MFA-/időkorlát-/globális MySQL-/Windows-zóna-/szolgáltatásmódosítás. A normál .env változatlanságát hash-egyezés igazolja.

**Commit-érettség:** műszakilag előkészített, a rövid manuális elfogadás és a dokumentált korlátok felhasználói jóváhagyása után commitolható. **Merge-érettség:** ugyanezen elfogadás és a felhasználói commit után javasolt. Nem követelünk újabb általános fejlesztési szakaszt nem reprodukálható, nem kritikus eltérés miatt. Nincs commit/push/merge/ágváltás/staging-módosítás; feature/idozona-kezeles, HEAD ac999f4 megmarad. II–IV és minden új funkció nem indult el; a felhasználó visszajelzésére várunk.

**C.1 végső integritás:** git diff --check és git diff --cached --check sikeres (0); 67 egyedi B- és 12 egyedi D-sor hiánytalan. 111 teljes ágútvonal (87 módosított, 24 új), staging üres, HEAD/ág változatlan. Nincs követendő generált állomány, UTF-8/újforrás-whitespace hiba vagy bent maradt C.1 megfigyelő. A normál .env hash-egyezése és a configcache hiánya igazolt. Saját 8061/8062 router-folyamat, időzóna-tesztséma és cache maradéka 0; a korábbi 16 TEMP-könyvtár és régi race-tesztséma továbbra is megvan, nem töröltük.

## Felhasználói végleges lezárás – 2026.12.29., v1.13

A felhasználó kifejezetten jóváhagyta az időzóna-kezelési szakasz lezárását, a továbblépést és a dokumentált böngészős korlátok elfogadását. A szakmai/felhasználói lezárás megtörtént; újabb manuális eredménykérés vagy hibakeresési ciklus nem feltétele ennek a döntésnek. A Git-commit, push és main-merge tényleges végrehajtása továbbra is a felhasználóé, nem történt meg ebben a feladatban.

**Nem közölt konkrét kézi eredmények:** az utolsó ajánlott belépés/MFA/saját session, fuvarfókusz és széles listamargó próba sikere nincs egyenként közölve. Ezekre nem állítunk új felhasználói sikerbizonyítékot. A helyi .env elavult változójának törlését sem állítjuk elvégzettnek. A korábban ténylegesen igazolt B.1/B.2.1 és a B.2.2 négy képi megfigyelése megmarad, saját bizonyítékhatárával.

**Elfogadott korlátok változatlanul:**

- Az egyszeri Chromium 240 helyett 8 px geometriai mérés és a WebKit dialógus → indulásszerkesztő fókuszeltérés C.1-ben egy-egy teljes diagnosztikai körben és öt-öt célzott ismétlésben nem reprodukálódott. A gyökérok nem bizonyított, nem nyilvánítjuk automatikusan teszthibának.
- A teljes WebKit-fuvarspecifikáció két további járműtörzs-esete hibás maradt: 150 s időtúllépés és a főszkript visszatartásakor elvárt szűrőgomb-rejtés. A négy natív date-kihagyás szintén megmarad.
- A C teljes Chromium 699/700 és a C.1 WebKit 6 sikeres + 2 hibás / 8 eredményét a felhasználói elfogadás nem alakítja hibátlan automatizált futássá. Nem állítunk teljes Safari/WebKit-támogatást vagy általános hibamentességet. Emiatt nem indult új vizsgálat.

Az állandó UTC-konvenció változatlan: app/PHP UTC; MySQL/MariaDB alkalmazáskapcsolat +00:00; business/display Europe/Budapest; DATE önálló naptár; gépi időbélyeg abszolút pillanat; biztonsági időtartam eltelt idő. A DB_UTC_READY nem aktív konfigurációs kapu. B-001/B-067/B-066 Lezárva, D-001 Elfogadva. A 67 B-tétel, 12 döntési pont, minden korábbi fejlesztési/teszteredmény és az állandó projektkontextus megőrzött.

A központi terv **v1.13**. A funkcióbefagyasztás fennmarad; az időzónaág felhasználói Git-lezárása után a következő egyetlen aktív feladat **II. Kiadás előtti véglegesítés**. Jelen feladat ezt nem kezdte el; új funkció és II–IV. végrehajtás nem történt.

**Jelen feladat hatóköre:** csak ez és docs/fejlesztesi-terv-es-kontextusatadas.md változott. Nem módosult alkalmazáskód, normál .env/környezeti konfiguráció vagy adatbázis, nem futott új regresszió/build/migráció/seeder és nem történt szolgáltatásállítás. A commitolandó teljes ág 111 útvonal: 87 módosított és 24 új, staging üres. Generált adatbázis/build/runtime/log/képek nem részei a commitnak, a .env ignorált, .env.example szándékosan követett minta. A vizsgált tartalomban nem találtunk helyi titokértéket vagy privátkulcsot; a demonstrációs teszthitelesítőket nem nevezzük éles titoknak.

Ág feature/idozona-kezeles, HEAD ac999f41c3875a2c7e574c31733e24cfe4501ac9. Helyben main és origin/main ugyanezen tip, de távoli fetch nem történt; az élő távoli állapot frissítése a felhasználói merge-lépések része. A pontos staging/commit/push és main-merge parancsok a [központi terv 18.19 fejezetében](fejlesztesi-terv-es-kontextusatadas.md) találhatók. Javasolt teljes ágcommit: **feat: magyarországi időzóna-kezelés véglegesítése**. Az ág commitra előkészített és a felhasználó által elfogadott; a Git-lezárás végrehajtását nem helyettesíti a dokumentációs jóváhagyás.

**v1.13 záróellenőrzés:** git status --short és git diff --stat ellenőrizve; 87 módosított + 24 új, összesen 111 commitolandó útvonal, üres staging. git diff --check és git diff --cached --check sikeres (0); új források whitespace/UTF-8 ellenőrzése hibamentes. 67 egyedi B- és 12 egyedi D-azonosító hiánytalan. A feladat eleji összevont tartalomlenyomathoz képest minden nem dokumentációs forrás és a normál .env változatlan; csak a két kijelölt dokumentum módosult. A .env/build/runtime/log/képek kizárása és a kijelölt staging-útvonalak teljes 111-es lefedése ellenőrzött; a vizsgált tartalomban nincs helyi titokérték-/privátkulcstalálat vagy követendő generált állomány. Új teszt-/adatbázis-/konfigurációs művelet vagy Git-írás nem történt.
