<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\{Mfa,SessionRegistry};
use App\Support\{MfaClock,MfaState};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,Crypt,DB,Hash};
use Tests\TestCase;

final class MfaLifecycleEdgeTest extends TestCase
{
    use RefreshDatabase;
    private const PASSWORD='Lifecycle test account password';

    private function account(): User
    {
        return User::factory()->create(['password'=>Hash::make(self::PASSWORD)])->fresh();
    }

    public function test_cancelled_authenticated_enrollment_cannot_be_activated_from_a_recreated_old_payload(): void
    {
        config(['session.driver'=>'database']); app('session')->forgetDrivers(); app()->forgetInstance('session.store'); Auth::forgetGuards();
        $user=$this->account(); $this->post('/login',['email'=>$user->email,'password'=>self::PASSWORD])->assertRedirect('/dashboard');
        $this->post('/mfa/beallitas',['current_password'=>self::PASSWORD])->assertRedirect(route('mfa.setup'));
        $oldId=session()->getId(); $reference=session(SessionRegistry::KEY);
        $secret=Crypt::decryptString(session('mfa.enrollment.secret'));
        $payload=DB::table('sessions')->where('id',$oldId)->value('payload');
        $this->assertTrue(is_string($payload));
        $this->post('/mfa/megszakitas')->assertRedirect(route('profile.security'));
        $this->get('/profile')->assertOk();
        DB::table('sessions')->updateOrInsert(['id'=>$oldId],['user_id'=>$user->id,'payload'=>$payload,'last_activity'=>time()]);
        $code=\OTPHP\TOTP::createFromSecret($secret,new MfaClock())->at(now()->timestamp);
        Auth::forgetGuards(); $response=$this->withCookie(config('session.cookie'),$oldId)->post('/mfa/aktivalas',['code'=>$code]);
        $response->assertRedirect(route('login'));
        $this->assertFalse(MfaState::configured($user->fresh()));
        $this->assertSame(0,$user->accessEvents()->where('action','mfa_enabled')->count());
        $this->assertSame(1,\App\Models\AuthSession::whereKey($reference)->whereNull('revoked_at')->count());
    }

    public static function malformedStates(): array
    {
        return [['text'],['incomplete'],['wrong-type']];
    }

    public function test_cancel_also_invalidates_a_delayed_enrollment_start_from_the_old_authenticated_payload(): void
    {
        config(['session.driver'=>'database']); app('session')->forgetDrivers(); app()->forgetInstance('session.store'); Auth::forgetGuards();
        $user=$this->account();$this->post('/login',['email'=>$user->email,'password'=>self::PASSWORD])->assertRedirect('/dashboard');
        $oldId=session()->getId();$reference=session(SessionRegistry::KEY);
        $payload=DB::table('sessions')->where('id',$oldId)->value('payload');$this->assertTrue(is_string($payload));
        $this->post('/mfa/megszakitas')->assertRedirect(route('profile.security'));
        $this->assertSame($reference,session(SessionRegistry::KEY));$this->assertFalse($oldId===session()->getId());
        DB::table('sessions')->updateOrInsert(['id'=>$oldId],['user_id'=>$user->id,'payload'=>$payload,'last_activity'=>time()]);
        Auth::forgetGuards();$this->withCookie(config('session.cookie'),$oldId)->post('/mfa/beallitas',['current_password'=>self::PASSWORD])->assertRedirect(route('login'));
        $this->assertFalse(MfaState::configured($user->fresh()));
    }

    public static function malformedProofs(): array { return [['object'],['numeric-time']]; }

    #[\PHPUnit\Framework\Attributes\DataProvider('malformedProofs')]
    public function test_malformed_mfa_proof_requires_reauthentication(string $case): void
    {
        $user=$this->account();$user->forceFill(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->save();
        $this->actingAs($user);$request=Request::create('/profile');$request->setLaravelSession(app('session.store'));
        MfaState::prove($request,$user);
        if($case==='object')$request->session()->put('mfa.proof',new \stdClass());
        else $request->session()->put('mfa.proof.at',(string)now()->timestamp);
        $this->assertFalse(MfaState::valid($request,$user));
    }

    public function test_cancel_after_completed_activation_does_not_disable_mfa_or_delete_recovery_codes(): void
    {
        $user=$this->account();$this->actingAs($user)->post('/mfa/beallitas',['current_password'=>self::PASSWORD]);
        $secret=Crypt::decryptString(session('mfa.enrollment.secret'));
        $code=\OTPHP\TOTP::createFromSecret($secret,new MfaClock())->at(now()->timestamp);
        $this->post('/mfa/aktivalas',['code'=>$code])->assertOk();
        $version=(int)$user->fresh()->mfa_version;
        $this->post('/mfa/megszakitas')->assertRedirect(route('profile.security'));
        $this->assertTrue(MfaState::active($user->fresh()));$this->assertSame($version,(int)$user->fresh()->mfa_version);
        $this->assertSame(10,DB::table('mfa_recovery_codes')->where('user_id',$user->id)->whereNull('used_at')->count());
        $this->get('/profile')->assertOk();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('malformedStates')]
    public function test_malformed_pending_state_is_discarded_without_a_server_error(string $case): void
    {
        $user=$this->account();$this->actingAs($user);
        $request=Request::create('/mfa/ellenorzes');$request->setLaravelSession(app('session.store'));$request->setUserResolver(fn()=>$user);
        $data=match($case){'text'=>'old-format','incomplete'=>['user'=>$user->id],default=>['user'=>[]]};
        $request->session()->put('mfa.pending',$data);
        $this->assertTrue(app(Mfa::class)->pending($request)===null);
        $this->assertFalse($request->session()->has('mfa.pending'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('malformedStates')]
    public function test_malformed_enrollment_is_discarded_without_a_server_error(string $case): void
    {
        $user=$this->account();$this->actingAs($user);
        $request=Request::create('/mfa/beallitas');$request->setLaravelSession(app('session.store'));$request->setUserResolver(fn()=>$user);
        $data=match($case){'text'=>'old-format','incomplete'=>['user'=>$user->id],default=>[
            'user'=>$user->id,'access'=>(int)$user->access_version,'version'=>(int)$user->mfa_version,
            'policy'=>MfaState::policy(),'at'=>now()->timestamp,'expires'=>now()->timestamp+300,
            'session'=>hash('sha256',$request->session()->getId()),'secret'=>[]]};
        $request->session()->put('mfa.enrollment',$data);
        $this->assertTrue(app(Mfa::class)->enrollment($request)===null);
        $this->assertFalse($request->session()->has('mfa.enrollment'));
    }
}
