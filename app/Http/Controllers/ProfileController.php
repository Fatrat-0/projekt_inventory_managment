<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Http\Middleware\EnsureActiveSession;
use App\Services\UserAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        $pending = \Illuminate\Support\Facades\DB::table('account_actions')->where('user_id', $request->user()->id)
            ->where('purpose', 'email_change')->where('access_version', $request->user()->access_version)
            ->whereNull('consumed_at')->where('expires_at', '>', now())->latest('id')->first(['email', 'delivery']);
        return view('profile.edit', [
            'user' => $request->user(), 'pendingEmail' => $pending?->email, 'emailDelivery' => $pending?->delivery,
        ]);
    }

    public function password(Request $request): View
    {
        return view('profile.password', ['user' => $request->user()]);
    }

    public function security(Request $request, \App\Services\Mfa $mfa): View
    {
        $user = $request->user();
        return view('profile.security', ['user' => $user, 'enrolling' => $mfa->enrollment($request) !== null,
            'remainingCodes' => \Illuminate\Support\Facades\DB::table('mfa_recovery_codes')->where('user_id', $user->id)
                ->where('mfa_version', $user->mfa_version)->whereNull('used_at')->count()]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request, UserAccess $access): RedirectResponse
    {
        $user = $access->updateProfile($request->user(), $request->safe()->only(['name', 'email']));
        if ((int) $user->access_version !== (int) $request->user()->access_version) {
            $request->session()->regenerate();
            $request->session()->put(EnsureActiveSession::VERSION_KEY, (int) $user->access_version);
            \Illuminate\Support\Facades\Auth::setUser($user);
        }

        return Redirect::route('profile.edit')->with('status_type','success')->with('status', 'profile-updated');
    }
}
