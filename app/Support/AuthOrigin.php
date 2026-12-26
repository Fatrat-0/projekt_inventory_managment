<?php

namespace App\Support;

final class AuthOrigin
{
    public static function url(string $path): string
    {
        $origin = rtrim((string) config('app.url'), '/');
        $parts = parse_url($origin);
        if (!$parts || !isset($parts['host']) || !in_array($parts['scheme'] ?? '', ['https','http'], true)
            || (isset($parts['user']) || isset($parts['pass'])) || isset($parts['query']) || isset($parts['fragment'])
            || !in_array($parts['path'] ?? '', ['', '/'], true)
            || (app()->environment('production') && $parts['scheme'] !== 'https')) {
            throw new \RuntimeException('A hitelesítő levélhez megbízható alkalmazás-origin szükséges.');
        }
        return $origin.'/'.ltrim($path, '/');
    }
}
