<?php

namespace App\Services;

use App\Models\User;
use App\Support\{AccountState, MfaState};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Crypt, DB, Hash};
use Illuminate\Validation\ValidationException;
use OTPHP\TOTP;

/** All state-changing methods serialize on users before touching recovery-code rows. */
final class Mfa
{
    public static function fail(string $message = 'A kód hibás, lejárt vagy már felhasználtad. Próbálj új kódot.'): never
    {
        throw ValidationException::withMessages(['mfa' => $message]);
    }

    public function begin(Request $request, User $user, bool $remember = false): void
    {
        $previousId=$request->session()->getId();
        $request->session()->forget(['mfa', 'auth.password_confirmed_at']);
        $request->session()->regenerate(true);
        $registry=app(SessionRegistry::class);
        if($request->session()->has(SessionRegistry::KEY)) $registry->rotate($request,$user,$previousId,null,true);
        else $registry->admit($request,$user,'password',true);
        $request->session()->put('mfa.pending', ['user' => (int) $user->id, 'access' => (int) $user->access_version,
            'version' => (int) $user->mfa_version, 'role' => $user->role, 'policy' => MfaState::policy(),
            'at' => now()->timestamp, 'expires' => now()->timestamp + config('mfa.challenge_seconds')]);
    }

    public function pending(Request $request): ?User
    {
        $pending = $request->session()->get('mfa.pending');
        if ($pending === null) return null;
        if (!$this->flowShape($pending, false)) { $request->session()->forget('mfa'); return null; }
        $user = User::find($pending['user']);
        if (!$user || !$user->isActive() || $user->password_reset_required || $pending['at'] > now()->timestamp
            || $pending['expires'] <= now()->timestamp || $pending['access'] !== (int) $user->access_version
            || $pending['version'] !== (int) $user->mfa_version || $pending['role'] !== $user->role || $pending['policy'] !== MfaState::policy()) {
            $request->session()->forget('mfa');
            return null;
        }
        if(!app(SessionRegistry::class)->find($request,$user)){
            $request->session()->forget('mfa'); return null;
        }
        return $user;
    }

    public function identity(Request $request): User
    {
        $user = $this->pending($request) ?? $request->user();
        abort_unless($user && $user->isActive() && !$user->password_reset_required, 403, 'Jelentkezz be újra.');
        return $user;
    }

    public function finish(Request $request, User $user): void
    {
        $previousId=$request->session()->getId();
        $request->session()->forget(['mfa.pending', 'mfa.enrollment']);
        Auth::login($user, false);
        $request->session()->regenerate(true);
        $request->session()->put(\App\Http\Middleware\EnsureActiveSession::VERSION_KEY, (int) $user->access_version);
        MfaState::prove($request, $user);
        app(SessionRegistry::class)->rotate($request,$user,$previousId,$request->attributes->get('session_auth_method','password_totp'));
    }

    public function verify(Request $request, #[\SensitiveParameter] string $code, bool $recovery): User
    {
        $hint = $this->pending($request);
        if (!$hint) self::fail('A bejelentkezési ellenőrzés lejárt. Jelentkezz be újra.');
        return DB::transaction(function () use ($request, $hint, $code, $recovery) {
            $user = $this->lock($hint);
            if (!$this->pending($request) || !$this->consumeLocked($user, $code, $recovery)) self::fail();
            $request->attributes->set('session_auth_method',$recovery?'password_recovery':'password_totp');
            // Never mutate the authenticated session before code consumption has committed.
            $this->scheduleFinish($request, $user);
            return $user;
        }, 3);
    }

    public function start(Request $request, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $factor = '', bool $recovery = false): void
    {
        $hint = $this->identity($request);
        DB::transaction(function () use ($request, $hint, $password, $factor, $recovery) {
            $user = $this->lock($hint);
            if (MfaState::broken($user)) self::fail('A fiók kétlépcsős hitelesítési adatai hiányosak. Kérj ellenőrzött adminisztrátori helyreállítást.');
            abort_unless(AccountState::baseUsable($user), 403, 'Előbb fejezd be a jelszó- és e-mail-hitelesítést.');
            $this->password($user, $password);
            if (MfaState::active($user) && (!MfaState::valid($request, $user) || !$this->consumeLocked($user, $factor, $recovery))) self::fail();
            $secret = TOTP::generate(new \App\Support\MfaClock(), 32)->getSecret();
            $enrollment = ['user' => (int) $user->id, 'access' => (int) $user->access_version,
                'version' => (int) $user->mfa_version, 'secret' => Crypt::encryptString($secret),
                'session' => hash('sha256', $request->session()->getId()), 'policy' => MfaState::policy(), 'at' => now()->timestamp,
                'expires' => now()->timestamp + config('mfa.enrollment_seconds')];
            DB::afterCommit(fn () => $request->session()->put('mfa.enrollment', $enrollment));
        }, 3);
    }

    public function enrollment(Request $request): ?array
    {
        $hint = $this->identity($request); $flow = $request->session()->get('mfa.enrollment');
        if (MfaState::broken($hint)) { $request->session()->forget('mfa.enrollment'); return null; }
        if ($flow === null) return null;
        if (!$this->flowShape($flow, true)) {
            $request->session()->forget('mfa.enrollment');
            $request->session()->flash('status', 'A beállítás adatai hiányosak. Indítsd újra.');
            $request->session()->flash('status_type','warning');
            return null;
        }
        if (!$flow || $flow['user'] !== (int) $hint->id || $flow['access'] !== (int) $hint->access_version
            || $flow['version'] !== (int) $hint->mfa_version || $flow['policy'] !== MfaState::policy() || $flow['expires'] <= now()->timestamp || $flow['at'] > now()->timestamp
            || !hash_equals($flow['session'], hash('sha256', $request->session()->getId()))) {
            $request->session()->forget('mfa.enrollment'); return null;
        }
        try { return ['secret' => Crypt::decryptString($flow['secret']), 'expires' => $flow['expires']]; }
        catch (\Illuminate\Contracts\Encryption\DecryptException) {
            $request->session()->forget('mfa.enrollment');
            $request->session()->flash('status', 'A beállítás nem olvasható. Indítsd újra, vagy kérj rendszergazdai segítséget.');
            $request->session()->flash('status_type','warning');
            return null;
        }
    }

    /** A cancellation also invalidates old authenticated requests carrying the enrollment. */
    public function cancel(Request $request): bool
    {
        $pending=$request->session()->has('mfa.pending');
        if ($pending) {
            app(SessionRegistry::class)->endCurrent($request);
            $request->session()->forget(['mfa.pending','mfa.enrollment']);
            $request->session()->invalidate(); $request->session()->regenerateToken();
        } elseif ($hint=$request->user()) {
            DB::transaction(function()use($request,$hint){
                $user=User::whereKey($hint->id)->lockForUpdate()->firstOrFail();
                abort_unless($user->isActive()&&(int)$user->access_version===(int)$hint->access_version,403,'A hozzáférés megváltozott. Jelentkezz be újra.');
                $registry=app(SessionRegistry::class);$registry->assertCurrent($request,$user,true);
                $previous=$request->session()->getId();
                $request->session()->forget(['mfa.pending','mfa.enrollment']);
                $request->session()->regenerate(true);
                $registry->rotate($request,$user,$previous);
            },3);
        } else $request->session()->forget(['mfa.pending','mfa.enrollment']);
        return $pending;
    }

    private function flowShape(mixed $flow, bool $enrollment): bool
    {
        if (!is_array($flow)) return false;
        foreach (['user','access','version','at','expires'] as $field) if (!is_int($flow[$field]??null)) return false;
        $strings=$enrollment?['policy','session','secret']:['policy','role'];
        foreach ($strings as $field) if (!is_string($flow[$field]??null)||$flow[$field]==='') return false;
        return $flow['user']>0&&$flow['access']>=0&&$flow['version']>=0&&$flow['at']>=0&&$flow['expires']>$flow['at'];
    }

    public function activate(Request $request, #[\SensitiveParameter] string $code): array
    {
        $hint = $this->identity($request);
        return DB::transaction(function () use ($request, $hint, $code) {
            $user = $this->lock($hint); $flow = $this->enrollment($request);
            if (!$flow || !AccountState::baseUsable($user)) self::fail('A beállítás lejárt. Indítsd újra.');
            $step = $this->step($flow['secret'], $code);
            if ($step === null) self::fail();
            $replacement = MfaState::active($user);
            $user->mfa_secret = $flow['secret']; $user->mfa_confirmed_at = now(); $user->mfa_last_step = $step;
            $user->mfa_recovery_required = false; $user->mfa_version = (int) $user->mfa_version + 1;
            UserAccess::revoke($user,$replacement?'mfa_replaced':'mfa_enabled',$request); $user->lock_version++; $user->save();
            $codes = $this->newCodes($user);
            $this->event($user, $replacement ? 'mfa_replaced' : 'mfa_enabled');
            $this->scheduleFinish($request, $user);
            return $codes; // Never stored as plaintext in session or a flash message.
        }, 3);
    }

    public function sensitive(Request $request, string $operation, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $factor, bool $recovery): array
    {
        $hint = $request->user(); abort_unless($hint && in_array($operation, ['disable', 'codes'], true), 403);
        return DB::transaction(function () use ($request, $hint, $operation, $password, $factor, $recovery) {
            $user = $this->lock($hint);
            abort_unless(MfaState::valid($request, $user) && MfaState::active($user), 403, 'Új hitelesítés szükséges.');
            if ($operation === 'disable' && (MfaState::required($user) || $user->mfa_recovery_required)) self::fail('A szerepkörödhöz kötelező a kétlépcsős hitelesítés. Hitelesítőcserét kezdeményezhetsz.');
            $this->password($user, $password);
            if (!$this->consumeLocked($user, $factor, $recovery)) self::fail();
            $user->mfa_version++;
            if ($operation === 'disable') { $user->mfa_secret = null; $user->mfa_confirmed_at = null; $user->mfa_last_step = null; }
            UserAccess::revoke($user,$operation==='codes'?'mfa_codes_regenerated':'mfa_disabled',$request); $user->lock_version++; $user->save();
            $request->attributes->set('session_auth_method',$recovery?'password_recovery':'password_totp');
            DB::table('mfa_recovery_codes')->where('user_id', $user->id)->delete();
            $codes = $operation === 'codes' ? $this->newCodes($user) : [];
            $this->event($user, $operation === 'codes' ? 'mfa_codes_regenerated' : 'mfa_disabled');
            $this->scheduleFinish($request, $user);
            return $codes;
        }, 3);
    }

    /** Caller holds the fresh user's exclusive lock and the enclosing business transaction. */
    public function confirmSensitive(Request $request, User $user, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $factor, bool $recovery): void
    {
        abort_unless(DB::transactionLevel()>0&&AccountState::usable($user)&&MfaState::valid($request,$user),403,'Új hitelesítés szükséges.');
        $this->password($user,$password);
        $active=MfaState::active($user);
        if($active&&!$this->consumeLocked($user,$factor,$recovery)) self::fail();
        $request->attributes->set('session_auth_method',$active?($recovery?'password_recovery':'password_totp'):'password');
    }

    public function renewAfterConfirmation(Request $request, User $user): void
    {
        $this->scheduleFinish($request,$user);
    }

    public function resetByAdmin(Request $request, User $target, int $version, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $factor, bool $recovery, string $reason, bool $identityVerified): void
    {
        DB::transaction(function () use ($request, $target, $version, $password, $factor, $recovery, $reason, $identityVerified) {
            $admins = UserAccess::activeAdmins()->orderBy('id')->lockForUpdate()->get();
            $hint = $request->user(); $actor = $admins->firstWhere('id', $hint?->id);
            abort_unless($actor?->isUsableAdministrator() && $actor->access_version === $hint->access_version
                && MfaState::valid($request, $actor), 403, 'Adminisztrátori újrahitelesítés szükséges.');
            if($request->session()->has(SessionRegistry::KEY)) app(SessionRegistry::class)->assertCurrent($request,$actor,true);
            $account = $admins->firstWhere('id', $target->id) ?? $this->lock($target);
            abort_if($account->id === $actor->id, 403, 'Saját adminisztrátori hitelesítő-helyreállítás itt nem végezhető.');
            abort_unless(MfaState::configured($account) || $account->mfa_recovery_required, 422, 'A fiókhoz nincs helyreállítandó kétlépcsős hitelesítés.');
            abort_unless($identityVerified && in_array($reason, ['lost_authenticator', 'compromised'], true), 422, 'Igazolt személyazonosság és indok szükséges.');
            abort_unless((int) $account->lock_version === $version, 409, 'A fiók közben megváltozott.');
            abort_if($account->isUsableAdministrator() && $admins->filter->isUsableAdministrator()->count() <= 1, 422, 'Az utolsó használható adminisztrátor nem állítható helyre ezen a felületen.');
            $this->password($actor, $password);
            if (MfaState::active($actor) && !$this->consumeLocked($actor, $factor, $recovery)) self::fail();
            $this->recoveryRestriction($account, $actor->id, $reason);
        }, 3);
    }

    public function recoveryRestriction(User $user, ?int $actorId, string $reason): void
    {
        // Caller must hold the account lock; admin callers also lock administrators in ID order.
        $user->mfa_secret = null; $user->mfa_confirmed_at = null; $user->mfa_last_step = null;
        $user->mfa_recovery_required = true; $user->mfa_version++; $user->password_reset_required = true;
        UserAccess::revoke($user,'mfa_recovery'); $user->lock_version++; $user->save();
        DB::table('mfa_recovery_codes')->where('user_id', $user->id)->delete();
        $user->accessEvents()->create(['actor_id' => $actorId ?? $user->id, 'action' => 'mfa_admin_recovery',
            'changes' => ['reason' => $reason, 'identity_verified' => true, 'access_revoked' => true, 'server_operator' => $actorId === null], 'occurred_at' => now()]);
        if (UserAccess::mailAvailable() && $user->hasVerifiedEmail()) app(AccountActions::class)->issue($user, 'forced_password');
        $this->notify($user, 'mfa_admin_recovery');
    }

    public function consume(User $hint, #[\SensitiveParameter] string $code, bool $recovery = false): bool
    {
        return DB::transaction(fn () => $this->consumeLocked($this->lock($hint), $code, $recovery), 3);
    }

    private function consumeLocked(User $user, #[\SensitiveParameter] string $code, bool $recovery): bool
    {
        if (!MfaState::active($user) || $user->mfa_recovery_required) return false;
        if ($recovery) {
            if (!preg_match('/\A[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{8}){3}\z/D', $code)) return false;
            $used = DB::table('mfa_recovery_codes')->where('user_id', $user->id)->where('mfa_version', $user->mfa_version)
                ->where('code_hash', hash('sha256', strtolower($code)))->whereNull('used_at')->update(['used_at' => now()]);
            if ($used) $this->event($user, 'mfa_recovery_used');
            return $used === 1;
        }
        try { $secret = $user->mfa_secret; }
        catch (\Illuminate\Contracts\Encryption\DecryptException) { self::fail('A hitelesítő nem olvasható. Kérj ellenőrzött rendszergazdai helyreállítást.'); }
        $step = $this->step($secret, $code, $user->mfa_last_step);
        if ($step === null) return false;
        $user->mfa_last_step = $step; $user->save();
        return true;
    }

    public function step(#[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code, ?int $last = null): ?int
    {
        if (!preg_match('/\A[0-9]{6}\z/D', $code)) return null;
        $now = intdiv(now()->timestamp, 30); $window = min(1, max(0, (int) config('mfa.window_steps', 1)));
        for ($step = $now + $window; $step >= $now - $window; $step--) {
            if ($step <= ($last ?? -1)) continue;
            try { $expected = TOTP::createFromSecret($secret, new \App\Support\MfaClock())->at($step * 30); }
            catch (\Throwable) { self::fail('A hitelesítő nem ellenőrizhető. Kérj rendszergazdai segítséget.'); }
            if (hash_equals($expected, $code)) return $step;
        }
        return null;
    }

    private function scheduleFinish(Request $request, User $expected): void
    {
        DB::afterCommit(function () use ($request, $expected) {
            // Reacquire the account in canonical order after the first commit. A concurrent
            // revocation must win over session/remember issuance, never be overwritten by it.
            DB::transaction(function () use ($request, $expected) {
                $current = $this->lock($expected);
                abort_unless((int) $current->mfa_version === (int) $expected->mfa_version && !$current->password_reset_required, 403, 'A fiók hitelesítési állapota megváltozott.');
                $expires = $request->session()->get('mfa.pending.expires');
                abort_if($expires !== null && $expires <= now()->timestamp, 403, 'Az ellenőrzés lejárt. Jelentkezz be újra.');
                $this->finish($request, $current);
            }, 3);
        });
    }

    private function lock(User $hint): User
    {
        $user = User::whereKey($hint->id)->lockForUpdate()->firstOrFail();
        abort_unless($user->isActive() && (int) $user->access_version === (int) $hint->access_version, 403, 'A fiók hozzáférése megváltozott. Jelentkezz be újra.');
        if(request()->hasSession() && request()->session()->has(SessionRegistry::KEY)
            && (request()->user()?->id===$user->id || request()->session()->get('mfa.pending.user')===$user->id)) app(SessionRegistry::class)->assertCurrent(request(),$user,true);
        return $user;
    }
    private function password(User $user, #[\SensitiveParameter] string $password): void
    {
        if (!Hash::check($password, $user->password)) self::fail('A jelenlegi jelszó hibás.');
    }
    private function newCodes(User $user): array
    {
        DB::table('mfa_recovery_codes')->where('user_id', $user->id)->delete(); $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $code = implode('-', str_split(bin2hex(random_bytes(16)), 8)); $codes[] = $code;
            DB::table('mfa_recovery_codes')->insert(['user_id' => $user->id, 'mfa_version' => $user->mfa_version, 'code_hash' => hash('sha256', $code)]);
        }
        return $codes;
    }
    private function event(User $user, string $action): void
    {
        $user->accessEvents()->create(['actor_id' => $user->id, 'action' => $action, 'changes' => [], 'occurred_at' => now()]);
        $this->notify($user, $action);
    }
    private function notify(User $user, string $action): void
    {
        if (!$user->hasVerifiedEmail() || !UserAccess::mailAvailable()) return;
        DB::afterCommit(function () use ($user, $action) {
            try { $user->notify(new \App\Notifications\MfaChanged($action)); }
            catch (\Throwable) {
                $user->accessEvents()->create(['actor_id' => $user->id, 'action' => 'mfa_delivery_failed', 'changes' => [], 'occurred_at' => now()]);
            }
        });
    }
}
