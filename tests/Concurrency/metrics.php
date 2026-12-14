<?php

// Targeted legacy-transit/replenishment races. Never uses the application's schema.
use App\Models\{Category, Product, Stock, User, Warehouse, WarehouseLocation};
use App\Queries\InventoryMetrics;
use App\Services\InventoryService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{Artisan, DB};
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if ($app->configurationIsCached()) throw new RuntimeException('A konkurenciateszt nem használhat gyorsítótárazott konfigurációt.');
$config = config('database.connections.mysql');
if (!in_array($config['host'], ['127.0.0.1', 'localhost', '::1'], true)) throw new RuntimeException('Csak helyi MySQL használható.');
$database = 'inventory_race_test_'.bin2hex(random_bytes(8));
config(['database.connections.metric_admin' => array_replace($config, ['database' => null, 'url' => null])]);
$admin = DB::connection('metric_admin');
$created = false;
$exitCode = 1;

function metricRace(string $database, Product $product, array $jobs): void
{
    $workers = [];
    DB::beginTransaction();
    try {
        Product::whereKey($product->getKey())->lockForUpdate()->firstOrFail();
        foreach ($jobs as $job) {
            $worker = new Process([PHP_BINARY, __DIR__.'/run.php', '--worker', $database, base64_encode(json_encode($job, JSON_THROW_ON_ERROR))], dirname(__DIR__, 2));
            $worker->setTimeout(30)->start();
            $workers[] = $worker;
        }
        $deadline = microtime(true) + 10;
        do {
            $ready = count(array_filter($workers, fn ($worker) => str_contains($worker->getOutput(), 'READY')));
            if ($ready === count($workers)) break;
            usleep(10000);
        } while (microtime(true) < $deadline);
        if ($ready !== count($workers)) throw new RuntimeException('A munkafolyamatok nem érték el a rajtkorlátot.');
        usleep(250000); // Same product-lock start barrier as the full concurrency runner.
        foreach ($workers as $worker) if (!$worker->isRunning()) throw new RuntimeException('Egy művelet megkerülte a termékzárat.');
        DB::commit();
        foreach ($workers as $worker) {
            $worker->wait();
            if (!$worker->isSuccessful() || !str_ends_with(trim($worker->getOutput()), 'OK')) {
                throw new RuntimeException('Párhuzamos művelet hibája: '.$worker->getErrorOutput().' '.$worker->getOutput());
            }
        }
    } finally {
        if (DB::transactionLevel() > 0) DB::rollBack();
        foreach ($workers as $worker) if ($worker->isRunning()) $worker->stop();
    }
}

try {
    $admin->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true;
    config(['database.connections.inventory_race' => array_replace($config, ['database' => $database, 'url' => null]), 'database.default' => 'inventory_race']);
    DB::purge('inventory_race');
    if (Artisan::call('migrate', ['--database' => 'inventory_race', '--force' => true]) !== 0) throw new RuntimeException(Artisan::output());
    $actor = User::factory()->create(['role' => 'admin']);
    $category = Category::create(['category_name' => 'Tranzitmutató-próba']);
    $source = Warehouse::create(['warehouse_name' => 'Izolált forrás']);
    $destination = Warehouse::create(['warehouse_name' => 'Izolált cél']);
    foreach ([false, true] as $outerSnapshot) foreach (['complete', 'cancel'] as $action) {
        $product = Product::create(['category_id' => $category->getKey(), 'product_name' => 'Régi tranzit', 'sku' => 'LEGACY-METRIC-'.$action.'-'.(int) $outerSnapshot, 'price' => 1]);
        $origin = Stock::create(['warehouse_id' => $source->getKey(), 'product_id' => $product->getKey(), 'quantity' => 80, 'min_quantity' => 0]);
        $target = Stock::create(['warehouse_id' => $destination->getKey(), 'product_id' => $product->getKey(), 'quantity' => 7, 'min_quantity' => 30]);
        $bin = WarehouseLocation::create(['warehouse_id' => $destination->getKey(), 'code' => $product->sku, 'name' => 'Ellenőrzött célrekesz', 'kind' => 'shelf', 'active' => true, 'max_weight_grams' => 1000000]);
        $identity = ['product_id' => $product->getKey(), 'from_warehouse_id' => $source->getKey(), 'to_warehouse_id' => $destination->getKey(),
            'user_id' => $actor->id, 'to_location_id' => $bin->id, 'cargo_weight_kg' => 1, 'pallet_slots' => 0];
        $transfer = app(InventoryService::class)->startTransfer($identity + ['quantity' => 20], (string) Str::uuid());
        $before = InventoryMetrics::networkTotals($product->getKey());
        metricRace($database, $product, [
            ['action' => 'start', 'outerSnapshot' => $outerSnapshot, 'rejectIsUnexpected' => true, 'requestKey' => (string) Str::uuid(),
                'data' => $identity + ['quantity' => 3, 'replenishment_stock_id' => $target->id]],
            ['action' => $action, 'id' => $transfer->id, 'outerSnapshot' => $outerSnapshot, 'rejectIsUnexpected' => true],
        ]);
        $after = InventoryMetrics::networkTotals($product->getKey());
        if ((int) $after->network_quantity !== (int) $before->network_quantity || (int) $after->transit_quantity !== 3
            || $origin->fresh()->quantity !== ($action === 'complete' ? 57 : 77) || $target->fresh()->quantity !== ($action === 'complete' ? 27 : 7)) {
            throw new RuntimeException('A régi tranzit és utánpótlás mennyisége eltér.');
        }
        echo 'PASS: legacy '.$action.' versus replenishment'.($outerSnapshot ? ' with outer snapshot' : '').PHP_EOL;
    }
    config(['database.connections.metric_writer'=>array_replace($config,['database'=>$database,'url'=>null])]);
    $pdfSnapshotCount=0;
    foreach(['statistics','shortages','product-statistics','product-abc'] as $type){
        $product=Product::create(['category_id'=>$category->getKey(),'product_name'=>'PDF pillanatkép','sku'=>'PDF-SNAPSHOT-'.$type,'price'=>1]);
        $stock=Stock::create(['warehouse_id'=>$source->getKey(),'product_id'=>$product->getKey(),'quantity'=>100,'min_quantity'=>200]);
        $request=\Illuminate\Http\Request::create(route('reports.'.(str_starts_with($type,'product-')?$type:'stock-'.$type)), 'GET', ['scope'=>'local','warehouse_id'=>$source->getKey(),'product_id'=>$product->getKey(),'show_details'=>1]);
        $request->setRouteResolver(fn()=>app('router')->getRoutes()->match($request));
        $app->instance('request',$request); $request->setUserResolver(fn()=>$actor); \Illuminate\Support\Facades\Auth::setUser($actor);
        $request->attributes->set(\App\Support\BusinessReadAccess::REQUEST_KEY,\App\Support\BusinessReadAccess::capture($actor));
        $probe=(object)['changed'=>false,'active'=>true];$captured=[];
        DB::listen(function($query)use($probe,$stock,$product,$type){
            if($probe->active && !$probe->changed && $query->connectionName==='inventory_race' && str_contains($query->sql,'stock_balances')){
                $probe->changed=true; // A second SQL session commits while the report's read transaction is still open.
                DB::connection('metric_writer')->table('stocks')->where('id',$stock->id)->update(['quantity'=>20]);
                if(str_starts_with($type,'product-'))DB::connection('metric_writer')->table('products')->where('product_id',$product->getKey())->update(['price'=>7]);
            }
        });
        \Illuminate\Support\Facades\View::composer(str_starts_with($type,'product-')?'pdf.product-analysis':'pdf.stock-'.$type,function($view)use(&$captured){$captured=$view->getData();});
        $controller=app(\App\Http\Controllers\ReportPdfController::class);
        $response=match($type){'statistics'=>$controller->stockStatistics($request,app(\App\Http\Controllers\StockAnalysisController::class)),'shortages'=>$controller->stockShortages($request),'product-statistics'=>$controller->productStatistics($request,app(\App\Http\Controllers\ProductAnalysisController::class)),default=>$controller->productAbc($request,app(\App\Http\Controllers\ProductAnalysisController::class))};
        $probe->active=false;
        if(!$probe->changed || $response->getStatusCode()!==200 || !str_starts_with($response->getContent(),'%PDF-') || $stock->fresh()->quantity!==20)throw new RuntimeException('A PDF-párhuzamossági próba nem hozta létre az átfedést.');
        if(str_starts_with($type,'product-')){
            if((int)$captured['all']->sole()['physical']!==100 || (int)$captured['detailRows']->sole()['physical']!==100 || (string)$captured['classification']['total']!=='100.00' || (int)$captured['all']->sole()['price']!==1 || (int)$product->fresh()->price!==7)throw new RuntimeException('A termék/ABC PDF mennyisége és ára különböző adatpillanatképből származik.');
        }elseif($type==='statistics'){
            if((int)$captured['analytics']['summary']['physical']!==100 || (int)$captured['rows']->sole()->quantity!==100 || (int)$captured['analytics']['warehouseBars'][0]['metrics']['physical']!==100)throw new RuntimeException('A PDF mutatói különböző adatpillanatképekből származnak.');
        }else{
            if((int)$captured['summary']['local']->low_count!==1 || (int)$captured['rows']->sole()->physical!==100 || (int)$captured['rows']->sole()->shortage!==100)throw new RuntimeException('A hiánykimutatás és összesítője eltérő adatpillanatképet használ.');
        }
        $pdfSnapshotCount++;echo 'PASS: '.$type.' PDF snapshot during committed stock change'.PHP_EOL;
    }
    $partner=\App\Models\Partner::create(['name'=>'Partner PDF snapshot','type'=>'both']);
    $movement=\App\Models\InventoryMovement::create(['product_id'=>$product->getKey(),'warehouse_id'=>$source->getKey(),'partner_id'=>$partner->id,'user_id'=>$actor->id,'type'=>'in','quantity'=>10]);
    $request=\Illuminate\Http\Request::create(route('reports.partner-statistics'),'GET',['warehouse_id'=>$source->getKey(),'partner_id'=>$partner->id,'show_details'=>1,'show_flow'=>1]);
    $request->setRouteResolver(fn()=>app('router')->getRoutes()->match($request));$app->instance('request',$request);$request->setUserResolver(fn()=>$actor);\Illuminate\Support\Facades\Auth::setUser($actor);$request->attributes->set(\App\Support\BusinessReadAccess::REQUEST_KEY,\App\Support\BusinessReadAccess::capture($actor));
    $probe=(object)['changed'=>false,'active'=>true];$captured=[];
    DB::listen(function($q)use($probe,$movement){if($probe->active&&!$probe->changed&&$q->connectionName==='inventory_race'&&str_contains($q->sql,'movement_count')){$probe->changed=true;DB::connection('metric_writer')->table('inventory_movements')->where('id',$movement->id)->update(['quantity'=>20]);}});
    \Illuminate\Support\Facades\View::composer('pdf.partner-statistics',function($v)use(&$captured){$captured=$v->getData();});
    $response=app(\App\Http\Controllers\ReportPdfController::class)->partnerStatistics($request,app(\App\Http\Controllers\PartnerAnalysisController::class));$probe->active=false;
    if(!$probe->changed||$response->getStatusCode()!==200||(int)$captured['analytics']['summary']['external_in']!==10||(int)$captured['detailRows']->sole()['external_in']!==10||array_sum(array_column($captured['analytics']['timeline'],'external_in'))!==10||$movement->fresh()->quantity!==20)throw new RuntimeException('Partner PDF snapshot mismatch');
    $pdfSnapshotCount++;echo "PASS: partner PDF snapshot during committed movement change\n";
    DB::disconnect('metric_writer');
    echo (4+$pdfSnapshotCount)." targeted MySQL metric/PDF concurrency checks passed.\n";
    $exitCode = 0;
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage().PHP_EOL);
} finally {
    DB::disconnect('inventory_race');
    if ($created && preg_match('/^inventory_race_test_[a-f0-9]{16}$/D', $database)) {
        $admin->statement("DROP DATABASE `{$database}`");
        echo "Isolated metric database removed.\n";
    }
}
exit($exitCode);
