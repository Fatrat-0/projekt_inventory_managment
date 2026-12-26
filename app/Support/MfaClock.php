<?php

namespace App\Support;

final class MfaClock implements \Psr\Clock\ClockInterface
{
    public function now(): \DateTimeImmutable { return now()->toDateTimeImmutable(); }
}
