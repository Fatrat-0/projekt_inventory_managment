<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

final class RequireRecentAccountPassword
{
    public static function confirmed(Request $request): bool
    {
        $time = $request->session()->get('auth.password_confirmed_at');
        return is_numeric($time) && $time <= time() && time() - (int) $time <= 600;
    }

    public function handle(Request $request, Closure $next)
    {
        if ($request->filled('current_password')) {
            $request->validateWithBag('forcePassword', ['current_password' => \App\Support\PasswordPolicy::existingRules('current_password:web')], [
                'current_password.current_password' => 'A saját adminisztrátori jelszavad hibás.',
                'current_password.required' => 'Add meg a saját adminisztrátori jelszavadat.',
                'current_password.string' => 'A jelszót szövegként add meg.',

            ]);
            $request->session()->put('auth.password_confirmed_at', time());
        }
        if (!self::confirmed($request)) {
            if ($request->expectsJson()) return response()->json(['message' => 'Erősítsd meg újra az adminisztrátori jelszavadat.'], 423);
            return redirect()->route('users.show', $request->route('user'))
                ->withInput($request->only('reason'))
                ->withErrors(['current_password' => 'A művelethez add meg a saját adminisztrátori jelszavadat.'], 'forcePassword');
        }
        if (\App\Support\MfaState::active($request->user()) && $request->session()->get('mfa.proof.at', 0) < now()->timestamp - 600) {
            $user = $request->user();
            $request->session()->put('url.intended', route('users.show', $request->route('user'), absolute: false));
            app(\App\Services\Mfa::class)->begin($request, $user);
            \Illuminate\Support\Facades\Auth::guard('web')->logoutCurrentDevice();
            return $request->expectsJson() ? response()->json(['message' => 'Friss kétlépcsős ellenőrzés szükséges. A művelet még nem történt meg.'], 423)
                : redirect()->route('mfa.challenge');
        }
        return $next($request);
    }
}
