<?php

namespace App\Support;

/** Short user-facing definitions. Scope-specific fields deliberately use different entries. */
class InventoryHelp
{
    public const TEXT = [
        'outgoing' => 'A kiválasztott raktárból már feladott, a célban még át nem vett áru. A forrás fizikai készletéből már levonódott; itt nem vonjuk le ismét.',
        'inactive' => 'Inaktív tárhelyen tárolt fizikai készlet. A tárhelyen lévő mennyiség része, de nem kitárolható.',
        'shortage' => 'A kitárolható készlet és az érvényes minimum különbsége. A folyamatban lévő utánpótlás nem szünteti meg a jelenlegi hiányt. Ismeretlen elérhetőségből nem számítunk nulla hiányt.',
        'issue_value' => 'A kiválasztott időszak bruttó külső kiadási mennyisége a termék jelenlegi egységárával szorozva. Becsült érték, nem árbevétel vagy történeti bekerülési érték; a visszárut külön kezeljük.',
        'access_accounts'=>'Egyedi fiókszám a teljes rendszerben. Az aktív státusz, a tárolt tagság és a ténylegesen használható helyi képesség külön fogalom. A globális adminisztrátor nem tagság nélküli munkatárs.',
        'access_local'=>'Csak helyi, nem adminisztrátor fiókok egyedi száma az adott raktárban. A képességhez aktív fiók, befejezett első jelszóbeállítás és a meglévő helyi szerepkör szükséges. Egy fiók több képességben is szerepelhet; a számok nem adhatók össze létszámként.',
        'access_retained'=>'Inaktív nem adminisztrátor fiókok megőrzött helyi tagságai. Nem biztosítanak aktív hozzáférést; megtartásuk lehet szándékos.',
        'access_status'=>'A helyi ellátottság adminisztratív jelzése, nem új jogosultsági szabály. A helyi tag vagy felügyelő hiánya mellett globális adminisztrátor továbbra is kezelheti a raktárat.',
        'partner_counts' => 'A nyilvántartott partnerek a közös partnertörzs partner- és típusszűrő szerinti egyedi azonosítói, archiváltakkal együtt. Az időszaki forgalmas partnerszám csak a jogosult raktárkörben könyvelt mozgásokból számol; a mindkét típusú partner egyszer szerepel.',
        'partner_flow' => 'Ténylegesen könyvelt külső és külön visszárumennyiségek. Belső mozgatás, selejtezés, foglalás és minősítési felszabadítás nélkül. Nem árbevétel vagy igazolt értékesítés.',
        'partner_unassigned' => 'Olyan látható külső vagy visszárumozgás, amelyhez sem közvetlenül, sem érvényes eredeti mozgás alapján nem állapítható meg partnerazonosító. Szabad szöveges névből vagy referenciából nem találgatunk.',
        'partner_rows' => 'Könyvelési sorok száma a kijelölt időszakban és jogosult raktárkörben. Nem rendelések, fuvarok vagy ügyletek száma.',
        'partner_latest' => 'A kijelölt időszakban és raktárkörben látható legutolsó külső vagy visszárukönyvelés időpontja Budapest szerint. A hiány nem jelent globális mozgáshiányt.',
        'product_activity' => 'A kiválasztott időszak könyvelt mozgásainak megléte. A mozgás hiánya nem bizonyít elfekvő vagy elavult készletet. Az új termék és a hatókörben ismert mozgás nélküli termék külön jelzés.',
        'abc_class' => 'Az elemzés teljes jogosult hatókörére számított, ideiglenes értékhozzájárulási osztály. Azonos értékek együtt maradnak; az A nem jelent automatikusan kritikus készletet.',
        'abc_share' => 'Egyedi és az eredeti értékrangsor szerinti kumulált hozzájárulás. A részletes keresés vagy rendezés ezeket nem számítja újra.',
        'analysis_quantity' => 'Készletérték-alapnál a jelenlegi fizikai készlet, kiadási alapnál az időszak könyvelt bruttó külső kiadási mennyisége, darabban.',
        'current_price' => 'A termék jelenlegi egységára. Az időszaki kiadás becslésében is ezt használjuk, történeti ár hiányában.',
        'physical' => 'A raktárban fizikailag nyilvántartott teljes árumennyiség. Az elkülönített, összekészített és betárolásra váró áru is része, az úton lévő áru nem.',
        'available' => 'A jelenleg kitárolható mennyiség, az aktív tárhelyekről kivehető áruval együtt. A foglalások és a felhasználás ellen védett készletek már csökkentik.',
        'direct' => 'Rekeszes kitárolás nélkül, közvetlenül kiadható mennyiség. Nem azonos az összes kitárolható készlettel.',
        'assigned' => 'Tárolóhelyekhez rendelt fizikai készlet, az inaktív rekeszekben lévő áruval együtt. Nem mindegyik része használható fel azonnal.',
        'unassigned' => 'Tárolóhelyhez nem rendelt fizikai áru. Az elkülönített, összekészített és betárolásra váró mennyiséget is tartalmazhatja.',
        'loose' => 'Nincs tárolóhelyen, elkülönítve, összekészítve vagy betárolási védelem alatt. Foglalás még vonatkozhat rá, ezért nem feltétlenül adható ki mind.',
        'reserved' => 'Jóváhagyott igényhez lefoglalt, még ki nem tárolt áru. A meglévő fizikai készlet része, nem külön hozzáadandó mennyiség.',
        'quarantined' => 'Minősítésre váró, elkülönített áru. A fizikai készlet része, de a minősítéséig nem adható ki.',
        'staged' => 'Már összekészített, de még fel nem adott áru. A fizikai készlet része, másik művelethez nem használható fel.',
        'pending' => 'Már átvett, de még be nem tárolt áru. A fizikai készlet része, a betárolásig felhasználás ellen védett.',
        'transit' => 'A már feladott, de a célraktárban még át nem vett áru mennyisége. Nem része a fizikai készletnek.',
        'incoming' => 'A kiválasztott célraktárba tartó, már feladott, még át nem vett áru. Csak a jogosultságod szerint látható tételeket tartalmazza; nem része a helyi fizikai készletnek.',
        'network' => 'A raktárak fizikai készlete és a ténylegesen úton lévő áru együtt. Egy úton lévő tétel csak egyszer számít bele.',
        'stock_value' => 'A fizikai készlet értéke a termékek jelenlegi egységárán. Nem történeti bekerülési vagy számviteli érték, és nem tartalmazza az úton lévő árut.',
        'catalog_types' => 'A kategóriaág egyedi termékeinek száma, készletsor nélkül is. Ugyanaz a termék több raktárban tárolva is csak egyszer számít.',
        'local_types' => 'A kategóriaág ebben a raktárban készletsorral rendelkező egyedi termékei. A nulla mennyiségű készletsor is beleszámít.',
        'positive_types' => 'Az ebben a raktárban pozitív fizikai készlettel rendelkező egyedi termékek száma. A nulla készletű termékek nem számítanak bele.',
        'category_counts' => 'Kizárólag a közvetlenül ide sorolt termékek és közvetlen alkategóriák száma. Nem a teljes kategóriaág összes kapcsolata.',
        'category_minimums' => 'A termékenkénti alapminimum a közvetlenül ide sorolt, egyedi minimummal nem rendelkező termékekre érvényes. A kategóriaág minimuma az adott kategória és valamennyi alkategóriája együttes, globális kitárolható készletére vonatkozik.',
        'default_minimum' => 'A közvetlenül ide sorolt termékek alapminimuma, ha nincs egyedi minimumuk. Nem öröklődik tovább az alkategóriákba.',
        'product_minimum' => 'A termék saját minimuma; ha nincs megadva, a közvetlen kategória alapminimuma érvényes. A teljes, minden raktárból összesített kitárolható készlethez viszonyítjuk.',
        'local_minimum' => 'Az adott termék helyi minimuma ebben a raktárban. A helyi kitárolható készlethez viszonyítjuk, nem a teljes hálózat készletéhez.',
        'category_minimum' => 'A teljes kategóriaág minden raktárból összesített kitárolható készletének minimuma. Raktárszűréskor is globális; az üres és a beállított nulla minimum különbözik.',
        'descendant_shortages' => 'A globális minimum alatt lévő leszármazott kategóriák száma. A szülő saját minimuma ettől még teljesülhet; a hiánymennyiségeket nem adjuk össze.',
        'category_status' => 'Az állapot a kategóriaág saját globális minimumát jelzi. A hiányos leszármazottak külön figyelmeztetésként szerepelnek; a megfelelő szülőnek is lehet hiányos alkategóriája.',
        'used_capacity' => 'A tárhelyen tárolt áru által igénybe vett terhelés vagy raklaphely. A két mértékegységet külön kezeljük.',
        'reserved_capacity' => 'Már célhelyre rendelt, még be nem tárolt rakomány számára lefoglalt kapacitás. Csökkenti az új rakományhoz használható helyet.',
        'free_capacity' => 'A tárolt és lefoglalt rakomány után ténylegesen használható szabad kapacitás. A rekesz, szint, állvány és terhelésellenőrzés korlátozásait is figyelembe vesszük.',
        'capacity' => 'A névleges kapacitásból számított szabad hely nem mindig használható fel teljesen. A közös állványkorlát vagy egy terhelési eltérés további korlátozást jelenthet.',
        'pallets' => 'Elhelyezhető raklapok száma. Nem kilogramm és nem termékdarabszám; a terhelési korlátot ettől külön is teljesíteni kell.',
        'weight' => 'Megengedett rakománytömeg. A rekesz, a polcszint és az egész állvány korlátait külön kell betartani.',
        'vehicle_weight' => 'A jármű megengedett hasznos rakománytömege. Az indulásnál a teljes rakomány megerősített bruttó tömegével hasonlítjuk össze.',
        'vehicle_pallets' => 'A járműben elhelyezhető raklapok száma. A raklapigény és a megengedett rakománytömeg külön indulási korlát.',
        'preparation' => 'A készletoldal a foglalás és az összekészítés állapotát jelzi. A fuvaradatok ellenőrzése külön a rakományt és a járműkapacitást vizsgálja; egyik sem jelent tényleges feladást.',
        'global_role' => 'Az alkalmazás egészére érvényes szerepkör. A raktári műveletekhez szükséges helyi jogosultságok ettől külön is számítanak.',
        'local_roles' => 'A helyi szerepkörrel elérhető raktárakat mutatja, nem a szerepkörök számát. Egy raktárhoz több helyi szerepkör is tartozhat; az adminisztrátor minden raktárhoz hozzáfér.',
        'product_stock' => 'A fizikai készlet minden raktárból összesítve jelenik meg. A hiányjelzés a globális kitárolható készletet hasonlítja a termék minimumához.',
    ];

    public static function text(string $key): ?string
    {
        $access=BusinessReadAccess::current();
        if($key==='product_stock' && $access && !$access->admin()) {
            if(!$access->hasLocal()) return 'A közös termékkatalógus készletadat nélkül olvasható; nincs jogosult raktári készletnézet.';
            return 'A fizikai és kitárolható készlet a jogosult raktárakra összesített mennyiség. A hiányjelzés e raktárak helyi minimumát használja, nem a globális termékminimumot.';
        }
        return self::TEXT[$key] ?? null;
    }

    public static function column(?string $route, string $key): ?string
    {
        $section = explode('.', $route ?? '')[0];
        $concept = match (true) {
            $route === 'categories.statistics' => match ($key) {
                'stock' => 'available', 'stock_value' => 'stock_value', 'transit' => request()->filled('warehouse_id') ? 'incoming' : 'transit',
                'products_count' => request()->filled('warehouse_id') ? 'local_types' : 'catalog_types',
                'aggregate_min_stock' => 'category_minimum', 'status' => 'category_status', default => null,
            },
            $section === 'categories' => match ($key) { 'counts' => 'category_counts', 'minimums' => 'category_minimums', default => null },
            $route === 'users.access-overview'=>match($key){'inactive_members'=>'access_retained','status'=>'access_status',default=>'access_local'},
            $route === 'partners.statistics' => match($key) {'identity','type'=>'partner_counts','movement_count','product_count'=>'partner_rows','latest'=>'partner_latest',default=>'partner_flow'},
            in_array($route, ['products.abc','products.statistics'], true) => match ($key) { 'value'=> $route === 'products.abc' && request()->query('basis') === 'issue' ? 'issue_value':'stock_value', 'class'=>'abc_class','shares'=>'abc_share','quantity'=> $route === 'products.statistics' ? 'physical':'analysis_quantity','available'=>'available','status'=>'product_activity','price'=>'current_price',default=>null },
            $route === 'stock.shortages' => match ($key) { 'stock'=>request()->query('mode') === 'global' ? 'product_minimum' : 'local_minimum', 'problem'=>'shortage', 'progress'=>request()->query('mode') === 'global' ? null : 'incoming', default=>null },
            $section === 'stock' => match ($key) { 'quantity' => 'physical', 'available' => 'direct', 'quarantined_quantity' => 'quarantined', 'min_quantity' => 'local_minimum', default => null },
            $section === 'products' => match ($key) { 'stock' => 'product_stock', 'value' => 'stock_value', default => null },
            $route === 'warehouses.locations.index' => $key === 'capacity' ? 'free_capacity' : null,
            $section === 'warehouses' => match ($key) { 'products_count' => 'positive_types', 'total_quantity' => 'physical', default => null },
            $section === 'users' => match ($key) { 'role' => 'global_role', 'memberships_count' => 'local_roles', default => null },
            $section === 'vehicle-pages' => match ($key) { 'payload_capacity_grams' => 'vehicle_weight', 'pallet_slots_capacity' => 'vehicle_pallets', default => null },
            $section === 'shipment-plans' => $key === 'preparation' ? 'preparation' : null,
            default => null,
        };
        return $concept ? self::text($concept) : null;
    }
}
