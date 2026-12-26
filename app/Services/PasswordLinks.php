<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\{DB, Password};

final class PasswordLinks
{
    public function validBrokerLink(string $token, string $email): bool
    {
        return app(\Illuminate\Support\Timebox::class)->call(function () use ($token, $email) {
        $user = User::where('email', $email)->whereNull('deactivated_at')->where('password_reset_required', false)->first();
        if (!$user) return false;
        $binding = DB::table('password_reset_tokens')->where('email', $user->email)->first();
        return $binding && (int) $binding->account_id === (int) $user->id && $binding->account_access_version !== null
            && (int) $binding->account_access_version === (int) $user->access_version && Password::tokenExists($user, $token);
        }, 200000);
    }

    /** Caller locks the fresh user; public requests never rotate a usable, delivered link. */
    public function requestPublic(User $user): void
    {
        if (!$user->isActive() || !UserAccess::mailAvailable()) return;
        $purpose = $user->password_reset_required ? 'forced_password' : ($this->invitation($user) ? 'invite' : 'password_reset');
        if ($this->held($user, $purpose)) return;
        $status = $this->send($user, publicPurpose: $purpose, context: 'continuation');
        if ($status === Password::RESET_LINK_SENT) {
            $user->accessEvents()->create(['actor_id' => $user->id, 'action' => 'recovery_requested',
                'changes' => ['source' => 'public_unverified', 'purpose' => $purpose], 'occurred_at' => now()]);
        }
    }

    private function invitation(User $user): bool
    {
        if (!$user->password_change_required) return false;
        $mode = data_get($user->accessEvents()->where('action', 'created')->oldest('id')->first(), 'changes.password_delivery');
        if ($mode !== null) return $mode === 'link';
        // Legacy records: only an actual prior invitation is evidence; the flag alone is insufficient.
        return !$user->hasVerifiedEmail() && DB::table('account_actions')->where('user_id', $user->id)->where('purpose', 'invite')->exists();
    }

    private function held(User $user, string $purpose): bool
    {
        if ($purpose !== 'password_reset') {
            $record = DB::table('account_actions')->where('user_id', $user->id)->where('purpose', $purpose)
                ->where('email', $user->email)->where('access_version', $user->access_version)
                ->whereNull('consumed_at')->where('expires_at', '>', now())->latest('id')->first();
            if (!$record) return false;
            $state = $record->delivery;
            $created = \Illuminate\Support\Carbon::parse($record->created_at);
        } else {
            $record = DB::table('password_reset_tokens')->where('email', $user->email)->first();
            if (!$record || (int) $record->account_id !== (int) $user->id || $record->account_access_version === null
                || (int) $record->account_access_version !== (int) $user->access_version) return false;
            $created = \Illuminate\Support\Carbon::parse($record->created_at);
            if (now()->gte($created->copy()->addMinutes((int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire')))) return false;
            $event = $user->accessEvents()->where('action', 'account_delivery')->where('occurred_at', '>=', $created)->latest('id')->first();
            $state = data_get($event, 'changes.status', 'pending');
        }
        if ($state === 'accepted') return true;
        $seconds = $state === 'failed' ? (int) config('account_security.recovery_retry_seconds', 60) : (int) config('account_security.recovery_pending_seconds', 300);
        return now()->lt($created->addSeconds(max(60, $seconds)));
    }

    /** User row must be locked by the surrounding transaction. */
    public function send(User $user, bool $administrator = false, ?string $publicPurpose = null, string $context = 'neutral'): string
    {
        if ($user->password_reset_required) $publicPurpose = 'forced_password';
        if ($publicPurpose !== 'password_reset' && ($user->password_change_required || $user->password_reset_required)) {
            app(AccountActions::class)->issue($user, $publicPurpose ?? ($user->password_reset_required ? 'forced_password' : 'invite'), context: $context);
            return Password::RESET_LINK_SENT;
        }
        return Password::sendResetLink(['email' => $user->email, 'deactivated_at' => null], function (User $account, string $token) use ($administrator) {
            DB::table('password_reset_tokens')->where('email', $account->email)->update([
                'account_id' => $account->id, 'account_access_version' => (int) $account->access_version,
            ]);
            DB::afterCommit(function () use ($account, $token, $administrator) {
                $status = 'failed';
                try {
                    if (UserAccess::mailAvailable()) {
                        if ($administrator) {
                            $url = \App\Support\AuthOrigin::url(route('password.reset', ['token' => $token, 'email' => $account->email], absolute: false));
                            \Illuminate\Support\Facades\Notification::route('mail', $account->email)->notify(new \App\Notifications\AccountActionLink($url, 'admin_password', (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire')));
                        } else $account->sendPasswordResetNotification($token);
                        $status = 'accepted';
                    }
                } catch (\Throwable) {
                    // The transport can include the secret URL in exception text: never log it.
                }
                $account->accessEvents()->create(['actor_id' => $account->id, 'action' => 'account_delivery',
                    'changes' => ['status' => $status, 'source' => 'system', 'purpose' => $administrator ? 'admin_password' : 'password_reset'], 'occurred_at' => now()]);
            });
        });
    }
}
