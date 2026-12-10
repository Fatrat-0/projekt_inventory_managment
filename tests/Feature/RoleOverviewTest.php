<?php

namespace Tests\Feature;

use App\Models\{User,Warehouse,WarehouseMembership,TransferIntent,Shipment};
use App\Policies\{TransferIntentPolicy,ShipmentPolicy,WarehouseRelocationPolicy,WarehouseLoadVerificationPolicy};
use App\Queries\AccessOverview;
use App\Support\{RoleReference,StockAnalysisScope,ListingReturnContext};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Auth};
use Tests\TestCase;

class RoleOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_page_is_read_only_admin_only_fresh_and_does_not_shadow_user_routes(): void
    {
        $admin=User::factory()->create(['role'=>'admin','password_change_required'=>false]);
        $this->actingAs($admin);
        $before=DB::table('users')->orderBy('id')->get()->toJson();
        $response=$this->get('/users/roles')->assertOk()->assertHeader('Cache-Control','no-store, private')
            ->assertSee('Globális szerepkörök összehasonlítása')->assertSee('Helyi szerepkörök')
            ->assertDontSee($admin->getAuthPassword())->assertDontSee('@break');
        $dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $content=(new \DOMXPath($dom))->query('//*[@data-role-overview]')->item(0)->textContent;
        $this->assertStringNotContainsString($admin->email,$content);
        $this->assertSame($before,DB::table('users')->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('user_access_events',0);
        $this->assertSame('users.roles',app('router')->getRoutes()->match(\Illuminate\Http\Request::create('/users/roles'))->getName());
        $this->get('/users/'.$admin->id)->assertOk();
        foreach(['manager','worker'] as $role){Auth::forgetGuards();$this->actingAs(User::factory()->create(['role'=>$role]))->get('/users/roles')->assertForbidden();}
        Auth::forgetGuards();$this->actingAs(User::factory()->create(['role'=>'admin','deactivated_at'=>now()]))->get('/users/roles')->assertRedirect('/login');
        Auth::forgetGuards();$this->actingAs(User::factory()->create(['role'=>'admin','password_change_required'=>true]))->get('/users/roles')->assertRedirect(route('password.setup'));
        Auth::forgetGuards();$this->actingAs($admin);$admin->newQuery()->whereKey($admin->id)->update(['role'=>'worker']);
        $request=\Illuminate\Http\Request::create('/users/roles');$request->setUserResolver(fn()=>$admin);
        try{app(\App\Http\Controllers\RoleOverviewController::class)($request);$this->fail('A friss szerveroldali ellenőrzés hiányzik.');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
    }

    public function test_real_account_counts_zero_roles_and_exact_drilldowns_keep_context(): void
    {
        $admin=User::factory()->create(['role'=>'admin']);
        User::factory()->create(['role'=>'worker','password_change_required'=>true]);
        User::factory()->create(['role'=>'worker','deactivated_at'=>now()]);
        $this->actingAs($admin);
        $context=ListingReturnContext::encode('users.index',['search'=>'fiók','per_page'=>25]);
        $r=$this->get(route('users.roles',['context'=>$context]))->assertOk();$counts=$r->viewData('counts');
        $this->assertSame(2,(int)$counts['worker']->total);$this->assertSame(1,(int)$counts['worker']->active);
        $this->assertSame(1,(int)$counts['worker']->inactive);$this->assertSame(1,(int)$counts['worker']->pending);
        $this->assertNull($counts->get('manager'));$r->assertSee('data-role-card="manager"',false)->assertSee('search=f');
        foreach(['active','inactive'] as $state){$users=$this->get(route('users.index',['role'=>'worker','state'=>$state]))->assertOk()->viewData('users');$this->assertCount(1,$users);$this->assertSame('worker',$users->first()->role);$this->assertSame($state==='active',$users->first()->isActive());}
    }

    public function test_matrix_global_boundaries_match_actual_http_authorization_not_role_names(): void
    {
        $rows=collect(RoleReference::groups())->flatMap(fn($g)=>$g['rows'])->keyBy('id');
        $bindings=['products'=>'products.index','partners'=>'partners.index','categories'=>'categories.index','warehouses'=>'warehouses.index','stock.read'=>'stock.index','users.read'=>'users.index'];
        foreach(User::ROLES as $role=>$label){
            Auth::forgetGuards();$this->actingAs(User::factory()->create(['role'=>$role]));
            foreach($bindings as $id=>$route){$r=$this->get(route($route));$this->assertSame($rows[$id]['states'][$role]['state']==='allowed'?200:403,$r->status(),$id.' '.$role);}
        }
    }

    public function test_local_conditional_rules_match_policies_for_absent_wrong_and_combined_memberships(): void
    {
        [$origin,$target,$other]=Warehouse::factory()->count(3)->create()->all();
        $rows=collect(RoleReference::groups())->flatMap(fn($g)=>$g['rows'])->keyBy('id');
        $intent=(new TransferIntent)->forceFill(['from_warehouse_id'=>$origin->getKey(),'to_warehouse_id'=>$target->getKey(),'requested_by'=>999]);
        $shipment=(new Shipment)->forceFill(['origin_warehouse_id'=>$origin->getKey()]);
        $policy=app(TransferIntentPolicy::class);$ship=app(ShipmentPolicy::class);$relocation=app(WarehouseRelocationPolicy::class);$load=app(WarehouseLoadVerificationPolicy::class);
        foreach(['worker','manager'] as $global){
            foreach([[],['requester'],['dispatch_operator'],['receiving_operator'],['supervisor'],['dispatch_operator','receiving_operator']] as $roles){
                $actor=User::factory()->create(['role'=>$global]);
                if($roles)$actor->addWarehouseMembership($origin->getKey(),$roles);
                $actor->addWarehouseMembership($other->getKey(),['supervisor']);
                $request=(bool)array_intersect($roles,WarehouseMembership::CAPABILITIES['request']['roles']);
                $pick=(bool)array_intersect($roles,WarehouseMembership::CAPABILITIES['pick']['roles']);
                $receive=(bool)array_intersect($roles,WarehouseMembership::CAPABILITIES['receive']['roles']);
                $operate=(bool)array_intersect($roles,WarehouseMembership::CAPABILITIES['operate']['roles']);
                $supervise=in_array('supervisor',$roles,true);
                foreach(['intent.create','tasks.pick','tasks.receive','tasks.relocate','intent.approve','shipment.plan'] as $id)$this->assertSame('conditional',$rows[$id]['states'][$global]['state']);
                $this->assertSame($request,$policy->create($actor,$origin->getKey(),$target->getKey())->allowed());
                $this->assertSame($pick,$policy->executePickingTask($actor,$intent,false)->allowed());
                $this->assertSame($receive,$ship->receiveInWarehouse($actor,$origin->getKey())->allowed());
                $this->assertFalse($ship->receiveInWarehouse($actor,$target->getKey())->allowed());
                $this->assertSame($operate,$relocation->canAccessWarehouse($actor,$origin->getKey()));
                $this->assertSame($supervise,$policy->approve($actor,$intent)->allowed());
                $this->assertSame($supervise,$ship->managePlan($actor,$shipment)->allowed());
                $this->assertSame($supervise,$ship->dispatchPlan($actor,$shipment)->allowed());
                $this->assertSame($supervise,$load->canVerify($actor,$origin->getKey()));
                foreach(WarehouseMembership::CAPABILITIES as $cap=>$definition)$this->assertSame((bool)array_intersect($roles,$definition['roles']),$actor->hasWarehouseCapability($cap,$origin->getKey(),false));
            }
        }
        $admin=User::factory()->create(['role'=>'admin']);$this->assertTrue($ship->managePlan($admin,$shipment)->allowed());$this->assertTrue($relocation->canAccessWarehouse($admin,$origin->getKey()));
    }

    public function test_large_read_projections_have_constant_query_count_and_no_admin_local_inflation(): void
    {
        $admin=User::factory()->create(['role'=>'admin']);$this->actingAs($admin);
        $w=Warehouse::factory()->create();$admin->addWarehouseMembership($w->getKey(),['supervisor']);
        $measure=function(){DB::enableQueryLog();DB::flushQueryLog();$r=$this->get('/users/roles')->assertOk();$n=count(DB::getQueryLog());DB::disableQueryLog();return [$n,$r->viewData('counts')];};
        [$small]=$measure();User::factory()->count(150)->create(['role'=>'worker']);
        [$large,$counts]=$measure();$this->assertSame(150,(int)$counts['worker']->total);$this->assertLessThanOrEqual($small+1,$large);
        $local=collect((new AccessOverview)->data()['items'])->firstWhere('id',$w->getKey());$this->assertSame(0,$local['active_members']);$this->assertSame(0,$local['supervise']);
    }

    public function test_no_warning_state_and_compact_columns_keep_all_distinct_capabilities(): void
    {
        $admin=User::factory()->create(['role'=>'admin']);User::factory()->create(['role'=>'admin']);
        $worker=User::factory()->create(['role'=>'worker']);$w=Warehouse::factory()->create();$worker->addWarehouseMembership($w->getKey(),['supervisor','receiving_operator']);
        $this->actingAs($admin);$r=$this->get('/users/access-overview')->assertOk()->assertSee('Nincs külön figyelmet igénylő hozzáférési állapot.');
        $row=$r->viewData('overview')['items'][0];foreach(WarehouseMembership::CAPABILITIES as $key=>$cap)$this->assertSame(1,$row[$key]);
        $columns=collect(\App\Support\ListingColumns::forRoute('users.access-overview'))->keyBy('key');
        $this->assertSame(['name','active_members','supervise','status','details'],$columns->where('defaultVisible',true)->keys()->all());
        foreach(array_keys(WarehouseMembership::CAPABILITIES) as $key)$this->assertArrayHasKey($key,$columns->all());
        $this->assertStringNotContainsString('@break',$r->getContent());
        $this->assertStringNotContainsString('@case',$r->getContent());
    }
}
