<?php

namespace Tests\Feature;

use App\Models\{Category,InventoryMovement,Partner,Product,Stock,User,Warehouse};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PartnerAnalysisTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(): array
    {
        $this->actingAs($admin=User::factory()->create(['role'=>'admin']));
        $warehouse=Warehouse::create(['warehouse_name'=>'Látható raktár']);$secret=Warehouse::create(['warehouse_name'=>'Idegen raktár']);
        $category=Category::create(['category_name'=>'Partnerág']);$child=Category::create(['category_name'=>'Leszármazott','parent_id'=>$category->getKey()]);
        $product=Product::create(['product_name'=>'Kapcsolt termék','sku'=>'PARTNER-P','price'=>2,'category_id'=>$child->getKey()]);
        Stock::create(['product_id'=>$product->getKey(),'warehouse_id'=>$warehouse->getKey(),'quantity'=>100]);
        $partners=[];foreach(['customer','supplier','both'] as $type)$partners[$type]=Partner::create(['name'=>'Partner '.$type,'type'=>$type,'email'=>'private-'.$type.'@example.test','phone'=>'private-phone','contact_name'=>'Titkos kapcsolattartó']);
        return compact('admin','warehouse','secret','category','child','product','partners');
    }
    private function movement(array $f,string $type,int $quantity,?Partner $partner=null,array $extra=[]): InventoryMovement
    {
        return InventoryMovement::forceCreate(array_replace(['product_id'=>$f['product']->getKey(),'warehouse_id'=>$f['warehouse']->getKey(),'user_id'=>$f['admin']->id,'type'=>$type,'quantity'=>$quantity,'partner_id'=>$partner?->id,'created_at'=>'2026-03-29 12:00:00'],$extra));
    }
    private function url(array $query=[]): string {return route('partners.statistics',$query+['date_from'=>'2026-03-28','date_to'=>'2026-03-30']);}

    public function test_unique_catalog_counts_structured_returns_and_unassigned_rows_do_not_mix(): void
    {
        $f=$this->fixture();$p=$f['partners'];
        $in=$this->movement($f,'in',10,$p['supplier']);$out=$this->movement($f,'out',7,$p['customer']);
        $this->movement($f,'in',2,$p['customer'],['return_of_id'=>$out->id]);
        $this->movement($f,'out',3,null,['return_of_id'=>$in->id]);
        $this->movement($f,'in',5,$p['both']);$this->movement($f,'out',4,$p['both']);
        $this->movement($f,'in',9,null,['partner_name'=>$p['supplier']->name,'reference'=>$p['supplier']->name]);
        $this->movement($f,'out',99,$p['customer'],['scrap_of_id'=>$out->id]);
        $before=[];foreach(['partners','inventory_movements','stocks','inventory_movement_requests'] as $table)$before[$table]=DB::table($table)->get()->toJson();
        $r=$this->get($this->url())->assertOk()->assertHeader('Cache-Control','no-store, private');
        $this->assertSame(['partners'=>3,'active'=>3,'external_in'=>15,'external_out'=>11,'return_in'=>2,'return_out'=>3],$r->viewData('analytics')['summary']);
        $this->assertSame(['customer'=>1,'supplier'=>1,'both'=>1],$r->viewData('analytics')['types']);
        $this->assertSame(9,(int)$r->viewData('analytics')['unassigned']['external_in']);
        $this->assertSame(1,(int)$r->viewData('analytics')['unassigned']['movement_count']);
        foreach($before as $table=>$rows)$this->assertSame($rows,DB::table($table)->get()->toJson(),$table);
        $r->assertDontSee('private-phone')->assertDontSee('Titkos kapcsolattartó')->assertDontSee('private-customer@example.test')->assertDontSee('@break');
        $return=$this->get(route('movements.index',['partner_analysis'=>'1','partner_id'=>$p['supplier']->id,'kind'=>'return','date_from'=>'2026-03-28','date_to'=>'2026-03-30']))->assertOk();
        $this->assertSame(1,$return->viewData('movements')->total());
    }

    public function test_current_type_archive_and_name_changes_do_not_reclassify_historical_direction(): void
    {
        $f=$this->fixture();$p=$f['partners']['supplier'];$this->movement($f,'in',17,$p);
        $p->forceFill(['name'=>'Átnevezett partner','type'=>'customer','archived_at'=>now()])->save();
        $r=$this->get($this->url())->assertOk();$item=$r->viewData('all')->firstWhere('id',$p->id);
        $this->assertSame(17,$item['external_in']);$this->assertTrue($item['archived']);$this->assertSame('customer',$item['type']);
        $this->assertSame(3,$r->viewData('analytics')['summary']['partners']);
        $r->assertSee('Átnevezett partner')->assertSee('Archivált a partnertörzsben');
        $r=$this->get($this->url(['type'=>'supplier']))->assertOk();$this->assertSame(0,$r->viewData('analytics')['summary']['partners']);$this->assertNull($r->viewData('analytics')['unassigned']);
    }

    public function test_multiple_warehouses_products_and_detail_filters_do_not_duplicate_or_retotal(): void
    {
        $f=$this->fixture();$p=$f['partners']['both'];$this->movement($f,'in',5,$p);$this->movement($f,'in',5,$p,['warehouse_id'=>$f['secret']->getKey()]);
        $product=Product::create(['product_name'=>'Második','sku'=>'PARTNER-2','price'=>1,'category_id'=>$f['child']->getKey()]);$this->movement($f,'out',4,$p,['product_id'=>$product->getKey()]);
        $base=$this->get($this->url(['category_id'=>$f['category']->getKey()]))->assertOk()->viewData('analytics');
        $this->assertSame(3,$base['summary']['partners']);$this->assertSame(1,$base['summary']['active']);
        $this->assertSame(3,collect($base['items'])->firstWhere('id',$p->id)['movement_count']);$this->assertSame(2,collect($base['items'])->firstWhere('id',$p->id)['product_count']);
        foreach([['search'=>'Nincs ilyen'],['list_type'=>'supplier'],['activity'=>'without'],['sort_by'=>'name','sort_dir'=>'asc','then_by'=>'type','then_dir'=>'desc','per_page'=>10,'page'=>100]] as $q)$this->assertEquals($base,$this->get($this->url($q+['category_id'=>$f['category']->getKey()]))->assertOk()->viewData('analytics'));
        $this->assertSame(5,$this->get($this->url(['warehouse_id'=>$f['warehouse']->getKey()]))->assertOk()->viewData('analytics')['summary']['external_in']);
    }

    public function test_memberships_scope_latest_totals_lookup_and_drilldown_and_revocation(): void
    {
        $f=$this->fixture();$p=$f['partners']['customer'];$this->movement($f,'out',3,$p);$this->movement($f,'out',999,$p,['warehouse_id'=>$f['secret']->getKey(),'created_at'=>'2026-03-30 12:00:00']);
        foreach(['manager'] as $role){
            $user=User::factory()->create(['role'=>$role]);$user->addWarehouseMembership($f['warehouse']->getKey(),['requester']);$this->actingAs($user);
            $r=$this->get($this->url())->assertOk();$this->assertSame(3,$r->viewData('analytics')['summary']['external_out']);$this->assertSame('2026-03-29 12:00:00',$r->viewData('all')->firstWhere('id',$p->id)['latest']);
            $this->get($this->url(['warehouse_id'=>$f['secret']->getKey()]))->assertNotFound();
            $this->getJson($this->url(['lookup'=>'partners','warehouse_id'=>$f['secret']->getKey()]))->assertNotFound();
            $log=$this->get(route('movements.index',['partner_analysis'=>'1','partner_id'=>$p->id,'date_from'=>'2026-03-28','date_to'=>'2026-03-30']))->assertOk();$this->assertSame(1,$log->viewData('movements')->total());
            $this->get(route('movements.index',['partner_analysis'=>'1','warehouse_id'=>$f['secret']->getKey()]))->assertNotFound();
            $user->warehouseMemberships()->delete();$this->get($this->url())->assertForbidden();$this->getJson($this->url(['lookup'=>'partners']))->assertForbidden();
        }
    }

    public function test_dst_boundaries_match_the_scoped_movement_log_and_empty_time_units_are_present(): void
    {
        $f=$this->fixture();foreach(['2026-03-28 22:59:59','2026-03-28 23:00:00','2026-03-29 21:59:59','2026-03-29 22:00:00'] as $at)$this->movement($f,'in',1,$f['partners']['supplier'],['created_at'=>$at]);
        $q=['date_from'=>'2026-03-29','date_to'=>'2026-03-29','partner_id'=>$f['partners']['supplier']->id];
        $r=$this->get($this->url($q))->assertOk();$this->assertSame(2,$r->viewData('analytics')['summary']['external_in']);$this->assertCount(1,$r->viewData('flowChart'));
        $this->assertSame(2,$this->get(route('movements.index',$q+['partner_analysis'=>'1']))->assertOk()->viewData('movements')->total());
        $r=$this->get($this->url(['date_from'=>'2026-03-28','date_to'=>'2026-03-31']))->assertOk();$this->assertCount(4,$r->viewData('flowChart'));$this->assertSame(array_fill_keys(array_keys(\App\Queries\PartnerAnalytics::FLOWS),0),$r->viewData('flowChart')[3]['flows']);
        foreach([['2026-01-01','2026-12-01','week'],['2024-01-01','2026-12-01','month']] as [$from,$to,$grain])$this->assertSame($grain,$this->get($this->url(['date_from'=>$from,'date_to'=>$to]))->assertOk()->viewData('analytics')['grain']);
    }

    public function test_query_count_is_constant_and_lookup_is_bounded_without_contact_data(): void
    {
        $f=$this->fixture();$this->movement($f,'in',1,$f['partners']['supplier']);
        $measure=function(){DB::enableQueryLog();DB::flushQueryLog();$this->get($this->url())->assertOk();$count=count(DB::getQueryLog());DB::disableQueryLog();return $count;};$before=$measure();
        $ids=[];for($n=0;$n<120;$n++){$p=Partner::create(['name'=>'Mérési partner '.$n,'type'=>'both']);$ids[]=$p->id;$this->movement($f,'out',2147483647,$p);}
        $this->assertSame($before,$measure());$large=$this->get($this->url(['per_page'=>10]))->assertOk();$this->assertSame(array_slice($ids,0,10),$large->viewData('rows')->pluck('id')->all());$this->assertSame(257698037640,$large->viewData('analytics')['summary']['external_out']);$r=$this->getJson($this->url(['lookup'=>'partners','search'=>'partner']))->assertOk();$this->assertLessThanOrEqual(12,count($r->json('items')));$r->assertDontSee('private-phone')->assertDontSee('email');
        $this->getJson($this->url(['partner_id'=>999999]))->assertUnprocessable();$this->getJson($this->url(['date_from'=>'2026-04-01','date_to'=>'2026-03-01']))->assertUnprocessable();
    }

    public function test_invalid_original_return_is_not_guessed_from_name_or_from_a_foreign_warehouse(): void
    {
        $f=$this->fixture();$original=$this->movement($f,'out',10,$f['partners']['customer'],['warehouse_id'=>$f['secret']->getKey()]);
        $this->movement($f,'in',2,null,['return_of_id'=>$original->id,'partner_name'=>$f['partners']['customer']->name]);
        $r=$this->get($this->url(['warehouse_id'=>$f['warehouse']->getKey()]))->assertOk();$this->assertSame(0,$r->viewData('analytics')['summary']['return_in']);$this->assertSame(2,(int)$r->viewData('analytics')['unassigned']['return_in']);
    }

    public function test_real_internal_dispatch_and_partial_receipt_do_not_increase_partner_or_unassigned_flow(): void
    {
        $this->seed();$this->actingAs(User::where('email','admin@raktar.hu')->sole());
        $q=['date_from'=>now('Europe/Budapest')->toDateString(),'date_to'=>now('Europe/Budapest')->toDateString()];
        $before=$this->get($this->url($q))->assertOk()->viewData('analytics');
        $shipment=\App\Models\Shipment::where('reference','4/A bemutató – Kapacitás rendben')->sole();
        $this->postJson(route('shipment-plans.dispatch.store',$shipment),['operation_key'=>(string)\Illuminate\Support\Str::uuid(),'version'=>$shipment->version,'confirmed'=>true])->assertOk();
        $transit=$shipment->transitItems()->where('dispatched_quantity',200)->sole();$stop=$transit->stop;
        $this->postJson(route('shipment-plans.stops.receipts.store',[$shipment,$stop]),['operation_key'=>(string)\Illuminate\Support\Str::uuid(),'version'=>$stop->receiving_version,'confirmed'=>true,'items'=>[['transit_item_id'=>$transit->id,'quantity'=>50]]])->assertCreated();
        $after=$this->get($this->url($q))->assertOk()->viewData('analytics');
        $this->assertSame($before['summary'],$after['summary']);$this->assertSame($before['unassigned'],$after['unassigned']);
    }
    public function test_shared_master_list_does_not_grant_analysis_or_its_suggestions_without_membership(): void
    {
        $f=$this->fixture();$this->actingAs(User::factory()->create(['role'=>'worker']));
        $this->get(route('partners.index'))->assertOk()->assertDontSee(route('partners.statistics'),false);
        $this->get(route('partners.edit',$f['partners']['customer']))->assertForbidden();
        $this->get($this->url())->assertForbidden();$this->getJson($this->url(['lookup'=>'partners']))->assertForbidden();
        $this->getJson(route('movements.index',['partner_analysis'=>'1','suggestions'=>'1','search'=>'termék']))->assertForbidden();
        \Illuminate\Support\Facades\Auth::logout();$this->get($this->url())->assertRedirect(route('login'));
    }

    public function test_edit_movement_counts_and_links_use_the_same_authorized_scope_including_legacy_return(): void
    {
        $f=$this->fixture();$partner=$f['partners']['customer'];$original=$this->movement($f,'out',10,$partner);$this->movement($f,'in',2,null,['return_of_id'=>$original->id]);$this->movement($f,'out',999,$partner,['warehouse_id'=>$f['secret']->getKey()]);
        $user=User::factory()->create(['role'=>'manager']);$user->addWarehouseMembership($f['warehouse']->getKey(),['requester']);$this->actingAs($user);
        $r=$this->get(route('partners.edit',$partner))->assertOk();$this->assertSame(2,$r->viewData('partner')->movements_count);$this->assertSame(1,$r->viewData('partner')->receipts_count);$this->assertSame(1,$r->viewData('partner')->issues_count);$r->assertSee('partner_analysis=1');
        $this->assertSame(2,$this->get(route('movements.index',['partner_analysis'=>'1','partner_id'=>$partner->id]))->assertOk()->viewData('movements')->total());
        $user->warehouseMemberships()->delete();$r=$this->get(route('partners.edit',$partner))->assertOk();$this->assertFalse($r->viewData('canInspectPartnerMovements'));$r->assertDontSee('Partner készletmozgásai');
    }

}
