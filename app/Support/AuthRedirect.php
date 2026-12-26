<?php

namespace App\Support;

use Illuminate\Http\Request;

final class AuthRedirect
{
    public static function home(Request $request)
    {
        return redirect()->route($request->user() ? AccountState::entryRoute($request->user()) : 'login');
    }

    public static function intended(Request $request, string $fallback = '/dashboard')
    {
        $target = $request->session()->pull('url.intended', $fallback);
        if (!is_string($target) || preg_match('/[\\\\\r\n]/', rawurldecode($target))) return redirect($fallback);
        $parts = parse_url($target);
        $origin = parse_url(config('app.url'));
        if (!$parts || isset($parts['user']) || isset($parts['pass']) || str_starts_with($target, '//')) return redirect($fallback);
        if (isset($parts['host']) && (($parts['host'] ?? '') !== ($origin['host'] ?? '')
            || ($parts['scheme'] ?? '') !== ($origin['scheme'] ?? '') || ($parts['port'] ?? null) !== ($origin['port'] ?? null))) return redirect($fallback);
        $path = $parts['path'] ?? '/';
        if (!str_starts_with($path, '/') || str_starts_with($path, '//')) return redirect($fallback);
        return redirect($path.(isset($parts['query']) ? '?'.$parts['query'] : ''));
    }
}
