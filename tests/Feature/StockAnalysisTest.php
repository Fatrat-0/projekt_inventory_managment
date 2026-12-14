<?php

namespace Tests\Feature;

use App\Models\{Category, Product, Stock, User, Warehouse};
use App\Queries\{InventoryMetrics, ReplenishmentSuggestions};
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->actingAs($admin=User::factory()->create(['role'=>'admin']));
        $root=Category::forceCreate(['category_id'=>1000,'category_name'=>'Villamos gépek','default_item_min_stock'=>50]);
        $child=Category::forceCreate(['category_id'=>2000,'category_name'=>'Fúrók','parent_id'=>$root->getKey(),'default_item_min_stock'=>20]);
        $product=Product::create(['product_name'=>'Elemzési fúrógép','sku'=>'ANALYSIS-DRILL','price'=>'0.29','category_id'=>$child->getKey()]);
        $source=Warehouse::create(['warehouse_name'=>'Forrásraktár']);
        $target=Warehouse::create(['warehouse_name'=>'Célraktár']);
        $hidden=Warehouse::create(['warehouse_name'=>'Bizalmas raktár']);
        $stock=Stock::create(['warehouse_id'=>$target->getKey(),'product_id'=>$product->getKey(),'quantity'=>2,'min_quantity'=>10]);
        $donor=Stock::create(['warehouse_id'=>$source->getKey(),'product_id'=>$product->getKey(),'quantity'=>100,'min_quantity'=>10]);
        return compact('admin','root','child','product','source','target','hidden','stock','donor');
    }

    private function statistics(array $filters=[])
    {
        return $this->get(route('stock.statistics',$filters))->assertOk()->viewData('analytics');
    }

    public function test_stock_statistics_reuses_exact_metrics_and_disjoint_sparse_category_groups(): void
    {
        $f=$this->fixture(); $a=$this->statistics();
        $this->assertSame(102,$a['summary']['physical']); $this->assertSame('29.58',$a['summary']['stock_value']);
        $this->assertSame(102,$a['summary']['available']); $this->assertSame(102,$a['summary']['network']);
        $this->assertSame([1000],array_column($a['categoryBars'],'id'));
        $this->assertSame(102,array_sum(array_column(array_column($a['categoryBars'],'metrics'),'physical')));
        $a=$this->statistics(['category_id'=>1000]); $this->assertCount(2,$a['categoryBars']);
        $this->assertSame(102,array_sum(array_column(array_column($a['categoryBars'],'metrics'),'physical')));
        $a=$this->statistics(['warehouse_id'=>$f['target']->getKey()]);
        $this->assertSame(2,$a['summary']['physical']); $this->assertNull($a['summary']['network']);
    }

    public function test_statistics_preserves_inactive_placement_quarantine_and_different_availability_dimensions(): void
    {
        $f=$this->fixture(); $f['donor']->update(['quarantined_quantity'=>10]);
        foreach([['ACTIVE',true,30],['INACTIVE',false,20]] as [$code,$active,$quantity]){
            $bin=$f['source']->storageLocations()->create(['code'=>$code,'name'=>$code,'kind'=>'shelf','max_weight_grams'=>100000,'active'=>$active]);
            $bin->placements()->create(['stock_id'=>$f['donor']->id,'quantity'=>$quantity,'cargo_weight_grams'=>100,'pallet_slots'=>0]);
        }
        $a=$this->statistics(['warehouse_id'=>$f['source']->getKey()]);
        $this->assertSame([100,70,40,20,10],array_map(fn($k)=>$a['summary'][$k],['physical','available','direct','inactive','quarantined']));
        $this->assertSame([50,40,10,0,0],$a['composition']['parts']);
    }

    public function test_unknown_does_not_become_zero_shortage_or_a_valid_ring(): void
    {
        $f=$this->fixture(); $bin=$f['target']->storageLocations()->create(['code'=>'BAD','name'=>'Eltérő','kind'=>'shelf','max_weight_grams'=>100000]);
        $bin->placements()->create(['stock_id'=>$f['stock']->id,'quantity'=>3,'cargo_weight_grams'=>100,'pallet_slots'=>0]);
        $a=$this->statistics(); $this->assertNull($a['summary']['available']); $this->assertSame([],$a['composition']['parts']);
        $response=$this->get(route('stock.shortages',['status'=>'unknown']))->assertOk();
        $row=$response->viewData('rows')->sole(); $this->assertNull($row->shortage); $this->assertSame($f['stock']->id,(int)$row->id);
        $this->assertSame(0,(int)$response->viewData('summary')['local']->low_count);
    }

    public function test_zero_null_exact_and_global_local_minima_remain_distinct_without_phantom_rows(): void
    {
        $f=$this->fixture();
        $response=$this->get(route('stock.shortages'))->assertOk()->assertSee(\App\Support\InventoryHelp::text('local_minimum')); $this->assertCount(1,$response->viewData('rows'));
        $this->assertSame(8,(int)$response->viewData('rows')->sole()->shortage);
        $this->get(route('stock.shortages',['mode'=>'global']))->assertOk()->assertSee(\App\Support\InventoryHelp::text('product_minimum'))->assertViewHas('rows',fn($rows)=>$rows->total()===0);
        $f['stock']->update(['quantity'=>10]);
        $this->get(route('stock.shortages'))->assertOk()->assertViewHas('rows',fn($rows)=>$rows->total()===0);
        $f['stock']->update(['quantity'=>0,'min_quantity'=>0]);
        $this->get(route('stock.shortages',['status'=>'out']))->assertOk()->assertSeeText('Beállított nulla minimum');
        $f['product']->update(['min_stock_override'=>200]);
        $this->get(route('stock.shortages',['mode'=>'global']))->assertOk()->assertViewHas('rows',fn($rows)=>$rows->total()===1 && (int)$rows->sole()->shortage===100);
        $f['product']->update(['min_stock_override'=>null]); $f['child']->update(['default_item_min_stock'=>null]);
        $this->get(route('stock.shortages',['mode'=>'global','status'=>'all']))->assertOk()->assertSeeText('Nincs beállítva');
        $this->assertDatabaseCount('stocks',2);
    }

    public function test_global_products_without_stock_are_counted_once_but_local_rows_are_never_invented(): void
    {
        $f=$this->fixture(); Product::create(['product_name'=>'Még nincs készletsor','sku'=>'NO-ROW','price'=>1,'category_id'=>$f['child']->getKey()]);
        $this->get(route('stock.shortages',['mode'=>'global']))->assertOk()->assertViewHas('rows',fn($rows)=>$rows->total()===1 && $rows->sole()->sku==='NO-ROW');
        $this->get(route('stock.shortages'))->assertOk()->assertViewHas('rows',fn($rows)=>$rows->total()===1);
        $this->assertDatabaseCount('stocks',2);
    }

    public function test_existing_transit_is_not_physical_or_a_second_network_copy_and_does_not_hide_current_shortage(): void
    {
        $f=$this->fixture(); app(InventoryService::class)->startTransfer(['product_id'=>$f['product']->getKey(),'from_warehouse_id'=>$f['source']->getKey(),'to_warehouse_id'=>$f['target']->getKey(),'quantity'=>5,'user_id'=>$f['admin']->id]);
        $a=$this->statistics(); $this->assertSame([97,5,102],array_map(fn($k)=>$a['summary'][$k],['physical','transit','network']));
        $a=$this->statistics(['warehouse_id'=>$f['target']->getKey()]); $this->assertSame([2,5,0],array_map(fn($k)=>$a['summary'][$k],['physical','incoming','outgoing']));
        $a=$this->statistics(['warehouse_id'=>$f['source']->getKey()]); $this->assertSame([95,0,5],array_map(fn($k)=>$a['summary'][$k],['physical','incoming','outgoing']));
        $row=$this->get(route('stock.shortages'))->assertOk()->viewData('rows')->sole();
        $this->assertSame([8,5],[(int)$row->shortage,(int)$row->incoming]);
        $this->get(route('stock.replenishment',$f['stock']))->assertOk()->assertViewHas('proposal',fn($p)=>(int)$p->shortage===3);
    }

    public function test_replenishment_donors_reuse_minimum_and_protected_stock_rules_without_writes(): void
    {
        $f=$this->fixture(); $f['donor']->update(['quarantined_quantity'=>80]);
        $before=DB::table('stocks')->orderBy('id')->get()->toJson();
        $expected=ReplenishmentSuggestions::query()->where('needs.id',$f['stock']->id)->first();
        $response=$this->get(route('stock.replenishment',$f['stock']))->assertOk();
        $this->assertSame((int)$expected->surplus,(int)$response->viewData('donors')->sole()->surplus);
        $this->assertSame(10,(int)$response->viewData('donors')->sole()->surplus);
        $this->assertSame($before,DB::table('stocks')->orderBy('id')->get()->toJson());
        foreach(['inventory_movements','transfer_intents','transfer_stock_reservations','shipments'] as $table) $this->assertDatabaseCount($table,0);
        $f['donor']->update(['quarantined_quantity'=>95]);
        $this->get(route('stock.replenishment',$f['stock']))->assertOk()->assertSeeText('Nincs megfelelő, jogosultság szerint elérhető forrásraktár.');
    }

    public function test_active_requests_are_visible_without_counting_reservations_as_another_incoming_delivery(): void
    {
        $f=$this->fixture(); $intent=\App\Models\TransferIntent::create(['product_id'=>$f['product']->getKey(),'from_warehouse_id'=>$f['source']->getKey(),'to_warehouse_id'=>$f['target']->getKey(),'quantity'=>8,'requested_by'=>$f['admin']->id,'reason'=>'Pótlás']);
        $response=$this->get(route('stock.replenishment',$f['stock']))->assertOk();
        $this->assertSame(8,$response->viewData('planned')); $this->assertSame(0,(int)$response->viewData('incoming'));
        $response->assertSeeText($intent->reference)->assertDontSee('data-replenishment-create',false);
        $row=$this->get(route('stock.shortages'))->assertOk()->viewData('rows')->sole();
        $this->assertSame([8,0,8],[(int)$row->shortage,(int)$row->incoming,(int)$row->planned]);
    }

    public function test_role_scoping_filters_metrics_product_lookups_and_donors_and_rechecks_revoked_memberships(): void
    {
        $f=$this->fixture(); $secret=Product::create(['product_name'=>'Titkos gép','sku'=>'SECRET','price'=>999,'category_id'=>$f['child']->getKey()]);
        Stock::create(['warehouse_id'=>$f['hidden']->getKey(),'product_id'=>$secret->getKey(),'quantity'=>1000]);
        foreach(['worker','manager'] as $role){
            $user=User::factory()->create(['role'=>$role]); $user->addWarehouseMembership($f['target']->getKey(),['receiving_operator']); $this->actingAs($user);
            $a=$this->statistics(); $this->assertSame(2,$a['summary']['physical']); $this->assertNull($a['summary']['network']);
            $this->getJson(route('stock.statistics',['lookup'=>'products','search'=>'SECRET']))->assertOk()->assertExactJson(['items'=>[]]);
            $this->get(route('stock.statistics',['warehouse_id'=>$f['hidden']->getKey()]))->assertNotFound();
            $this->get(route('stock.statistics',['product_id'=>$secret->getKey()]))->assertForbidden();
            $this->get(route('stock.shortages',['mode'=>'global']))->assertStatus($role==='manager'?200:403);
            $response=$this->get(route('stock.replenishment',$f['stock']))->assertOk()->assertViewHas('donors',fn($d)=>$d->isEmpty())->assertDontSeeText($f['hidden']->warehouse_name);
            // A generic heading may contain the warehouse name as a substring; forbid an actual name value.
            $this->assertDoesNotMatchRegularExpression('/>\s*'.preg_quote(e($f['source']->warehouse_name),'/').'\s*</u',$response->getContent());
            $user->warehouseMemberships()->delete();
            $this->get(route('stock.statistics'))->assertStatus($role==='manager'?200:403);
            $this->get(route('stock.shortages'))->assertStatus($role==='manager'?200:403);
        }
    }

    public function test_requester_may_read_local_metrics_but_not_receiving_workflow_details(): void
    {
        $f=$this->fixture(); $user=User::factory()->create(['role'=>'worker']); $user->addWarehouseMembership($f['target']->getKey(),['requester']); $this->actingAs($user);
        $this->assertSame(2,$this->statistics()['summary']['physical']);
        $this->get(route('stock.shortages'))->assertOk()->assertSeeText('Részletes utánpótlási hozzáférés szükséges');
        $this->get(route('stock.replenishment',$f['stock']))->assertForbidden();
    }

    public function test_guests_inactive_and_first_password_accounts_cannot_read_new_endpoints(): void
    {
        $f=$this->fixture(); auth()->logout();
        foreach(['stock.statistics','stock.shortages'] as $route) $this->get(route($route))->assertRedirect(route('login'));
        $f['admin']->forceFill(['deactivated_at'=>now()])->save(); $this->actingAs($f['admin']); $this->get(route('stock.statistics'))->assertRedirect();
        $user=User::factory()->create(['role'=>'admin','password_change_required'=>true]); $this->actingAs($user); $this->get(route('stock.shortages'))->assertRedirect();
    }

    public function test_search_sort_pagination_counts_and_unknown_values_use_the_complete_filtered_set(): void
    {
        $f=$this->fixture();
        for($n=0;$n<17;$n++){
            $p=Product::create(['product_name'=>'Sor '.sprintf('%02d',$n),'sku'=>'ROW-'.$n,'price'=>1,'category_id'=>$f['child']->getKey()]);
            Stock::create(['warehouse_id'=>$f['target']->getKey(),'product_id'=>$p->getKey(),'quantity'=>$n,'min_quantity'=>30]);
        }
        $response=$this->get(route('stock.shortages',['search'=>'Sor','sort_by'=>'shortage','sort_dir'=>'desc','then_by'=>'product_name','then_dir'=>'asc','per_page'=>10,'page'=>2]))->assertOk();
        $this->assertSame(17,$response->viewData('rows')->total()); $this->assertSame(17,(int)$response->viewData('summary')['local']->low_count);
        $this->assertSame('ROW-10',$response->viewData('rows')->first()->sku);
        $this->getJson(route('stock.shortages',['search'=>'ROW-16','suggestions'=>1]))->assertOk()->assertSee('ROW-16');
        $this->get(route('stock.shortages',['mode'=>'global','warehouse_id'=>$f['target']->getKey()]))->assertForbidden();
    }

    public function test_prefilled_existing_intent_form_is_read_only_and_validates_route_permissions(): void
    {
        $f=$this->fixture(); $prefill=['product_id'=>$f['product']->getKey(),'from_warehouse_id'=>$f['source']->getKey(),'to_warehouse_id'=>$f['target']->getKey(),'quantity'=>8];
        $this->get(route('transfer-intent-pages.create',$prefill))->assertOk()->assertViewHas('prefill',fn($p)=>$p['quantity']==8);
        $this->assertDatabaseCount('transfer_intents',0);
        $user=User::factory()->create(['role'=>'worker']); $user->addWarehouseMembership($f['hidden']->getKey(),['requester']); $this->actingAs($user);
        $this->get(route('transfer-intent-pages.create',$prefill))->assertForbidden();
    }

    public function test_new_filter_and_prefill_validation_messages_are_hungarian(): void
    {
        $f=$this->fixture();
        $this->getJson(route('stock.statistics',['metric'=>'wrong']))->assertUnprocessable()->assertJsonPath('errors.metric.0','Válassz érvényes készletmutatót.');
        $this->getJson(route('stock.shortages',['per_page'=>7]))->assertUnprocessable()->assertJsonPath('errors.per_page.0','Válassz 10, 25, 50 vagy 100 sort oldalanként.');
        $this->getJson(route('transfer-intent-pages.create',['quantity'=>0]))->assertUnprocessable()->assertJsonPath('errors.quantity.0','A javasolt mennyiség 1 és 2 147 483 647 közötti egész darabszám legyen.');
    }

    public function test_availability_comparison_preserves_ratios_and_never_draws_zero_unknown_or_inconsistent_bars(): void
    {
        $metrics=['physical'=>3610,'available'=>3216,'direct'=>2422,'reserved'=>10,'staged'=>320,'quarantined'=>63,'pending'=>1,'inactive'=>0];
        $html=view('stock.availability-analysis',['analytics'=>['summary'=>$metrics]])->render();
        foreach(['89,1%','67,1%','100,0%'] as $ratio) $this->assertStringContainsString($ratio,$html);
        $this->assertSame(3,substr_count($html,'data-availability-bar'));
        foreach([['physical'=>0,'available'=>0,'direct'=>0],['available'=>null],['physical'=>null],['available'=>4000],['direct'=>3500]] as $change){
            $html=view('stock.availability-analysis',['analytics'=>['summary'=>array_replace($metrics,$change)]])->render();
            $this->assertStringNotContainsString('data-availability-bar',$html); $this->assertStringNotContainsString('NaN',$html);
        }
    }

    public function test_empty_scope_and_large_exact_values_remain_honest(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin']));
        $a=$this->statistics(); $this->assertSame(0,$a['summary']['physical']); $this->assertSame('0.00',$a['summary']['stock_value']);
        $f=$this->fixture(); $f['product']->update(['price'=>'99999999.99']); $f['donor']->update(['quantity'=>2147483647]);
        $a=$this->statistics(['product_id'=>$f['product']->getKey()]);
        $this->assertSame(\App\Support\StockValue::amount('99999999.99',2147483649),$a['summary']['stock_value']);
    }

    public function test_queries_do_not_grow_per_stock_row_and_search_handles_accents_and_literals(): void
    {
        $f=$this->fixture();
        $measure=function(){ DB::enableQueryLog(); DB::flushQueryLog(); $this->statistics(); $this->get(route('stock.shortages'))->assertOk(); $count=count(DB::getQueryLog()); DB::disableQueryLog(); return $count; };
        $small=$measure();
        for($n=0;$n<60;$n++){
            $p=Product::create(['product_name'=>'Árvíztűrő_'.$n.'%','sku'=>'GROW-'.$n,'price'=>'0.29','category_id'=>$f['child']->getKey()]);
            Stock::create(['warehouse_id'=>$f['target']->getKey(),'product_id'=>$p->getKey(),'quantity'=>1,'min_quantity'=>10]);
        }
        $this->assertSame($small,$measure(),'A lekérdezésszám nem nőhet készletsoronként.');
        $this->getJson(route('stock.shortages',['suggestions'=>1,'search'=>'arvizturo_5%']))->assertOk()->assertJsonCount(1,'items')->assertJsonPath('items.0.detail','GROW-5');
        $this->getJson(route('stock.statistics',['lookup'=>'products','search'=>'arvizturo_5%']))->assertOk()->assertJsonCount(1,'items');
    }

    public function test_partial_picking_is_one_planned_request_and_protected_donor_stock_is_not_offered(): void
    {
        $f=$this->fixture(); $service=app(\App\Services\TransferIntentService::class);
        $command=fn($i)=>['operation_key'=>(string)\Illuminate\Support\Str::uuid(),'version'=>$i->refresh()->version];
        $result=$service->create($f['admin'],['operation_key'=>(string)\Illuminate\Support\Str::uuid(),'product_id'=>$f['product']->getKey(),'from_warehouse_id'=>$f['source']->getKey(),'to_warehouse_id'=>$f['target']->getKey(),'quantity'=>8,'reason'=>'Részleges pótlás']);
        $intent=\App\Models\TransferIntent::findOrFail($result['intent']['id']);
        $service->approve($f['admin'],$intent,$command($intent));
        app(\App\Services\TransferStockReservationService::class)->reserve($f['admin'],$intent,$command($intent));
        $picking=app(\App\Services\WarehouseTransferTaskService::class); $picking->create($f['admin'],$intent,$command($intent));
        $picking->pick($f['admin'],$intent,$command($intent)+['quantity'=>3,'source_allocations'=>[['source_type'=>'unassigned','location_id'=>null,'quantity'=>3]],'unassigned_confirmation'=>['found'=>true,'description'=>'Kiadási területen ellenőrizve.']]);
        $a=$this->statistics(['warehouse_id'=>$f['source']->getKey()]);
        $this->assertSame([100,92,5,3],array_map(fn($k)=>$a['summary'][$k],['physical','available','reserved','staged']));
        $response=$this->get(route('stock.replenishment',$f['stock']))->assertOk();
        $this->assertSame(8,$response->viewData('planned')); $this->assertSame(0,(int)$response->viewData('incoming'));
        $this->assertSame(82,(int)$response->viewData('donors')->sole()->surplus);
        $response->assertDontSee('data-replenishment-create',false);
    }

    public function test_new_shipment_partial_receipt_preserves_network_total_and_counts_only_remaining_transit(): void
    {
        $this->seed(); $this->actingAs($admin=User::where('email','admin@raktar.hu')->sole());
        $shipment=\App\Models\Shipment::where('reference','4/A bemutató – Kapacitás rendben')->sole();
        $before=InventoryMetrics::networkTotals();
        $this->postJson(route('shipment-plans.dispatch.store',$shipment),['operation_key'=>(string)\Illuminate\Support\Str::uuid(),'version'=>$shipment->version,'confirmed'=>true])->assertOk();
        $transit=$shipment->transitItems()->where('dispatched_quantity',200)->sole(); $stop=$transit->stop;
        $a=$this->statistics(['warehouse_id'=>$transit->to_warehouse_id,'product_id'=>$transit->product_id]);
        $beforeIncoming=$a['summary']['incoming']; $beforePhysical=$a['summary']['physical']; $beforePending=$a['summary']['pending'];
        $this->postJson(route('shipment-plans.stops.receipts.store',[$shipment,$stop]),['operation_key'=>(string)\Illuminate\Support\Str::uuid(),'version'=>$stop->receiving_version,'confirmed'=>true,'items'=>[['transit_item_id'=>$transit->id,'quantity'=>50]]])->assertCreated();
        $a=$this->statistics(['warehouse_id'=>$transit->to_warehouse_id,'product_id'=>$transit->product_id]);
        $this->assertSame($beforeIncoming-50,$a['summary']['incoming']); $this->assertSame($beforePhysical+50,$a['summary']['physical']); $this->assertSame($beforePending+50,$a['summary']['pending']);
        $this->assertSame((int)$before->network_quantity,$this->statistics()['summary']['network']);
        $row=$this->get(route('stock.shortages',['status'=>'all','warehouse_id'=>$transit->to_warehouse_id,'product_id'=>$transit->product_id]))->assertOk()->viewData('rows')->sole();
        $this->assertSame($a['summary']['incoming'],(int)$row->incoming); $this->assertSame(0,(int)$row->planned);
    }

    public function test_multiple_warehouse_scope_deduplicates_visible_transit_and_each_local_role_is_rechecked(): void
    {
        $f=$this->fixture();
        app(InventoryService::class)->startTransfer(['product_id'=>$f['product']->getKey(),'from_warehouse_id'=>$f['source']->getKey(),'to_warehouse_id'=>$f['target']->getKey(),'quantity'=>5,'user_id'=>$f['admin']->id]);
        $user=User::factory()->create(['role'=>'manager']); $user->addWarehouseMembership($f['source']->getKey(),['dispatch_operator']); $user->addWarehouseMembership($f['target']->getKey(),['receiving_operator']);
        $this->actingAs($user); $a=$this->statistics();
        $this->assertSame([97,5,5,5],array_map(fn($k)=>$a['summary'][$k],['physical','transit','incoming','outgoing'])); $this->assertNull($a['summary']['network']);
        foreach(['requester','dispatch_operator','receiving_operator','supervisor'] as $role){
            $actor=User::factory()->create(['role'=>'worker']); $actor->addWarehouseMembership($f['target']->getKey(),[$role]); $this->actingAs($actor);
            $this->assertSame(2,$this->statistics()['summary']['physical']);
            $this->get(route('stock.replenishment',$f['stock']))->assertStatus(in_array($role,['receiving_operator','supervisor'],true)?200:403);
        }
    }

    public function test_replenishment_filter_matches_dashboard_and_changed_source_is_rechecked_without_mutation(): void
    {
        $f=$this->fixture();
        $response=$this->get(route('stock.shortages',['status'=>'replenish']))->assertOk();
        $this->assertSame(ReplenishmentSuggestions::query()->count(),$response->viewData('rows')->total());
        $this->get(route('stock.replenishment',$f['stock']))->assertOk()->assertViewHas('donors',fn($d)=>(int)$d->sole()->surplus===90);
        $f['donor']->update(['quantity'=>5]);
        $this->get(route('stock.replenishment',$f['stock']))->assertOk()->assertViewHas('donors',fn($d)=>$d->isEmpty());
        $this->assertDatabaseCount('inventory_movements',0); $this->assertDatabaseCount('transfer_intents',0);
        app(InventoryService::class)->startTransfer(['product_id'=>$f['product']->getKey(),'from_warehouse_id'=>$f['source']->getKey(),'to_warehouse_id'=>$f['target']->getKey(),'quantity'=>5,'user_id'=>$f['admin']->id]);
        $this->get(route('stock.shortages',['status'=>'replenish']))->assertOk()->assertViewHas('rows',fn($r)=>$r->total()===ReplenishmentSuggestions::query()->count());
    }
}
