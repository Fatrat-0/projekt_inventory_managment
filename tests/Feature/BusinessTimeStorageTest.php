<?php

namespace Tests\Feature;

use App\Models\{Category, Product, TransferIntent, Warehouse, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class BusinessTimeStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_real_current_timestamp_defaults_follow_the_utc_connection(): void
    {
        if (DB::getDriverName() === 'mysql') {
            self::assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS zone')->zone);
        }
        $category = Category::create(['category_name' => 'Időzónateszt']);
        $product = Product::create(['product_name' => 'Teszttermék', 'sku' => 'TIME-DEFAULT', 'price' => 1, 'category_id' => $category->getKey()]);
        $source = Warehouse::create(['warehouse_name' => 'Tesztforrás']);
        $target = Warehouse::create(['warehouse_name' => 'Tesztcél']);
        $user = User::factory()->create();
        $intent = TransferIntent::create(['reference' => 'TR-TIME-DEFAULT', 'product_id' => $product->getKey(),
            'from_warehouse_id' => $source->getKey(), 'to_warehouse_id' => $target->getKey(),
            'quantity' => 1, 'requested_by' => $user->id]);
        $before = DB::selectOne('SELECT CURRENT_TIMESTAMP AS time')->time;
        $job = DB::table('failed_jobs')->insertGetId(['uuid' => (string) Str::uuid(), 'connection' => 'test',
            'queue' => 'test', 'payload' => '{}', 'exception' => 'Izolált teszt']);
        $event = DB::table('transfer_workflow_events')->insertGetId(['transfer_intent_id' => $intent->id,
            'event_type' => 'created', 'actor_id' => $user->id, 'operation_key' => (string) Str::uuid()]);
        $after = DB::selectOne('SELECT CURRENT_TIMESTAMP AS time')->time;
        foreach ([DB::table('failed_jobs')->where('id', $job)->value('failed_at'),
            DB::table('transfer_workflow_events')->where('id', $event)->value('occurred_at')] as $value) {
            self::assertGreaterThanOrEqual($before, $value);
            self::assertLessThanOrEqual($after, $value);
        }
    }
}
