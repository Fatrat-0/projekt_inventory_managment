<?php

namespace App\Support;

final class AuthFeedback
{
    public static function type(?string $type): string
    {
        return in_array($type, ['success', 'info', 'warning', 'error'], true) ? $type : 'info';
    }

    public static function terminationType(?string $reason): string
    {
        return $reason === 'mfa_timeout' ? 'warning' : 'info';
    }

    public static function appearance(string $type): array
    {
        return match (self::type($type)) {
            'success' => ['check-circle', 'text-green-800', 'Siker'],
            'warning' => ['warning', 'text-amber-900', 'Figyelmeztetés'],
            'error' => ['error', 'text-red-700', 'Hiba'],
            default => ['info', 'text-blue-900', 'Tájékoztatás'],
        };
    }
}
