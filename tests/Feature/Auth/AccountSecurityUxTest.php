<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\AccountActionLink;
use App\Services\{AccountActions, UserAccess};
use App\Support\{AccountState, SecurityMessage};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Notification};
use Tests\TestCase;

final class AccountSecurityUxTest extends TestCase
{
    use RefreshDatabase;

    public function test_force_reset_without_inline_or_recent_confirmation_does_nothing(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create();
        $this->actingAs($admin)->from('/users/'.$target->id)->post('/users/'.$target->id.'/force-password', [
            'lock_version' => $target->lock_version, 'reason' => 'administrator_request',
        ])->assertRedirect('/users/'.$target->id)->assertSessionHasErrors('current_password', errorBag: 'forcePassword');
        $this->assertFalse($target->fresh()->password_reset_required);
        $this->assertDatabaseCount('account_actions', 0);
        Notification::assertNothingSent();
    }

    public function test_inline_confirmation_revokes_sessions_and_sends_one_forced_mail_for_ready_and_pending_accounts(): void
    {
        Notification::fake();
        config(['mail.default' => 'array']);
        $admin = User::factory()->create(['role' => 'admin']);
        foreach ([false, true] as $pending) {
            $target = User::factory()->create(['password_change_required' => $pending, 'email_verified_at' => $pending ? null : now(), 'remember_token' => 'test-only-remember']);
            DB::transaction(fn () => app(AccountActions::class)->issue($target, 'invite'));
            $target->refresh();
            $before = $target->access_version;
            $version = $target->lock_version;
            $this->actingAs($admin)->post('/users/'.$target->id.'/force-password', [
                'lock_version' => $version, 'reason' => 'administrator_request', 'current_password' => 'password',
            ])->assertRedirect('/users/'.$target->id);
            $this->assertTrue($target->fresh()->password_reset_required);
            $this->assertSame($before + 1, $target->fresh()->access_version);
            $this->assertNotSame('test-only-remember', $target->fresh()->remember_token);
            $this->assertDatabaseHas('account_actions', ['user_id' => $target->id, 'purpose' => 'forced_password', 'delivery' => 'accepted']);
            $this->assertSame(1, $target->accessEvents()->where('action', 'force_password')->count());
            $this->postJson('/users/'.$target->id.'/force-password', ['lock_version' => $version, 'reason' => 'administrator_request'])->assertConflict();
            $this->assertSame(1, DB::table('account_actions')->where('user_id', $target->id)->where('purpose', 'forced_password')->count());
        }
        Notification::assertSentOnDemandTimes(AccountActionLink::class, 4);
    }

    public function test_wrong_inline_password_is_rejected_even_when_recent_confirmation_exists(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->post('/users/'.$target->id.'/force-password', [
            'lock_version' => $target->lock_version, 'reason' => 'compromised', 'current_password' => 'wrong-password',
        ])->assertSessionHasErrors('current_password', errorBag: 'forcePassword');
        $this->assertFalse($target->fresh()->password_reset_required);
        $this->assertNull(session('_old_input.current_password'));
        foreach ([['malformed'], str_repeat('x', 1025)] as $invalid) {
            $this->postJson('/users/'.$target->id.'/force-password', ['current_password' => $invalid])->assertUnprocessable();
            $this->postJson('/confirm-password', ['password' => $invalid])->assertUnprocessable();
        }
        $this->assertFalse($target->fresh()->password_reset_required);
        Notification::assertNothingSent();
    }

    public function test_force_attempts_are_throttled_before_password_validation(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create();
        $this->actingAs($admin);
        for ($i=0; $i<6; $i++) $this->postJson('/users/'.$target->id.'/force-password', [
            'current_password' => 'wrong-password', 'reason' => 'compromised', 'lock_version' => $target->lock_version,
        ])->assertUnprocessable();
        $this->postJson('/users/'.$target->id.'/force-password', ['current_password' => 'wrong-password'])->assertStatus(429);
        Notification::assertNothingSent();
    }

    public function test_security_mail_types_have_distinct_hungarian_html_and_plain_text_and_real_expiry(): void
    {
        $subjects = [];
        foreach (['invite', 'forced_password', 'verify', 'email_change', 'admin_password', 'password_reset'] as $purpose) {
            $content = SecurityMessage::content($purpose);
            $message = SecurityMessage::mail($purpose, 'http://localhost/test-only-link', 17);
            $subjects[] = $message->subject;
            $html = view($message->view['html'], $message->viewData)->render();
            $plain = view($message->view['text'], $message->viewData)->render();
            foreach ([$html, $plain] as $body) {
                $this->assertStringContainsString($content['title'], $body);
                $this->assertStringContainsString($content['button'], $body);
                $this->assertStringContainsString('17 percig', $body);
                $this->assertStringContainsString('Készletkezelő', $body);
                $this->assertStringNotContainsString('Laravel', $body);
            }
            $this->assertStringNotContainsString('<img', $html);
            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringContainsString('#4f46e5', $html);
        }
        $this->assertCount(6, array_unique($subjects));
    }

    public function test_action_expiry_and_action_page_title_follow_actual_purpose_and_stale_links_are_generic(): void
    {
        Notification::fake();
        config(['mail.default' => 'array', 'account_security.action_expire_minutes' => 17]);
        $user = User::factory()->create();
        $token = null;
        DB::transaction(fn () => app(AccountActions::class)->issue($user, 'forced_password'));
        Notification::assertSentOnDemand(AccountActionLink::class, function ($mail) use (&$token) {
            $message = $mail->toMail(null);
            $token = basename(parse_url($message->actionUrl, PHP_URL_PATH));
            $this->assertSame(17, $message->viewData['minutes']); return true;
        });
        $this->assertEqualsWithDelta(17 * 60, now()->diffInSeconds(DB::table('account_actions')->first()->expires_at), 2);
        $this->get('/fiokmuvelet/'.$token)->assertSee('Biztonsági jelszó beállítása')->assertSee('Új jelszó beállítása');
        $user->increment('access_version');
        $this->get('/fiokmuvelet/'.$token)->assertSee('A hivatkozás lejárt vagy érvénytelen')->assertDontSee('Új jelszó beállítása');
    }

    public function test_account_labels_use_the_policy_and_admin_totals_keep_their_meaning(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $legacy = User::factory()->unverified()->create(['email_verification_required' => false]);
        $pending = User::factory()->unverified()->create(['password_change_required' => true]);
        $unverified = User::factory()->unverified()->create();
        $this->assertSame('Használható', AccountState::label($legacy));
        $this->assertSame('Aktiválásra vár', AccountState::label($pending));
        $this->assertSame('E-mail-igazolás szükséges', AccountState::label($unverified));
        $this->actingAs($admin)->get('/users')->assertSee('Aktív fiókok')->assertSee('Aktiválásra vár')->assertSee('átmeneti hozzáférés');
        $this->get('/users/'.$pending->id)->assertSee('Aktiválásra vár')->assertSee('Adminisztratív állapot:');
        $this->get('/profile')->assertSee('E-mail-cím hitelesítve.');
        config(['account_security.email_policy' => 'required']);
        $this->assertSame('E-mail-igazolás szükséges', AccountState::label($legacy));
    }

    public function test_delivery_events_display_system_not_target_as_the_sender_without_rewriting_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create();
        $event = $target->accessEvents()->create(['actor_id' => $target->id, 'action' => 'account_delivery', 'changes' => ['status' => 'accepted'], 'occurred_at' => now()]);
        $this->assertSame('Végrehajtotta: Rendszer', $event->actorLabel());
        $this->actingAs($admin)->get('/users/'.$target->id)->assertSee('Végrehajtotta: Rendszer');
        $this->assertSame($target->id, $event->fresh()->actor_id);
    }
    public function test_transport_failure_preserves_revocation_and_manual_resend_uses_forced_purpose(): void
    {
        config(['mail.default' => 'array']);
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create();
        Notification::shouldReceive('send')->once()->andThrow(new \Symfony\Component\Mailer\Exception\TransportException('Isolated delivery failure.'));
        app(UserAccess::class)->forcePassword($admin, $target, $target->fresh()->lock_version, 'compromised');
        $this->assertTrue($target->fresh()->password_reset_required);
        $this->assertDatabaseHas('account_actions', ['user_id' => $target->id, 'purpose' => 'forced_password', 'delivery' => 'failed']);
        Notification::fake();
        app(UserAccess::class)->sendPasswordLink($admin, $target, $target->fresh()->lock_version);
        $latest = DB::table('account_actions')->where('user_id', $target->id)->latest('id')->first();
        $this->assertSame('forced_password', $latest->purpose);
        $this->assertSame('accepted', $latest->delivery);
        $this->assertTrue($target->fresh()->password_reset_required);
        $this->assertSame(1, $target->accessEvents()->where('action','force_password')->count());
        $this->assertSame(1, DB::table('account_actions')->where('user_id',$target->id)->whereNull('consumed_at')->count());
    }

    public function test_admin_help_link_uses_admin_mail_without_revoking_a_ready_account(): void
    {
        Notification::fake();
        config(['mail.default' => 'array']);
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create();
        $target->refresh();
        $version = $target->access_version;
        app(UserAccess::class)->sendPasswordLink($admin, $target, $target->lock_version);
        Notification::assertSentOnDemand(AccountActionLink::class, function ($notification) {
            $this->assertStringStartsWith('Jelszóbeállító hivatkozás', $notification->toMail(null)->subject);
            return true;
        });
        $this->assertFalse($target->fresh()->password_reset_required);
        $this->assertSame($version, $target->fresh()->access_version);
        $this->assertDatabaseHas('password_reset_tokens', ['account_id' => $target->id, 'account_access_version' => $version]);
    }

}
