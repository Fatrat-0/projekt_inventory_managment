<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProfileNavigationTest extends TestCase
{
    use RefreshDatabase;
    private const PAGES = ['/profile', '/profile/jelszo', '/profile/ketlepcsos-hitelesites', '/profile/munkamenetek'];

    public function test_four_independent_pages_keep_the_legacy_entry_and_only_their_own_forms(): void
    {
        $user = User::factory()->create();
        foreach (array_combine(self::PAGES, ['Személyes adatok','Jelszó módosítása','Kétlépcsős hitelesítés','Munkamenetek és eszközök']) as $path => $title) {
            $response = $this->actingAs($user)->get($path);
            $this->assertSame(200, $response->status());
            $dom = new \DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent()); $xpath = new \DOMXPath($dom);
            $this->assertSame($title, trim($xpath->query('//h1')->item(0)->textContent));
            $this->assertSame($path === '/profile' ? 1 : 0, $xpath->query('//form[@action="'.route('profile.update').'"]')->length);
            $this->assertSame($path === '/profile/jelszo' ? 1 : 0, $xpath->query('//form[@action="'.route('password.update').'"]')->length);
            $this->assertSame(1, $xpath->query('//nav[@aria-label="Profilnézetek"]//a[@aria-current="page" and @href="'.url($path).'"]')->length);
            $this->assertSame(0, $xpath->query('//a[@data-parent-navigation and @href="'.url($path).'"]')->length);
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
    }

    public function test_guests_and_pending_mfa_identities_cannot_open_any_profile_page(): void
    {
        foreach (self::PAGES as $path) $this->get($path)->assertRedirect(route('login'));
        $user = User::factory()->create(['mfa_secret' => \OTPHP\TOTP::generate()->getSecret(), 'mfa_confirmed_at' => now()]);
        $this->post('/login', ['email'=>$user->email,'password'=>'password'])->assertRedirect(route('mfa.challenge'));
        foreach (self::PAGES as $path) { $this->get($path)->assertRedirect(route('login')); $this->assertGuest(); }
    }

    public function test_account_lifecycle_and_required_mfa_gates_apply_to_all_new_pages(): void
    {
        foreach (self::PAGES as $path) {
            foreach ([['password_change_required'=>true], ['email_verified_at'=>null,'email_verification_required'=>true]] as $state) {
                $user=User::factory()->create($state);
                $this->actingAs($user)->get($path)->assertRedirect(route(isset($state['password_change_required']) ? 'password.setup' : 'verification.notice'));
            }
            config(['mfa.required_roles'=>['worker']]);
            $user=User::factory()->create();
            $this->actingAs($user)->get($path)->assertRedirect(route('mfa.setup'));
            config(['mfa.required_roles'=>[]]);
        }
    }
}
