<?php

namespace Tests\Unit;

use App\Services\Mfa;
use App\Support\MfaClock;
use OTPHP\TOTP;
use ParagonIE\ConstantTime\Base32;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class MfaTotpTest extends TestCase
{
    public static function vectors(): array
    {
        $times = [59, 1111111109, 1111111111, 1234567890, 2000000000, 20000000000];
        $expected = [
            'sha1' => ['94287082','07081804','14050471','89005924','69279037','65353130'],
            'sha256' => ['46119246','68084774','67062674','91819424','90698825','77737706'],
            'sha512' => ['90693936','25091201','99943326','93441116','38618901','47863826'],
        ];
        $rows = [];
        foreach ($expected as $algorithm => $values) foreach ($times as $i => $time) $rows[$algorithm.'-'.$time] = [$algorithm, $time, $values[$i]];
        return $rows;
    }
    #[DataProvider('vectors')]
    public function test_official_rfc_6238_vectors(string $algorithm, int $time, string $expected): void
    {
        $seed = match ($algorithm) { 'sha1' => '12345678901234567890', 'sha256' => '12345678901234567890123456789012', default => '1234567890123456789012345678901234567890123456789012345678901234' };
        $totp = TOTP::createFromSecret(Base32::encodeUpperUnpadded($seed), new MfaClock()); $totp->setDigits(8); $totp->setDigest($algorithm);
        $this->assertSame($expected, $totp->at($time)); // Public RFC vectors, never real enrollment secrets.
    }
    public function test_window_boundaries_leading_zero_and_monotonic_replay_protection(): void
    {
        $secret = Base32::encodeUpperUnpadded('12345678901234567890'); $mfa = app(Mfa::class);
        $this->travelTo(now()->setTimestamp(1111111109));
        $step = intdiv(1111111109, 30);
        $this->assertSame($step, $mfa->step($secret, '081804'));
        $this->assertNull($mfa->step($secret, '081804', $step));
        $this->assertNull($mfa->step($secret, '81804'));
        $this->travelTo(now()->setTimestamp(($step + 1) * 30));
        $this->assertSame($step, $mfa->step($secret, '081804'));
        $this->travelTo(now()->setTimestamp(($step + 2) * 30));
        $this->assertNull($mfa->step($secret, '081804'));
        $this->travelTo(now()->setTimestamp(($step - 1) * 30));
        $this->assertNull($mfa->step($secret, '081804', $step));
    }
}
