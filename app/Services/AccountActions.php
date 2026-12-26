<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\AccountActionLink;
use Illuminate\Support\Facades\{DB, Notification};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AccountActions
{
    public const PURPOSES = ['invite', 'forced_password', 'verify', 'email_change'];

    /** Caller holds the user row lock. Network delivery happens after commit. */
    public function issue(User $user, string $purpose, ?string $email = null, string $context = 'neutral'): void
    {
        if (!in_array($purpose, self::PURPOSES, true)) throw new \InvalidArgumentException('Ismeretlen fiókművelet.');
        if (!in_array($context, ['initial', 'continuation', 'neutral'], true)) throw new \InvalidArgumentException('Ismeretlen kezdeményezési környezet.');
        abort_unless($user->isActive(), 403);
        $email ??= $user->email;
        DB::table('account_actions')->where('user_id', $user->id)->where('purpose', $purpose)
            ->whereNull('consumed_at')->update(['consumed_at' => now()]);
        $token = Str::random(64);
        $minutes = max(1, (int) config('account_security.action_expire_minutes', 60));
        $id = DB::table('account_actions')->insertGetId([
            'user_id' => $user->id, 'purpose' => $purpose, 'email' => $email,
            'token_hash' => hash('sha256', $token), 'access_version' => (int) $user->access_version,
            'expires_at' => now()->addMinutes($minutes), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::afterCommit(function () use ($id, $token, $email, $user, $purpose, $minutes, $context) {
            $status = 'failed';
            if (UserAccess::mailAvailable()) {
                try {
                    Notification::route('mail', $email)->notify(new AccountActionLink(\App\Support\AuthOrigin::url('/fiokmuvelet/'.$token), $purpose, $minutes, $context));
                    $status = 'accepted';
                } catch (\Throwable) {
                    // Never log transport exception bodies: they may contain the bearer URL.
                }
            }
            DB::table('account_actions')->where('id', $id)->update(['delivery' => $status, 'updated_at' => now()]);
            $user->accessEvents()->create(['actor_id' => $user->id, 'action' => 'account_delivery',
                'changes' => ['status' => $status, 'source' => 'system', 'purpose' => $purpose], 'occurred_at' => now()]);
        });
    }

    public function redeem(string $token, ?string $password): string
    {
        $hash = hash('sha256', $token);
        // Lock order: administrator rows, target user, then action. Compatible with UserAccess.
        $hint = DB::table('account_actions')->where('token_hash', $hash)->first();
        if (!$hint) $this->invalid();
        try {
            return DB::transaction(function () use ($hint, $hash, $password) {
            $admins = UserAccess::activeAdmins()->orderBy('id')->lockForUpdate()->get();
            $user = $admins->firstWhere('id', $hint->user_id) ?? User::whereKey($hint->user_id)->lockForUpdate()->first();
            $action = DB::table('account_actions')->where('token_hash', $hash)->lockForUpdate()->first();
            if (!$user || !$user->isActive() || !$action || $action->consumed_at
                || now()->gte($action->expires_at) || $action->access_version !== $user->access_version) $this->invalid();
            if ($action->purpose !== 'email_change' && $action->email !== $user->email) $this->invalid();
            if (in_array($action->purpose, ['invite', 'forced_password'], true)) {
                \Illuminate\Support\Facades\Validator::make(['password' => $password], ['password' => \App\Support\PasswordPolicy::rules(false)])->validate();
                $user->password = \Illuminate\Support\Facades\Hash::make($password);
                $user->password_change_required = false;
                $user->password_reset_required = false;
                if ($action->purpose === 'invite') $user->email_verified_at = now();
            } elseif ($action->purpose === 'verify') {
                $user->email_verified_at = now();
            } elseif ($action->purpose === 'email_change') {
                if (User::where('email', $action->email)->whereKeyNot($user->id)->exists()) $this->invalid();
                $user->email = $action->email;
                $user->email_verified_at = now();
            } else $this->invalid();
            UserAccess::revoke($user,match($action->purpose){'email_change'=>'email_changed','verify'=>'email_verified',default=>'forced_password'});
            $user->lock_version++;
            $user->save();
            DB::table('account_actions')->where('user_id', $user->id)->whereNull('consumed_at')->update(['consumed_at' => now()]);
            $user->accessEvents()->create(['actor_id' => $user->id, 'action' => 'account_'.$action->purpose,
                'changes' => [], 'occurred_at' => now()]);
            return $action->purpose;
            }, 3);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            $this->invalid();
        }
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['link' => 'A hivatkozás érvénytelen, lejárt vagy már felhasználtad. Kérj újat.']);
    }
}
