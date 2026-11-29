<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

final class ListingReturnContext
{
    public static function token(mixed $value): string
    {
        return is_string($value) && strlen($value) <= 4096 ? $value : '';
    }

    public static function encode(string $route, array $filters): string
    {
        return Crypt::encryptString(json_encode(['route' => $route, 'filters' => $filters], JSON_THROW_ON_ERROR));
    }

    public static function url(string $route, mixed $token, array $except = [], array $fallback = [], array $scope = []): string
    {
        try {
            $data = json_decode(Crypt::decryptString(self::token($token)), true);
            if (($data['route'] ?? null) === $route && is_array($data['filters'] ?? null)) {
                foreach ($scope as $key => $value) {
                    if (($data['filters'][$key] ?? null) !== $value) return route($route, $fallback);
                }
                return route($route, array_diff_key($data['filters'], array_fill_keys($except, true)));
            }
        } catch (DecryptException) {
        }

        return route($route, $fallback);
    }
}
