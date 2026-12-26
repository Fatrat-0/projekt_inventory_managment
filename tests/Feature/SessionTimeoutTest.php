<?php

namespace Tests\Feature;

use App\Models\{AuthSession,User};
use App\Services\SessionRegistry;
use App\Support\{MfaState,SessionTimeouts};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Route};
use Tests\TestCase;

final class SessionTimeoutTest extends TestCase
{
    use RefreshDatabase;

    private function loginAs(string $role='admin'): array
    {
        $this->freezeTime();$user=User::factory()->create(['role'=>$role])->fresh();$this->actingAs($user);
        $row=AuthSession::findOrFail(session(SessionRegistry::KEY));
        $this->withHeader('X-Session-Page',app(SessionRegistry::class)->timing($row,$user)['scope']);
        return [$user,$row];
    }
    public static function roles(): array {return [['admin',900,28800],['manager',1800,43200],['worker',3600,43200]];}

    #[\PHPUnit\Framework\Attributes\DataProvider('roles')]
    public function test_exact_role_idle_boundary_and_server_reason(string $role,int $idle,int $absolute): void
    {
        [$user,$row]=$this->loginAs($role);$origin=now()->timestamp;
        $this->getJson('/munkamenet/allapot')->assertOk()->assertJsonPath('idle',$origin+$idle)->assertJsonPath('absolute',$origin+$absolute);
        $this->travel($idle-1)->seconds();$this->getJson('/munkamenet/allapot')->assertOk();
        $this->travel(1)->seconds();$this->postJson('/munkamenet/aktivitas',['continue'=>true])->assertUnauthorized()->assertJsonPath('reason','idle_timeout');
        $this->assertSame('idle_timeout',$row->fresh()->revocation_reason);
        $this->assertSame(1,$user->accessEvents()->where('action','session_expired')->count());
        $this->getJson('/munkamenet/allapot')->assertUnauthorized();
        $this->assertSame(1,$user->accessEvents()->where('action','session_expired')->count());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('roles')]
    public function test_absolute_boundary_cannot_be_extended_by_activity(string $role,int $idle,int $absolute): void
    {
        [$user,$row]=$this->loginAs($role);$start=now();
        $this->travel($absolute-1)->seconds();
        $row->forceFill(['last_activity_at'=>now(),'expires_at'=>now()->addHour()])->save();
        $this->postJson('/munkamenet/aktivitas',['continue'=>true])->assertOk()->assertJsonPath('absolute',$start->timestamp+$absolute)->assertJsonPath('effective',$start->timestamp+$absolute);
        $this->travel(1)->seconds();$this->getJson('/munkamenet/allapot')->assertUnauthorized()->assertJsonPath('reason','absolute_timeout');
        $this->assertSame('absolute_timeout',$row->fresh()->revocation_reason);
    }

    public function test_status_and_background_queries_never_extend_activity_but_navigation_does(): void
    {
        [$user,$row]=$this->loginAs();$activity=$row->last_activity_at;
        $this->travel(61)->seconds();$this->getJson('/munkamenet/allapot')->assertOk();
        $this->getJson('/products')->assertOk();$this->getJson('/read-access')->assertOk();
        $this->assertTrue($row->fresh()->last_activity_at->equalTo($activity));
        $this->assertTrue($row->fresh()->last_seen_at->greaterThan($activity));
        $this->withHeader('Accept','text/html')->get('/profile')->assertOk();$this->assertSame(now()->timestamp,$row->fresh()->last_activity_at->timestamp);
        $this->assertTrue($row->fresh()->authenticated_at->equalTo($row->authenticated_at));
    }

    public function test_activity_is_coalesced_but_explicit_continuation_is_not_throttled_by_sampling(): void
    {
        [$user,$row]=$this->loginAs();$start=now();$absolute=app(SessionRegistry::class)->timing($row,$user)['absolute'];
        $this->travel(30)->seconds();$this->postJson('/munkamenet/aktivitas')->assertOk()->assertJsonPath('idle',$start->timestamp+900);
        $this->postJson('/munkamenet/aktivitas',['continue'=>true,'timestamp'=>0])->assertOk()->assertJsonPath('idle',now()->timestamp+900)->assertJsonPath('absolute',$absolute);
        $this->travel(61)->seconds();$this->postJson('/munkamenet/aktivitas')->assertOk()->assertJsonPath('idle',now()->timestamp+900);
        $this->assertSame(0,$user->accessEvents()->where('action','session_expired')->count());
    }

    public function test_old_page_cannot_extend_a_new_login_and_get_cannot_record_activity(): void
    {
        [$user,$row]=$this->loginAs();$this->actingAs($user);$new=AuthSession::findOrFail(session(SessionRegistry::KEY));
        $this->travel(70)->seconds();$this->getJson('/munkamenet/allapot')->assertStatus(409);
        $this->postJson('/munkamenet/aktivitas',['continue'=>true])->assertStatus(409);
        $this->getJson('/munkamenet/aktivitas')->assertStatus(405);
        $this->assertTrue($new->fresh()->last_activity_at->equalTo($new->last_activity_at));
        $this->assertNull($new->fresh()->revoked_at);
    }

    public function test_invalid_role_missing_origin_future_activity_and_legacy_expiry_fail_closed(): void
    {
        [$user,$row]=$this->loginAs();$registry=app(SessionRegistry::class);
        foreach([['authenticated_at'=>null],['last_activity_at'=>null],['authenticated_at'=>now()->addSecond()],['last_activity_at'=>now()->addSecond()],['expires_at'=>now()->subSecond()]] as $changes){
            $candidate=clone $row;$candidate->forceFill($changes);$this->assertSame('expired',SessionTimeouts::expiredReason($candidate,$user));
        }
        $user->role='invalid';$this->assertNull(SessionTimeouts::policy($user));$this->assertNotNull(SessionTimeouts::expiredReason($row,$user));
    }

    public function test_sid_rotation_reauthentication_and_other_session_revocation_preserve_original_absolute_origin(): void
    {
        [$user,$row]=$this->loginAs();$request=request();$request->setLaravelSession(app('session.store'));$request->setUserResolver(fn()=>$user);
        $origin=$row->authenticated_at;$absolute=app(SessionRegistry::class)->timing($row,$user)['absolute'];
        $this->travel(120)->seconds();$previous=$request->session()->getId();$request->session()->regenerate(true);
        app(SessionRegistry::class)->rotate($request,$user,$previous,'password');
        app(SessionRegistry::class)->revokeOthersConfirmed($request,'password');
        $this->assertTrue($row->fresh()->authenticated_at->equalTo($origin));
        $this->assertSame($absolute,app(SessionRegistry::class)->timing($row->fresh(),$user)['absolute']);
    }

    public function test_expired_pdf_and_buffered_response_are_denied_without_replaying_committed_work(): void
    {
        [$user,$row]=$this->loginAs();$this->travel(900)->seconds();
        $this->get('/export-inventory')->assertUnauthorized()->assertJsonPath('reason','idle_timeout');
        [$user,$row]=$this->loginAs();
        Route::middleware('web')->post('/isolated-expiry-response',function()use($user){
            $user->accessEvents()->create(['actor_id'=>$user->id,'action'=>'test_committed','changes'=>[],'occurred_at'=>now()]);
            $this->travel(900)->seconds();return response('védett tartalom');
        });
        $this->postJson('/isolated-expiry-response')->assertUnauthorized()->assertJsonPath('operation_may_have_completed',true)->assertDontSee('védett tartalom');
        $this->assertSame(1,$user->accessEvents()->where('action','test_committed')->count());
    }

    public function test_expired_actor_waiting_for_business_lock_is_rejected_by_existing_shared_guard(): void
    {
        [$user,$row]=$this->loginAs();$this->travel(900)->seconds();
        $request=\Illuminate\Http\Request::create('/isolated');$request->setLaravelSession(app('session.store'));$request->setUserResolver(fn()=>$user);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        DB::transaction(fn()=>app(SessionRegistry::class)->assertCurrent($request,$user,true));
    }

    public function test_unknown_login_and_restricted_session_never_gain_a_full_lifetime_through_activity(): void
    {
        [$user,$row]=$this->loginAs();$row->forceFill(['state'=>'restricted','authenticated_at'=>null,'login_at'=>now()])->save();
        $state=app(SessionRegistry::class)->timing($row,$user);$this->assertSame(now()->timestamp+300,$state['effective']);
        $this->postJson('/munkamenet/aktivitas',['continue'=>true])->assertForbidden();
        $this->assertNull($row->fresh()->authenticated_at);
    }

    public function test_pending_mfa_starts_absolute_lifetime_only_after_complete_authentication(): void
    {
        $this->freezeTime();$user=User::factory()->create(['role'=>'admin','mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $this->post('/login',['email'=>$user->email,'password'=>'password'])->assertRedirect(route('mfa.challenge'));
        $row=AuthSession::sole();$this->assertNull($row->authenticated_at);
        $this->assertSame(now()->timestamp+300,app(SessionRegistry::class)->timing($row,$user)['effective']);
        $this->travel(299)->seconds();$code=\OTPHP\TOTP::createFromSecret($user->mfa_secret,new \App\Support\MfaClock())->at(now()->timestamp);
        $this->post('/mfa/ellenorzes',['code'=>$code])->assertRedirect();
        $this->assertSame(now()->timestamp,$row->fresh()->authenticated_at->timestamp);
        $this->assertSame(now()->timestamp+28800,app(SessionRegistry::class)->timing($row->fresh(),$user)['absolute']);
    }

    public function test_pending_mfa_exact_deadline_logs_once_and_requires_a_new_full_login(): void
    {
        $this->freezeTime();$user=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $this->post('/login',['email'=>$user->email,'password'=>'password'])->assertRedirect(route('mfa.challenge'));
        $this->travel(300)->seconds();$this->get('/mfa/ellenorzes')->assertRedirect(route('login'))->assertSessionHas('status',SessionTimeouts::message('mfa_timeout'));
        $this->assertSame('mfa_timeout',AuthSession::sole()->revocation_reason);
        $this->assertSame(1,$user->accessEvents()->where('action','session_expired')->count());
    }

    public static function securityChanges(): array {return [['codes'],['disable'],['replace'],['enable']];}

    #[\PHPUnit\Framework\Attributes\DataProvider('securityChanges')]
    public function test_mfa_security_changes_keep_the_original_absolute_deadline(string $operation): void
    {
        $this->freezeTime();$active=$operation!=='enable';
        $user=User::factory()->create(['role'=>'worker',...($active?['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()]:[])])->fresh();
        $request=\Illuminate\Http\Request::create('/profile/ketlepcsos-hitelesites','POST');
        $store=new \Illuminate\Session\Store('isolated',new \Illuminate\Session\ArraySessionHandler(120));$store->start();$request->setLaravelSession($store);$request->setUserResolver(fn()=>$user);
        MfaState::prove($request,$user);$registry=app(SessionRegistry::class);$row=$registry->admit($request,$user,$active?'password_totp':'password');
        app()->instance('request',$request);app()->instance('session.store',$store);\Illuminate\Support\Facades\Auth::setUser($user);
        $origin=$row->authenticated_at->timestamp;$absolute=$registry->timing($row,$user)['absolute'];$this->travel(61)->seconds();
        $mfa=app(\App\Services\Mfa::class);$code=$active?\OTPHP\TOTP::createFromSecret($user->mfa_secret,new \App\Support\MfaClock())->at(now()->timestamp):'';
        if(in_array($operation,['codes','disable'],true))$mfa->sensitive($request,$operation,'password',$code,false);
        else{
            $mfa->start($request,'password',$code,false);$flow=$mfa->enrollment($request);
            $newCode=\OTPHP\TOTP::createFromSecret($flow['secret'],new \App\Support\MfaClock())->at(now()->timestamp);$mfa->activate($request,$newCode);
        }
        $this->assertSame($origin,$row->fresh()->authenticated_at->timestamp);
        $this->assertSame($absolute,$registry->timing($row->fresh(),$user->fresh())['absolute']);
        $this->assertNull($row->fresh()->revoked_at);
    }

    public function test_own_password_change_preserves_the_original_absolute_deadline(): void
    {
        [$user,$row]=$this->loginAs();$absolute=app(SessionRegistry::class)->timing($row,$user)['absolute'];$this->travel(61)->seconds();
        $this->put('/password',['current_password'=>'password','password'=>'Raktar!Tavasz-2026-Zold-47','password_confirmation'=>'Raktar!Tavasz-2026-Zold-47'])->assertSessionHasNoErrors();
        $this->assertSame($row->authenticated_at->timestamp,$row->fresh()->authenticated_at->timestamp);
        $this->assertSame($absolute,app(SessionRegistry::class)->timing($row->fresh(),$user->fresh())['absolute']);
    }

    public function test_legacy_rows_expired_only_by_policy_are_excluded_from_all_own_page_counts_without_deletion(): void
    {
        [$user,$row]=$this->loginAs();
        foreach(['idle','absolute','pending'] as $limit){
            $old=$row->replicate();$old->id=(string)\Illuminate\Support\Str::uuid();$old->binding_digest=hash('sha256',$old->id);
            $old->last_activity_at=$limit==='idle'?now()->subSeconds(900):now();$old->authenticated_at=now()->subSeconds($limit==='idle'?1200:28800);$old->state=$limit==='pending'?'mfa_pending':'authenticated';$old->expires_at=now()->addDay();$old->save();
        }
        $this->getJson('/profile/munkamenetek')->assertOk()->assertJsonPath('active_count',1)->assertJsonPath('other_count',0)->assertJsonPath('revocable_count',0);
        $this->assertSame(4,AuthSession::count());$this->assertSame(0,AuthSession::whereNotNull('revoked_at')->count());
    }

    public static function lazyLimits(): array { return [['idle_timeout', 901], ['absolute_timeout', 28801]]; }

    #[\PHPUnit\Framework\Attributes\DataProvider('lazyLimits')]
    public function test_unobserved_expiry_is_excluded_without_writing_and_observation_records_its_own_time_once(string $reason, int $elapsed): void
    {
        [$user, $row] = $this->loginAs();
        $store = new \Illuminate\Session\Store('audit', new \Illuminate\Session\ArraySessionHandler(120));
        $store->start(); $store->setId(session()->getId()); $store->put(SessionRegistry::KEY, $row->id);
        $request = \Illuminate\Http\Request::create('/profile/munkamenetek');
        $request->setLaravelSession($store); $request->setUserResolver(fn () => $user);
        if ($reason === 'absolute_timeout') {
            // A final legitimate activity shortly before the immutable ceiling.
            $this->travel($elapsed-901)->seconds();
            $row->forceFill(['last_activity_at'=>now(), 'last_seen_at'=>now()])->save();
            $elapsed = 901;
        }
        $row->forceFill(['expires_at'=>now()->addDays(2)])->save();
        // No requests occur during this interval, as with a stopped server.
        $this->travel($elapsed)->seconds();
        $registry = app(SessionRegistry::class);
        $this->assertSame($reason, SessionTimeouts::expiredReason($row->fresh(), $user));
        $deadline = SessionTimeouts::deadlines($row->fresh(), $user)['effective'];
        $this->assertSame('authenticated', $row->fresh()->state);
        $this->assertNull($row->fresh()->revoked_at);
        $this->assertNull($registry->find($request, $user));
        $this->actingAs($user);
        $this->getJson('/profile/munkamenetek')->assertOk()->assertJsonPath('active_count', 1)->assertJsonPath('other_count', 0);
        $this->assertSame('authenticated', $row->fresh()->state);
        $this->assertNull($row->fresh()->revoked_at);
        $observed = now()->timestamp;
        $this->assertSame($reason, $registry->terminationReason($request, $user));
        $this->assertSame('expired', $row->fresh()->state);
        $this->assertSame($observed, $row->fresh()->revoked_at->timestamp);
        $this->assertGreaterThan($deadline, $observed);
        $this->travel(60)->seconds();
        $this->assertSame($reason, $registry->terminationReason($request, $user));
        $this->assertSame($observed, $row->fresh()->revoked_at->timestamp);
        $this->assertSame(1, $user->accessEvents()->where('action', 'session_expired')->count());
    }

    public function test_a_pending_mfa_renewal_of_an_existing_full_login_cannot_cross_its_absolute_deadline(): void
    {
        [$user,$row]=$this->loginAs();$row->forceFill(['authenticated_at'=>now()->subSeconds(28799)])->save();
        $request=\Illuminate\Http\Request::create('/mfa/ellenorzes');$request->setLaravelSession(app('session.store'));$request->setUserResolver(fn()=>$user);
        app(\App\Services\Mfa::class)->begin($request,$user);
        $this->withCookie(config('session.cookie'),$request->session()->getId());
        $this->assertSame(now()->timestamp+1,app(SessionRegistry::class)->timing($row->fresh(),$user)['effective']);
        $this->travel(1)->seconds();$this->getJson('/mfa/ellenorzes')->assertUnauthorized()->assertJsonPath('reason','absolute_timeout');
        $this->assertSame('absolute_timeout',$row->fresh()->revocation_reason);
    }
}
