<?php

namespace Tests\Feature;

use App\Models\{AuthSession,User};
use App\Services\{SessionRegistry,UserAccess};
use App\Support\SessionMetadata;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\{Store,ArraySessionHandler};
use Illuminate\Support\Facades\{Auth,DB};
use Illuminate\Support\Str;
use Tests\TestCase;

final class SessionRegistryTest extends TestCase
{
    use RefreshDatabase;

    private function identity(User $user, string $method='password'): Request
    {
        $request=Request::create('/profile','GET',server:['REMOTE_ADDR'=>'192.0.2.41','HTTP_USER_AGENT'=>'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0']);
        $store=new Store(Str::random(12),new ArraySessionHandler(120)); $store->start(); $request->setLaravelSession($store);
        $request->setUserResolver(fn()=>$user);
        app(SessionRegistry::class)->admit($request,$user,$method);
        return $request;
    }

    public function test_successful_password_login_records_only_non_secret_metadata_and_rejects_forged_remember(): void
    {
        $user=User::factory()->create(['role'=>'admin'])->fresh();
        $this->get('/login')->assertDontSee('name="remember"',false);
        $response=$this->post('/login',['email'=>$user->email,'password'=>'password','remember'=>true]);
        $response->assertRedirect('/dashboard');
        $this->assertFalse(collect($response->headers->getCookies())->contains(fn($c)=>str_starts_with($c->getName(),'remember_web_')));
        $record=AuthSession::sole();
        $this->assertSame('authenticated',$record->state); $this->assertSame('password',$record->auth_method);
        $this->assertNotNull($record->login_at); $this->assertNull($record->mfa_at);
        $this->assertFalse($record->id===session()->getId());
        $this->assertFalse(str_contains(json_encode($record->toArray()),$record->binding_digest));
        $this->get('/profile')->assertOk();
    }

    public function test_failed_credentials_and_mfa_pending_create_no_full_session(): void
    {
        $user=User::factory()->create(['role'=>'admin','mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $this->post('/login',['email'=>$user->email,'password'=>'wrong'])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('auth_sessions',0);
        $this->post('/login',['email'=>$user->email,'password'=>'password'])->assertRedirect(route('mfa.challenge'));
        $this->assertDatabaseCount('auth_sessions',1);
        $this->assertSame('mfa_pending',AuthSession::sole()->state);
        $this->assertNull(AuthSession::sole()->authenticated_at);
        $this->post('/mfa/ellenorzes',['code'=>'invalid'])->assertSessionHasErrors();
        $this->assertSame('mfa_pending',AuthSession::sole()->state);
    }

    public function test_restricted_account_is_not_an_active_business_session(): void
    {
        $user=User::factory()->create(['password_change_required'=>true])->fresh();
        $this->post('/login',['email'=>$user->email,'password'=>'password'])->assertRedirect(route('password.setup'));
        $this->assertSame('restricted',AuthSession::sole()->state);
        $this->getJson('/products')->assertForbidden();
        $this->get('/elso-bejelentkezes')->assertOk();
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertSame('logged_out',AuthSession::sole()->state);
    }

    public function test_one_and_other_revocations_are_scoped_and_idempotent(): void
    {
        $user=User::factory()->create()->fresh(); $other=User::factory()->create()->fresh();
        $current=$this->identity($user); $second=$this->identity($user); $foreign=$this->identity($other);
        $registry=app(SessionRegistry::class); $secondId=$second->session()->get(SessionRegistry::KEY);
        $this->assertSame(1,$registry->revokeOwn($current,$secondId));
        $this->assertSame(0,$registry->revokeOwn($current,$secondId));
        $this->assertNull($registry->find($second,$user));
        $this->assertNotNull($registry->find($current,$user));
        $this->assertNotNull($registry->find($foreign,$other));
        $this->assertSame(1,$user->accessEvents()->where('action','sessions_revoked')->count());
        $third=$this->identity($user); $this->assertSame(1,$registry->revokeOthers($current));
        $this->assertNull($registry->find($third,$user));
        $this->assertSame(0,$registry->revokeOthers($current));
    }

    public function test_another_users_public_reference_is_not_a_revocation_permission(): void
    {
        $current=$this->identity(User::factory()->create(['role'=>'manager'])->fresh());
        $foreign=$this->identity(User::factory()->create()->fresh());
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(SessionRegistry::class)->revokeOwn($current,$foreign->session()->get(SessionRegistry::KEY));
    }

    public function test_all_revocation_uses_existing_epoch_and_invalidates_current_and_pending_old_credentials(): void
    {
        $user=User::factory()->create()->fresh(); $request=$this->identity($user);
        $registry=app(SessionRegistry::class); $registry->revokeAllOwn($request);
        $this->assertSame((int)$user->access_version+1,(int)$user->fresh()->access_version);
        $this->assertNull($registry->find($request,$user->fresh()));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $registry->admit($this->freshRequest($user),$user,'password');
    }

    private function freshRequest(User $user): Request
    {
        $request=Request::create('/profile'); $store=new Store(Str::random(12),new ArraySessionHandler(120)); $store->start();
        $request->setLaravelSession($store); $request->setUserResolver(fn()=>$user); return $request;
    }

    public function test_a_pending_mfa_payload_cannot_be_restored_after_cancellation(): void
    {
        $user=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $request=$this->freshRequest($user); $mfa=app(\App\Services\Mfa::class);
        $mfa->begin($request,$user);
        $stale=clone $request; $stale->setLaravelSession(clone $request->session());
        app(\App\Http\Controllers\Auth\MfaController::class)->cancel($request);
        $this->assertTrue($mfa->pending($stale)===null,'A megszakított MFA régi sessionadata újra elfogadható.');
    }

    public function test_an_expired_registry_record_cannot_be_revived_by_a_delayed_activity_update(): void
    {
        $user=User::factory()->create()->fresh(); $request=$this->identity($user); $registry=app(SessionRegistry::class);
        $record=$registry->find($request,$user);
        $this->travel(122)->minutes();
        $this->assertNull($registry->find($request,$user));
        $registry->touch($request,$user,$record);
        $this->assertTrue($registry->find($request,$user)===null,'A késői aktivitásírás újraélesztette a lejárt munkamenetet.');
    }

    public static function pendingExitRoutes(): array
    {
        return [['/mfa/megszakitas'],['/logout']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pendingExitRoutes')]
    public function test_recreated_pending_database_payload_cannot_finish_mfa_after_exit(string $exit): void
    {
        config(['session.driver'=>'database']); app('session')->forgetDrivers(); app()->forgetInstance('session.store'); Auth::forgetGuards();
        $user=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $this->post('/login',['email'=>$user->email,'password'=>'password'])->assertRedirect(route('mfa.challenge'));
        $id=session()->getId(); $reference=session(SessionRegistry::KEY);
        $payload=DB::table('sessions')->where('id',$id)->value('payload');
        $this->assertTrue(is_string($payload));
        $this->post($exit)->assertRedirect(route('login'));
        DB::table('sessions')->updateOrInsert(['id'=>$id],['user_id'=>null,'payload'=>$payload,'last_activity'=>time()]);
        $code=\OTPHP\TOTP::createFromSecret($user->mfa_secret,new \App\Support\MfaClock())->at(now()->timestamp);
        Auth::forgetGuards(); $this->withCookie(config('session.cookie'),$id)->post('/mfa/ellenorzes',['code'=>$code])->assertRedirect(route('login'))->assertSessionHas('status',\App\Support\SessionTimeouts::message('user_request'));
        $this->assertGuest(); $this->assertDatabaseCount('auth_sessions',1);
        $this->assertSame('logged_out',AuthSession::findOrFail($reference)->state);
    }

    public function test_mfa_completion_keeps_the_pending_identity_and_restores_the_normal_session_lifetime(): void
    {
        $user=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $this->post('/login',['email'=>$user->email,'password'=>'password'])->assertRedirect(route('mfa.challenge'));
        $reference=session(SessionRegistry::KEY); $pending=AuthSession::findOrFail($reference);
        $this->assertSame('mfa_pending',$pending->state); $this->assertNull($pending->authenticated_at);
        $code=\OTPHP\TOTP::createFromSecret($user->mfa_secret,new \App\Support\MfaClock())->at(now()->timestamp);
        $this->post('/mfa/ellenorzes',['code'=>$code])->assertRedirect('/dashboard');
        $this->assertSame($reference,session(SessionRegistry::KEY)); $this->assertDatabaseCount('auth_sessions',1);
        $completed=$pending->fresh(); $this->assertSame('authenticated',$completed->state);
        $this->assertSame('password_totp',$completed->auth_method);
        $this->assertTrue($completed->expires_at->gt($pending->expires_at));
        $this->travel(301)->seconds(); $this->get('/profile')->assertOk();
    }

    public function test_a_new_login_to_another_account_closes_the_previous_pending_identity(): void
    {
        $first=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $second=User::factory()->create()->fresh();
        $this->post('/login',['email'=>$first->email,'password'=>'password'])->assertRedirect(route('mfa.challenge'));
        $previous=session(SessionRegistry::KEY); $stale=clone request(); $stale->setLaravelSession(clone request()->session());
        $this->post('/login',['email'=>$second->email,'password'=>'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($second);
        $this->assertSame('logged_out',AuthSession::findOrFail($previous)->state);
        $this->assertTrue(app(\App\Services\Mfa::class)->pending($stale)===null);
        $this->assertSame($second->id,AuthSession::findOrFail(session(SessionRegistry::KEY))->user_id);
    }

    public function test_pending_mfa_without_a_registry_binding_is_not_a_valid_password_proof(): void
    {
        $user=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $request=$this->freshRequest($user); $mfa=app(\App\Services\Mfa::class); $mfa->begin($request,$user);
        $request->session()->forget(SessionRegistry::KEY);
        $this->assertTrue($mfa->pending($request)===null);
    }

    public function test_revocation_between_password_verification_and_login_response_requires_a_new_login(): void
    {
        $user=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $flow=$this->freshRequest($user); app(\App\Services\Mfa::class)->begin($flow,$user);
        $request=\Mockery::mock(\App\Http\Requests\Auth\LoginRequest::class)->makePartial();
        $request->initialize(); $request->setLaravelSession($flow->session()); $request->setUserResolver(fn()=>null);
        $request->shouldReceive('authenticate')->once()->andReturnUsing(function()use($user,$flow){
            DB::transaction(function()use($user,$flow){
                $current=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                app(SessionRegistry::class)->revokeRecordLocked($current,$flow->session()->get(SessionRegistry::KEY),'user_request',$user->id);
            });
        });
        $this->expectException(\Illuminate\Auth\AuthenticationException::class);
        app(\App\Http\Controllers\Auth\AuthenticatedSessionController::class)->store($request);
    }

    public function test_rotation_without_a_registry_reference_does_not_admit_a_new_session(): void
    {
        $user=User::factory()->create()->fresh(); $request=$this->freshRequest($user);
        $previous=$request->session()->getId(); $request->session()->regenerate(true);
        try{
            app(SessionRegistry::class)->rotate($request,$user,$previous);
            $this->fail('A hiányzó hivatkozás új munkamenetet hozott létre forgatáskor.');
        }catch(\Symfony\Component\HttpKernel\Exception\HttpException $error){
            $this->assertSame(403,$error->getStatusCode());
        }
        $this->assertDatabaseCount('auth_sessions',0);
    }

    public function test_rotation_preserves_public_identity_but_old_binding_never_becomes_valid_again(): void
    {
        $user=User::factory()->create()->fresh(); $request=$this->identity($user); $registry=app(SessionRegistry::class);
        $old=clone $request; $old->setLaravelSession(clone $request->session());
        $reference=$request->session()->get(SessionRegistry::KEY); $previous=$request->session()->getId();
        $request->session()->regenerate(true); $registry->rotate($request,$user,$previous);
        $this->assertSame($reference,$request->session()->get(SessionRegistry::KEY)); $this->assertDatabaseCount('auth_sessions',1);
        $this->assertNull($registry->find($old,$user)); $this->assertNotNull($registry->find($request,$user));
        $registry->revokeOwn($request,$reference);
        $this->assertNull($registry->find($request,$user));
    }

    public function test_revocation_rollback_restores_rows_and_has_no_success_audit(): void
    {
        $user=User::factory()->create()->fresh(); $request=$this->identity($user); $other=$this->identity($user);
        try{DB::transaction(function()use($request){app(SessionRegistry::class)->revokeOthers($request);throw new \RuntimeException('rollback');});}
        catch(\RuntimeException $error){$this->assertSame('rollback',$error->getMessage());}
        $this->assertNotNull(app(SessionRegistry::class)->find($other,$user));
        $this->assertSame(0,$user->accessEvents()->where('action','sessions_revoked')->count());
    }

    public function test_password_change_preserves_current_identity_and_revokes_others(): void
    {
        $user=User::factory()->create()->fresh(); $other=$this->identity($user);
        $this->actingAs($user); $reference=session(SessionRegistry::KEY); $oldId=session()->getId();
        $this->put('/password',['current_password'=>'password','password'=>'egy új saját hosszú jelmondat','password_confirmation'=>'egy új saját hosszú jelmondat'])->assertRedirect(route('profile.password'));
        $this->assertSame($reference,session(SessionRegistry::KEY)); $this->assertFalse($oldId===session()->getId());
        $this->get('/profile')->assertOk();
        $this->assertNull(app(SessionRegistry::class)->find($other,$user->fresh()));
        $this->assertSame('password_changed',AuthSession::find($other->session()->get(SessionRegistry::KEY))->revocation_reason);
    }

    public function test_projected_metadata_does_not_expose_a_session_token_or_payload(): void
    {
        $user=User::factory()->create()->fresh(); $request=$this->identity($user);
        $rows=app(SessionRegistry::class)->ownSessions($request); $this->assertCount(1,$rows);
        $this->assertTrue($rows[0]['current']); $this->assertSame('192.0.2.0/24',$rows[0]['masked_ip']);
        $this->assertSame('Chrome',$rows[0]['browser']); $this->assertSame('Windows',$rows[0]['platform']);
        $this->assertArrayNotHasKey('binding_digest',$rows[0]);
        $this->assertFalse(str_contains(json_encode($rows),$request->session()->getId()));
    }

    public function test_ip_and_user_agent_are_minimal_untrusted_metadata(): void
    {
        $this->assertSame('2001:db8:abcd::/48',SessionMetadata::maskIp('2001:db8:abcd:1234:5678:9abc:def0:1111'));
        $this->assertNull(SessionMetadata::maskIp('invalid'));
        $request=Request::create('/','GET',server:['REMOTE_ADDR'=>'192.0.2.23','HTTP_X_FORWARDED_FOR'=>'198.51.100.45','HTTP_USER_AGENT'=>str_repeat('<script>',1000)]);
        $metadata=SessionMetadata::fromRequest($request);
        $this->assertSame('192.0.2.0/24',$metadata['masked_ip']); $this->assertSame('Ismeretlen',$metadata['browser']);
        $this->assertSame('unknown',$metadata['device_type']); $this->assertFalse(str_contains(json_encode($metadata),'<script>'));
    }

    public function test_activity_writes_are_sampled_and_background_reads_are_not_meaningful_activity(): void
    {
        $user=User::factory()->create()->fresh(); $request=$this->identity($user); $registry=app(SessionRegistry::class);
        $record=$registry->find($request,$user); $seen=$record->last_seen_at; $activity=$record->last_activity_at;
        $this->travel(30)->seconds(); $registry->touch($request,$user); $this->assertTrue($record->fresh()->last_seen_at->equalTo($seen));
        $this->assertTrue($record->fresh()->last_activity_at->greaterThan($activity));$activity=$record->fresh()->last_activity_at;
        $this->travel(31)->seconds(); $request->headers->set('Accept','application/json'); $registry->touch($request,$user);
        $this->assertTrue($record->fresh()->last_seen_at->greaterThan($seen)); $this->assertTrue($record->fresh()->last_activity_at->equalTo($activity));
        $this->travel(30)->seconds(); $request->headers->set('Accept','text/html'); $registry->touch($request,$user);
        $this->assertTrue($record->fresh()->last_activity_at->greaterThan($activity));
    }

    public function test_unknown_login_metadata_stays_unknown_instead_of_fabricating_a_timestamp(): void
    {
        $user=User::factory()->create()->fresh(); $request=$this->freshRequest($user);
        $record=app(SessionRegistry::class)->admit($request,$user);
        $this->assertSame('unknown',$record->auth_method); $this->assertNull($record->login_at); $this->assertNull($record->mfa_at);
    }

    public function test_stale_database_session_save_cannot_restore_revoked_html_json_or_pdf_access(): void
    {
        config(['session.driver'=>'database']); app('session')->forgetDrivers(); app()->forgetInstance('session.store'); Auth::forgetGuards();
        $user=User::factory()->create(['role'=>'admin'])->fresh();
        $this->post('/login',['email'=>$user->email,'password'=>'password'])->assertRedirect('/dashboard');
        $id=session()->getId(); $reference=session(SessionRegistry::KEY);
        $payload=DB::table('sessions')->where('id',$id)->value('payload');
        $this->assertTrue(is_string($payload));
        app(SessionRegistry::class)->revokeOwn(request(),$reference);
        // A request accepted earlier finishes writing its complete old Laravel payload after revocation.
        DB::table('sessions')->updateOrInsert(['id'=>$id],['user_id'=>$user->id,'payload'=>$payload,'last_activity'=>time()]);
        foreach(['/products','/read-access','/export-inventory'] as $url){
            Auth::forgetGuards(); $this->withCookie(config('session.cookie'),$id)->getJson($url)->assertUnauthorized();
        }
        Auth::forgetGuards(); $this->withCookie(config('session.cookie'),$id)->get('/profile')->assertRedirect(route('login'));
        $this->assertNotNull(AuthSession::find($reference)->revoked_at);
    }

    public function test_old_session_id_replay_after_password_rotation_is_rejected_even_if_payload_is_recreated(): void
    {
        config(['session.driver'=>'database']); app('session')->forgetDrivers(); app()->forgetInstance('session.store'); Auth::forgetGuards();
        $user=User::factory()->create(['role'=>'admin'])->fresh();
        $this->post('/login',['email'=>$user->email,'password'=>'password']);
        $id=session()->getId(); $payload=DB::table('sessions')->where('id',$id)->value('payload');
        $this->put('/password',['current_password'=>'password','password'=>'egy új saját hosszú jelmondat','password_confirmation'=>'egy új saját hosszú jelmondat'])->assertRedirect(route('profile.password'));
        $this->get('/profile')->assertOk();
        DB::table('sessions')->updateOrInsert(['id'=>$id],['user_id'=>$user->id,'payload'=>$payload,'last_activity'=>time()]);
        Auth::forgetGuards(); $this->withCookie(config('session.cookie'),$id)->getJson('/products')->assertUnauthorized();
    }

    public function test_normal_logout_does_not_revoke_another_browser_session(): void
    {
        $user=User::factory()->create()->fresh(); $other=$this->identity($user);
        $this->actingAs($user)->post('/logout')->assertRedirect(route('login'));
        $this->assertNotNull(app(SessionRegistry::class)->find($other,$user));
        $this->assertSame((int)$user->access_version,(int)$user->fresh()->access_version);
        $this->assertSame(1,AuthSession::where('state','logged_out')->count());
    }

    public function test_projection_distinguishes_an_outdated_mfa_proof_from_a_fully_authenticated_session(): void
    {
        $user=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now(),'mfa_version'=>1])->fresh();
        $request=$this->freshRequest($user); \App\Support\MfaState::prove($request,$user);
        $registry=app(SessionRegistry::class);$record=$registry->admit($request,$user,'password_totp');
        $this->assertSame('authenticated',$registry->ownSessions($request)[0]['state']);
        $record->forceFill(['mfa_policy'=>'outdated-proof-policy'])->save();
        $this->assertSame('reauthentication_required',$registry->ownSessions($request)[0]['state']);
        $this->assertArrayNotHasKey('mfa_policy',$registry->ownSessions($request)[0]);
    }
}
