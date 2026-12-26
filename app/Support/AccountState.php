<?php

namespace App\Support;

use App\Models\User;

final class AccountState
{
    public static function entryRoute(User $user): string
    {
        if ($user->password_reset_required) return 'password.request';
        if ($user->password_change_required) return 'password.setup';
        return self::emailAllowed($user) ? 'dashboard' : 'verification.notice';
    }

    public static function label(User $user): string
    {
        if (!$user->isActive()) return 'Inaktív';
        if ($user->password_reset_required) return 'Biztonsági jelszóbeállítás szükséges';
        if ($user->password_change_required) return $user->hasVerifiedEmail() ? 'Kötelező jelszóváltoztatás' : 'Aktiválásra vár';
        if (!self::emailAllowed($user)) return 'E-mail-igazolás szükséges';
        if (MfaState::broken($user)) return 'Hitelesítő-helyreállítás szükséges';
        if ($user->mfa_recovery_required) return 'Új hitelesítő beállítása szükséges';
        if (MfaState::required($user) && !MfaState::active($user)) return 'Kétlépcsős hitelesítés beállítása szükséges';
        return 'Használható';
    }

    public static function emailRequired(User $user): bool
    {
        return app()->environment('production') || config('account_security.email_policy') !== 'transition'
            || (bool) $user->email_verification_required;
    }

    public static function emailAllowed(User $user): bool
    {
        return $user->hasVerifiedEmail() || !self::emailRequired($user);
    }

    public static function usable(User $user): bool
    {
        return self::baseUsable($user) && !$user->mfa_recovery_required && !MfaState::broken($user)
            && (!MfaState::required($user) || MfaState::active($user));
    }

    public static function baseUsable(User $user): bool
    {
        return $user->isActive() && !$user->password_change_required && !$user->password_reset_required
            && self::emailAllowed($user);
    }
}
