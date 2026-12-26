<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveSession
{
    public const VERSION_KEY = 'account_access_version';

    public function handle(Request $request, Closure $next): Response
    {
        $sessionActor = $request->user();
        $user = $sessionActor ? \App\Models\User::find($sessionActor->getKey()) : null;
        $registry=app(\App\Services\SessionRegistry::class);
        if(!$sessionActor&&($pendingId=$request->session()->get('mfa.pending.user'))){
            $pendingUser=\App\Models\User::find($pendingId);
            if(!$pendingUser||!$registry->find($request,$pendingUser)){
                $reason=$registry->terminationReason($request,$pendingUser);
                $request->session()->invalidate();$request->session()->regenerateToken();
                $request->session()->flash('status',\App\Support\SessionTimeouts::message($reason));
                $request->session()->flash('status_type',\App\Support\AuthFeedback::terminationType($reason));
                $request->attributes->set('session_ended_reason',$reason);
                throw new AuthenticationException(\App\Support\SessionTimeouts::message($reason),['web']);
            }
        }
        $record=$user?$registry->find($request,$user):null;
        if ($sessionActor && (!$user || !$user->isActive() || (int) $user->access_version !== $request->session()->get(self::VERSION_KEY, 0) || !$record)) {
            $reason=$registry->terminationReason($request,$user);
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->flash('status',\App\Support\SessionTimeouts::message($reason));
                $request->session()->flash('status_type',\App\Support\AuthFeedback::terminationType($reason));
            $request->attributes->set('session_ended_reason',$reason);

            if (!$request->routeIs('login', 'logout')) {
                throw new AuthenticationException('A munkamenet érvényét vesztette. Jelentkezz be újra.', ['web']);
            }

            return redirect()->route('login');
        }

        if ($user && \App\Support\MfaState::needed($user) && Auth::guard('web')->viaRemember()) {
            if ($request->isMethod('GET') && !$request->expectsJson()) $request->session()->put('url.intended', $request->getRequestUri());
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->forget('mfa');
            $request->session()->regenerate(true);
            return $request->expectsJson() ? response()->json(['message' => 'Jelszavas és többtényezős bejelentkezés szükséges.'], 401)
                : redirect()->route('login')->with('status_type','info')->with('status', 'A kétlépcsős hitelesítéssel védett fiókhoz add meg újra a jelszavadat és a hitelesítőkódot.');
        }

        if ($user?->password_reset_required && !$request->routeIs('logout', 'password.request', 'password.email', 'password.reset', 'password.store', 'account.action.*')) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return $request->expectsJson()
                ? response()->json(['message' => 'Új jelszót csak a jelszóbeállító hivatkozással állíthatsz be.'], 403)
                : redirect()->route('password.request');
        }

        if ($user && !\App\Support\AccountState::emailAllowed($user)
            && !$user->password_change_required
            && !$request->routeIs('verification.*', 'account.action.*', 'logout')) {
            if ($request->isMethod('GET') && !$request->expectsJson() && !$request->routeIs('login')) $request->session()->put('url.intended', $request->getRequestUri());
            return $request->expectsJson()
                ? response()->json(['message' => 'A folytatáshoz igazold az e-mail-címedet.'], 403)
                : redirect()->route('verification.notice');
        }

        if ($user?->password_change_required && !$request->routeIs('password.setup', 'password.update', 'account.action.*', 'logout')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'A folytatáshoz állíts be saját jelszót.'], 403);
            }

            return redirect()->route('password.setup');
        }

        if ($user && !$request->routeIs('mfa.*', 'logout', 'account.action.*')
            && \App\Support\AccountState::baseUsable($user)
            && !\App\Support\MfaState::valid($request, $user)) {
            if ($request->isMethod('GET') && !$request->expectsJson()) $request->session()->put('url.intended', $request->getRequestUri());
            app(\App\Services\Mfa::class)->begin($request, $user);
            Auth::guard('web')->logoutCurrentDevice();
            return $request->expectsJson()
                ? response()->json(['message' => 'A folytatáshoz többtényezős hitelesítés szükséges.'], 403)
                : redirect()->route(\App\Support\MfaState::active($user) ? 'mfa.challenge' : 'mfa.setup');
        }

        if($user){
            $registry->touch($request,$user,$record);
            if($record?->state==='authenticated')$request->attributes->set('session_timing',$registry->timing($record,$user));
        }
        try{$response = $next($request);}
        catch(\Throwable $error){
            // A transaction may already have committed before a renewal callback
            // fails. Never replay it or describe the business outcome as rolled back.
            if($user&&($fresh=\App\Models\User::find($user->getKey()))&&!$registry->find($request,$fresh)){
                $reason=$registry->terminationReason($request,$fresh);
                Auth::guard('web')->logoutCurrentDevice();
                $request->session()->invalidate();$request->session()->regenerateToken();
                $request->attributes->set('session_ended_reason',$reason);
                $request->attributes->set('session_response_expired',!$request->isMethod('GET'));
                throw new AuthenticationException(\App\Support\SessionTimeouts::message($reason),['web']);
            }
            throw $error;
        }
        // Buffered HTML/JSON/PDF results must not leave the application after revocation.
        if($finished=Auth::guard('web')->user()){
            $fresh=\App\Models\User::find($finished->getKey());
            if(!$fresh||!$fresh->isActive()||!$registry->find($request,$fresh)){
                $reason=$registry->terminationReason($request,$fresh);
                Auth::guard('web')->logoutCurrentDevice();
                $request->session()->invalidate(); $request->session()->regenerateToken();
                $request->session()->flash('status',\App\Support\SessionTimeouts::message($reason));
                $request->session()->flash('status_type',\App\Support\AuthFeedback::terminationType($reason));
                $request->attributes->set('session_ended_reason',$reason);
                $request->attributes->set('session_response_expired',!$request->isMethod('GET'));
                throw new AuthenticationException('A munkamenet érvényét vesztette. Jelentkezz be újra.',['web']);
            }
        }
        if ($request->routeIs('login', 'password.*', 'verification.*', 'account.action.*', 'mfa.*')) {
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }
        return $response;
    }
}
