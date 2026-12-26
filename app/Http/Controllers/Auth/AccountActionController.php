<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AccountActions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB};

final class AccountActionController extends Controller
{
    public function show(string $token)
    {
        $action = DB::table('account_actions')->where('token_hash', hash('sha256', $token))
            ->whereNull('consumed_at')->where('expires_at', '>', now())->first();
        $user = $action ? \App\Models\User::find($action->user_id) : null;
        $valid = $user && $user->isActive() && $action->access_version === $user->access_version
            && ($action->purpose === 'email_change' || $action->email === $user->email)
            && in_array($action->purpose, AccountActions::PURPOSES, true);
        return response()->view('auth.account-action', ['token' => $token,
            'content' => $valid ? \App\Support\SecurityMessage::content($action->purpose) : null,
            'passwordNeeded' => $valid && in_array($action->purpose, ['invite', 'forced_password'], true),
            'valid' => (bool) $valid])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request, string $token, AccountActions $actions)
    {
        $hint = DB::table('account_actions')->where('token_hash', hash('sha256', $token))->first();
        $passwordNeeded = $hint && in_array($hint->purpose, ['invite', 'forced_password'], true);
        if ($passwordNeeded) {
            $request->validate(['password' => \App\Support\PasswordPolicy::rules()], [

            'password.confirmed' => 'A két jelszó nem egyezik.',
            ]);
        }
        $intended = $request->session()->get('url.intended');
        $purpose = $actions->redeem($token, $passwordNeeded ? $request->input('password') : null);
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if (is_string($intended)) $request->session()->put('url.intended', $intended);
        return redirect()->route('login')->with('status_type','success')->with('status', match ($purpose) { 'invite' => 'A fiókod aktiválása sikerült. Jelentkezz be.', 'forced_password' => 'Az új biztonsági jelszavadat sikeresen beállítottad. Jelentkezz be.', 'verify' => 'Az e-mail-címedet sikeresen megerősítetted. Jelentkezz be.', 'email_change' => 'Az új e-mail-címedet sikeresen megerősítetted. Jelentkezz be.' });
    }
}
