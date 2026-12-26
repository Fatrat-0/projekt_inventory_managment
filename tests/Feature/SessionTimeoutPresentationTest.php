<?php

namespace Tests\Feature;

use App\Models\{AuthSession, User};
use App\Services\SessionRegistry;
use App\Support\{SessionPresentation, SessionTimeouts};
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SessionTimeoutPresentationTest extends TestCase
{
    use RefreshDatabase;

    private function login(): array
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-01-05T08:03:00Z'));
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user);
        $row = AuthSession::findOrFail(session(SessionRegistry::KEY));
        $this->withHeader('X-Session-Page', app(SessionRegistry::class)->timing($row, $user)['scope']);
        return [$user, $row];
    }

    public static function dates(): array
    {
        return [
            ['2026-01-05T08:03:00Z', 'UTC', '2026.01.05. 08:03'],
            ['2026-07-15T16:42:00Z', 'UTC', '2026.07.15. 16:42'],
            ['2026-01-05T00:00:00Z', 'UTC', '2026.01.05. 00:00'],
            ['2026-01-05T08:03:00Z', 'America/New_York', '2026.01.05. 03:03'],
            ['2026-07-15T16:42:00Z', 'America/New_York', '2026.07.15. 12:42'],
        ];
    }

    #[DataProvider('dates')]
    public function test_one_exact_date_contract_uses_the_existing_configured_timezone(string $date, string $zone, string $text): void
    {
        config(['app.timezone' => $zone]);
        $value = \Illuminate\Support\Carbon::parse($date);
        $this->assertSame($text, SessionPresentation::dateTime($value));
        $this->assertSame($text, SessionPresentation::dateTime($value->timestamp));
    }

    public function test_initial_html_has_correct_dates_before_javascript_can_run(): void
    {
        $this->login();
        $html = $this->get('/profile/munkamenetek')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-security-idle[^>]*>2026\.01\.05\. 08:18</', $html);
        $this->assertMatchesRegularExpression('/data-security-absolute[^>]*>2026\.01\.05\. 16:03</', $html);
        $this->assertMatchesRegularExpression('/data-security-effective[^>]*>2026\.01\.05\. 08:18</', $html);
        $this->assertStringContainsString('Inaktivitás miatt.', $html);
    }

    public static function deadlines(): array
    {
        return [
            [90, 180, 360, 'idle_timeout', 'Inaktivitás miatt.'],
            [180, 90, 360, 'absolute_timeout', 'A maximális munkamenet-élettartam elérése miatt.'],
            [90, 90, 360, 'absolute_timeout', 'A maximális munkamenet-élettartam elérése miatt.'],
            [180, 240, 60, 'expired', 'A munkamenet technikai élettartamának lejárta miatt.'],
        ];
    }

    #[DataProvider('deadlines')]
    public function test_presented_deadline_and_reason_match_actual_server_enforcement(int $idle, int $absolute, int $ttl, string $reason, string $label): void
    {
        [$user, $row] = $this->login();
        $row->forceFill(['last_activity_at' => now()->subSeconds(900 - $idle),
            'authenticated_at' => now()->subSeconds(28800 - $absolute), 'expires_at' => now()->addSeconds($ttl)])->save();
        $before = $row->last_activity_at->timestamp;
        $effective = min($idle, $absolute, $ttl);
        $this->getJson('/munkamenet/allapot')->assertOk()
            ->assertJsonPath('effective', now()->timestamp + $effective)
            ->assertJsonPath('presentation.effective', SessionPresentation::dateTime(now()->timestamp + $effective))
            ->assertJsonPath('presentation.reason', $label);
        $this->assertSame($before, $row->fresh()->last_activity_at->timestamp);
        $this->travel($effective)->seconds();
        $this->assertSame($reason, SessionTimeouts::expiredReason($row->fresh(), $user));
    }

    public function test_continuation_updates_the_displayed_effective_reason_without_changing_the_absolute_deadline(): void
    {
        [$user, $row] = $this->login();
        $row->forceFill(['last_activity_at' => now()->subSeconds(810),
            'authenticated_at' => now()->subSeconds(28620), 'expires_at' => now()->addMinutes(6)])->save();
        $absolute = app(SessionRegistry::class)->timing($row, $user)['absolute'];
        $this->postJson('/munkamenet/aktivitas', ['continue' => true])->assertOk()
            ->assertJsonPath('absolute', $absolute)->assertJsonPath('idle', now()->timestamp + 900)
            ->assertJsonPath('effective', $absolute)
            ->assertJsonPath('presentation.reason', 'A maximális munkamenet-élettartam elérése miatt.')
            ->assertJsonPath('presentation.effective', SessionPresentation::dateTime($absolute));
    }
}
