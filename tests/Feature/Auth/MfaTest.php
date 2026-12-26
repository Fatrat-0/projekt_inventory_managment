<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\{Mfa, UserAccess};
use App\Support\{MfaClock, MfaState};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Auth, Crypt, DB, Hash};
use OTPHP\TOTP;
use Tests\TestCase;

final class MfaTest extends TestCase
{
    use RefreshDatabase;
    private const PASSWORD = 'MFA test account password';
    private function account(string $role = 'worker'): User
    {
        return User::factory()->create(['role' => $role, 'password' => Hash::make(self::PASSWORD)])->fresh();
    }
    private function enabled(string $role = 'worker'): User
    {
        $user = $this->account($role);
        $user->forceFill(['mfa_secret' => TOTP::generate(new MfaClock(), 32)->getSecret(), 'mfa_confirmed_at' => now(), 'mfa_version' => 1])->save();
        return $user;
    }
    private function code(User $user): string { return TOTP::createFromSecret($user->mfa_secret, new MfaClock())->at(now()->timestamp); }
    private function login(User $user, bool $remember = false): void
    {
        Auth::forgetGuards();
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD, 'remember' => $remember])->assertRedirect(route(MfaState::active($user) ? 'mfa.challenge' : 'mfa.setup'));
        $this->assertGuest();
    }
    private function enroll(User $user): array
    {
        $this->actingAs($user)->post('/mfa/beallitas', ['current_password' => self::PASSWORD])->assertRedirect(route('mfa.setup'));
        $flow = session('mfa.enrollment'); $secret = Crypt::decryptString($flow['secret']);
        $this->withCookie(config('session.cookie'), session()->getId());
        $code = TOTP::createFromSecret($secret, new MfaClock())->at(now()->timestamp);
        $response = $this->post('/mfa/aktivalas', ['code' => $code])->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        return $response->viewData('codes');
    }
    public function test_optional_enrollment_encryption_hashes_and_one_time_display(): void
    {
        $user = $this->account(); $codes = $this->enroll($user); $fresh = $user->fresh();
        $this->assertTrue(MfaState::active($fresh)); $this->assertCount(10, $codes);
        $this->assertTrue(count(array_unique($codes)) === 10);
        $this->assertFalse(hash_equals($fresh->mfa_secret, $fresh->getRawOriginal('mfa_secret')));
        $this->assertArrayNotHasKey('mfa_secret', $fresh->toArray());
        foreach ($codes as $code) $this->assertDatabaseHas('mfa_recovery_codes', ['user_id' => $user->id, 'code_hash' => hash('sha256', $code)]);
        $this->assertFalse(session()->has('mfa.enrollment'));
        $profile = $this->get(route('profile.security'));
        $this->assertSame(200, $profile->status());
        $this->assertTrue(str_contains($profile->getContent(), 'data-remaining-codes>10</p>'));
        $this->assertFalse(str_contains($profile->getContent(), $codes[0]));
        $this->post('/mfa/aktivalas', ['code' => $this->code($fresh)])->assertSessionHasErrors('mfa');
    }
    public function test_login_is_pending_without_remember_cookie_or_login_event_until_second_factor(): void
    {
        $user = $this->enabled('admin');
        \Illuminate\Support\Facades\Event::fake([\Illuminate\Auth\Events\Login::class]);
        $response = $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD, 'remember' => true]);
        $response->assertRedirect(route('mfa.challenge')); $this->assertGuest();
        \Illuminate\Support\Facades\Event::assertNotDispatched(\Illuminate\Auth\Events\Login::class);
        $this->assertFalse(collect($response->headers->getCookies())->contains(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_')));
        $this->post('/mfa/ellenorzes', ['code' => $this->code($user)])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        \Illuminate\Support\Facades\Event::assertDispatched(\Illuminate\Auth\Events\Login::class);
        $this->assertTrue(MfaState::valid(request(), $user->fresh()));
    }
    public function test_business_html_json_pdf_and_writes_are_blocked_before_mfa(): void
    {
        $user = $this->enabled('admin'); $this->actingAs($user)->getJson('/read-access')->assertForbidden();
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->getJson('/riportok/termekstatisztika.pdf')->assertUnauthorized();
        $this->postJson('/users', ['name' => 'Forbidden'])->assertUnauthorized();
        $this->assertDatabaseCount('users', 1);
    }
    public function test_totp_is_single_use_across_new_challenges(): void
    {
        $user = $this->enabled(); $code = $this->code($user); $this->login($user);
        $this->post('/mfa/ellenorzes', ['code' => $code])->assertRedirect('/dashboard');
        $this->post('/logout'); $this->login($user->fresh());
        $this->post('/mfa/ellenorzes', ['code' => $code])->assertSessionHasErrors('mfa'); $this->assertGuest();
        $this->travel(31)->seconds();
        $this->post('/mfa/ellenorzes', ['code' => $this->code($user->fresh())])->assertRedirect('/dashboard');
    }
    public function test_recovery_code_is_hashed_account_bound_and_single_use(): void
    {
        $user = $this->account(); $codes = $this->enroll($user); $other = $this->enabled();
        $this->post('/logout'); $this->login($other);
        $this->post('/mfa/ellenorzes', ['code' => $codes[0], 'recovery' => true])->assertSessionHasErrors('mfa');
        $this->post('/mfa/megszakitas'); $this->login($user->fresh());
        $this->post('/mfa/ellenorzes', ['code' => $codes[0], 'recovery' => true])->assertRedirect('/dashboard');
        $this->post('/logout'); $this->login($user->fresh());
        $this->post('/mfa/ellenorzes', ['code' => $codes[0], 'recovery' => true])->assertSessionHasErrors('mfa');
    }
    public function test_changed_or_expired_challenge_never_authenticates(): void
    {
        $user = $this->enabled(); $this->login($user); $this->travel(301)->seconds();
        $this->post('/mfa/ellenorzes', ['code' => $this->code($user)])->assertRedirect(route('login'))->assertSessionHas('status',\App\Support\SessionTimeouts::message('mfa_timeout')); $this->assertGuest();
        $this->login($user); $user->access_version++; $user->save();
        $this->post('/mfa/ellenorzes', ['code' => $this->code($user)])->assertRedirect(route('login'))->assertSessionHas('status',\App\Support\SessionTimeouts::message('security_change')); $this->assertGuest();
    }
    public function test_role_policy_and_deactivation_changes_invalidate_pending_login(): void
    {
        $user = $this->enabled(); $this->login($user);
        config(['mfa.required_roles' => ['admin']]);
        $this->post('/mfa/ellenorzes', ['code' => $this->code($user)])->assertSessionHasErrors('mfa');
        $this->login($user); $user->deactivated_at = now(); $user->save();
        $this->post('/mfa/ellenorzes', ['code' => $this->code($user)])->assertSessionHasErrors('mfa'); $this->assertGuest();
    }
    public function test_policy_is_opt_in_and_required_accounts_can_only_enroll(): void
    {
        $user = $this->account('admin'); $this->assertFalse(MfaState::required($user));
        config(['mfa.required_roles' => ['admin', 'manager']]); $this->login($user);
        $this->get('/mfa/beallitas')->assertOk(); $this->getJson('/read-access')->assertUnauthorized();
        $this->post('/mfa/beallitas', ['current_password' => self::PASSWORD])->assertRedirect(route('mfa.setup'));
        $this->assertGuest();
    }
    public function test_policy_change_invalidates_an_existing_session(): void
    {
        $user = $this->account('admin'); $this->actingAs($user)->get('/dashboard')->assertOk();
        config(['mfa.required_roles' => ['admin']]);
        $this->get('/dashboard')->assertRedirect(route('mfa.setup')); $this->assertGuest();
    }
    public function test_setup_is_session_bound_expiring_and_cancel_does_not_activate(): void
    {
        $user = $this->account(); $this->actingAs($user)->post('/mfa/beallitas', ['current_password' => self::PASSWORD]);
        $this->travel(301)->seconds();
        $this->post('/mfa/aktivalas', ['code' => '123456'])->assertSessionHasErrors('mfa');
        $this->assertFalse(MfaState::active($user->fresh()));
        $this->post('/mfa/beallitas', ['current_password' => self::PASSWORD]);
        session()->regenerate();
        $this->post('/mfa/aktivalas', ['code' => '123456'])->assertSessionHasErrors('mfa');
        $this->post('/mfa/megszakitas')->assertRedirect(route('profile.security'));
        $this->assertFalse(MfaState::active($user->fresh()));
    }
    public function test_sensitive_codes_are_not_flashed_to_old_input(): void
    {
        $user = $this->enabled(); $this->login($user);
        $this->from('/mfa/ellenorzes')->post('/mfa/ellenorzes', ['code' => 'invalid-private-code'])->assertSessionHasErrors('mfa');
        $this->assertNull(session()->getOldInput('code'));
    }
    public function test_replacement_does_not_remove_old_factor_before_confirmation(): void
    {
        $user = $this->enabled(); $this->login($user); $this->post('/mfa/ellenorzes', ['code' => $this->code($user)]);
        $original = $user->getRawOriginal('mfa_secret'); $this->travel(31)->seconds();
        $this->post('/mfa/beallitas', ['current_password' => self::PASSWORD, 'factor' => $this->code($user)])->assertRedirect(route('mfa.setup'));
        $this->assertTrue(hash_equals($original, $user->fresh()->getRawOriginal('mfa_secret')));
        $this->post('/mfa/aktivalas', ['code' => '000000'])->assertSessionHasErrors('mfa');
        $this->assertTrue(hash_equals($original, $user->fresh()->getRawOriginal('mfa_secret')));
    }
    public function test_regeneration_revokes_old_codes_and_access_versions(): void
    {
        $user = $this->account(); $codes = $this->enroll($user); $before = $user->fresh();
        $this->travel(31)->seconds();
        $response = $this->post('/mfa/muvelet/codes', ['current_password' => self::PASSWORD, 'factor' => $this->code($before), 'confirmed' => true])->assertOk();
        $this->assertCount(10, $response->viewData('codes'));
        $this->assertGreaterThan($before->access_version, $user->fresh()->access_version);
        $this->assertDatabaseMissing('mfa_recovery_codes', ['code_hash' => hash('sha256', $codes[0])]);
        $this->assertTrue(MfaState::valid(request(), $user->fresh()));
    }
    public function test_disable_requires_both_factors_and_policy_allows_it_only_when_optional(): void
    {
        $user = $this->account(); $this->enroll($user); $this->travel(31)->seconds(); $fresh = $user->fresh();
        config(['mfa.required_roles' => ['worker']]);
        // Establish a fresh policy-bound session before testing the operation itself.
        MfaState::prove(request(), $fresh);
        session()->save();
        $this->post('/mfa/muvelet/disable', ['current_password' => self::PASSWORD, 'factor' => $this->code($fresh), 'confirmed' => true])->assertSessionHasErrorsIn('mfaDisable', 'mfa');
        $this->assertTrue(MfaState::active($user->fresh()));
        config(['mfa.required_roles' => []]); MfaState::prove(request(), $fresh);
        session()->save();
        $this->post('/mfa/muvelet/disable', ['current_password' => 'wrong', 'factor' => $this->code($fresh), 'confirmed' => true])->assertSessionHasErrorsIn('mfaDisable', 'mfa');
        $this->post('/mfa/muvelet/disable', ['current_password' => self::PASSWORD, 'factor' => $this->code($fresh), 'confirmed' => true])->assertRedirect(route('profile.security'));
        $this->assertFalse(MfaState::active($user->fresh())); $this->assertDatabaseCount('mfa_recovery_codes', 0);
    }
    public function test_admin_recovery_is_not_self_service_or_a_password_reset_bypass(): void
    {
        $admin = $this->account('admin'); $target = $this->enabled();
        $payload = ['current_password' => self::PASSWORD, 'lock_version' => $target->lock_version, 'reason' => 'lost_authenticator', 'identity_verified' => true, 'confirmed' => true];
        $this->actingAs($admin)->post('/mfa/helyreallitas/'.$target->id, $payload)->assertRedirect(route('users.show', $target));
        $fresh = $target->fresh(); $this->assertTrue($fresh->mfa_recovery_required && $fresh->password_reset_required);
        $this->assertFalse(MfaState::active($fresh)); $this->assertGreaterThan($target->access_version, $fresh->access_version);
        $this->post('/mfa/helyreallitas/'.$admin->id, [...$payload, 'lock_version' => $admin->lock_version])->assertForbidden();
        $this->assertFalse($admin->fresh()->mfa_recovery_required);
    }
    public function test_non_admin_recovery_is_forbidden_and_identity_confirmation_is_required(): void
    {
        $manager = $this->account('manager'); $target = $this->enabled();
        $payload = ['current_password' => self::PASSWORD, 'lock_version' => $target->lock_version, 'reason' => 'lost_authenticator', 'confirmed' => true];
        $this->actingAs($manager)->post('/mfa/helyreallitas/'.$target->id, $payload)->assertForbidden();
        $this->actingAs($this->account('admin'))->post('/mfa/helyreallitas/'.$target->id, $payload)->assertSessionHasErrorsIn('mfaAdmin', 'identity_verified');
        $this->assertTrue(MfaState::active($target->fresh()));
    }
    public function test_same_account_attempt_limit_survives_new_challenges(): void
    {
        $user = $this->enabled(); $this->login($user);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/mfa/ellenorzes', ['code' => 'not-a-code'])->assertSessionHasErrors('mfa');
            $this->post('/mfa/megszakitas'); $this->login($user);
        }
        $this->post('/mfa/ellenorzes', ['code' => $this->code($user)])->assertStatus(429);
        $this->assertDatabaseHas('user_access_events', ['user_id' => $user->id, 'action' => 'mfa_throttled']);
        $this->assertNull($user->fresh()->deactivated_at);
    }
    public function test_intended_target_is_internal_and_preserves_filters(): void
    {
        $user = $this->enabled('admin'); $this->withSession(['url.intended' => '/products?search=alpha&per_page=50']); $this->login($user);
        $this->post('/mfa/ellenorzes', ['code' => $this->code($user)])->assertRedirect('/products?search=alpha&per_page=50');
        $this->post('/logout'); $this->travel(31)->seconds(); $this->withSession(['url.intended' => 'https://attacker.example/']); $this->login($user->fresh());
        $this->post('/mfa/ellenorzes', ['code' => $this->code($user)])->assertRedirect('/dashboard');
    }
    public function test_force_reset_and_email_changes_do_not_remove_mfa(): void
    {
        $user = $this->enabled(); $original = $user->getRawOriginal('mfa_secret');
        DB::transaction(function () use ($user) { UserAccess::revoke($user); $user->password_reset_required = true; $user->save(); });
        $this->assertTrue(hash_equals($original, $user->fresh()->getRawOriginal('mfa_secret')));
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertSessionHasErrors('email'); $this->assertGuest();
    }
    public function test_readiness_and_emergency_are_closed_by_default(): void
    {
        $this->account('admin'); $this->artisan('mfa:readiness')->assertSuccessful();
        config(['mfa.required_roles' => ['admin']]); $this->artisan('mfa:readiness')->assertFailed();
        $this->artisan('mfa:emergency-recovery', ['user' => 1])->assertFailed();
    }

    public function test_mfa_precedes_first_password_and_email_restrictions_without_bypassing_them(): void
    {
        $user = $this->enabled(); $user->forceFill(['password_change_required' => true, 'email_verified_at' => null])->save();
        $this->login($user);
        $this->get('/elso-bejelentkezes')->assertRedirect(route('login'));
        $this->post('/mfa/ellenorzes', ['code' => $this->code($user)])->assertRedirect(route('password.setup'));
        $this->get('/elso-bejelentkezes')->assertOk();
        $this->getJson('/read-access')->assertForbidden();
    }

    public function test_password_recovery_does_not_clear_administrative_mfa_recovery_requirement(): void
    {
        $user = $this->account(); $user->forceFill(['mfa_recovery_required' => true, 'password_reset_required' => true])->save();
        \Illuminate\Support\Facades\Notification::fake();
        $token = null;
        DB::transaction(fn () => app(\App\Services\AccountActions::class)->issue($user, 'forced_password'));
        \Illuminate\Support\Facades\Notification::assertSentOnDemand(\App\Notifications\AccountActionLink::class, function ($notification) use (&$token) {
            $token = basename(parse_url($notification->toMail(null)->actionUrl, PHP_URL_PATH)); return true;
        });
        app(\App\Services\AccountActions::class)->redeem($token, 'A completely new recovery phrase 2026');
        $this->assertFalse($user->fresh()->password_reset_required);
        $this->assertTrue($user->fresh()->mfa_recovery_required);
        $this->post('/login', ['email' => $user->email, 'password' => 'A completely new recovery phrase 2026'])->assertRedirect(route('mfa.setup'));
        $this->assertGuest(); $this->getJson('/read-access')->assertUnauthorized();
    }

    public function test_existing_session_proof_cannot_survive_access_or_mfa_version_change(): void
    {
        $user = $this->enabled('admin'); $this->login($user); $this->post('/mfa/ellenorzes', ['code' => $this->code($user)]);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get('/dashboard')->assertOk();
        DB::transaction(function () use ($user) { $current=User::whereKey($user->id)->lockForUpdate()->firstOrFail(); UserAccess::revoke($current); $current->mfa_version++; $current->save(); });
        $this->getJson('/read-access')->assertUnauthorized();
    }

    public function test_unreadable_enrollment_is_cleared_without_a_get_redirect_loop(): void
    {
        $user = $this->account(); $this->actingAs($user)->post('/mfa/beallitas', ['current_password' => self::PASSWORD]);
        $flow = session('mfa.enrollment'); $flow['secret'] = 'unreadable-ciphertext';
        session()->put('mfa.enrollment', $flow); session()->save();
        $this->withCookie(config('session.cookie'), session()->getId());
        $response = $this->get('/mfa/beallitas')->assertOk();
        $this->assertTrue(str_contains($response->getContent(), 'A beállítás nem olvasható.'));
        $this->assertNull(session('mfa.enrollment'));
        $this->assertFalse(MfaState::active($user->fresh()));
    }

    public function test_unreadable_active_secret_never_produces_a_success_or_sensitive_error(): void
    {
        $user = $this->enabled();
        DB::table('users')->where('id', $user->id)->update(['mfa_secret' => 'unreadable-ciphertext']);
        $this->login($user->fresh());
        $this->post('/mfa/ellenorzes', ['code' => '123456'])->assertSessionHasErrors('mfa');
        $this->assertGuest();
        $this->assertFalse(str_contains(json_encode(session('errors')->getBag('default')->all()), 'unreadable-ciphertext'));
    }

    public function test_security_notification_contains_no_secret_or_recovery_code(): void
    {
        $user = $this->enabled();
        $mail = (new \App\Notifications\MfaChanged('mfa_enabled'))->toMail($user);
        $html = view($mail->view['html'], $mail->viewData)->render();
        $this->assertTrue(str_contains($html, 'Kétlépcsős hitelesítés bekapcsolva'));
        $this->assertFalse(str_contains($html, $user->mfa_secret));
        $this->assertFalse(str_contains($html, 'otpauth://'));
    }

    public function test_active_admin_recovery_requires_a_new_factor_in_addition_to_password(): void
    {
        $admin = $this->enabled('admin'); $target = $this->enabled();
        $this->login($admin); $this->post('/mfa/ellenorzes', ['code' => $this->code($admin)]);
        $this->withCookie(config('session.cookie'), session()->getId());
        $payload = ['current_password' => self::PASSWORD, 'lock_version' => $target->lock_version, 'reason' => 'lost_authenticator', 'identity_verified' => true, 'confirmed' => true];
        $this->post('/mfa/helyreallitas/'.$target->id, $payload)->assertSessionHasErrorsIn('mfaAdmin', 'mfa');
        $this->assertFalse($target->fresh()->mfa_recovery_required);
        $this->travel(31)->seconds();
        $this->post('/mfa/helyreallitas/'.$target->id, [...$payload, 'factor' => $this->code($admin)])->assertRedirect(route('users.show', $target));
        $this->assertTrue($target->fresh()->mfa_recovery_required);
    }

    public function test_no_setup_or_one_time_code_response_is_cacheable_and_admin_json_has_no_secret(): void
    {
        $user = $this->account();
        $this->actingAs($user)->get('/mfa/beallitas')->assertHeader('Cache-Control', 'no-store, private');
        $this->enroll($user);
        $this->assertArrayNotHasKey('mfa_secret', $user->fresh()->jsonSerialize());
        $this->assertArrayNotHasKey('mfa_last_step', $user->fresh()->jsonSerialize());
        $this->get('/mfa/beallitas')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_migration_rollback_refuses_to_drop_active_mfa_data(): void
    {
        $user = $this->enabled();
        $migration = require database_path('migrations/2026_12_17_000001_add_multi_factor_authentication.php');
        try { $migration->down(); $this->fail('Aktív MFA-adatot nem törölhet a visszavonás.'); }
        catch (\RuntimeException $exception) { $this->assertTrue(str_contains($exception->getMessage(), 'nem vonható vissza')); }
        $this->assertTrue(MfaState::active($user->fresh()));
    }

    public function test_rollback_of_factor_consumption_cannot_create_an_authenticated_session(): void
    {
        $user = $this->enabled(); $this->login($user); $code = $this->code($user);
        DB::beginTransaction();
        try {
            app(Mfa::class)->verify(request(), $code, false);
            $this->assertGuest();
        } finally { DB::rollBack(); }
        $this->assertGuest(); $this->assertNull($user->fresh()->mfa_last_step);
        app(Mfa::class)->verify(request(), $code, false);
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->mfa_last_step);
    }

    public function test_mfa_csrf_expiry_drops_pending_state_without_replaying_or_flashing_code(): void
    {
        $request = \Illuminate\Http\Request::create('/mfa/ellenorzes', 'POST', ['code' => 'private-test-input']);
        $session = app('session')->driver('array'); $session->start(); $session->put('mfa.pending', ['user' => 999]);
        $request->setLaravelSession($session); $request->setUserResolver(fn () => null);
        $request->setRouteResolver(fn () => app('router')->getRoutes()->getByName('mfa.verify'));
        $exception = new \Symfony\Component\HttpKernel\Exception\HttpException(419, '', new \Illuminate\Session\TokenMismatchException());
        $response = app(\Illuminate\Contracts\Debug\ExceptionHandler::class)->render($request, $exception);
        $this->assertSame(303, $response->getStatusCode()); $this->assertSame(route('login'), $response->headers->get('Location'));
        $this->assertFalse($session->has('mfa.pending'));
        $this->assertFalse($session->hasOldInput('code'));
    }

    public function test_partial_mfa_state_never_falls_back_to_password_only_access(): void
    {
        foreach (['mfa_secret', 'mfa_confirmed_at'] as $missing) {
            $user = $this->enabled('admin'); $user->forceFill([$missing => null])->save();
            $this->assertTrue(MfaState::needed($user->fresh()));
            $this->assertFalse(\App\Support\AccountState::usable($user->fresh()));
            $this->assertSame('Hitelesítő-helyreállítás szükséges', \App\Support\AccountState::label($user->fresh()));
            $this->assertFalse(UserAccess::usableAdmins()->whereKey($user->id)->exists());
            $this->actingAs($user)->getJson('/read-access')->assertForbidden();
            Auth::forgetGuards();
        }
    }

    public function test_partial_mfa_cannot_be_replaced_with_password_alone_but_admin_can_restrict_and_recover_it(): void
    {
        $user = $this->enabled(); $user->forceFill(['mfa_secret' => null])->save();
        $this->actingAs($user)->post('/mfa/beallitas', ['current_password' => self::PASSWORD])->assertSessionHasErrors('mfa');
        $this->assertFalse(session()->has('mfa.enrollment'));
        $admin = $this->account('admin');
        $this->actingAs($admin)->post('/mfa/helyreallitas/'.$user->id, ['current_password' => self::PASSWORD,
            'lock_version' => $user->lock_version, 'identity_verified' => true, 'confirmed' => true, 'reason' => 'lost_authenticator'])->assertRedirect(route('users.show', $user));
        $this->assertTrue($user->fresh()->mfa_recovery_required && $user->fresh()->password_reset_required);
    }

    public function test_valid_email_with_encoded_colon_does_not_break_provisioning(): void
    {
        $user = $this->account(); $user->email = 'mfa%3Aproba@example.test'; $user->save();
        $this->assertTrue(\Illuminate\Support\Facades\Validator::make(['email' => $user->email], ['email' => 'email'])->passes());
        $this->actingAs($user)->post('/mfa/beallitas', ['current_password' => self::PASSWORD])->assertRedirect(route('mfa.setup'));
        $this->withCookie(config('session.cookie'), session()->getId());
        $response = $this->get('/mfa/beallitas');
        $this->assertSame(200, $response->status()); // Do not dump a secret-bearing HTML response on failure.
        $this->assertTrue(str_contains($response->getContent(), 'data-mfa-qr'));
    }

    public function test_rolled_back_setup_does_not_leave_an_enrollment_in_the_session(): void
    {
        $user = $this->account(); $this->actingAs($user)->get('/mfa/beallitas')->assertOk();
        DB::beginTransaction();
        try {
            app(Mfa::class)->start(request(), self::PASSWORD);
            $this->assertFalse(session()->has('mfa.enrollment'));
        } finally { DB::rollBack(); }
        $this->assertFalse(session()->has('mfa.enrollment'));
    }

    public function test_account_label_explains_required_mfa_and_recovery_before_access(): void
    {
        $user = $this->account('worker');
        config(['mfa.required_roles' => ['worker']]);
        $this->assertSame('Kétlépcsős hitelesítés beállítása szükséges', \App\Support\AccountState::label($user));
        $user->forceFill(['mfa_recovery_required' => true])->save();
        $this->assertSame('Új hitelesítő beállítása szükséges', \App\Support\AccountState::label($user));
        $this->assertFalse(\App\Support\AccountState::usable($user));
    }

    public function test_modal_json_regeneration_returns_codes_only_once_without_session_storage(): void
    {
        $user=$this->account(); $old=$this->enroll($user); $this->travel(31)->seconds();
        $response=$this->postJson(route('mfa.sensitive','codes'), ['current_password'=>self::PASSWORD,'factor'=>$this->code($user->fresh()),'confirmed'=>true]);
        $this->assertSame(200,$response->status());
        $this->assertCount(10,$response->json('codes'));
        $this->assertTrue(str_contains($response->headers->get('Cache-Control'),'no-store'));
        $codes=$response->json('codes');
        $this->assertFalse(str_contains(json_encode(session()->all()),$codes[0]));
        $this->assertDatabaseMissing('mfa_recovery_codes',['code_hash'=>hash('sha256',$old[0])]);
        $html=$this->get(route('profile.security'))->getContent();
        $this->assertFalse(str_contains($html,$codes[0]));
    }

    public function test_modal_validation_errors_are_scoped_and_never_flash_secrets(): void
    {
        $user=$this->account(); $this->enroll($user); $this->travel(31)->seconds();
        $this->from(route('profile.security'))->post(route('mfa.sensitive','codes'),['current_password'=>'wrong-secret','factor'=>'000000','confirmed'=>true])
            ->assertRedirect(route('profile.security'))->assertSessionHasErrorsIn('mfaCodes','mfa');
        $this->assertFalse(session()->hasOldInput('factor'));
        $this->assertFalse(session()->hasOldInput('current_password'));
        $this->assertSame(10,DB::table('mfa_recovery_codes')->where('user_id',$user->id)->whereNull('used_at')->count());
        $this->assertTrue(MfaState::active($user->fresh()));
    }

    public function test_security_page_reports_low_and_empty_code_stock_without_showing_values(): void
    {
        $user=$this->account(); $codes=$this->enroll($user);
        foreach ([3,0] as $remaining) {
            DB::table('mfa_recovery_codes')->where('user_id',$user->id)->whereNotIn('id',DB::table('mfa_recovery_codes')->where('user_id',$user->id)->whereNull('used_at')->orderBy('id')->limit($remaining)->pluck('id'))->update(['used_at'=>now()]);
            $response=$this->get(route('profile.security'));
            $this->assertSame(200,$response->status());
            $html=$response->getContent();
            $this->assertTrue(str_contains($html,'data-remaining-codes>'.$remaining.'</p>'));
            $this->assertTrue(str_contains($html,$remaining ? 'Kevés helyreállítási kód maradt.' : 'Nincs megmaradt helyreállítási kód.'));
            $this->assertFalse(str_contains($html,$codes[0]));
        }
    }
}
