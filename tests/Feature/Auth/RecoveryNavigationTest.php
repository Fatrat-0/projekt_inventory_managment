<?php
namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\{AccountActions, PasswordLinks, UserAccess};
use App\Notifications\AccountActionLink;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Notification};
use Tests\TestCase;

final class RecoveryNavigationTest extends TestCase
{
    use RefreshDatabase;

    private function requestLink(User $user): void
    {
        $this->post('/forgot-password', ['email'=>$user->email])->assertRedirect(route('password.request'))
            ->assertSessionHas('status', \App\Http\Controllers\Auth\PasswordResetLinkController::PUBLIC_STATUS);
    }

    public function test_root_and_logout_use_auth_navigation_and_no_welcome_page(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $user=User::factory()->create();
        $this->actingAs($user)->get('/')->assertRedirect(route('dashboard'));
        $this->post('/logout')->assertRedirect(route('login'))->assertSessionHas('status','Sikeresen kijelentkeztél.');
        $this->get('/')->assertRedirect(route('login'));
        $this->get('/login')->assertDontSee('Laravel')->assertSee('Hozzáférés helyreállítása');
    }

    public function test_root_routes_restricted_states_and_revoked_sessions_safely(): void
    {
        $user=User::factory()->unverified()->create();
        $this->actingAs($user)->get('/')->assertRedirect(route('verification.notice'));
        $user->forceFill(['password_change_required'=>true])->save();
        $this->get('/')->assertRedirect(route('password.setup'));
        $user->increment('access_version');
        $this->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_login_failure_is_generic_for_unknown_inactive_and_forced_accounts(): void
    {
        $normal=User::factory()->create();
        $inactive=User::factory()->create(['deactivated_at'=>now()]);
        $forced=User::factory()->create(['password_reset_required'=>true]);
        foreach ([[$normal->email,'wrong'],[$inactive->email,'password'],[$forced->email,'password'],['unknown@example.test','wrong']] as [$email,$password]) {
            $this->post('/login',compact('email','password'))->assertSessionHasErrors(['email'=>'A bejelentkezés nem sikerült. Ellenőrizd az e-mail-címedet és a jelszavadat.']);
            $this->assertGuest();
        }
        $this->get('/login')->assertSee('Elfelejtetted a jelszavad, vagy új jelszóbeállító hivatkozásra van szükséged?');
    }

    public function test_public_forced_recovery_preserves_access_revocation_and_does_not_rotate_live_links(): void
    {
        Notification::fake();
        $user=User::factory()->create(['password_reset_required'=>true,'password_change_required'=>true]);
        $before=$user->fresh()->access_version;
        $this->requestLink($user);
        $first=DB::table('account_actions')->sole();
        $this->requestLink($user);
        $this->assertDatabaseCount('account_actions',1);
        $this->assertSame('forced_password',$first->purpose);
        $this->assertTrue($user->fresh()->password_reset_required);
        $this->assertSame($before,$user->fresh()->access_version);
        Notification::assertSentOnDemandTimes(AccountActionLink::class,1);
        $event=$user->accessEvents()->where('action','recovery_requested')->sole();
        $this->assertSame('public_unverified',$event->changes['source']);
        $this->assertStringContainsString('Nem hitelesített',$event->actorLabel());
    }

    public function test_expired_forced_link_can_be_replaced_and_only_the_new_link_unlocks(): void
    {
        Notification::fake();
        $user=User::factory()->create(['password_reset_required'=>true,'password_change_required'=>true]);
        $this->requestLink($user);
        $token=null;
        Notification::assertSentOnDemand(AccountActionLink::class,function($mail)use(&$token){$token=basename(parse_url($mail->toMail(null)->actionUrl,PHP_URL_PATH));return true;});
        $expires=DB::table('account_actions')->first()->expires_at;
        $this->travel(61)->minutes();
        $this->get('/fiokmuvelet/'.$token)->assertSee('A hivatkozás lejárt vagy érvénytelen')->assertSee('Új hivatkozás igénylése')->assertDontSee($user->email);
        $this->requestLink($user);
        $this->assertDatabaseCount('account_actions',2);
        $this->assertSame($expires,DB::table('account_actions')->oldest('id')->first()->expires_at);
        $password='új önálló biztonsági jelmondat';
        $this->post('/fiokmuvelet/'.$token,['password'=>$password,'password_confirmation'=>$password])->assertSessionHasErrors('link');
        $new=null;
        Notification::assertSentOnDemand(AccountActionLink::class,function($mail)use(&$new,$token){
            $candidate=basename(parse_url($mail->toMail(null)->actionUrl,PHP_URL_PATH));
            if($candidate===$token)return false; $new=$candidate; return true;
        });
        $this->post('/fiokmuvelet/'.$new,['password'=>$password,'password_confirmation'=>$password])->assertRedirect(route('login'));
        $this->assertFalse($user->fresh()->password_reset_required);
        $this->post('/login',['email'=>$user->email,'password'=>$password])->assertRedirect(route('dashboard'));
    }

    public function test_explicit_invitation_temporary_password_and_unverified_accounts_have_distinct_recovery(): void
    {
        Notification::fake();
        $admin=User::factory()->create(['role'=>'admin']);
        foreach(['link','temporary'] as $mode) {
            $user=app(UserAccess::class)->create($admin,['name'=>'Tesztfiók','email'=>$mode.'@example.test','role'=>'worker','password_delivery'=>$mode,'password'=>'hosszú ideiglenes tesztjelszó','memberships'=>[]]);
            $this->requestLink($user);
            if($mode==='link') $this->assertDatabaseHas('account_actions',['user_id'=>$user->id,'purpose'=>'invite']);
            else {
                $this->assertSame(0,DB::table('account_actions')->where('user_id',$user->id)->count());
                $this->assertDatabaseHas('password_reset_tokens',['account_id'=>$user->id]);
            }
        }
        $unverified=User::factory()->unverified()->create();
        $this->requestLink($unverified);
        $this->assertDatabaseHas('password_reset_tokens',['account_id'=>$unverified->id]);
        $this->assertNull($unverified->fresh()->email_verified_at);
    }

    public function test_pending_email_does_not_receive_a_public_recovery_link(): void
    {
        Notification::fake();
        $user=User::factory()->create();
        DB::transaction(fn()=>app(AccountActions::class)->issue($user,'email_change','pending-address@example.test'));
        $this->post('/forgot-password',['email'=>'pending-address@example.test'])->assertRedirect(route('password.request'));
        $this->assertDatabaseCount('password_reset_tokens',0);
        $this->requestLink($user);
        Notification::assertSentTo($user,ResetPassword::class);
        $this->assertSame($user->email,$user->fresh()->email);
    }

    public function test_valid_broker_link_is_preserved_beyond_the_short_cooldown_and_expires_normally(): void
    {
        Notification::fake();
        $user=User::factory()->create();
        $this->requestLink($user);
        $first=DB::table('password_reset_tokens')->sole();
        $this->travel(2)->minutes();
        $this->requestLink($user);
        $this->assertSame($first->token,DB::table('password_reset_tokens')->sole()->token);
        Notification::assertSentToTimes($user,ResetPassword::class,1);
        $this->travel(61)->minutes();
        $this->requestLink($user);
        $this->assertNotSame($first->token,DB::table('password_reset_tokens')->sole()->token);
        Notification::assertSentToTimes($user,ResetPassword::class,2);
    }

    public function test_failed_and_stalled_delivery_can_retry_after_cooldown(): void
    {
        Notification::fake();
        $user=User::factory()->create(['password_reset_required'=>true]);
        $this->requestLink($user);
        DB::table('account_actions')->update(['delivery'=>'failed']);
        $this->requestLink($user);
        $this->assertDatabaseCount('account_actions',1);
        $this->travel(61)->seconds();
        $this->requestLink($user);
        $this->assertDatabaseCount('account_actions',2);
        DB::table('account_actions')->whereNull('consumed_at')->update(['delivery'=>'pending']);
        $this->travel(301)->seconds();
        $this->requestLink($user);
        $this->assertDatabaseCount('account_actions',3);
    }

    public function test_public_responses_are_identical_even_when_mail_transport_is_unavailable(): void
    {
        Notification::fake(); config(['mail.default'=>'log']);
        $user=User::factory()->create();
        foreach([$user->email,'nobody@example.test'] as $email) $this->post('/forgot-password',['email'=>$email])->assertRedirect(route('password.request'))->assertSessionHasNoErrors()->assertSessionHas('status',\App\Http\Controllers\Auth\PasswordResetLinkController::PUBLIC_STATUS);
        Notification::assertNothingSent();
    }

    public function test_recovery_limits_are_by_normalized_email_and_never_change_account_state(): void
    {
        Notification::fake();
        $user=User::factory()->create();
        for($i=0;$i<6;$i++) $this->post('/forgot-password',['email'=>strtoupper($user->email)])->assertRedirect(route('password.request'));
        $this->post('/forgot-password',['email'=>$user->email])->assertStatus(429);
        $this->assertFalse($user->fresh()->password_reset_required);
        Notification::assertSentToTimes($user,ResetPassword::class,1);
    }

    public function test_malformed_and_oversized_inputs_do_not_send_or_crash(): void
    {
        Notification::fake();
        foreach([['invalid'],str_repeat('a',260).'@example.test'] as $email) $this->postJson('/forgot-password',['email'=>$email])->assertUnprocessable();
        Notification::assertNothingSent();
    }

    public function test_invalid_broker_page_does_not_echo_identity_and_offers_recovery(): void
    {
        $user=User::factory()->create();
        $this->get('/reset-password/test-only-invalid-token?email='.urlencode($user->email))->assertOk()->assertSee('Új hivatkozás igénylése')->assertDontSee($user->email)->assertDontSee('name="password"',false);
        $this->assertDatabaseCount('password_reset_tokens',0);
    }
    public function test_public_transport_failure_is_generic_and_can_retry_without_unlocking(): void
    {
        $user=User::factory()->create(['password_reset_required'=>true]);
        Notification::shouldReceive('send')->once()->andThrow(new \Symfony\Component\Mailer\Exception\TransportException('Isolated delivery error.'));
        $this->requestLink($user);
        $this->assertDatabaseHas('account_actions',['user_id'=>$user->id,'delivery'=>'failed','purpose'=>'forced_password']);
        $this->assertTrue($user->fresh()->password_reset_required);
        Notification::fake();
        $this->travel(61)->seconds();
        $this->requestLink($user);
        $this->assertDatabaseHas('account_actions',['user_id'=>$user->id,'delivery'=>'accepted','purpose'=>'forced_password']);
        $this->assertTrue($user->fresh()->password_reset_required);
    }

    public function test_normal_broker_reset_never_unlocks_a_forced_account_or_verifies_email(): void
    {
        Notification::fake();
        $user=User::factory()->unverified()->create();
        $this->requestLink($user);
        $token=null;
        Notification::assertSentTo($user,ResetPassword::class,function($mail)use(&$token){$token=$mail->token;return true;});
        $user->forceFill(['password_reset_required'=>true])->save();
        $this->post('/reset-password',['email'=>$user->email,'token'=>$token,'password'=>'hosszú új biztonsági jelmondat','password_confirmation'=>'hosszú új biztonsági jelmondat'])->assertForbidden();
        $this->assertTrue($user->fresh()->password_reset_required);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_source_and_global_limits_apply_across_different_email_addresses(): void
    {
        Notification::fake();
        config(['account_security.limits.recovery_source'=>2]);
        $this->post('/forgot-password',['email'=>'source-one@example.test'])->assertRedirect();
        $this->post('/forgot-password',['email'=>'source-two@example.test'])->assertRedirect();
        $this->post('/forgot-password',['email'=>'source-three@example.test'])->assertStatus(429);
        Notification::assertNothingSent();
    }

    public function test_global_budget_applies_across_different_sources_without_account_lockout(): void
    {
        Notification::fake(); config(['account_security.limits.recovery_global'=>2]);
        foreach([1,2] as $i) $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.'.$i])->post('/forgot-password',['email'=>'global-'.$i.'@example.test'])->assertRedirect();
        $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.3'])->post('/forgot-password',['email'=>'global-three@example.test'])->assertStatus(429);
        $this->assertDatabaseCount('users',0);
    }

    public function test_failed_broker_delivery_can_retry_after_cooldown_without_reusing_old_hash(): void
    {
        Notification::fake(); $user=User::factory()->create();
        $this->requestLink($user);
        $hash=DB::table('password_reset_tokens')->sole()->token;
        $event=$user->accessEvents()->where('action','account_delivery')->sole();
        $event->update(['changes'=>['status'=>'failed','source'=>'system','purpose'=>'password_reset']]);
        $this->travel(61)->seconds(); $this->requestLink($user);
        $this->assertNotSame($hash,DB::table('password_reset_tokens')->sole()->token);
        Notification::assertSentToTimes($user,ResetPassword::class,2);
    }

    public function test_expired_email_and_invitation_links_only_offer_generic_recovery_without_mutation(): void
    {
        Notification::fake();
        foreach(['invite','forced_password','verify','email_change'] as $purpose) {
            $user=User::factory()->unverified()->create();
            DB::transaction(fn()=>app(AccountActions::class)->issue($user,$purpose,$purpose==='email_change'?'new-address@example.test':null));
            $token=null;
            Notification::assertSentOnDemand(AccountActionLink::class,function($mail)use(&$token){$token=basename(parse_url($mail->toMail(null)->actionUrl,PHP_URL_PATH));return true;});
            Notification::fake();
            $before=DB::table('account_actions')->count();
            $this->travel(61)->minutes();
            $this->get('/fiokmuvelet/'.$token)->assertSee('A hivatkozás lejárt vagy érvénytelen')->assertSee('Új hivatkozás igénylése')->assertDontSee($user->email);
            $this->assertSame($before,DB::table('account_actions')->count());
            $this->assertNull($user->fresh()->email_verified_at);
            $this->travelBack();
        }
        $user=User::factory()->unverified()->create();
        $signed=\Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify',now()->subMinute(),['id'=>$user->id,'hash'=>sha1($user->email)]);
        $this->actingAs($user)->get($signed)->assertForbidden()->assertSee('A hivatkozás lejárt vagy érvénytelen')->assertDontSee($user->email);
        $this->assertNull($user->fresh()->email_verified_at);
        Notification::assertNothingSent();
    }

}
