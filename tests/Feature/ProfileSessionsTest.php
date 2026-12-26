<?php

namespace Tests\Feature;

use App\Models\{User,AuthSession};
use App\Services\{SessionRegistry,Mfa};
use App\Support\{MfaState,MfaClock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\{Store,ArraySessionHandler};
use Illuminate\Support\Facades\{DB,Auth};
use Tests\TestCase;

final class ProfileSessionsTest extends TestCase
{
    use RefreshDatabase;
    private function identity(User $user, bool $proved=true): Request
    {
        $request=Request::create('/profile/munkamenetek');$store=new Store('test',new ArraySessionHandler(120));$store->start();
        $request->setLaravelSession($store);$request->setUserResolver(fn()=>$user);
        if($proved)MfaState::prove($request,$user);
        app(SessionRegistry::class)->admit($request,$user,$proved&&MfaState::active($user)?'password_totp':'password');
        return $request;
    }
    private function reference(Request $request): string { return $request->session()->get(SessionRegistry::KEY); }
    public static function roles(): array { return [['admin'],['manager'],['worker']]; }

    #[\PHPUnit\Framework\Attributes\DataProvider('roles')]
    public function test_every_role_has_its_own_page_without_exposing_other_accounts(string $role): void
    {
        $user=User::factory()->create(['role'=>$role])->fresh();$foreign=User::factory()->create()->fresh();$foreignRequest=$this->identity($foreign);
        $this->actingAs($user);$response=$this->get('/profile/munkamenetek')->assertOk();
        $response->assertSee('Munkamenetek és eszközök')->assertSee('Nincs más aktív munkameneted');
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $this->getJson('/profile/munkamenetek')->assertJsonPath('active_count',1)->assertJsonPath('other_count',0);
        $this->postJson('/profile/munkamenetek/'.$this->reference($foreignRequest).'/megszuntetes',['current_password'=>'password'])->assertNotFound();
    }

    public function test_counts_exclude_pending_restricted_expired_revoked_logged_out_and_old_epochs(): void
    {
        $user=User::factory()->create()->fresh();$this->actingAs($user);
        $this->identity($user);$registry=app(SessionRegistry::class);
        foreach(['mfa_pending','restricted','expired','revoked','logged_out','old_epoch'] as $state){
            $request=$this->identity($user);$row=AuthSession::findOrFail($this->reference($request));
            $changes=match($state){'expired'=>['expires_at'=>now()->subSecond()],
                'revoked','logged_out'=>['state'=>$state,'revoked_at'=>now()],
                'old_epoch'=>['access_version'=>$user->access_version+1],default=>['state'=>$state]};
            $row->forceFill($changes)->save();
        }
        $this->getJson('/profile/munkamenetek')->assertOk()->assertJsonPath('active_count',2)->assertJsonPath('other_count',1)->assertJsonCount(1,'others');
    }

    public function test_mfa_snapshots_with_expired_future_or_wrong_proofs_are_not_active(): void
    {
        $user=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $this->actingAs($user);
        // actingAs does not assert an MFA proof; supply the real existing proof and renew its registry snapshot.
        MfaState::prove($r=$this->sessionRequest($user),$user);
        $current=AuthSession::findOrFail(session(SessionRegistry::KEY));$current->forceFill(['state'=>'authenticated','authenticated_at'=>now(),'mfa_version'=>$user->mfa_version,'mfa_policy'=>MfaState::policy(),'mfa_at'=>now()])->save();
        foreach([['mfa_at'=>now()->subSeconds(config('mfa.session_seconds'))],['mfa_at'=>now()->addHour()],['mfa_policy'=>'old'],['mfa_version'=>$user->mfa_version+1]] as $changes){
            $other=$this->identity($user);AuthSession::findOrFail($this->reference($other))->forceFill($changes)->save();
        }
        $this->getJson('/profile/munkamenetek')->assertOk()->assertJsonPath('active_count',1)->assertJsonPath('other_count',0);
        $this->getJson('/profile/munkamenetek?page=99999')->assertOk()->assertJsonPath('page',1)->assertJsonPath('other_count',0);
    }

    private function sessionRequest(User $user): Request
    {
        $request=Request::create('/profile');$request->setLaravelSession(app('session.store'));$request->setUserResolver(fn()=>$user);return $request;
    }

    public function test_over_one_hundred_records_are_counted_and_paginated_without_losing_current(): void
    {
        $user=User::factory()->create()->fresh();$this->actingAs($user);$current=session(SessionRegistry::KEY);
        for($i=0;$i<105;$i++)$this->identity($user);
        AuthSession::whereKey($current)->update(['last_seen_at'=>now()->subMinute()]);
        $first=$this->getJson('/profile/munkamenetek')->assertOk()->assertJsonPath('active_count',106)->assertJsonPath('other_count',105)->assertJsonPath('current.id',$current)->assertJsonCount(12,'others')->json();
        $ids=[];for($page=1;$page<=$first['last_page'];$page++){
            $data=$this->getJson('/profile/munkamenetek?page='.$page)->assertOk()->json();
            $this->assertSame($current,$data['current']['id']);$ids=array_merge($ids,array_column($data['others'],'id'));
        }
        $this->assertCount(105,array_unique($ids));$this->assertFalse(in_array($current,$ids,true));
        $this->get('/profile/munkamenetek?page=9')->assertOk()->assertSee('Lapozás')->assertDontSee('Pagination Navigation');
        $this->postJson('/profile/munkamenetek/egyebek',['current_password'=>'password','confirmed'=>1])->assertOk()->assertJsonPath('revoked_count',105);
        $this->getJson('/profile/munkamenetek')->assertOk()->assertJsonPath('active_count',1)->assertJsonPath('other_count',0);
    }

    public function test_single_revoke_is_owner_scoped_idempotent_and_cannot_close_current_even_with_uppercase_uuid(): void
    {
        $user=User::factory()->create()->fresh();$other=$this->identity($user);$foreign=$this->identity(User::factory()->create()->fresh());
        $this->actingAs($user);$current=session(SessionRegistry::KEY);$body=['current_password'=>'password']; config(['mfa.limits.sensitive'=>50,'mfa.limits.factor'=>50]);
        foreach([$current,strtoupper($current)] as $id)$this->postJson('/profile/munkamenetek/'.$id.'/megszuntetes',$body)->assertUnprocessable();
        $this->postJson('/profile/munkamenetek/'.$this->reference($foreign).'/megszuntetes',$body)->assertNotFound();
        $this->postJson('/profile/munkamenetek/not-a-uuid/megszuntetes',$body)->assertNotFound();
        $url='/profile/munkamenetek/'.$this->reference($other).'/megszuntetes';
        $this->postJson($url,$body)->assertOk()->assertJsonPath('revoked_count',1);
        $this->postJson($url,$body)->assertOk()->assertJsonPath('revoked_count',0);
        $this->get($url)->assertMethodNotAllowed();
        $this->assertSame(1,$user->accessEvents()->where('action','sessions_revoked')->count());
    }

    public function test_bulk_checks_password_and_closes_pending_flows_while_retaining_current(): void
    {
        $user=User::factory()->create()->fresh();$other=$this->identity($user);
        $pending=$this->identity($user);AuthSession::whereKey($this->reference($pending))->update(['state'=>'mfa_pending']);
        $this->actingAs($user);$current=session(SessionRegistry::KEY);$old=session()->getId();
        $this->postJson('/profile/munkamenetek/egyebek',['current_password'=>'wrong','confirmed'=>1])->assertUnprocessable();
        $this->assertSame(0,AuthSession::whereNotNull('revoked_at')->count());
        $this->postJson('/profile/munkamenetek/egyebek',['current_password'=>'password','confirmed'=>1])->assertOk()->assertJsonPath('revoked_count',2);
        $this->assertSame($current,session(SessionRegistry::KEY));$this->assertFalse($old===session()->getId());
        $this->get('/profile/munkamenetek')->assertOk();
        $this->assertSame((int)$user->access_version+1,(int)$user->fresh()->access_version);
    }

    public function test_bulk_requires_a_fresh_active_mfa_factor_and_rejects_reuse(): void
    {
        $user=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $this->actingAs($user);MfaState::prove($this->sessionRequest($user),$user);
        $this->identity($user);
        $base=['current_password'=>'password','confirmed'=>1];
        $this->postJson('/profile/munkamenetek/egyebek',$base+['factor'=>'bad'])->assertUnprocessable();
        $code=\OTPHP\TOTP::createFromSecret($user->mfa_secret,new MfaClock())->at(now()->timestamp);
        $this->postJson('/profile/munkamenetek/egyebek',$base+['factor'=>$code])->assertOk()->assertJsonPath('revoked_count',1);
        $this->identity($user->fresh());
        $this->postJson('/profile/munkamenetek/egyebek',$base+['factor'=>$code])->assertUnprocessable();
    }

    public function test_safe_projection_escapes_metadata_and_never_contains_binding_or_security_versions(): void
    {
        $user=User::factory()->create()->fresh();$this->actingAs($user);$row=AuthSession::findOrFail(session(SessionRegistry::KEY));
        $row->forceFill(['browser'=>'<script>bad()</script>','platform'=>'Ismeretlen','masked_ip'=>'2001:db8::/48','auth_method'=>'unknown'])->save();
        $this->get('/profile/munkamenetek')->assertOk()->assertDontSee('<script>bad()</script>',false)->assertSee('Ismeretlen hitelesítési mód');
        $response=$this->getJson('/profile/munkamenetek')->assertOk();
        foreach(['binding_digest','access_version','mfa_version','mfa_policy','password','payload','remember_token'] as $field)$this->assertStringNotContainsString('"'.$field.'"',$response->getContent());
        $this->assertStringNotContainsString($row->binding_digest,$response->getContent());
    }

    public function test_pending_only_other_flow_keeps_bulk_action_available_but_not_the_active_count(): void
    {
        $user=User::factory()->create()->fresh();$other=$this->identity($user);AuthSession::whereKey($this->reference($other))->update(['state'=>'mfa_pending']);
        $this->actingAs($user);
        $this->getJson('/profile/munkamenetek')->assertOk()->assertJsonPath('active_count',1)->assertJsonPath('other_count',0)->assertJsonPath('revocable_count',1);
        $this->get('/profile/munkamenetek')->assertOk()->assertSee('Nincs más aktív munkameneted')->assertSee('sessions-others-title',false);
    }

    public function test_recovery_confirmation_is_consumed_once_and_current_method_is_truthful(): void
    {
        $user=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $this->actingAs($user);MfaState::prove($this->sessionRequest($user),$user);$this->identity($user);
        $code=implode('-',str_split(bin2hex(random_bytes(16)),8));
        DB::table('mfa_recovery_codes')->insert(['user_id'=>$user->id,'mfa_version'=>$user->mfa_version,'code_hash'=>hash('sha256',$code)]);
        $body=['current_password'=>'password','factor'=>$code,'recovery'=>1,'confirmed'=>1];
        $this->postJson('/profile/munkamenetek/egyebek',$body)->assertOk()->assertJsonPath('revoked_count',1);
        $this->getJson('/profile/munkamenetek')->assertOk()->assertJsonPath('current.auth_method','password_recovery');
        $this->identity($user->fresh());$this->postJson('/profile/munkamenetek/egyebek',$body)->assertUnprocessable();
        $this->assertSame(1,$user->accessEvents()->where('action','sessions_revoked')->count());
    }

    public function test_outer_rollback_preserves_sessions_recovery_code_and_audit(): void
    {
        $user=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $current=$this->identity($user);$this->identity($user);
        $code=implode('-',str_split(bin2hex(random_bytes(16)),8));
        DB::table('mfa_recovery_codes')->insert(['user_id'=>$user->id,'mfa_version'=>$user->mfa_version,'code_hash'=>hash('sha256',$code)]);
        try{DB::transaction(function()use($current,$code){app(SessionRegistry::class)->revokeOthersConfirmed($current,'password',$code,true);throw new \RuntimeException('rollback');});}
        catch(\RuntimeException $error){$this->assertSame('rollback',$error->getMessage());}
        $this->assertSame(0,AuthSession::whereNotNull('revoked_at')->count());
        $this->assertSame(0,DB::table('mfa_recovery_codes')->whereNotNull('used_at')->count());
        $this->assertSame(0,$user->accessEvents()->count());$this->assertSame((int)$user->access_version,(int)$user->fresh()->access_version);
    }

    public function test_a_revoked_initiator_cannot_close_another_session(): void
    {
        $user=User::factory()->create()->fresh();$other=$this->identity($user);$this->actingAs($user);
        AuthSession::whereKey(session(SessionRegistry::KEY))->update(['revoked_at'=>now(),'state'=>'revoked']);
        $this->postJson('/profile/munkamenetek/'.$this->reference($other).'/megszuntetes',['confirmed'=>1])->assertUnauthorized();
        $this->assertTrue(AuthSession::findOrFail($this->reference($other))->revoked_at===null);
    }

    public function test_guests_and_unusable_accounts_cannot_use_the_page(): void
    {
        $this->get('/profile/munkamenetek')->assertRedirect(route('login'));
        $this->postJson('/profile/munkamenetek/egyebek',['current_password'=>'password','confirmed'=>1])->assertUnauthorized();
        foreach([['password_change_required'=>true],['email_verified_at'=>null,'email_verification_required'=>true],['deactivated_at'=>now()]] as $state){
            $user=User::factory()->create($state)->fresh();$this->actingAs($user)->getJson('/profile/munkamenetek')->assertStatus($user->isActive()?403:401);
        }
    }

    public function test_a_selected_session_that_expires_before_submit_is_safely_closed_once(): void
    {
        $user=User::factory()->create()->fresh();$other=$this->identity($user);$id=$this->reference($other);
        $this->actingAs($user);AuthSession::whereKey($id)->update(['expires_at'=>now()->subSecond()]);
        $url='/profile/munkamenetek/'.$id.'/megszuntetes';
        $this->postJson($url,['current_password'=>'password'])->assertOk()->assertJsonPath('revoked_count',1);
        $this->postJson($url,['current_password'=>'password'])->assertOk()->assertJsonPath('revoked_count',0);
        $this->getJson('/profile/munkamenetek')->assertOk()->assertJsonPath('active_count',1);
    }

    public function test_bulk_with_no_remaining_other_record_still_fences_a_previously_verified_login(): void
    {
        $user=User::factory()->create()->fresh();$this->actingAs($user);
        $current=session(SessionRegistry::KEY);$old=session()->getId();$version=(int)$user->access_version;
        $this->postJson('/profile/munkamenetek/egyebek',['current_password'=>'password','confirmed'=>1])->assertOk()->assertJsonPath('revoked_count',0);
        $this->assertSame($version+1,(int)$user->fresh()->access_version);
        $this->assertSame($current,session(SessionRegistry::KEY));$this->assertNotSame($old,session()->getId());
        $this->getJson('/profile/munkamenetek')->assertOk()->assertJsonPath('active_count',1);
        $this->assertSame(0,$user->accessEvents()->where('action','sessions_revoked')->count());
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->identity($user); // Credentials verified against the version preceding the bulk action.
    }

    public function test_bulk_with_no_remaining_other_record_renews_the_confirmed_mfa_method(): void
    {
        $user=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $this->actingAs($user);MfaState::prove($this->sessionRequest($user),$user);
        $code=implode('-',str_split(bin2hex(random_bytes(16)),8));
        DB::table('mfa_recovery_codes')->insert(['user_id'=>$user->id,'mfa_version'=>$user->mfa_version,'code_hash'=>hash('sha256',$code)]);
        $this->postJson('/profile/munkamenetek/egyebek',['current_password'=>'password','factor'=>$code,'recovery'=>1,'confirmed'=>1])->assertOk()->assertJsonPath('revoked_count',0);
        $this->getJson('/profile/munkamenetek')->assertOk()->assertJsonPath('current.auth_method','password_recovery');
        $this->assertSame(1,DB::table('mfa_recovery_codes')->whereNotNull('used_at')->count());
    }

    public function test_client_supplied_owner_or_keep_reference_never_changes_the_action_scope(): void
    {
        $user=User::factory()->create(['role'=>'admin'])->fresh();$other=$this->identity($user);$foreign=User::factory()->create()->fresh();$this->actingAs($user);
        $this->postJson('/profile/munkamenetek/'.$this->reference($other).'/megszuntetes',['confirmed'=>1,'user_id'=>$foreign->id])->assertUnprocessable();
        $this->postJson('/profile/munkamenetek/egyebek',['confirmed'=>1,'current_password'=>'password','current_session_id'=>$this->reference($other)])->assertUnprocessable();
        $this->assertSame(0,AuthSession::whereNotNull('revoked_at')->count());
    }

    public function test_single_requires_fresh_password_every_time_and_preserves_every_other_access(): void
    {
        $user=User::factory()->create()->fresh();$target=$this->identity($user);$other=$this->identity($user);$pending=$this->identity($user);
        AuthSession::whereKey($this->reference($pending))->update(['state'=>'mfa_pending']);
        DB::table('password_reset_tokens')->insert(['email'=>$user->email,'token'=>'existing-token-marker','created_at'=>now()]);
        $this->actingAs($user);$current=session(SessionRegistry::KEY);$version=(int)$user->access_version;
        $url='/profile/munkamenetek/'.$this->reference($target).'/megszuntetes';
        $this->withSession(['auth.password_confirmed_at'=>now()->timestamp])->postJson($url,[])->assertUnprocessable();
        $this->postJson($url,['current_password'=>'wrong'])->assertUnprocessable();
        $this->postJson($url,['current_password'=>'password'])->assertOk()->assertJsonPath('revoked_count',1);
        $this->assertSame($version,(int)$user->fresh()->access_version);$this->assertSame($current,session(SessionRegistry::KEY));
        foreach([$current,$this->reference($other),$this->reference($pending)] as $id)$this->assertNull(AuthSession::findOrFail($id)->revoked_at);
        $this->assertDatabaseHas('password_reset_tokens',['email'=>$user->email,'token'=>'existing-token-marker']);
        $this->postJson('/profile/munkamenetek/'.$this->reference($other).'/megszuntetes',[])->assertUnprocessable();
        $this->assertSame('single',$user->accessEvents()->where('action','sessions_revoked')->firstOrFail()->changes['scope']);
    }

    public function test_single_mfa_and_cross_operation_replay_are_rejected_without_a_reusable_grant(): void
    {
        config(['mfa.limits.sensitive'=>30,'mfa.limits.factor'=>30]);
        $user=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $target=$this->identity($user);$second=$this->identity($user);$this->actingAs($user);MfaState::prove($this->sessionRequest($user),$user);
        $url='/profile/munkamenetek/'.$this->reference($target).'/megszuntetes';$body=['current_password'=>'password'];
        $this->postJson($url,$body)->assertUnprocessable();$this->postJson($url,$body+['factor'=>'bad'])->assertUnprocessable();
        $expired=\OTPHP\TOTP::createFromSecret($user->mfa_secret,new MfaClock())->at(now()->subMinutes(3)->timestamp);
        $this->postJson($url,$body+['factor'=>$expired])->assertUnprocessable();
        $code=\OTPHP\TOTP::createFromSecret($user->mfa_secret,new MfaClock())->at(now()->timestamp);
        $this->postJson($url,$body+['factor'=>$code])->assertOk()->assertJsonPath('revoked_count',1);
        $this->postJson('/profile/munkamenetek/'.$this->reference($second).'/megszuntetes',$body+['factor'=>$code])->assertUnprocessable();
        $this->postJson('/profile/munkamenetek/egyebek',$body+['factor'=>$code,'confirmed'=>1])->assertUnprocessable();
        $this->travel(31)->seconds();$code=\OTPHP\TOTP::createFromSecret($user->mfa_secret,new MfaClock())->at(now()->timestamp);
        $this->postJson('/profile/munkamenetek/egyebek',$body+['factor'=>$code,'confirmed'=>1])->assertOk();
        $new=$this->identity($user->fresh());$this->postJson('/profile/munkamenetek/'.$this->reference($new).'/megszuntetes',$body+['factor'=>$code])->assertUnprocessable();
    }

    public function test_single_recovery_is_once_only_and_rollback_restores_both_factor_and_revocation(): void
    {
        $user=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
        $current=$this->identity($user);$target=$this->identity($user);$second=$this->identity($user);
        $code=implode('-',str_split(bin2hex(random_bytes(16)),8));
        DB::table('mfa_recovery_codes')->insert(['user_id'=>$user->id,'mfa_version'=>$user->mfa_version,'code_hash'=>hash('sha256',$code)]);
        try{DB::transaction(function()use($current,$target,$code){app(SessionRegistry::class)->revokeOtherConfirmed($current,$this->reference($target),'password',$code,true);throw new \RuntimeException('rollback');});}
        catch(\RuntimeException $error){$this->assertSame('rollback',$error->getMessage());}
        $this->assertNull(AuthSession::findOrFail($this->reference($target))->revoked_at);$this->assertSame(0,DB::table('mfa_recovery_codes')->whereNotNull('used_at')->count());
        $this->assertSame(0,$user->accessEvents()->count());
        $this->actingAs($user);MfaState::prove($this->sessionRequest($user),$user);
        $body=['current_password'=>'password','factor'=>$code,'recovery'=>1];
        $this->postJson('/profile/munkamenetek/'.$this->reference($target).'/megszuntetes',$body)->assertOk();
        $this->getJson('/profile/munkamenetek')->assertOk()->assertJsonPath('current.auth_method','password_recovery');
        $this->postJson('/profile/munkamenetek/'.$this->reference($second).'/megszuntetes',$body)->assertUnprocessable();
        $this->assertSame(1,DB::table('mfa_recovery_codes')->whereNotNull('used_at')->count());
    }

    public function test_revocation_attempt_budget_is_shared_by_targets_modes_and_both_routes_and_expires(): void
    {
        $user=User::factory()->create()->fresh();$one=$this->identity($user);$two=$this->identity($user);$this->actingAs($user);
        for($i=0;$i<5;$i++){
            $url=$i%2?'/profile/munkamenetek/egyebek':'/profile/munkamenetek/'.$this->reference($i%3?$one:$two).'/megszuntetes';
            $body=['current_password'=>'wrong','factor'=>'invalid','recovery'=>$i%2];if($i%2)$body['confirmed']=1;
            $this->postJson($url,$body)->assertUnprocessable();
        }
        $url='/profile/munkamenetek/'.$this->reference($one).'/megszuntetes';
        $this->postJson($url,['current_password'=>'password'])->assertStatus(429)->assertHeader('Retry-After');
        $this->postJson('/profile/munkamenetek/egyebek',['current_password'=>'password','confirmed'=>1])->assertStatus(429);
        $this->assertSame(0,AuthSession::whereNotNull('revoked_at')->count());
        $this->travel(61)->seconds();$this->postJson($url,['current_password'=>'password'])->assertOk();
    }

    public static function limiterResponses(): array
    {
        return [[false,429],[true,429],[false,204],[true,204],[false,503],[true,503]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('limiterResponses')]
    public function test_a_direct_limiter_response_never_reaches_a_revocation_command(bool $bulk,int $status): void
    {
        $user=User::factory()->create()->fresh();$target=$this->identity($user);$this->actingAs($user);
        \Illuminate\Support\Facades\RateLimiter::for('mfa-sensitive',fn()=>response('', $status)->header('X-Limiter-Decision','stop'));
        $url=$bulk?'/profile/munkamenetek/egyebek':'/profile/munkamenetek/'.$this->reference($target).'/megszuntetes';
        $body=['current_password'=>'password'];if($bulk)$body['confirmed']=1;
        $response=$this->postJson($url,$body);
        $this->assertNull(AuthSession::findOrFail($this->reference($target))->revoked_at,'A limiter közvetlen válasza ellenére megtörtént a visszavonás.');
        $response->assertStatus($status)->assertHeader('X-Limiter-Decision','stop');
        $this->assertSame(0,$user->accessEvents()->where('action','sessions_revoked')->count());
        $this->assertSame((int)$user->access_version,(int)$user->fresh()->access_version);
    }

    public function test_an_unlimited_limiter_does_not_replace_the_required_reauthentication(): void
    {
        $user=User::factory()->create()->fresh();$target=$this->identity($user);$this->actingAs($user);
        \Illuminate\Support\Facades\RateLimiter::for('mfa-sensitive',fn()=>\Illuminate\Cache\RateLimiting\Limit::none());
        $url='/profile/munkamenetek/'.$this->reference($target).'/megszuntetes';
        $this->postJson($url,[])->assertUnprocessable();
        $this->postJson($url,['current_password'=>'password'])->assertOk()->assertJsonPath('revoked_count',1);
    }

    public static function revocationModes(): array { return [[false],[true]]; }

    #[\PHPUnit\Framework\Attributes\DataProvider('revocationModes')]
    public function test_expiration_during_password_verification_cannot_commit_a_revocation(bool $bulk): void
    {
        $this->freezeTime();
        $user=User::factory()->create()->fresh();$target=$this->identity($user);$this->actingAs($user);
        AuthSession::whereKey(session(SessionRegistry::KEY))->update(['expires_at'=>now()->addSecond()]);
        \Illuminate\Support\Facades\Hash::partialMock()->shouldReceive('check')->once()->andReturnUsing(function(){
            $this->travel(2)->seconds();return true;
        });
        $body=['current_password'=>'password'];if($bulk)$body['confirmed']=1;
        $url=$bulk?'/profile/munkamenetek/egyebek':'/profile/munkamenetek/'.$this->reference($target).'/megszuntetes';
        $response=$this->postJson($url,$body);
        $this->assertNull(AuthSession::findOrFail($this->reference($target))->revoked_at,'A hitelesítés közben lejárt kezdeményező visszavonást commitolt.');
        $response->assertUnauthorized();
        $this->assertSame((int)$user->access_version,(int)$user->fresh()->access_version);
        $this->assertSame(0,$user->accessEvents()->where('action','sessions_revoked')->count());
    }
}
