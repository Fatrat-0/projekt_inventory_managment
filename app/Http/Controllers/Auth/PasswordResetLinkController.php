<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    public const PUBLIC_STATUS = 'Ha a megadott e-mail-címhez tartozó fiók jogosult a hozzáférés helyreállítására, elküldjük a szükséges hivatkozást.';
    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['bail', 'required', 'string', 'email', 'max:255']], [
            'email.*' => 'Adj meg érvényes, legfeljebb 255 karakteres e-mail-címet.',
        ]);
        $email = \Illuminate\Support\Str::lower(trim($request->input('email')));
        // No account lookup or SMTP before the public response. No durable job or bearer payload.
        \Illuminate\Support\defer(function () use ($email) {
            try {
                DB::transaction(function () use ($email) {
                    $user = \App\Models\User::where('email', $email)->lockForUpdate()->first();
                    if ($user) app(\App\Services\PasswordLinks::class)->requestPublic($user);
                }, 3);
            } catch (\Throwable) {
                // No exception body: SMTP/SQL errors may carry private values.
            }
        });
        $response = redirect()->route('password.request')->with('status_type','info')->with('status', self::PUBLIC_STATUS);
        // A known length lets clients finish this generic body before post-response SMTP closes the worker connection.
        $response->headers->set('Content-Length', (string) strlen($response->getContent()));
        return $response;

    }
}
