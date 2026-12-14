<?php

namespace Tests\Feature;

use App\Models\{Category, Shipment, User, Vehicle, Warehouse};
use App\Services\VehicleRegistry;
use App\Support\RoleReference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LeadershipCatalogAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_quality_pdf_keeps_its_operational_boundary_separate_from_local_stock_documents(): void
    {
        $actor=User::factory()->create(['role'=>'worker']);$warehouse=Warehouse::factory()->create();
        $membership=$actor->addWarehouseMembership($warehouse->getKey(),['requester']);$this->actingAs($actor);
        $this->get(route('reports.stock'))->assertOk()->assertHeader('content-type','application/pdf');
        $this->get(route('reports.quality'))->assertForbidden();
        $membership->syncRoles(['dispatch_operator']);
        $this->get(route('reports.quality'))->assertOk()->assertHeader('content-type','application/pdf');
        $rows=collect(RoleReference::groups())->flatMap(fn($group)=>$group['rows'])->keyBy('id');
        $this->assertCount(67,$rows);
        $this->assertSame('local-read',$rows['documents.inventory']['rule']);
        $this->assertSame('quantity-analysis',$rows['documents.product-statistics']['rule']);
        $this->assertSame('management',$rows['documents.product-abc']['rule']);
        $this->assertStringNotContainsString('reports.quality',$rows['documents.inventory']['source']);
        $this->assertSame('operate',$rows['documents.quality']['rule']);
    }

    public static function profiles(): array
    {
        $profiles=[];
        foreach (['admin','manager','worker'] as $role) foreach ([[],['requester'],['dispatch_operator'],['receiving_operator'],['supervisor'],['dispatch_operator','receiving_operator']] as $roles) $profiles[]=[$role,$roles];
        return $profiles;
    }

    #[DataProvider('profiles')]
    public function test_fleet_roster_catalog_and_administration_boundaries(string $role,array $roles): void
    {
        $actor=User::factory()->create(['role'=>$role]);
        [$own,$foreign]=Warehouse::factory()->count(2)->create()->all();
        if ($roles) $actor->addWarehouseMembership($own->getKey(),$roles);
        $this->actingAs($actor);
        $management=in_array($role,['admin','manager'],true);
        $fleet=$management || (bool)array_intersect($roles,['supervisor','dispatch_operator']);
        $roster=$role==='admin'||($role==='manager'&&in_array('supervisor',$roles,true));
        $this->get(route('vehicle-pages.index'))->assertStatus($fleet?200:403);
        $this->getJson(route('shipment-plans.vehicles.index',['registry'=>1]))->assertStatus($fleet?200:403);
        $before=Vehicle::count();
        $this->postJson(route('shipment-plans.vehicles.store'),['name'=>'Közös próba','operation_key'=>(string)Str::uuid()])->assertStatus($management?201:403);
        $this->assertSame($before+($management?1:0),Vehicle::count());
        $this->get(route('warehouses.coworkers',$own))->assertStatus($roster?200:($roles?403:404));
        $this->getJson(route('warehouses.coworkers',$foreign))->assertStatus($role==='admin'?200:404);
        $this->get('/categories')->assertOk();
        $this->get('/szerepkor-sugo')->assertOk()->assertDontSee('data-role-count=',false)->assertDontSee('data-local-role-users',false);
        foreach (['/users','/users/roles','/users/access-overview'] as $url) $this->get($url)->assertStatus($role==='admin'?200:403);
    }

    public function test_manager_vehicle_management_does_not_grant_foreign_transport_or_inactive_selection(): void
    {
        $actor=User::factory()->create(['role'=>'manager']);$this->actingAs($actor);
        $warehouse=Warehouse::factory()->create();
        $shipment=Shipment::create(['origin_warehouse_id'=>$warehouse->getKey(),'user_id'=>$actor->id,'planning_mode'=>Shipment::MODE_TRANSFER_INTENT,'reference'=>'TILTOTT-FUVAR','status'=>'draft']);
        $vehicle=Vehicle::create(['name'=>'Teljes flotta','active'=>false]);$shipment->update(['vehicle_id'=>$vehicle->id]);
        $this->getJson(route('shipment-plans.vehicles.index'))->assertOk()->assertJsonCount(1,'data');
        $this->getJson(route('shipment-plans.vehicles.index',['active_only'=>1]))->assertOk()->assertJsonCount(0,'data');
        $this->getJson(route('shipment-plans.vehicles.shipments',$vehicle))->assertOk()->assertJsonCount(0,'data')->assertDontSee('TILTOTT-FUVAR');
        $this->getJson(route('shipment-plans.show',$shipment))->assertForbidden();
        $this->postJson(route('shipment-plans.dispatch.store',$shipment),['operation_key'=>(string)Str::uuid(),'version'=>1,'confirmed'=>true])->assertForbidden();
        $this->assertDatabaseCount('shipment_dispatches',0);
        $key=(string)Str::uuid();$body=['operation_key'=>$key,'version'=>$vehicle->version,'name'=>'Vezetői módosítás'];
        $r=$this->patchJson(route('shipment-plans.vehicles.update',$vehicle),$body)->assertOk();
        $this->patchJson(route('shipment-plans.vehicles.update',$vehicle),$body)->assertOk()->assertExactJson($r->json());
        $this->assertDatabaseCount('vehicle_operations',1);
        $actor->newQuery()->whereKey($actor->id)->update(['role'=>'worker']);
        $this->patchJson(route('shipment-plans.vehicles.update',$vehicle),$body)->assertForbidden();
        $this->assertDatabaseCount('vehicle_operations',1);
    }

    public function test_coworker_contract_is_local_deduplicated_and_contains_no_private_account_fields(): void
    {
        $actor=User::factory()->create(['role'=>'manager']);[$own,$foreign]=Warehouse::factory()->count(2)->create()->all();
        $actor->addWarehouseMembership($own->getKey(),['supervisor']);
        $member=User::factory()->create(['name'=>'Helyi munkatárs','role'=>'worker','email'=>'TILTOTT-EMAIL@example.test']);
        $member->addWarehouseMembership($own->getKey(),['dispatch_operator','receiving_operator']);
        $member->addWarehouseMembership($foreign->getKey(),['supervisor']);
        foreach ([['deactivated_at'=>now()],['password_change_required'=>true]] as $state) User::factory()->create($state+['role'=>'worker'])->addWarehouseMembership($own->getKey(),['supervisor']);
        $admin=User::factory()->create(['role'=>'admin']);$admin->addWarehouseMembership($own->getKey(),['supervisor']);
        $outside=User::factory()->create(['name'=>'TILTOTT-IDEGEN','role'=>'worker']);$outside->addWarehouseMembership($foreign->getKey(),['supervisor']);
        $this->actingAs($actor);
        $r=$this->getJson(route('warehouses.coworkers',$own))->assertOk()->assertJsonPath('totals',['assigned'=>4,'usable'=>2,'supervisors'=>1])->assertJsonCount(4,'members.data');
        $item=collect($r->json('members.data'))->firstWhere('name',$member->name);
        $this->assertSame(['name','global_role','local_roles','usable','state','capabilities'],array_keys($item));
        $this->assertSame(['Kitároló','Átvevő'],$item['local_roles']);$this->assertCount(4,$item['capabilities']);
        foreach (['email','phone','password','access_version','actor_id','user_id','TILTOTT-EMAIL','TILTOTT-IDEGEN',$foreign->warehouse_name] as $private) $r->assertDontSee($private);
        $this->getJson(route('warehouses.coworkers',[$own,'search'=>'Helyi','role'=>'receiving_operator','state'=>'usable']))->assertOk()->assertJsonCount(1,'members.data')->assertJsonPath('totals.assigned',4);
        $this->getJson(route('warehouses.coworkers',[$own,'state'=>'unusable']))->assertOk()->assertJsonCount(2,'members.data')->assertJsonPath('members.data.0.capabilities',[]);
        $this->get(route('warehouses.coworkers',$own))->assertOk()->assertDontSee('Hozzárendelések kezelése az adminisztrációban');
        $actor->warehouseMemberships()->delete();
        $this->getJson(route('warehouses.coworkers',$own))->assertNotFound();
    }

    public function test_shared_help_never_queries_admin_counts_and_uses_only_own_memberships(): void
    {
        $actor=User::factory()->create(['role'=>'worker']);[$own,$foreign]=Warehouse::factory()->count(2)->create()->all();
        $actor->addWarehouseMembership($own->getKey(),['requester','receiving_operator']);
        User::factory()->create(['name'=>'TILTOTT-NEVSOR'])->addWarehouseMembership($foreign->getKey(),['supervisor']);
        $this->actingAs($actor);
        DB::enableQueryLog();DB::flushQueryLog();
        $r=$this->getJson('/szerepkor-sugo?scope=local&selected=supervisor&compare=1')->assertOk();
        $queries=DB::getQueryLog();DB::disableQueryLog();
        $this->assertCount(1,$r->json('own.memberships'));$this->assertSame($own->warehouse_name,$r->json('own.memberships.0.warehouse'));
        foreach(['source','counts','pending','context','TILTOTT-NEVSOR',$foreign->warehouse_name] as $forbidden) $r->assertDontSee($forbidden);
        foreach($queries as $query) $this->assertDoesNotMatchRegularExpression('/(?:count\s*\(|sum\s*\(|group by)/i',$query['query']);
        $html=$this->get('/szerepkor-sugo?compare=1')->assertOk();
        foreach(['data-role-count=','data-local-role-users','/users?','data-user-id','TILTOTT-NEVSOR','aktív fiók saját jelszó beállítására vár','VehicleRegistry::authorizeManage'] as $forbidden) $html->assertDontSee($forbidden,false);
        $this->assertCount(67,collect(RoleReference::groups())->flatMap(fn($g)=>$g['rows']));
        $this->assertSame(RoleReference::publicGroups(),$this->getJson('/szerepkor-sugo')->assertOk()->json('groups'));
    }

    public function test_worker_category_read_is_minimal_and_all_writes_remain_denied(): void
    {
        $actor=User::factory()->create(['role'=>'worker']);$this->actingAs($actor);
        $parent=Category::create(['category_name'=>'Szülő','aggregate_min_stock'=>987654]);
        $child=Category::create(['category_name'=>'Gyerek','parent_id'=>$parent->getKey(),'default_item_min_stock'=>876543]);
        foreach(['','?type=child','?search=Gyerek','?category_id='.$child->getKey()] as $query) {
            $r=$this->get('/categories'.$query)->assertOk()->assertSee('Gyerek');
            foreach(['987654','876543','minimums','Új kategória','Szerkesztés','Törlés','Egységár','Statisztika'] as $forbidden)$r->assertDontSee($forbidden);
            $this->assertArrayNotHasKey('aggregate_min_stock',$r->viewData('categories')->first()->getAttributes());
        }
        $before=Category::orderBy('category_id')->get()->toJson();
        $this->postJson('/categories',['category_name'=>'Tiltott'])->assertForbidden();
        $this->patchJson('/categories/'.$child->getKey(),['category_name'=>'Tiltott'])->assertForbidden();
        $this->deleteJson('/categories/'.$child->getKey())->assertForbidden();
        $this->get('/categories/create')->assertForbidden();$this->get('/categories/'.$child->getKey().'/edit')->assertForbidden();
        $this->getJson('/categories?sort_by=aggregate_min_stock')->assertUnprocessable();
        $this->assertSame($before,Category::orderBy('category_id')->get()->toJson());
    }

    public function test_vehicle_service_checks_fresh_actor_even_for_replays_and_keeps_history(): void
    {
        foreach(['role','deactivated_at','access_version','password_change_required'] as $change) {
            $actor=User::factory()->create(['role'=>'manager']);$registry=app(VehicleRegistry::class);
            $body=['name'=>'Megőrzött történet','operation_key'=>(string)Str::uuid()];
            $saved=$registry->save($actor,$body);$before=DB::table('vehicle_operations')->get()->toJson();
            User::whereKey($actor->id)->update(match($change){'role'=>['role'=>'worker'],'deactivated_at'=>['deactivated_at'=>now()],'access_version'=>['access_version'=>$actor->access_version+1],default=>['password_change_required'=>true]});
            try{$registry->save($actor,$body);$this->fail('Visszavont szerepkörrel nem írhat.');}
            catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
            $this->assertSame($before,DB::table('vehicle_operations')->get()->toJson());
            $this->assertSame('Megőrzött történet',Vehicle::findOrFail($saved['vehicle']['id'])->name);
        }
    }

    public function test_new_reads_obey_session_revocation_and_password_setup(): void
    {
        foreach(['admin','manager','worker'] as $role) foreach(['inactive','pending','version'] as $state) {
            Auth::forgetGuards();$actor=User::factory()->create(['role'=>$role]);$this->actingAs($actor);
            User::whereKey($actor->id)->update(match($state){'inactive'=>['deactivated_at'=>now()],'pending'=>['password_change_required'=>true],default=>['access_version'=>$actor->access_version+1]});
            $this->get('/szerepkor-sugo')->assertRedirect($state==='pending'?route('password.setup'):route('login'));
        }
    }

    public function test_roster_paginates_without_per_member_queries_and_filters_the_current_warehouse_role(): void
    {
        $actor=User::factory()->create(['role'=>'manager']);[$own,$other]=Warehouse::factory()->count(2)->create()->all();
        $actor->addWarehouseMembership($own->getKey(),['supervisor']);$actor->addWarehouseMembership($other->getKey(),['requester']);$this->actingAs($actor);
        $this->getJson(route('warehouses.coworkers',$other))->assertForbidden();
        $measure=function()use($own){DB::enableQueryLog();DB::flushQueryLog();$r=$this->getJson(route('warehouses.coworkers',$own))->assertOk();$n=count(DB::getQueryLog());DB::disableQueryLog();return [$n,$r];};
        [$small]=$measure();
        for($i=0;$i<32;$i++)User::factory()->create(['role'=>'worker'])->addWarehouseMembership($own->getKey(),['requester','receiving_operator']);
        [$large,$r]=$measure();$this->assertLessThanOrEqual($small+1,$large);$r->assertJsonCount(15,'members.data')->assertJsonPath('totals.assigned',33);
        $this->getJson(route('warehouses.coworkers',[$own,'page'=>3]))->assertOk()->assertJsonCount(3,'members.data');
        $this->getJson(route('warehouses.coworkers',[$own,'role'=>'supervisor']))->assertOk()->assertJsonCount(1,'members.data');
    }

    public function test_shared_help_admin_has_global_access_without_manufactured_memberships_and_guest_is_denied(): void
    {
        $this->get('/szerepkor-sugo')->assertRedirect(route('login'));
        $actor=User::factory()->create(['role'=>'admin']);Warehouse::factory()->count(3)->create();$this->actingAs($actor);
        $this->getJson('/szerepkor-sugo')->assertOk()->assertJsonPath('own.global',true)->assertJsonPath('own.memberships',[])->assertJsonMissingPath('counts');
        $this->get('/szerepkor-sugo')->assertOk()->assertSee('globális hozzáférésed')->assertDontSee('data-role-count=',false);
    }
}
