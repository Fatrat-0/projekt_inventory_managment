<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Support\AccountState;

final class EnsureAccountVerified
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user() && !AccountState::emailAllowed($request->user())) {
            return $request->expectsJson()
                ? response()->json(['message' => 'A folytatáshoz igazold az e-mail-címedet.'], 403)
                : redirect()->route('verification.notice');
        }
        return $next($request);
    }
}
