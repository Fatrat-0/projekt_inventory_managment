<?php

namespace Tests\Feature;

use App\Models\{User,Warehouse};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Auth};
use Tests\TestCase;

class UserModulePresentationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $admin=User::factory()->create(['role'=>'admin']);$this->actingAs($admin);
        [$empty,$inactiveOnly,$pendingOnly,$operatorOnly,$covered]=Warehouse::factory()->count(5)->create()->all();
        $inactive=User::factory()->create(['role'=>'worker','deactivated_at'=>now()]);$inactive->addWarehouseMembership($inactiveOnly->getKey(),['supervisor']);
        $pending=User::factory()->create(['role'=>'worker','password_change_required'=>true]);$pending->addWarehouseMembership($pendingOnly->getKey(),['supervisor']);
        $operator=User::factory()->create(['role'=>'manager','name'=>'Két szerepkör (Raktáros)']);$operator->addWarehouseMembership($operatorOnly->getKey(),['dispatch_operator','receiving_operator']);
        $operator->addWarehouseMembership($covered->getKey(),['supervisor']);
        $bare=User::factory()->create(['role'=>'worker']);$admin->addWarehouseMembership($empty->getKey(),['supervisor']);
        return compact('admin','empty','inactiveOnly','pendingOnly','operatorOnly','covered','inactive','pending','operator','bare');
    }

    public function test_four_warehouse_metrics_keep_account_and_usable_scopes_distinct(): void
    {
        $f=$this->fixture();$r=$this->get('/users/access-overview')->assertOk();$v=$r->viewData('overview');
        $this->assertSame(['total'=>5,'with_active'=>3,'without_active'=>2],$v['warehouseSummary']);
        $this->assertSame(1,$v['summary']['unassigned_staff']);
        $rows=collect($v['items'])->keyBy('id');$this->assertSame(0,$rows[$f['empty']->getKey()]['active_members']);
        $this->assertSame(1,$rows[$f['pendingOnly']->getKey()]['active_members']);$this->assertSame(0,$rows[$f['pendingOnly']->getKey()]['supervise']);
        $this->assertSame(1,$rows[$f['operatorOnly']->getKey()]['operate']);$this->assertSame(0,$rows[$f['operatorOnly']->getKey()]['supervise']);
        $r->assertSee('data-warehouse-summary="total"',false)->assertSee('Hozzáférési statisztikák');
        $html=$r->getContent();$this->assertLessThan(strpos($html,'data-access-statistics'),strpos($html,'id="access-warehouse-list"'));
        $dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new \DOMXPath($dom);
        $this->assertSame(0,$xpath->query('//details[@data-access-statistics and @open]')->length);
        $changed=$this->get('/users/access-overview?accounts=inactive&statistics=1&condition=no_active')->assertOk();
        $this->assertSame($v['warehouseSummary'],$changed->viewData('overview')['warehouseSummary']);
        $this->assertSame($v['summary'],$changed->viewData('overview')['summary']);
        $this->assertSame(3,$this->get('/users/access-overview?condition=with_active')->viewData('rows')->total());
    }

    public function test_member_details_are_scoped_paginated_private_and_read_only(): void
    {
        $f=$this->fixture();$w=$f['operatorOnly'];
        foreach(range(1,12) as $n){$u=User::factory()->create(['role'=>'worker','name'=>'Munkatárs '.str_pad((string)$n,2,'0',STR_PAD_LEFT)]);$u->addWarehouseMembership($w->getKey(),['requester']);}
        $before=[];foreach(['users','warehouse_memberships','warehouse_membership_roles','user_access_events'] as $table)$before[$table]=DB::table($table)->orderBy('id')->get()->toJson();
        $url=route('users.access-members',$w);$r=$this->get($url)->assertOk()->assertHeader('Cache-Control','no-store, private');
        $this->assertSame(13,$r->viewData('members')->total());$this->assertCount(10,$r->viewData('members'));
        $r->assertDontSee($f['admin']->name)->assertDontSee($f['admin']->email)->assertDontSee($f['operator']->email);
        $this->get($url.'?page=2')->assertOk()->assertViewHas('members',fn($m)=>$m->count()===3);
        $this->get($url.'?page=999')->assertOk()->assertViewHas('members',fn($m)=>$m->currentPage()===2 && $m->count()===3);
        $this->get(route('users.access-members',$f['empty']))->assertOk()->assertSee('Nincs helyi munkatárs hozzárendelve.');
        foreach($before as $table=>$data)$this->assertSame($data,DB::table($table)->orderBy('id')->get()->toJson());
    }

    public function test_retained_and_pending_members_are_not_presented_as_usable(): void
    {
        $f=$this->fixture();$this->get(route('users.access-members',$f['inactiveOnly']))->assertOk()->assertSee('Inaktív')->assertSee('nem használható hozzáférés');
        $this->get(route('users.access-members',$f['pendingOnly']))->assertOk()->assertSee('Saját jelszó beállítására vár.');
        $html=$this->get(route('users.index',['state'=>'inactive']))->assertOk()->getContent();
        $this->assertStringContainsString('Tárolt tagság: 1 raktár',$html);$this->assertStringContainsString('a hozzáférés nem használható',$html);
    }

    public function test_detail_endpoint_rejects_non_admin_pending_inactive_and_stale_admin(): void
    {
        $f=$this->fixture();$url=route('users.access-members',$f['covered']);
        foreach(['manager','worker'] as $role){Auth::forgetGuards();$this->actingAs(User::factory()->create(['role'=>$role]))->get($url)->assertForbidden();}
        Auth::forgetGuards();$this->actingAs(User::factory()->create(['role'=>'admin','password_change_required'=>true]))->get($url)->assertRedirect(route('password.setup'));
        Auth::forgetGuards();$this->actingAs(User::factory()->create(['role'=>'admin','deactivated_at'=>now()]))->get($url)->assertRedirect('/login');
        $f['admin']->newQuery()->whereKey($f['admin']->id)->update(['role'=>'worker']);
        $request=\Illuminate\Http\Request::create($url);$request->setUserResolver(fn()=>$f['admin']);
        try{app(\App\Http\Controllers\AccessOverviewController::class)->members($request,$f['covered']);$this->fail('A friss adminellenőrzés hiányzik.');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
    }

    public function test_assignment_prefill_and_local_role_filter_reuse_existing_forms_without_writing(): void
    {
        $f=$this->fixture();$w=$f['empty'];$before=DB::table('warehouse_memberships')->count();
        $r=$this->get(route('users.index',['assign_warehouse'=>$w->getKey()]))->assertOk();
        $this->assertNotContains($f['admin']->id,$r->viewData('users')->pluck('id')->all());$this->assertContains($f['bare']->id,$r->viewData('users')->pluck('id')->all());
        $this->get(route('users.edit',['user'=>$f['bare'],'assign_warehouse'=>$w->getKey()]))->assertOk()->assertSee('Hozzárendelési raktár:')->assertSee('A megnyitás még nem ad jogosultságot.');
        $this->assertSame($before,DB::table('warehouse_memberships')->count());$this->assertDatabaseCount('user_access_events',0);
        $users=$this->get(route('users.index',['local_role'=>'supervisor','warehouse'=>$f['covered']->getKey()]))->assertOk()->viewData('users');
        $this->assertSame([$f['operator']->id],$users->pluck('id')->all());
        $this->getJson(route('users.edit',['user'=>$f['bare'],'assign_warehouse'=>999999]))->assertUnprocessable();
        $this->getJson(route('users.index',['local_role'=>'unknown']))->assertUnprocessable();
    }

    public function test_catalog_preserves_all_rules_capabilities_and_removes_technical_sources(): void
    {
        $this->fixture();$r=$this->get('/users/roles?scope=local&selected=receiving_operator&compare=1')->assertOk();
        $this->assertSame(['scope'=>'local','selected'=>'receiving_operator','compare'=>true],$r->viewData('catalog'));
        $dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$r->getContent());$xpath=new \DOMXPath($dom);
        $r->assertSee('Biztonsági jelszócsere kikényszerítése');
        $this->assertSame(68,$xpath->query('//*[@data-role-rule]')->length);
        $this->assertSame(204,$xpath->query('//*[@data-role-detail-rule]')->length);
        $this->assertSame(20,$xpath->query('//*[@data-local-role-capability]')->length);
        $content=$xpath->query('//*[@data-role-overview]')->item(0)->textContent;
        foreach(['Szabály forrása','WarehouseMembership','RoleReference','Policy::','Controller::','routes/web.php'] as $text)$this->assertStringNotContainsString($text,$content);
        $this->get('/users/roles?scope=local&selected=admin')->assertUnprocessable();
    }

    public function test_member_query_count_is_bounded_as_roster_grows(): void
    {
        $f=$this->fixture();$url=route('users.access-members',$f['operatorOnly']);
        $measure=function()use($url){DB::enableQueryLog();DB::flushQueryLog();$this->get($url)->assertOk();$n=count(DB::getQueryLog());DB::disableQueryLog();return $n;};
        $small=$measure();foreach(range(1,25) as $n){$u=User::factory()->create(['role'=>'worker']);$u->addWarehouseMembership($f['operatorOnly']->getKey(),['dispatch_operator','receiving_operator']);}
        $this->assertLessThanOrEqual($small+1,$measure());
    }

    public function test_permission_icons_preserve_every_canonical_state_and_accessible_label(): void
    {
        $this->fixture();$r=$this->get('/users/roles')->assertOk();
        $dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$r->getContent());$xpath=new \DOMXPath($dom);
        foreach(\App\Support\RoleReference::groups() as $group)foreach($group['rows'] as $row)foreach($row['states'] as $role=>$state){
            $cell=$xpath->query('//*[@data-role-rule="'.$row['id'].'"]/*[@data-role="'.$role.'"]')->item(0);
            $this->assertSame($state['state'],$cell->getAttribute('data-permission'));
            $mark=$xpath->query('.//*[@data-permission-mark]',$cell)->item(0);
            $this->assertSame($state['label'],trim($mark->textContent));
            $this->assertSame($state['label'],$mark->getAttribute('title'));
            $this->assertSame(1,$xpath->query('.//span[@class="sr-only"]',$mark)->length);
        }
        foreach(\App\Models\WarehouseMembership::CAPABILITIES as $key=>$cap)foreach(\App\Models\WarehouseMembership::ROLES as $role=>$label){
            $expected=in_array($role,$cap['roles'],true)?'allowed':'denied';
            $cell=$xpath->query('//*[@data-local-capability="'.$key.'"]/*[@data-local-role="'.$role.'"]')->item(0);
            $this->assertSame($expected,$cell->getAttribute('data-permission'));
            $mark=$xpath->query('.//*[@data-permission-mark]',$cell)->item(0);
            $this->assertSame($expected,$mark->getAttribute('data-permission-mark'));
            $this->assertSame($expected==='allowed'?'Engedélyezett':'Nem biztosítja',trim($mark->textContent));
        }
        $this->assertSame(0,$xpath->query('//*[@data-role-function-group and @open]')->length);
        $this->assertSame(3,$xpath->query('//*[@data-role-detail-header]//*[@data-role-count="total"]')->length);
        $this->assertSame(3,$xpath->query('//*[@data-role-summary]')->length);
        $r->assertDontSee('Biztosítja ezt a képességet.')->assertDontSee('Ezt a képességet nem biztosítja.');
    }

    public function test_compact_access_defaults_do_not_enable_detailed_zero_counters(): void
    {
        $this->fixture();$columns=collect(\App\Support\ListingColumns::forRoute('users.access-overview'));
        $this->assertSame(['name','active_members','supervise','status','details'],$columns->where('defaultVisible',true)->pluck('key')->all());
        $this->assertSame(['members','usable_members','permissions','inactive_members','request','pick','receive','operate','actions'],$columns->where('defaultVisible',false)->pluck('key')->values()->all());
        $this->get('/users/access-overview')->assertOk()->assertSee('Kompakt alapnézet visszaállítása');
        $rows=collect(\App\Support\RoleReference::groups())->flatMap(fn($g)=>$g['rows'])->keyBy('id');
        foreach(['users.write'] as $key){$this->assertSame('denied',$rows[$key]['states']['manager']['state']);$this->assertSame('denied',$rows[$key]['states']['worker']['state']);}
        foreach(['categories.write','warehouses.create','vehicles.write'] as $key){$this->assertSame('allowed',$rows[$key]['states']['manager']['state']);$this->assertSame('denied',$rows[$key]['states']['worker']['state']);}
        $this->assertSame('allowed',$rows['categories']['states']['worker']['state']);
        $this->assertSame('denied',$rows['warehouse.coworkers']['states']['worker']['state']);
        $this->assertSame('conditional',$rows['stock.in']['states']['worker']['state']);
        $this->assertSame('conditional',$rows['stock.minimum']['states']['manager']['state']);
        $this->assertSame('denied',$rows['stock.minimum']['states']['worker']['state']);
        $this->assertSame('conditional',$rows['tasks.pick']['states']['manager']['state']);
    }

    public function test_deactivation_is_separated_but_keeps_existing_last_admin_protection(): void
    {
        $f=$this->fixture();$r=$this->get('/users')->assertOk();
        // libxml's HTML4 parser misreads Alpine event attributes containing arrow functions.
        $html=preg_replace('/\s@[\w.:-]+="[^"]*"/u','',$r->getContent());
        $dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new \DOMXPath($dom);
        $this->assertGreaterThan(0,$xpath->query('//button[@role="menuitem" and contains(@class,"text-red-700") and normalize-space(.)="Inaktiválás"]')->length);
        $this->assertSame(0,$xpath->query('//*[@id="user-actions-'.$f['admin']->id.'-table"]//button[normalize-space(.)="Inaktiválás"]')->length);
        $this->assertGreaterThan(0,$xpath->query('//button[@role="menuitem" and normalize-space(.)="Inaktiválás"]/preceding-sibling::*[1][@role="separator"]')->length);
        $this->assertSame(0,$xpath->query('//button[@role="menuitem" and normalize-space(.)="Újraaktiválás" and contains(@class,"text-red-700")]')->length);
    }
}
