<?php

namespace Tests\Unit;

use App\Support\SessionPresentation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SessionPresentationTest extends TestCase
{
    public static function durations(): array
    {
        return [[3, '3 perc'], [8, '8 perc'], [15, '15 perc'], [30, '30 perc'],
            [60, '1 óra'], [90, '1 óra 30 perc'], [480, '8 óra'], [720, '12 óra']];
    }

    #[DataProvider('durations')]
    public function test_hungarian_duration_uses_whole_hours_and_minutes(int $minutes, string $expected): void
    {
        self::assertSame($expected, SessionPresentation::duration($minutes * 60));
    }
}
