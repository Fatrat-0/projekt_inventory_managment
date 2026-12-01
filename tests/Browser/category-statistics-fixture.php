<?php

use App\Models\{Category, Product, Stock, User, Warehouse};
use App\Services\InventoryService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/environment.php';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->useStoragePath($runtime.'/storage');
$app->make(Kernel::class)->bootstrap();
if ($app->configurationIsCached() || DB::getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== realpath($database)) {
    throw new RuntimeException('A kategóriapróba kizárólag az elkülönített böngészős adatbázist használhatja.');
}
if (($argv[1] ?? '') === 'sparse') {
    $id=(int)Category::max('category_id')+1000;
    $parent=Category::forceCreate(['category_id'=>$id,'category_name'=>'Ritka azonosítójú főág']);
    $child=Category::forceCreate(['category_id'=>$id+1000,'parent_id'=>$id,'category_name'=>'Ritka azonosítójú gyermekág']);
    $warehouse=Warehouse::create(['warehouse_name'=>'Elkülönített diagrampróba '.Str::random(6)]);
    $product=Product::create(['category_id'=>$child->getKey(),'product_name'=>'Ritka áru','sku'=>'SPARSE-'.Str::random(10),'price'=>'0.29']);
    Stock::create(['warehouse_id'=>$warehouse->getKey(),'product_id'=>$product->getKey(),'quantity'=>7]);
    echo json_encode(['root'=>$id,'child'=>$child->getKey(),'warehouse'=>$warehouse->getKey()],JSON_THROW_ON_ERROR); exit;
}
if (($argv[1] ?? '') === 'edge') {
    $empty = Category::create(['category_name' => 'Üres diagram '.Str::random(6), 'aggregate_min_stock' => 0]);
    $unknown = Category::create(['category_name' => 'Ismeretlen diagram '.Str::random(6), 'aggregate_min_stock' => 5]);
    $warehouse = Warehouse::create(['warehouse_name' => 'Hibás próba '.Str::random(6)]);
    $product = Product::create(['category_id' => $unknown->getKey(), 'product_name' => 'Eltérő készlet', 'sku' => 'EDGE-'.Str::random(10), 'price' => '0.29']);
    $stock = Stock::create(['product_id' => $product->getKey(), 'warehouse_id' => $warehouse->getKey(), 'quantity' => 2]);
    $bin = $warehouse->storageLocations()->create(['code'=>'BAD','name'=>'Hibás','kind'=>'shelf','max_weight_grams'=>1000]);
    $bin->placements()->create(['stock_id'=>$stock->id,'quantity'=>3,'cargo_weight_grams'=>100,'pallet_slots'=>0]);
    echo json_encode(['empty'=>$empty->getKey(),'unknown'=>$unknown->getKey()], JSON_THROW_ON_ERROR); exit;
}
if (($argv[1] ?? '') === 'deep') {
    $nodes = []; $parent = null;
    foreach (range(0,10) as $depth) {
        $node = Category::create(['category_name'=>'Mély szint '.$depth.' '.Str::random(6),'parent_id'=>$parent]);
        $nodes[] = $parent = $node->getKey();
    }
    echo json_encode(['nodes'=>$nodes], JSON_THROW_ON_ERROR); exit;
}
$key = 'CATSTAT-'.Str::upper(Str::random(6));
$warehouse = Warehouse::create(['warehouse_name' => $key.' Központ']);
$source = Warehouse::create(['warehouse_name' => $key.' Tranzitforrás']);
$rootCategory = Category::create(['category_name' => $key.' Gépek', 'aggregate_min_stock' => 100]);
$child = Category::create(['category_name' => 'Fúrók és csavarozók', 'parent_id' => $rootCategory->getKey(), 'aggregate_min_stock' => 60]);
$leaf = Category::create(['category_name' => 'Akkumulátoros fúrók', 'parent_id' => $child->getKey(), 'aggregate_min_stock' => 25]);
$sibling = Category::create(['category_name' => 'Csiszolás és vágás', 'parent_id' => $rootCategory->getKey(), 'aggregate_min_stock' => 30]);
foreach ([[$rootCategory,20,5],[$child,40,5],[$leaf,25,5],[$sibling,50,10]] as [$category,$quantity,$quarantine]) {
    $product = Product::create(['category_id' => $category->getKey(), 'product_name' => $category->category_name.' termék', 'sku' => $key.'-'.$category->getKey(), 'price' => '0.29']);
    Stock::create(['product_id' => $product->getKey(), 'warehouse_id' => $warehouse->getKey(), 'quantity' => $quantity, 'quarantined_quantity' => $quarantine]);
    if ($category === $rootCategory) $rootProduct = $product;
}
Stock::create(['product_id' => $rootProduct->getKey(), 'warehouse_id' => $source->getKey(), 'quantity' => 20]);
app(InventoryService::class)->startTransfer(['product_id' => $rootProduct->getKey(), 'from_warehouse_id' => $source->getKey(), 'to_warehouse_id' => $warehouse->getKey(), 'quantity' => 20, 'user_id' => User::where('email', 'warehouse-admin@example.test')->sole()->id]);
// Separate branch: local 5 cannot be compared with the global 100 minimum (global availability 105).
$global = Category::create(['category_name' => $key.' Globális hatókör', 'aggregate_min_stock' => 100]);
$globalProduct = Product::create(['category_id' => $global->getKey(), 'product_name' => 'Globális próba', 'sku' => $key.'-GLOBAL', 'price' => '0.29']);
Stock::create(['product_id' => $globalProduct->getKey(), 'warehouse_id' => $warehouse->getKey(), 'quantity' => 5]);
Stock::create(['product_id' => $globalProduct->getKey(), 'warehouse_id' => $source->getKey(), 'quantity' => 100]);
$long = Category::create(['category_name' => $key.' '.str_repeat('HosszúÁrvíztűrő', 5)]);
$huge = Product::create(['category_id' => $long->getKey(), 'product_name' => 'Nagy érték', 'sku' => $key.'-HUGE', 'price' => '99999999.99']);
Stock::create(['product_id' => $huge->getKey(), 'warehouse_id' => $warehouse->getKey(), 'quantity' => 2147483647]);
foreach (range(1,26) as $n) Category::create(['category_name' => $key.' Lapozás '.str_pad($n, 2, '0', STR_PAD_LEFT)]);
echo json_encode(['root' => $rootCategory->getKey(), 'child' => $child->getKey(), 'leaf' => $leaf->getKey(), 'sibling' => $sibling->getKey(), 'warehouse' => $warehouse->getKey(), 'source' => $source->getKey(), 'global' => $global->getKey(), 'long' => $long->getKey(), 'key' => $key], JSON_THROW_ON_ERROR);
