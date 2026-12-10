<?php
namespace Tests\Feature;

use App\Models\{Category,Product,Stock,User,Warehouse,InventoryMovement};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductAnalysisTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(): array
    {
        $this->actingAs($user=User::factory()->create(['role'=>'admin']));$c=Category::create(['category_name'=>'Elemzett','default_item_min_stock'=>10]);$w=Warehouse::create(['warehouse_name'=>'Első']);$other=Warehouse::create(['warehouse_name'=>'Második']);
        $p=Product::create(['product_name'=>'Elemzett áru','sku'=>'P-ABC','price'=>'0.29','category_id'=>$c->getKey()]);Stock::create(['warehouse_id'=>$w->getKey(),'product_id'=>$p->getKey(),'quantity'=>100]);Stock::create(['warehouse_id'=>$other->getKey(),'product_id'=>$p->getKey(),'quantity'=>20]);
        return compact('user','c','w','other','p');
    }
    public function test_both_pages_render_scoped_current_metrics_and_do_not_create_business_records(): void
    {
        $f=$this->fixture();
        foreach(['products.statistics','products.abc'] as $route){$r=$this->get(route($route))->assertOk();$this->assertSame(1,$r->viewData('all')->count());$this->assertSame('34.80',$r->viewData('classification')['total']);$r->assertHeader('Cache-Control','no-store, private');}
        $r=$this->get(route('products.abc',['warehouse_id'=>$f['w']->getKey()]))->assertOk();$this->assertSame('29.00',$r->viewData('classification')['total']);$this->assertDatabaseCount('inventory_movements',0);$this->assertDatabaseCount('stocks',2);
    }
    public function test_external_issue_returns_scrap_and_legacy_internal_are_not_combined(): void
    {
        $f=$this->fixture();$out=InventoryMovement::create(['product_id'=>$f['p']->getKey(),'warehouse_id'=>$f['w']->getKey(),'user_id'=>$f['user']->id,'type'=>'out','quantity'=>10]);
        InventoryMovement::create(['product_id'=>$f['p']->getKey(),'warehouse_id'=>$f['w']->getKey(),'user_id'=>$f['user']->id,'type'=>'in','quantity'=>3,'return_of_id'=>$out->id]);
        InventoryMovement::create(['product_id'=>$f['p']->getKey(),'warehouse_id'=>$f['w']->getKey(),'user_id'=>$f['user']->id,'type'=>'out','quantity'=>2,'scrap_of_id'=>$out->id]);
        \App\Models\InventoryTransfer::create(['product_id'=>$f['p']->getKey(),'from_warehouse_id'=>$f['w']->getKey(),'to_warehouse_id'=>$f['other']->getKey(),'quantity'=>50,'status'=>'pending','user_id'=>$f['user']->id]);
        $r=$this->get(route('products.abc',['basis'=>'issue']))->assertOk()->assertSee(\App\Support\InventoryHelp::text('issue_value'));$item=$r->viewData('all')->sole();$this->assertSame([10,3,2,50],array_map(fn($k)=>$item[$k],['external_out','return_in','scrap','internal_out']));$this->assertSame('2.90',$r->viewData('classification')['total']);
    }
    public function test_detail_filtering_never_reclassifies_the_scope(): void
    {
        $f=$this->fixture();for($n=0;$n<30;$n++){$p=Product::create(['product_name'=>'Másik '.$n,'sku'=>'ABC-'.$n,'price'=>1,'category_id'=>$f['c']->getKey()]);Stock::create(['warehouse_id'=>$f['w']->getKey(),'product_id'=>$p->getKey(),'quantity'=>$n]);}
        $base=$this->get(route('products.abc'))->assertOk()->viewData('classification');
        foreach([['search'=>'Másik'],['class'=>'B'],['page'=>2,'per_page'=>10],['sort_by'=>'name','sort_dir'=>'asc','then_by'=>'sku','then_dir'=>'desc']] as $q){$r=$this->get(route('products.abc',$q))->assertOk();$this->assertSame($base,$r->viewData('classification'));}
    }
    public function test_warehouse_memberships_block_foreign_data_and_global_minima(): void
    {
        $f=$this->fixture();$worker=User::factory()->create(['role'=>'worker']);$worker->addWarehouseMembership($f['w']->getKey(),['supervisor']);$this->actingAs($worker);
        $r=$this->get(route('products.statistics'))->assertOk();$this->assertFalse($r->viewData('analytics')['globalMinimum']);$this->assertSame(100,$r->viewData('all')->sole()['physical']);
        $this->get(route('products.abc',['warehouse_id'=>$f['other']->getKey()]))->assertForbidden();$worker->warehouseMemberships()->delete();$this->get(route('products.abc'))->assertForbidden();
    }
    public function test_legacy_transfer_statistics_reuse_existing_read_permissions(): void
    {
        $f=$this->fixture();
        \App\Models\InventoryTransfer::create(['product_id'=>$f['p']->getKey(),'from_warehouse_id'=>$f['w']->getKey(),'to_warehouse_id'=>$f['other']->getKey(),'quantity'=>50,'status'=>'completed','user_id'=>$f['user']->id]);
        foreach ([['requester',false],['receiving_operator',false],['dispatch_operator',true]] as [$role,$visible]) {
            $worker=User::factory()->create(['role'=>'manager']);$worker->addWarehouseMembership($f['w']->getKey(),[$role]);$this->actingAs($worker);
            $r=$this->get(route('products.statistics'))->assertOk();$item=$r->viewData('all')->sole();
            $this->assertSame($visible?50:0,$item['internal_out']);$this->assertSame(!$visible,$item['never_moved']);
            $this->assertSame($visible?50:0,array_sum(array_column($r->viewData('analytics')['timeline'],'internal_out')));
        }
        $receiver=User::factory()->create(['role'=>'manager']);$receiver->addWarehouseMembership($f['other']->getKey(),['receiving_operator']);$this->actingAs($receiver);
        $item=$this->get(route('products.statistics'))->assertOk()->viewData('all')->sole();
        $this->assertSame(50,$item['internal_in']);$this->assertFalse($item['never_moved']);
    }
    public function test_category_branches_and_local_minima_do_not_use_the_global_product_minimum(): void
    {
        $f=$this->fixture();$f['p']->update(['min_stock_override'=>200]);
        $child=Category::create(['category_name'=>'Leszármazott','parent_id'=>$f['c']->getKey()]);
        $p=Product::create(['product_name'=>'Gyermek áru','sku'=>'CHILD','price'=>1,'category_id'=>$child->getKey()]);
        Stock::create(['warehouse_id'=>$f['w']->getKey(),'product_id'=>$p->getKey(),'quantity'=>1,'min_quantity'=>2]);
        $global=$this->get(route('products.statistics',['category_id'=>$f['c']->getKey()]))->assertOk()->viewData('all');
        $this->assertCount(2,$global);$this->assertTrue((bool)$global->firstWhere('id',$f['p']->getKey())['low']);
        $local=$this->get(route('products.statistics',['category_id'=>$f['c']->getKey(),'warehouse_id'=>$f['w']->getKey()]))->assertOk()->viewData('all');
        $this->assertCount(2,$local);$this->assertFalse((bool)$local->firstWhere('id',$f['p']->getKey())['low']);$this->assertTrue((bool)$local->firstWhere('id',$p->getKey())['low']);
    }
    public function test_budapest_midnight_boundaries_do_not_change_current_stock(): void
    {
        $f=$this->fixture();foreach(['2026-03-28 23:00:00','2026-03-29 21:59:59','2026-03-29 22:00:00'] as $at){InventoryMovement::forceCreate(['product_id'=>$f['p']->getKey(),'warehouse_id'=>$f['w']->getKey(),'user_id'=>$f['user']->id,'type'=>'out','quantity'=>1,'created_at'=>$at]);}
        $r=$this->get(route('products.abc',['basis'=>'issue','date_from'=>'2026-03-29','date_to'=>'2026-03-29']))->assertOk();$this->assertSame(2,$r->viewData('all')->sole()['external_out']);$this->assertSame(120,$r->viewData('all')->sole()['physical']);
    }
    public function test_zero_unknown_thresholds_and_empty_scope_are_explicit(): void
    {
        $f=$this->fixture();$this->getJson(route('products.abc',['a'=>95,'b'=>80]))->assertUnprocessable();$this->getJson(route('products.abc',['a'=>-1]))->assertUnprocessable();
        $f['p']->update(['price'=>0]);$r=$this->get(route('products.abc'))->assertOk();$this->assertSame('zero',$r->viewData('all')->sole()['class']);$this->assertSame('0.00',$r->viewData('classification')['groups']['zero']['value']);
    }
    public function test_large_catalog_has_constant_query_count_and_no_missing_stock_products_are_fabricated_locally(): void
    {
        $f=$this->fixture();
        $measure=function(){\Illuminate\Support\Facades\DB::enableQueryLog();\Illuminate\Support\Facades\DB::flushQueryLog();$this->get(route('products.abc'))->assertOk();$n=count(\Illuminate\Support\Facades\DB::getQueryLog());\Illuminate\Support\Facades\DB::disableQueryLog();return $n;};
        $before=$measure();for($n=0;$n<250;$n++)Product::create(['product_name'=>'Katalógus '.$n,'sku'=>'CAT-'.$n,'price'=>'99999999.99','category_id'=>$f['c']->getKey()]);
        $this->assertSame($before,$measure());$this->get(route('products.abc'))->assertOk()->assertViewHas('all',fn($all)=>$all->count()===251);
        $this->get(route('products.abc',['warehouse_id'=>$f['w']->getKey()]))->assertOk()->assertViewHas('all',fn($all)=>$all->count()===1);
    }
    public function test_new_shipment_dispatch_and_partial_receipt_are_internal_without_becoming_external_issues(): void
    {
        $this->seed();$this->actingAs(User::where('email','admin@raktar.hu')->sole());$shipment=\App\Models\Shipment::where('reference','4/A bemutató – Kapacitás rendben')->sole();
        $product=Product::where('sku','DEMO-FUVAR-CSAVAR')->sole();$query=['product_id'=>$product->getKey(),'basis'=>'issue'];
        $before=$this->get(route('products.abc',$query))->assertOk()->viewData('all')->sole();
        $this->postJson(route('shipment-plans.dispatch.store',$shipment),['operation_key'=>(string)\Illuminate\Support\Str::uuid(),'version'=>$shipment->version,'confirmed'=>true])->assertOk();
        $transit=$shipment->transitItems()->where('dispatched_quantity',200)->sole();$stop=$transit->stop;
        $this->postJson(route('shipment-plans.stops.receipts.store',[$shipment,$stop]),['operation_key'=>(string)\Illuminate\Support\Str::uuid(),'version'=>$stop->receiving_version,'confirmed'=>true,'items'=>[['transit_item_id'=>$transit->id,'quantity'=>50]]])->assertCreated();
        $after=$this->get(route('products.abc',$query))->assertOk()->viewData('all')->sole();
        $this->assertSame($before['external_out'],$after['external_out']);$this->assertSame($before['internal_out']+200,$after['internal_out']);$this->assertSame($before['internal_in']+50,$after['internal_in']);
    }
    public function test_both_analysis_pages_keep_exact_price_and_value_in_separate_table_and_card_fields(): void
    {
        $f=$this->fixture();$f['p']->update(['price'=>38000]);
        Stock::where('warehouse_id',$f['w']->getKey())->update(['quantity'=>140]);
        Stock::where('warehouse_id',$f['other']->getKey())->update(['quantity'=>0]);
        InventoryMovement::create(['product_id'=>$f['p']->getKey(),'warehouse_id'=>$f['w']->getKey(),'user_id'=>$f['user']->id,'type'=>'out','quantity'=>2]);
        foreach ([['products.statistics',[],'5 320 000 Ft'],['products.abc',['basis'=>'stock'],'5 320 000 Ft'],['products.abc',['basis'=>'issue'],'76 000 Ft']] as [$route,$query,$value]) {
            $response=$this->get(route($route,$query))->assertOk()->assertDontSee('@break')->assertDontSee('@case');
            $dom=new \DOMDocument();$previous=libxml_use_internal_errors(true);$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());libxml_clear_errors();libxml_use_internal_errors($previous);
            $xpath=new \DOMXPath($dom);
            foreach (['price'=>'38 000 Ft','value'=>$value] as $field=>$expected) {
                foreach (['td'=>$expected,'div'=>($field==='price'?'Egységár':($route==='products.statistics'?'Fizikai készletérték':'Elemzési érték')).' '.$expected] as $tag=>$text) {
                    $nodes=$xpath->query('//'.$tag.'[@data-listing-column="'.$field.'"]');$this->assertCount(1,$nodes);
                    $this->assertSame($text,trim(preg_replace('/\s+/u',' ',$nodes->item(0)->textContent)), $route.' '.$field.' '.$tag);
                }
            }
        }
    }

    public function test_operational_columns_and_quantity_rank_are_distinct_from_abc_value_rank(): void
    {
        $f=$this->fixture();
        $expensive=Product::create(['product_name'=>'Drágább termék','sku'=>'EXPENSIVE','price'=>38000,'category_id'=>$f['c']->getKey()]);
        Stock::create(['warehouse_id'=>$f['w']->getKey(),'product_id'=>$expensive->getKey(),'quantity'=>1]);
        foreach([[$f['p'],2],[$expensive,1]] as [$product,$quantity])InventoryMovement::create(['product_id'=>$product->getKey(),'warehouse_id'=>$f['w']->getKey(),'user_id'=>$f['user']->id,'type'=>'out','quantity'=>$quantity]);
        $response=$this->get(route('products.statistics',['sort_by'=>'external_out','sort_dir'=>'desc','class'=>'A']))->assertOk();
        $this->assertSame([$f['p']->getKey(),$expensive->getKey()],$response->viewData('rows')->pluck('id')->all());
        $this->assertNull($response->viewData('filters')['class']);
        $this->assertSame(['identity','category','quantity','available','value','external_in','external_out','status','price'],array_keys($response->viewData('columns')));
        $response->assertDontSee('data-listing-column="class"',false)->assertDontSee('data-listing-column="shares"',false)->assertSee('Teljes mennyiségi rangsor');
        $this->assertSame($expensive->getKey(),$this->get(route('products.abc',['basis'=>'issue']))->assertOk()->viewData('rows')->first()['id']);
        $this->getJson(route('products.abc',['basis'=>['stock']]))->assertUnprocessable();
    }

    public function test_period_chart_contains_empty_buckets_and_ranks_only_positive_contributions(): void
    {
        $f=$this->fixture();
        $response=$this->get(route('products.statistics',['date_from'=>'2026-03-28','date_to'=>'2026-03-30']))->assertOk();
        $rows=$response->viewData('flowChart');$this->assertCount(3,$rows);$this->assertSame(['2026-03-28','2026-03-29','2026-03-30'],array_column($rows,'date'));
        foreach($rows as $row)$this->assertSame(array_fill_keys(array_keys(\App\Queries\ProductAnalytics::FLOW_LABELS),0),$row['flows']);
        $response->assertSee('Nincs pozitív, ismert külső kiadású termék')->assertSee('Nincs könyvelt forgalom a kiválasztott időszakban.');
        $abc=$this->get(route('products.abc',['basis'=>'stock','a'=>20,'b'=>60]))->assertOk();
        $this->assertSame([['value'=>'20','label'=>'A célküszöb'],['value'=>'60','label'=>'B célküszöb']],$abc->viewData('abcChart')['thresholds']);
        $classification=$abc->viewData('classification');
        $this->assertSame($classification,$this->get(route('products.abc',['basis'=>'stock','a'=>20,'b'=>60,'class'=>'A','search'=>'Nem létezik']))->assertOk()->viewData('classification'));
    }

}
