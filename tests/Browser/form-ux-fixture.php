<?php

use App\Models\{Category, Partner, Product, User, Warehouse};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB, Hash};

require __DIR__.'/environment.php';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->useStoragePath($runtime.'/storage');
$app->make(Kernel::class)->bootstrap();
if ($app->configurationIsCached() || DB::getDriverName() !== 'sqlite'
    || realpath(DB::connection()->getDatabaseName()) !== realpath($database)) {
    throw new RuntimeException('Az űrlapteszt kizárólag az elkülönített böngészős adatbázist használhatja.');
}
if ($argv[1] === 'read-user') {
    echo json_encode(['active' => User::findOrFail((int) $argv[2])->isActive()], JSON_THROW_ON_ERROR);
    exit;
}
$key = strtoupper(bin2hex(random_bytes(3)));
$category = Category::factory()->create(['category_name' => str_repeat('Hosszúkategórianév', 5)]);
$product = Product::factory()->create(['category_id' => $category->getKey(), 'product_name' => str_repeat('Hosszúterméknév', 6),
    'sku' => 'FORM-'.$key, 'price' => '100.25', 'min_stock_override' => null]);
$product->defaultPackaging()->create(['name' => str_repeat('Csomagolás', 8), 'pieces_per_package' => 100, 'gross_weight_kg' => '5.5']);
$warehouse = Warehouse::factory()->create(['warehouse_name' => str_repeat('Raktár', 16), 'location' => str_repeat('Telephelycím', 18)]);
$partner = Partner::create(['name' => str_repeat('Partner', 14), 'type' => 'both', 'notes' => str_repeat('Hosszúmegjegyzés', 100)]);
$user = User::factory()->create(['name' => str_repeat('Dolgozó', 14), 'email' => 'form-'.strtolower($key).'@example.test',
    'role' => 'worker', 'password' => Hash::make('browser-test-password')]);
echo json_encode(['product' => $product->getKey(), 'name' => $product->product_name, 'sku' => $product->sku,
    'category' => $category->getKey(), 'warehouse' => $warehouse->getKey(), 'partner' => $partner->getKey(),
    'user' => $user->id, 'userName' => $user->name], JSON_THROW_ON_ERROR);
