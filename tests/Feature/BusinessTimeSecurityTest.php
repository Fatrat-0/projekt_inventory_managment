<?php

namespace Tests\Feature;

use App\Models\{AuthSession, User};
use App\Services\SessionRegistry;
use App\Support\{BusinessTime, SessionTimeouts};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class BusinessTimeSecurityTest extends TestCase
{
    use RefreshDatabase;

    public static function boundaries(): array
    {
        return [['2026-03-29T00:55:00Z'], ['2026-10-25T00:55:00Z']];
    }

    #[DataProvider('boundaries')]
    public function test_dst_does_not_change_security_lifetimes(string $start): void
    {
        $this->travelTo(CarbonImmutable::parse($start));
        $user = User::factory()->create(['role' => 'admin'])->fresh();
        $this->actingAs($user);
        $row = AuthSession::findOrFail(session(SessionRegistry::KEY));
        $this->withHeader('X-Session-Page', app(SessionRegistry::class)->timing($row, $user)['scope']);
        $origin = now()->timestamp;
        $before = SessionTimeouts::deadlines($row, $user);
        self::assertSame($origin + 900, $before['idle']);
        self::assertSame($origin + 28800, $before['absolute']);
        $this->travel(899)->seconds();
        $this->getJson('/munkamenet/allapot')->assertOk()->assertJsonPath('idle', $origin + 900);
        self::assertNotSame(BusinessTime::local(CarbonImmutable::parse($start))->offset, BusinessTime::local(now())->offset);
        $this->travel(1)->seconds();
        $this->postJson('/munkamenet/aktivitas', ['continue' => true])->assertUnauthorized()->assertJsonPath('reason', 'idle_timeout');
        self::assertSame('idle_timeout', $row->fresh()->revocation_reason);
    }

    #[DataProvider('boundaries')]
    public function test_continuation_across_dst_never_restarts_the_absolute_deadline(string $start): void
    {
        $this->travelTo(CarbonImmutable::parse($start));
        $user = User::factory()->create(['role' => 'admin'])->fresh();
        $this->actingAs($user);
        $row = AuthSession::findOrFail(session(SessionRegistry::KEY));
        $origin = now()->timestamp;
        $this->withHeader('X-Session-Page', app(SessionRegistry::class)->timing($row, $user)['scope']);
        $this->travel(600)->seconds();
        $this->postJson('/munkamenet/aktivitas', ['continue' => true])->assertOk()
            ->assertJsonPath('idle', $origin + 1500)->assertJsonPath('absolute', $origin + 28800);
        self::assertSame($origin, $row->fresh()->authenticated_at->timestamp);
        // Model continuous valid work just before the original absolute boundary.
        $this->travelTo(CarbonImmutable::createFromTimestampUTC($origin + 28799));
        $row->forceFill(['last_activity_at' => now(), 'expires_at' => now()->addHour()])->save();
        $this->postJson('/munkamenet/aktivitas', ['continue' => true])->assertOk()
            ->assertJsonPath('effective', $origin + 28800)->assertJsonPath('absolute', $origin + 28800);
        $this->travel(1)->seconds();
        $this->postJson('/munkamenet/aktivitas', ['continue' => true])->assertUnauthorized()
            ->assertJsonPath('reason', 'absolute_timeout');
        self::assertSame('absolute_timeout', $row->fresh()->revocation_reason);
    }

    #[DataProvider('boundaries')]
    public function test_mfa_exact_deadline_is_not_extended_by_dst(string $start): void
    {
        $at = CarbonImmutable::parse($start)->addMinutes(3);
        $this->travelTo($at);
        $secret = \OTPHP\TOTP::generate()->getSecret();
        $user = User::factory()->create(['role' => 'admin', 'mfa_secret' => $secret, 'mfa_confirmed_at' => now()])->fresh();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('mfa.challenge'));
        self::assertSame($at->timestamp + 300, session('mfa.pending.expires'));
        $this->travel(300)->seconds();
        self::assertNotSame(BusinessTime::local($at)->offset, BusinessTime::local(now())->offset);
        $code = \OTPHP\TOTP::createFromSecret($secret)->at(now()->timestamp);
        $this->post('/mfa/ellenorzes', ['code' => $code])->assertRedirect(route('login'))
            ->assertSessionHas('status', SessionTimeouts::message('mfa_timeout'));
        $this->assertGuest();
        self::assertSame('mfa_timeout', AuthSession::sole()->revocation_reason);
    }
}
