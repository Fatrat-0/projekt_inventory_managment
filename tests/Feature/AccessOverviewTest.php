<?php

namespace Tests\Feature;

use App\Models\{User,Warehouse,WarehouseMembership};
use App\Queries\AccessOverview;
use App\Support\ListingReturnContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Auth};
use Tests\TestCase;

class AccessOverviewTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(): array
    {
        $this->actingAs($admin=User::factory()->create(['role'=>'admin','password_change_required'=>false]));
        $one=Warehouse::create(['warehouse_name'=>'Első raktár']);$two=Warehouse::create(['warehouse_name'=>'Második raktár']);$empty=Warehouse::create(['warehouse_name'=>'Tag nélküli raktár']);
        $multi=User::factory()->create(['role'=>'manager','password_change_required'=>false]);$multi->addWarehouseMembership($one->getKey(),['dispatch_operator','receiving_operator']);$multi->addWarehouseMembership($two->getKey(),['supervisor','dispatch_operator']);
        $bare=User::factory()->create(['role'=>'worker','password_change_required'=>false]);
        $inactive=User::factory()->create(['role'=>'worker','password_change_required'=>false,'deactivated_at'=>now()]);$inactive->addWarehouseMembership($one->getKey(),['supervisor']);
        $pending=User::factory()->create(['role'=>'worker','password_change_required'=>true]);$pending->addWarehouseMembership($one->getKey(),['supervisor']);
        $roleless=User::factory()->create(['role'=>'worker','password_change_required'=>false]);$roleless->warehouseMemberships()->create(['warehouse_id'=>$two->getKey()]);
        $admin->addWarehouseMembership($one->getKey(),['supervisor']);
        return compact('admin','one','two','empty','multi','bare','inactive','pending','roleless');
    }

    public function test_unique_account_counts_stored_memberships_and_usable_capabilities_follow_existing_model(): void
    {
        $f=$this->fixture();$r=$this->get(route('users.access-overview'))->assertOk()->assertHeader('Cache-Control','no-store, private');$v=$r->viewData('overview');
        $this->assertSame(['total'=>6,'active'=>5,'inactive'=>1,'active_admins'=>1,'usable_admins'=>1,'assigned_staff'=>3,'unassigned_staff'=>1,'unusable_staff'=>2,'retained_accounts'=>1],$v['summary']);
        $this->assertSame(['worker'=>3,'manager'=>1,'admin'=>1],$v['roles']);$this->assertSame(['Tagság nélkül'=>1,'Egy raktárhoz rendelt'=>2,'Több raktárhoz rendelt'=>1],$v['membershipDistribution']);
        $rows=collect($v['items'])->keyBy('id');$one=$rows[$f['one']->getKey()];$two=$rows[$f['two']->getKey()];
        $this->assertSame([2,1,1,0,1,1,1,1],array_map(fn($k)=>$one[$k],['active_members','inactive_members','usable_members','supervise','request','pick','receive','operate']));
        $this->assertSame(1,$two['supervise']);$this->assertSame(1,$two['pick']);$this->assertSame('no_active',$rows[$f['empty']->getKey()]['status']);
        foreach(WarehouseMembership::CAPABILITIES as $key=>$cap)$this->assertSame($f['multi']->hasWarehouseCapability($key,$f['one']->getKey(),false),$one[$key]===1,$key);
        $r->assertSee('Egyetlen használható adminfiók')->assertSee('A kimutatás minden nyilvántartott raktárat tartalmaz.')->assertDontSee('@break');
    }

    public function test_list_filters_do_not_retotal_system_and_chart_scope_is_explicit(): void
    {
        $this->fixture();$base=$this->get(route('users.access-overview'))->assertOk()->viewData('overview');
        foreach([['search'=>'Nincs ilyen'],['condition'=>'no_active'],['capability'=>'supervise'],['sort_by'=>'pick','sort_dir'=>'desc','then_by'=>'name','then_dir'=>'asc','page'=>50,'per_page'=>10]] as $q)$this->assertSame($base,$this->get(route('users.access-overview',$q))->assertOk()->viewData('overview'));
        $inactive=$this->get(route('users.access-overview',['accounts'=>'inactive']))->assertOk()->viewData('overview');$this->assertSame($base['summary'],$inactive['summary']);$this->assertSame(['worker'=>1,'manager'=>0,'admin'=>0],$inactive['roles']);
        $this->assertSame(['Tagság nélkül'=>0,'Egy raktárhoz rendelt'=>1,'Több raktárhoz rendelt'=>0],$inactive['membershipDistribution']);
        $all=$this->get(route('users.access-overview',['accounts'=>'all']))->assertOk()->viewData('overview');$this->assertSame(6,array_sum($all['roles']));
    }

    public function test_empty_membership_and_no_usable_admin_states_are_not_fabricated_access(): void
    {
        $f=$this->fixture();$warehouse=Warehouse::create(['warehouse_name'=>'Csak jelszóbeállításra váró tag']);$f['pending']->addWarehouseMembership($warehouse->getKey(),['supervisor']);
        $r=$this->get(route('users.access-overview'))->assertOk();$row=collect($r->viewData('overview')['items'])->firstWhere('id',$warehouse->getKey());$this->assertSame('no_usable',$row['status']);$this->assertSame(0,$row['supervise']);
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('warehouses','active'));
        $f['admin']->forceFill(['password_change_required'=>true])->save();$data=(new AccessOverview)->data();$this->assertSame(1,$data['summary']['active_admins']);$this->assertSame(0,$data['summary']['usable_admins']);
    }

    public function test_every_new_endpoint_rejects_non_admin_inactive_pending_and_revoked_sessions(): void
    {
        $f=$this->fixture();
        foreach(['worker','manager'] as $role){$actor=User::factory()->create(['role'=>$role]);$actor->addWarehouseMembership($f['one']->getKey(),['supervisor']);$this->actingAs($actor)->get(route('users.access-overview'))->assertForbidden();$this->getJson(route('users.access-overview',['suggestions'=>'1','search'=>'raktár','condition'=>'no_active']))->assertForbidden();}
        $this->actingAs($f['inactive'])->getJson(route('users.access-overview'))->assertUnauthorized();
        $pendingAdmin=User::factory()->create(['role'=>'admin','password_change_required'=>true]);$this->actingAs($pendingAdmin)->get(route('users.access-overview'))->assertRedirect(route('password.setup'));
        $f['admin']->forceFill(['role'=>'worker'])->save();$this->actingAs($f['admin'])->get(route('users.access-overview'))->assertForbidden();
        $f['admin']->forceFill(['role'=>'admin','access_version'=>1])->save();$this->actingAs($f['admin'])->getJson(route('users.access-overview'))->assertUnauthorized();
        Auth::logout();$this->get(route('users.access-overview'))->assertRedirect(route('login'));
    }

    public function test_overview_exposes_no_account_details_and_does_not_change_business_or_audit_records(): void
    {
        $f=$this->fixture();$secret='not-for-overview@example.test';$f['multi']->forceFill(['email'=>$secret,'remember_token'=>'secret-remember-token'])->save();
        $tables=['users','warehouse_memberships','warehouse_membership_roles','user_access_events','stocks'];$before=[];foreach($tables as $table)$before[$table]=DB::table($table)->get()->toJson();
        $r=$this->get(route('users.access-overview'))->assertOk()->assertDontSee($secret)->assertDontSee('secret-remember-token')->assertDontSee($f['multi']->getRawOriginal('password'));
        $this->getJson(route('users.access-overview',['suggestions'=>'1','search'=>'raktár']))->assertOk()->assertDontSee($secret)->assertDontSee('access_version')->assertDontSee('password');
        foreach($tables as $table)$this->assertSame($before[$table],DB::table($table)->get()->toJson(),$table);
    }

    public function test_capability_drilldowns_are_local_usable_and_exclude_retained_admin_memberships(): void
    {
        $f=$this->fixture();
        $r=$this->get(route('users.index',['warehouse'=>$f['one']->getKey(),'capability'=>'supervise']))->assertOk();$this->assertSame(0,$r->viewData('users')->total());
        $r=$this->get(route('users.index',['warehouse'=>$f['two']->getKey(),'capability'=>'supervise']))->assertOk();$this->assertSame([$f['multi']->id],$r->viewData('users')->pluck('id')->all());
        $r=$this->get(route('users.index',['warehouse'=>$f['one']->getKey(),'state'=>'assigned']))->assertOk();$this->assertSame(2,$r->viewData('users')->total());
        $r=$this->get(route('users.index',['state'=>'unusable']))->assertOk();$this->assertEqualsCanonicalizing([$f['pending']->id,$f['roleless']->id],$r->viewData('users')->pluck('id')->all());
        $r=$this->get(route('users.index',['state'=>'usable_admin']))->assertOk();$this->assertSame([$f['admin']->id],$r->viewData('users')->pluck('id')->all());
        $this->getJson(route('users.index',['capability'=>'not-real']))->assertUnprocessable()->assertJsonPath('errors.capability.0','Válassz érvényes helyi képességet.');
        $this->getJson(route('users.access-overview',['capability'=>'admin']))->assertUnprocessable();$this->getJson(route('users.access-overview',['accounts'=>['all']]))->assertUnprocessable();
    }

    public function test_query_count_is_constant_when_accounts_roles_and_warehouses_grow(): void
    {
        $f=$this->fixture();$measure=function(){DB::enableQueryLog();DB::flushQueryLog();$this->get(route('users.access-overview'))->assertOk();$count=count(DB::getQueryLog());DB::disableQueryLog();return $count;};$before=$measure();
        for($n=0;$n<80;$n++){$w=Warehouse::create(['warehouse_name'=>'Növekvő raktár '.$n]);$u=User::factory()->create(['role'=>'worker','password_change_required'=>false]);$u->addWarehouseMembership($w->getKey(),['dispatch_operator','receiving_operator','supervisor']);}
        $this->assertSame($before,$measure());$this->get(route('users.access-overview',['per_page'=>10,'page'=>2]))->assertOk()->assertViewHas('rows',fn($rows)=>$rows->total()===83 && $rows->count()===10);
    }

    public function test_navigation_and_creation_cancel_preserve_user_list_context(): void
    {
        $this->fixture();$context=ListingReturnContext::encode('users.index',['search'=>'Teszt','state'=>'active','sort_by'=>'name','sort_dir'=>'asc','then_by'=>'role','then_dir'=>'desc','page'=>2,'per_page'=>25]);
        foreach(['users.access-overview','users.create'] as $route)$this->get(route($route,['context'=>$context]))->assertOk()->assertSee(ListingReturnContext::url('users.index',$context));
    }
    public function test_empty_chart_scope_has_no_fake_ring_and_zero_accounts_projection_is_valid(): void
    {
        $admin=User::factory()->create(['role'=>'admin','password_change_required'=>false]);$this->actingAs($admin);
        $r=$this->get(route('users.access-overview',['accounts'=>'inactive']))->assertOk();$this->assertSame(0,array_sum($r->viewData('overview')['roles']));$r->assertSee('Nincs fiók ebben a diagramkörben.');
        $this->assertSame(0,$r->viewData('overview')['summary']['unassigned_staff']);
        $r->assertDontSee('data-access-warehouse=',false);
    }

    public function test_successful_creation_returns_to_the_preserved_list_without_changing_creation_rules(): void
    {
        $this->fixture();$context=ListingReturnContext::encode('users.index',['search'=>'Új','sort_by'=>'name','sort_dir'=>'asc','per_page'=>25]);
        $this->post(route('users.store'),['name'=>'Új munkatárs','email'=>'new-access@example.test','role'=>'worker','password_delivery'=>'temporary','password'=>'test-access-password','password_confirmation'=>'test-access-password','context'=>$context])->assertRedirect(ListingReturnContext::url('users.index',$context));
        $created=User::where('email','new-access@example.test')->sole();$this->assertTrue($created->password_change_required);$this->assertDatabaseHas('user_access_events',['user_id'=>$created->id,'action'=>'created']);
    }

    public function test_a_stale_authenticated_model_cannot_read_after_database_revocation(): void
    {
        $f=$this->fixture();DB::table('users')->where('id',$f['admin']->id)->update(['role'=>'worker','access_version'=>1]);
        $this->get(route('users.access-overview'))->assertRedirect(route('login'));$this->getJson(route('users.access-overview',['suggestions'=>'1','search'=>'raktár']))->assertUnauthorized();
    }

}
