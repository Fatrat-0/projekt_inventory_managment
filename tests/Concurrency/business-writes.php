<?php

// Dedicated disposable MySQL database. Never migrates the Laragon business database.
use App\Models\{User, Category, Product, Stock, Warehouse, InventoryMovement};
use App\Services\{InventoryService, MasterDataEditor, WarehouseFloorPlan};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Artisan};
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if ($app->configurationIsCached()) throw new RuntimeException('Cached configuration is forbidden.');

function connectionFor(string $name): void {
    if (!preg_match('/\Ainventory_write_test_[a-f0-9]{16}\z/', $name)) throw new RuntimeException('Invalid test database.');
    $cfg = config('database.connections.mysql'); $cfg['database'] = $name; $cfg['url'] = null;
    config(['database.connections.write_test' => $cfg, 'database.default' => 'write_test']); DB::purge('write_test');
}
function requireTrue(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function waitFile(string $path): void {
    $until = microtime(true) + 30;
    while (!is_file($path)) { if (microtime(true) > $until) throw new RuntimeException('Barrier timed out.'); usleep(10000); }
}
function command(array $job, User $actor) {
    $warehouse = Warehouse::findOrFail($job['warehouse']); $product = Product::findOrFail($job['product']);
    $routeName = match ($job['kind']) { 'master' => 'products.update', 'configuration' => 'warehouses.floor-plan.update', 'return' => 'movements.return.store', 'quality' => 'movements.quality.store', default => 'movements.store' };
    $request = Request::create('/isolated-test', 'POST', ['type' => 'in', 'warehouse_id' => $warehouse->getKey()]);
    $request->setUserResolver(fn () => $actor);
    $route = new \Illuminate\Routing\Route(['POST'], '/isolated-test', fn () => null); $route->name($routeName); $route->bind($request);
    $route->setParameter('warehouse', $warehouse);
    if (isset($job['movement'])) $route->setParameter('movement', InventoryMovement::findOrFail($job['movement']));
    $request->setRouteResolver(fn () => $route);
    $write = function () use ($request, $job, $actor, $warehouse, $product) {
        if ($job['kind'] === 'master') {
            $request->merge(['lock_version' => $product->lock_version]);
            if ($job['baseline'] ?? false) {
                // Reproduce the pre-fix MasterDataEditor boundary: row/version lock, no fresh actor read.
                DB::transaction(function () use ($product, $request) {
                    $current = Product::whereKey($product->getKey())->lockForUpdate()->firstOrFail();
                    MasterDataEditor::assertCurrent($current, $request, '/isolated-test');
                    $current->price = 101; $current->lock_version++; $current->save();
                });
            } else MasterDataEditor::update($product, $request, ['price' => 101], '/isolated-test');
        } elseif ($job['kind'] === 'configuration') {
            app(WarehouseFloorPlan::class)->save($warehouse, ['version' => $warehouse->floor_version, 'columns' => 20, 'rows' => 20, 'positions' => [], 'systems' => []]);
        } else {
            $service = app(InventoryService::class);
            $data = ['user_id' => $actor->id, 'product_id' => $product->getKey(), 'warehouse_id' => $warehouse->getKey(), 'quantity' => 1, 'return_reason' => 'Isolated race', 'action' => 'scrap', 'reason' => 'Isolated race'];
            if ($job['kind'] === 'return') $service->recordReturn(InventoryMovement::findOrFail($job['movement']), $data, $job['key'], $actor);
            elseif ($job['kind'] === 'quality') $service->processReturnQuality(InventoryMovement::findOrFail($job['movement']), $data, $job['key'], $actor);
            else $service->receiveManual($data, $job['key'], $actor);
        }
        return 'COMMITTED';
    };
    return ($job['baseline'] ?? false) ? $write() : app(\App\Http\Middleware\GuardBusinessWrites::class)->handle($request, $write);
}

if (($argv[1] ?? '') === 'worker') {
    connectionFor($argv[2]); $job = json_decode(base64_decode($argv[3]), true, flags: JSON_THROW_ON_ERROR);
    $actor = User::findOrFail($job['actor']); // deliberately retained before the revocation barrier
    file_put_contents($job['barrier'].'/ready', '1'); waitFile($job['barrier'].'/go');
    try { echo command($job, $actor); }
    catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { if ($e->getStatusCode() !== 403) throw $e; echo 'REJECTED'; }
    exit;
}

$cfg = config('database.connections.mysql');
requireTrue(in_array($cfg['host'], ['127.0.0.1', 'localhost', '::1'], true), 'Only local MySQL is allowed.');
$database = 'inventory_write_test_'.bin2hex(random_bytes(8)); $cfg['database'] = null; $cfg['url'] = null;
config(['database.connections.write_admin' => $cfg]); $admin = DB::connection('write_admin'); $created = false; $exit = 1;
try {
    $admin->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); $created = true;
    connectionFor($database); Artisan::call('migrate', ['--database' => 'write_test', '--force' => true]);
    $category = Category::create(['category_name' => 'Concurrency']);
    $cases = [
        ['CONTROL old transaction accepts demoted manager', 'master', 'manager', [], 'baseline'],
        ['manager demotion', 'master', 'manager', [], 'demote'],
        ['account deactivation', 'master', 'manager', [], 'inactive'],
        ['supervisor revoked during layout save', 'configuration', 'manager', ['supervisor'], 'roles'],
        ['receive revoked during receipt', 'receive', 'worker', ['receiving_operator'], 'roles'],
        ['pick revoked during supplier return', 'return', 'worker', ['dispatch_operator'], 'roles'],
        ['supervise revoked during scrap', 'quality', 'worker', ['supervisor'], 'roles'],
        ['partial revoke retains pick but removes receive', 'receive', 'worker', ['receiving_operator', 'dispatch_operator'], 'partial'],
        ['receipt replay after revoke', 'replay', 'worker', ['receiving_operator'], 'roles'],
        ['force-reset before fresh receipt', 'receive', 'worker', ['receiving_operator'], 'force'],
        ['receipt replay after force-reset', 'replay', 'worker', ['receiving_operator'], 'force'],
        ['commit before later force-reset remains committed', 'master', 'manager', [], 'after_force'],
        ['commit before later demotion remains committed', 'master', 'manager', [], 'after'],
    ];
    foreach ($cases as [$name, $kind, $role, $roles, $change]) {
        $membership = null;
        $actor = User::factory()->create(['role' => $role]); $warehouse = Warehouse::create(['warehouse_name' => $name]);
        if ($roles) $membership = $actor->addWarehouseMembership($warehouse->getKey(), $roles);
        $product = Product::create(['product_name' => $name, 'sku' => bin2hex(random_bytes(8)), 'price' => 100, 'category_id' => $category->getKey()]);
        $stock = Stock::create(['warehouse_id' => $warehouse->getKey(), 'product_id' => $product->getKey(), 'quantity' => 10]);
        $job = ['baseline' => $change === 'baseline', 'kind' => $kind, 'actor' => $actor->id, 'warehouse' => $warehouse->getKey(), 'product' => $product->getKey(), 'key' => (string) \Illuminate\Support\Str::uuid()];
        $original = InventoryMovement::create(['warehouse_id' => $warehouse->getKey(), 'product_id' => $product->getKey(), 'user_id' => $actor->id, 'type' => 'in', 'quantity' => 10, 'stock_before' => 0, 'stock_after' => 10]);
        if ($kind === 'return') $job['movement'] = $original->id;
        if ($kind === 'quality') {
            $out = InventoryMovement::create(['warehouse_id' => $warehouse->getKey(), 'product_id' => $product->getKey(), 'user_id' => $actor->id, 'type' => 'out', 'quantity' => 5, 'stock_before' => 15, 'stock_after' => 10]);
            $return = app(InventoryService::class)->recordReturn($out, ['user_id' => $actor->id, 'quantity' => 2, 'return_reason' => 'Fixture']);
            $job['movement'] = $return->id;
        }
        if ($kind === 'replay') app(InventoryService::class)->receiveManual(['user_id' => $actor->id, 'warehouse_id' => $warehouse->getKey(), 'product_id' => $product->getKey(), 'quantity' => 1], $job['key'], $actor);
        $before = ['stock' => $stock->fresh()->getAttributes(), 'price' => $product->fresh()->price, 'floor' => $warehouse->fresh()->floor_version, 'movements' => InventoryMovement::count(), 'quality' => \App\Models\ReturnQualityAction::count()];
        $barrier = sys_get_temp_dir().'/inventory-write-'.bin2hex(random_bytes(12)); mkdir($barrier); $job['barrier'] = $barrier;
        $process = new Process([PHP_BINARY, __FILE__, 'worker', $database, base64_encode(json_encode($job, JSON_THROW_ON_ERROR))], base_path()); $process->setTimeout(45);
        try {
            $process->start(); waitFile($barrier.'/ready');
            $revoke = function () use ($actor, $change, $membership) {
                if (in_array($change, ['force', 'after_force'], true)) {
                    $adminActor = User::factory()->create(['role' => 'admin']);
                    app(\App\Services\UserAccess::class)->forcePassword($adminActor, $actor->fresh(), (int) $actor->fresh()->lock_version, 'compromised');
                    return;
                }
                DB::transaction(function () use ($actor, $change, $membership) {
                    User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
                    if ($change === 'demote' || $change === 'after' || $change === 'baseline') User::whereKey($actor->id)->update(['role' => 'worker']);
                    elseif ($change === 'inactive') User::whereKey($actor->id)->update(['deactivated_at' => now()]);
                    elseif ($change === 'partial') $membership->syncRoles(['dispatch_operator']);
                    else $membership->syncRoles(['requester']);
                });
            };
            if (!in_array($change, ['after','after_force'], true)) $revoke();
            file_put_contents($barrier.'/go', '1'); $process->wait();
            requireTrue($process->isSuccessful(), $name.': '.$process->getErrorOutput());
            requireTrue(trim($process->getOutput()) === (in_array($change, ['after','after_force','baseline'], true) ? 'COMMITTED' : 'REJECTED'), $name.': '.$process->getOutput());
            if (in_array($change, ['after','after_force','baseline'], true)) { if (in_array($change, ['after','after_force'], true)) $revoke(); requireTrue((float) $product->fresh()->price === 101.0, 'A lawful committed write was lost.'); }
            else requireTrue($before === ['stock' => $stock->fresh()->getAttributes(), 'price' => $product->fresh()->price, 'floor' => $warehouse->fresh()->floor_version, 'movements' => InventoryMovement::count(), 'quality' => \App\Models\ReturnQualityAction::count()], $name.': an unauthorized write happened.');
            if ($change === 'partial') requireTrue($actor->fresh()->hasWarehouseCapability('pick', $warehouse->getKey(), false), 'Remaining pick capability was lost.');
            echo 'PASS '.$name.PHP_EOL;
        } finally {
            if ($process->isRunning()) $process->stop();
            foreach (['ready', 'go'] as $file) if (is_file($barrier.'/'.$file)) unlink($barrier.'/'.$file);
            rmdir($barrier);
        }
    }
    $exit = 0;
} catch (Throwable $e) { fwrite(STDERR, get_class($e).': '.$e->getMessage().PHP_EOL); }
finally { DB::disconnect('write_test'); if ($created) { $admin->statement("DROP DATABASE `{$database}`"); echo 'Isolated write database removed.'.PHP_EOL; } }
exit($exit);
