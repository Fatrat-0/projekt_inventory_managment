<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\AuthFeedback;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

final class AuthFeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_types_have_distinct_explicit_icons_and_unknown_types_are_information(): void
    {
        foreach (['success' => 'check-circle', 'info' => 'info', 'warning' => 'warning', 'error' => 'error'] as $type => $icon) {
            $this->assertSame($icon, AuthFeedback::appearance($type)[0]);
            $html = Blade::render('<x-alert :type="$type">Változatlan üzenet</x-alert>', compact('type'));
            $this->assertStringContainsString('data-feedback-type="'.$type.'"', $html);
            $this->assertStringContainsString('Változatlan üzenet', $html);
        }
        $this->assertSame('info', AuthFeedback::type('unknown'));
        foreach (['idle_timeout', 'absolute_timeout', 'revoked', null] as $reason) {
            $this->assertSame('info', AuthFeedback::terminationType($reason));
        }
        $this->assertSame('warning', AuthFeedback::terminationType('mfa_timeout'));
    }

    public function test_expired_login_feedback_is_warning_and_only_email_is_restored(): void
    {
        $response = $this->withSession(['status' => 'A bejelentkezési űrlap lejárt.', 'status_type' => 'warning',
            '_old_input' => ['email' => 'test@example.test']])->get('/login');
        $response->assertOk()->assertSee('data-feedback-type="warning"', false)
            ->assertSee('value="test@example.test"', false)->assertDontSee('data-feedback-type="success"', false);
        $this->assertNull(session()->getOldInput('password'));
        $this->assertMatchesRegularExpression('/name="password"[^>]*autofocus/s', $response->getContent());
    }

    public function test_logout_producer_assigns_success_metadata(): void
    {
        $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect(route('login'))
            ->assertSessionHas('status_type', 'success')->assertSessionHas('status', 'Sikeresen kijelentkeztél.');
    }

    public function test_generic_public_recovery_is_information_even_for_unknown_account(): void
    {
        $this->post('/forgot-password', ['email' => 'nonexistent@example.test'])->assertRedirect(route('password.request'))
            ->assertSessionHas('status_type', 'info');
    }

    public function test_login_throttle_is_warning_without_resetting_the_existing_attempt_limit(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'incorrect-password'])
                ->assertSessionHasErrors('email');
        }
        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email')->assertSessionHas('auth_error_type', 'warning');
        $this->assertGuest();
        $this->get('/login')->assertOk()->assertSee('data-feedback-type="warning"', false);
        $this->assertNull(session()->getOldInput('password'));
    }

    public function test_source_throttle_has_warning_html_but_preserves_json_and_retry_headers(): void
    {
        config(['account_security.limits.login-source' => 1]);
        $data = ['email' => 'limited@example.test', 'password' => 'incorrect-password'];
        $this->from('/login')->post('/login', $data)->assertRedirect('/login');
        $this->post('/login', $data)->assertStatus(429)->assertHeader('Retry-After')
            ->assertSee('data-feedback-type="warning"', false);
        $this->postJson('/login', $data)->assertStatus(429)->assertHeader('Retry-After')
            ->assertExactJson(['message' => 'Túl sok kérés. Próbáld újra egy perc múlva.']);
        $this->assertGuest();
    }

    public function test_mfa_source_throttle_uses_the_same_warning_without_starting_enrollment(): void
    {
        config(['mfa.limits.setup' => 1]);
        $user = User::factory()->create(['role' => 'worker']);
        $this->actingAs($user)->from('/profile/ketlepcsos-hitelesites')->post('/mfa/beallitas', ['current_password' => 'incorrect-password']);
        $this->post('/mfa/beallitas', ['current_password' => 'incorrect-password'])->assertStatus(429)
            ->assertHeader('Retry-After')->assertSee('data-feedback-type="warning"', false);
        $this->assertNull($user->fresh()->mfa_secret);
    }
}
