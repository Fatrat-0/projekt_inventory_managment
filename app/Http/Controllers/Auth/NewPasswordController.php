<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserAccess;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

class NewPasswordController extends Controller
{
    /**
     * Display the password reset view.
     */
    public function create(Request $request): Response
    {
        $email = $request->query('email');
        $token = $request->route('token');
        $valid = is_string($email) && strlen($email) <= 255 && filter_var($email, FILTER_VALIDATE_EMAIL)
            && is_string($token) && strlen($token) <= 255 && app(\App\Services\PasswordLinks::class)->validBrokerLink($token, $email);
        if (!$valid) return response()->view('auth.invalid-link')
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
        return response()->view('auth.reset-password', ['request' => $request])
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    /**
     * Handle an incoming new password request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'password' => \App\Support\PasswordPolicy::rules(),
        ], [
            'token.*' => 'Nyisd meg újra a jelszóbeállító linket.',
            'email.*' => 'Adj meg érvényes e-mail-címet.',
            'password.required' => 'Adj meg új jelszót.',
            'password.confirmed' => 'A két jelszó nem egyezik.',


        ]);

        // Here we will attempt to reset the user's password. If it is successful we
        // will update the password on an actual user model and persist it to the
        // database. Otherwise we will parse the error and return the response.
        $status = DB::transaction(fn () => Password::reset(
            [...$request->only('email', 'password', 'password_confirmation', 'token'),
                'deactivated_at' => null, fn ($query) => $query->lockForUpdate()],
            function (User $user) use ($request) {
                abort_if($user->password_reset_required, 403, 'A kikényszerített jelszócseréhez a külön fiókbiztonsági hivatkozást használd.');
                $binding = DB::table('password_reset_tokens')->where('email', $user->email)->lockForUpdate()->first();
                if (!$binding || (int) $binding->account_id !== (int) $user->id
                    || $binding->account_access_version === null || (int) $binding->account_access_version !== (int) $user->access_version) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['email' => 'Ez a hivatkozás már nem érvényes ehhez a fiókhoz. Kérj új linket.']);
                }
                UserAccess::revoke($user,'password_reset');
                if ($user->password_change_required) $user->lock_version++;
                $user->forceFill([
                    'password' => \Illuminate\Support\Facades\Hash::make($request->password),
                    'password_change_required' => false,
                ])->save();

                $user->accessEvents()->create(['actor_id' => $user->id, 'action' => 'account_password_reset', 'changes' => ['access_revoked' => true], 'occurred_at' => now()]);
                event(new PasswordReset($user));
            }
        ), 3);

        // If the password was successfully reset, we will redirect the user back to
        // the application's home authenticated view. If there is an error we can
        // redirect them back to where they came from with their error message.
        return $status === Password::PASSWORD_RESET
                    ? redirect()->route('login')->with('status_type','success')->with('status', 'A jelszavad sikeresen megváltozott. Jelentkezz be az új jelszavaddal.')
                    : back()->withInput($request->only('email'))
                        ->withErrors(['email' => 'A jelszóbeállító link érvénytelen vagy lejárt. Kérj új linket.']);
    }
}
