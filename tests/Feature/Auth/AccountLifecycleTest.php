<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\{AccountActions, UserAccess};
use App\Notifications\AccountActionLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Notification};
use Tests\TestCase;

final class AccountLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function issue(User $user, string $purpose = 'invite', ?string $email = null): string
    {
        Notification::fake();
        config(['mail.default' => 'array']);
        DB::transaction(fn () => app(AccountActions::class)->issue($user->fresh(), $purpose, $email));
        $notification = null;
        Notification::assertSentOnDemand(AccountActionLink::class, function ($sent) use (&$notification) { $notification = $sent; return true; });
        $url = $notification->toMail(null)->actionUrl;
        return basename(parse_url($url, PHP_URL_PATH));
    }

    public function test_unverified_account_is_blocked_on_business_html_json_and_pdf(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'admin']);
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('verification.notice'));
        $this->getJson('/read-access')->assertForbidden();
        $this->getJson('/riportok/termekstatisztika.pdf')->assertForbidden();
        $this->get('/verify-email')->assertOk();
    }

    public function test_transition_exemption_never_falsifies_verified_at_and_cannot_apply_to_new_accounts(): void
    {
        $legacy = User::factory()->unverified()->create(['role' => 'admin', 'email_verification_required' => false]);
        $this->actingAs($legacy)->get('/dashboard')->assertOk();
        $this->assertNull($legacy->fresh()->email_verified_at);
        config(['account_security.email_policy' => 'required']);
        $this->get('/dashboard')->assertRedirect(route('verification.notice'));
    }

    public function test_invitation_get_is_scanner_safe_post_sets_password_and_verifies_only_invited_mailbox(): void
    {
        $user = User::factory()->unverified()->create(['password_change_required' => true]);
        $token = $this->issue($user);
        $this->get('/fiokmuvelet/'.$token)->assertOk();
        $this->assertNull(DB::table('account_actions')->first()->consumed_at);
        $this->post('/fiokmuvelet/'.$token, ['password' => 'egy hosszú új jelmondat', 'password_confirmation' => 'egy hosszú új jelmondat'])->assertRedirect(route('login'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertFalse((bool) $user->fresh()->password_change_required);
        $this->assertTrue(Hash::check('egy hosszú új jelmondat', $user->fresh()->password));
        $this->post('/fiokmuvelet/'.$token, ['password' => 'egy másik hosszú jelmondat', 'password_confirmation' => 'egy másik hosszú jelmondat'])->assertSessionHasErrors('link');
    }

    public function test_resend_expiry_inactivation_and_access_version_invalidate_tokens(): void
    {
        $user = User::factory()->unverified()->create();
        $old = $this->issue($user, 'verify');
        $new = $this->issue($user, 'verify');
        $this->post('/fiokmuvelet/'.$old)->assertSessionHasErrors('link');
        $this->travel(61)->minutes();
        $this->post('/fiokmuvelet/'.$new)->assertSessionHasErrors('link');
        $this->travelBack();
        $token = $this->issue($user, 'verify');
        $user->increment('access_version');
        $this->post('/fiokmuvelet/'.$token)->assertSessionHasErrors('link');
        $user->refresh();
        $token = $this->issue($user, 'verify');
        $user->forceFill(['deactivated_at' => now()])->save();
        $this->post('/fiokmuvelet/'.$token)->assertSessionHasErrors('link');
    }

    public function test_forced_reset_revokes_access_and_old_password_cannot_unlock_it(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create();
        Notification::fake();
        app(UserAccess::class)->forcePassword($admin, $target, (int) $target->refresh()->lock_version, 'compromised');
        $this->assertTrue((bool) $target->fresh()->password_reset_required);
        $this->assertGreaterThan($target->access_version, $target->fresh()->access_version);
        $this->actingAs($target->fresh())->withSession([\App\Http\Middleware\EnsureActiveSession::VERSION_KEY => $target->fresh()->access_version])->put('/password', ['current_password' => 'password', 'password' => 'egy hosszú új jelmondat', 'password_confirmation' => 'egy hosszú új jelmondat'])->assertRedirect(route('password.request'));
        $this->assertTrue((bool) $target->fresh()->password_reset_required);
    }

    public function test_unicode_passphrases_are_not_truncated_and_legacy_bcrypt_remains_valid(): void
    {
        $prefix = str_repeat('árvíz ', 16);
        $hash = Hash::make($prefix.'első');
        $this->assertTrue(Hash::check($prefix.'első', $hash));
        $this->assertFalse(Hash::check($prefix.'második', $hash));
        $this->assertTrue(Hash::check('legacy-password', password_hash('legacy-password', PASSWORD_BCRYPT, ['cost' => 4])));
    }

    public function test_last_usable_admin_cannot_be_forced_out(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(UserAccess::class)->forcePassword($admin, $admin, (int) $admin->refresh()->lock_version, 'compromised');
    }

    public function test_account_detail_renders_security_history(): void
    {
        $this->withoutExceptionHandling();
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create();
        $this->issue($target, 'verify');
        $this->actingAs($admin)->get('/users/'.$target->id)->assertOk();
    }

    public function test_all_twenty_one_pdf_routes_block_unverified_accounts_before_resource_binding(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'admin']);
        $this->actingAs($user);
        $routes = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->filter(function ($route) {
            $action = $route->getActionName();
            return str_contains($action, 'ReportPdfController@') ||
                (str_contains($action, 'ExportController@') && str_ends_with($action, 'Pdf')) ||
                $route->getName() === 'shipments.pdf';
        });
        $this->assertCount(21, $routes);
        foreach ($routes as $route) {
            $params = array_fill_keys($route->parameterNames(), 1);
            foreach ([0, 1] as $preview) {
                $this->getJson(route($route->getName(), $params + ['preview' => $preview]))->assertForbidden();
                $this->get(route($route->getName(), $params + ['preview' => $preview]))->assertRedirect(route('verification.notice'));
            }
        }
    }

    public function test_force_password_requires_recent_admin_confirmation_and_preserves_last_admin(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $worker = User::factory()->create();
        $data = ['lock_version' => $worker->fresh()->lock_version, 'reason' => 'compromised'];
        $this->actingAs($admin)->postJson('/users/'.$worker->id.'/force-password', $data)->assertStatus(423);
        $this->assertFalse((bool) $worker->fresh()->password_reset_required);
        $this->withSession(['auth.password_confirmed_at' => time()])->post('/users/'.$worker->id.'/force-password', $data)
            ->assertRedirect(route('users.show', $worker));
        $this->assertTrue((bool) $worker->fresh()->password_reset_required);
        $this->postJson('/users/'.$admin->id.'/force-password', ['lock_version' => $admin->fresh()->lock_version, 'reason' => 'compromised'])
            ->assertUnprocessable()->assertJsonValidationErrors('user');
        $this->assertTrue($admin->fresh()->isUsableAdministrator());
    }

    public function test_rollback_never_sends_an_activation_mail(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        try {
            DB::transaction(function () use ($user) {
                app(AccountActions::class)->issue($user->fresh(), 'invite');
                throw new \RuntimeException('Szándékos izolált rollback.');
            });
        } catch (\RuntimeException) {}
        Notification::assertNothingSent();
        $this->assertDatabaseCount('account_actions', 0);
    }

    public function test_email_change_cannot_claim_an_address_taken_after_the_link_was_issued(): void
    {
        $user = User::factory()->create();
        $token = $this->issue($user, 'email_change', 'later-taken@example.test');
        User::factory()->create(['email' => 'later-taken@example.test']);
        $this->post('/fiokmuvelet/'.$token)->assertSessionHasErrors('link');
        $this->assertSame($user->email, $user->fresh()->email);
    }

    public function test_verification_ignores_irrelevant_malformed_password_input(): void
    {
        $user = User::factory()->unverified()->create();
        $passwordHash = $user->password;
        $token = $this->issue($user, 'verify');
        $this->postJson('/fiokmuvelet/'.$token, ['password' => ['invalid-shape']])->assertRedirect(route('login'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertSame($passwordHash, $user->fresh()->password);
    }

    public function test_transition_migration_never_exempts_preexisting_pending_accounts(): void
    {
        $ready = User::factory()->unverified()->create();
        $pending = User::factory()->unverified()->create(['password_change_required' => true]);
        \Illuminate\Support\Facades\Schema::table('users', fn ($table) => $table->dropColumn(['email_verification_required', 'password_reset_required']));
        $migration = require database_path('migrations/2026_12_15_000001_add_account_lifecycle_state.php');
        $migration->up();
        $this->assertFalse($ready->fresh()->email_verification_required);
        $this->assertTrue($pending->fresh()->email_verification_required);
        $pending->forceFill(['password_change_required' => false])->save();
        $this->assertFalse(\App\Support\AccountState::emailAllowed($pending->fresh()));
        $this->assertNull($ready->fresh()->email_verified_at);
        $this->assertNull($pending->fresh()->email_verified_at);
    }

    public function test_pending_email_can_be_cancelled_without_changing_the_login_address(): void
    {
        $user = User::factory()->create();
        $token = $this->issue($user, 'email_change', 'pending-cancel@example.test');
        $this->actingAs($user)->get('/profile')->assertSee('pending-cancel@example.test');
        $this->post('/profile/pending-email/cancel')->assertRedirect(route('profile.edit'));
        $this->get('/profile')->assertDontSee('pending-cancel@example.test');
        $this->post('/fiokmuvelet/'.$token)->assertSessionHasErrors('link');
        $this->assertSame($user->email, $user->fresh()->email);
    }

    public function test_token_cannot_be_redirected_to_a_different_account_with_forged_body_fields(): void
    {
        $owner = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();
        $token = $this->issue($owner, 'verify');
        $this->post('/fiokmuvelet/'.$token, ['user_id' => $other->id, 'email' => $other->email])->assertRedirect(route('login'));
        $this->assertTrue($owner->fresh()->hasVerifiedEmail());
        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_bound_broker_token_cannot_reset_a_new_owner_of_the_same_email(): void
    {
        Notification::fake();
        config(['mail.default' => 'array']);
        $original = User::factory()->create(['email' => 'bound-owner@example.test']);
        DB::transaction(fn () => app(\App\Services\PasswordLinks::class)->send($original->fresh()));
        $token = null;
        Notification::assertSentTo($original, \Illuminate\Auth\Notifications\ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token; return true;
        });
        // Simulate address reassignment without relying on normal revocation to delete the old row.
        $original->forceFill(['email' => 'bound-former@example.test'])->save();
        $replacement = User::factory()->create(['email' => 'bound-owner@example.test']);
        $hash = $replacement->password;
        $this->assertTrue(\Illuminate\Support\Facades\Password::tokenExists($replacement, $token));
        $this->post('/reset-password', ['email' => $replacement->email, 'token' => $token,
            'password' => 'nem alkalmazható új jelmondat', 'password_confirmation' => 'nem alkalmazható új jelmondat'])
            ->assertSessionHasErrors('email');
        $this->assertSame($hash, $replacement->fresh()->password);
    }

    public function test_failed_mail_delivery_does_not_undo_a_force_reset(): void
    {
        Notification::fake();
        config(['mail.default' => 'log']);
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create();
        app(UserAccess::class)->forcePassword($admin, $target, $target->fresh()->lock_version, 'compromised');
        Notification::assertNothingSent();
        $this->assertTrue($target->fresh()->password_reset_required);
        $this->assertDatabaseHas('account_actions', ['user_id' => $target->id, 'delivery' => 'failed']);
        $this->assertTrue($admin->fresh()->isUsableAdministrator());
    }

    public function test_login_never_redirects_to_an_external_intended_url(): void
    {
        $user = User::factory()->create();
        $this->withSession(['url.intended' => 'https://attacker.example/collect'])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
    }
}
