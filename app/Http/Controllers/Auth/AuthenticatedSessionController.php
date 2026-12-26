<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): Response
    {
        return response()->view('auth.login')
            ->header('Cache-Control', 'no-store, private, max-age=0');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        if ($pending = app(\App\Services\Mfa::class)->pending($request)) {
            return redirect()->route(\App\Support\MfaState::active($pending) ? 'mfa.challenge' : 'mfa.setup');
        }

        $user=$request->user();
        if (!$user) {
            app(\App\Services\SessionRegistry::class)->endCurrent($request);
            $request->session()->invalidate(); $request->session()->regenerateToken();
            throw new \Illuminate\Auth\AuthenticationException('Az ellenőrzés érvényét vesztette. Jelentkezz be újra.',['web']);
        }

        $request->session()->regenerate(true);
        app(\App\Services\SessionRegistry::class)->admit($request,$user,'password');

        if (!\App\Support\AccountState::usable($request->user())) return \App\Support\AuthRedirect::home($request);

        return \App\Support\AuthRedirect::intended($request);
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        app(\App\Services\SessionRegistry::class)->endCurrent($request);
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status_type','success')->with('status', 'Sikeresen kijelentkeztél.');
    }
}
