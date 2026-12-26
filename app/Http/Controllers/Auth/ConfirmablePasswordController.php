<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ConfirmablePasswordController extends Controller
{
    /**
     * Show the confirm password view.
     */
    public function show(): View
    {
        return view('auth.confirm-password');
    }

    /**
     * Confirm the user's password.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['password' => \App\Support\PasswordPolicy::existingRules()], [
            'password.required' => 'Add meg a jelenlegi jelszavadat.',
            'password.string' => 'A jelszót szövegként add meg.',

        ]);
        if (! Auth::guard('web')->validate([
            'email' => $request->user()->email,
            'password' => $request->password,
        ])) {
            throw ValidationException::withMessages([
                'password' => 'A jelenlegi jelszó hibás.',
            ]);
        }

        $request->session()->put('auth.password_confirmed_at', time());

        return \App\Support\AuthRedirect::intended($request);
    }
}
