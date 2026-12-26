<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Mfa;
use App\Support\{AccountState, AuthRedirect, MfaState};
use Illuminate\Http\Request;

final class MfaController extends Controller
{
    private function page(string $view, array $data = [])
    {
        return response()->view($view, $data)->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow');
    }
    public function challenge(Request $request, Mfa $mfa)
    {
        $user = $mfa->pending($request);
        if (!$user) return $request->user() ? AuthRedirect::home($request) : redirect()->route('login')->with('status_type','warning')->with('status', 'Az ellenőrzés lejárt. Jelentkezz be újra.');
        if (!MfaState::active($user)) return redirect()->route('mfa.setup');
        return $this->page('auth.mfa-challenge', ['expires' => $request->session()->get('mfa.pending.expires')]);
    }
    public function verify(Request $request, Mfa $mfa)
    {
        $request->validate(['code' => ['required', 'string', 'max:64'], 'recovery' => ['nullable', 'boolean']], [
            'code.*' => 'Add meg a hitelesítő vagy helyreállítási kódot.', 'recovery.*' => 'Válassz érvényes kódtípust.']);
        $user = $mfa->verify($request, $request->string('code')->toString(), $request->boolean('recovery'));
        return AccountState::usable($user) ? AuthRedirect::intended($request) : AuthRedirect::home($request);
    }
    public function setup(Request $request, Mfa $mfa)
    {
        if (!$request->user() && !$mfa->pending($request)) return redirect()->route('login')->with('status_type','info')->with('status', 'A beállításhoz jelentkezz be újra.');
        $user = $mfa->identity($request);
        abort_unless(AccountState::baseUsable($user), 403, 'Előbb fejezd be a fiók aktiválását.');
        $flow = $mfa->enrollment($request); $svg = null;
        // The provisioning format reserves ':' (including %3A) for its issuer delimiter.
        // Such characters are legal in an email local-part; never change the login address.
        $accountLabel = preg_match('/:|%3a/i', $user->email) ? 'Fiók #'.$user->id : $user->email;
        if ($flow) {
            $totp = \OTPHP\TOTP::createFromSecret($flow['secret'], new \App\Support\MfaClock());
            $totp->setIssuer(config('mfa.issuer')); $totp->setLabel($accountLabel);
            $writer = new \BaconQrCode\Writer(new \BaconQrCode\Renderer\ImageRenderer(
                new \BaconQrCode\Renderer\RendererStyle\RendererStyle(240), new \BaconQrCode\Renderer\Image\SvgImageBackEnd()));
            $svg = $writer->writeString($totp->getProvisioningUri());
        }
        return $this->page('auth.mfa-setup', compact('user', 'flow', 'svg', 'accountLabel'));
    }
    public function start(Request $request, Mfa $mfa)
    {
        $data = $this->credentials($request);
        $mfa->start($request, $data['current_password'], $data['factor'] ?? '', $request->boolean('recovery'));
        return redirect()->route('mfa.setup');
    }
    public function activate(Request $request, Mfa $mfa)
    {
        $request->validate(['code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/D']], ['code.*' => 'Adj meg egy hatjegyű hitelesítőkódot.']);
        $codes = $mfa->activate($request, $request->string('code')->toString());
        return $this->page('auth.mfa-codes', compact('codes'));
    }
    public function sensitive(Request $request, Mfa $mfa, string $operation)
    {
        try {
        $data = $this->credentials($request);
        $request->validate(['confirmed' => ['accepted']], ['confirmed.*' => 'Erősítsd meg a művelet következményeit.']);
        $codes = $mfa->sensitive($request, $operation, $data['current_password'], $data['factor'] ?? '', $request->boolean('recovery'));
        } catch (\Illuminate\Validation\ValidationException $exception) {
            throw $exception->errorBag($operation === 'codes' ? 'mfaCodes' : 'mfaDisable')->redirectTo(route('profile.security'));
        }
        if ($request->expectsJson()) return response()->json($codes ? ['codes' => $codes] : ['redirect' => route('profile.security')])
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
        return $codes ? $this->page('auth.mfa-codes', compact('codes')) : redirect()->route('profile.security')->with('status_type','success')->with('status', 'A kétlépcsős hitelesítés kikapcsolva; a korábbi munkameneteket visszavontuk.');
    }
    public function cancel(Request $request)
    {
        $pending = app(Mfa::class)->cancel($request);
        return redirect()->route($pending || !$request->user() ? 'login' : 'profile.security');
    }
    public function adminReset(Request $request, User $user, Mfa $mfa)
    {
        try {
        $data = $this->credentials($request);
        $request->validate(['lock_version' => ['required', 'integer', 'min:0'], 'identity_verified' => ['accepted'],
            'confirmed' => ['accepted'], 'reason' => ['required', 'in:lost_authenticator,compromised']], [
                'identity_verified.*' => 'Előbb külön eljárásban igazold a célfiók birtokosának személyazonosságát.',
                'confirmed.*' => 'Erősítsd meg a hozzáférések visszavonását.', 'reason.*' => 'Válassz helyreállítási indokot.',
                'lock_version.*' => 'Frissítsd az adatlapot.']);
        $mfa->resetByAdmin($request, $user, $request->integer('lock_version'), $data['current_password'], $data['factor'] ?? '',
            $request->boolean('recovery'), $request->string('reason')->toString(), true);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            throw $exception->errorBag('mfaAdmin')->redirectTo(route('users.show', $user));
        }
        if ($request->expectsJson()) return response()->json(['redirect' => route('users.show', $user)])
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
        return redirect()->route('users.show', $user)->with('status_type','success')->with('status', 'A hozzáféréseket visszavontuk. Új jelszó és új kétlépcsős hitelesítés szükséges.');
    }
    private function credentials(Request $request): array
    {
        return $request->validate(['current_password' => \App\Support\PasswordPolicy::existingRules(),
            'factor' => ['nullable', 'string', 'max:64'], 'recovery' => ['nullable', 'boolean']], [
                'current_password.*' => 'Add meg a jelenlegi jelszavadat.', 'factor.*' => 'Adj meg érvényes szöveges kódot.', 'recovery.*' => 'Válassz érvényes kódtípust.']);
    }
}
