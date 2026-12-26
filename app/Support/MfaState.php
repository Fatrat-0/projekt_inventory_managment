<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

final class MfaState
{
    public static function configured(User $user): bool { return $user->mfa_confirmed_at !== null || $user->getRawOriginal('mfa_secret') !== null; }
    public static function active(User $user): bool { return $user->mfa_confirmed_at !== null && is_string($user->getRawOriginal('mfa_secret')) && $user->getRawOriginal('mfa_secret') !== ''; }
    public static function broken(User $user): bool { return self::configured($user) && !self::active($user); }
    public static function required(User $user): bool { return in_array($user->role, config('mfa.required_roles', []), true); }
    public static function needed(User $user): bool { return self::configured($user) || self::required($user) || $user->mfa_recovery_required; }
    public static function policy(): string
    {
        $roles = config('mfa.required_roles', []); sort($roles);
        return hash('sha256', json_encode($roles, JSON_THROW_ON_ERROR));
    }
    public static function valid(Request $request, User $user): bool
    {
        if (!self::needed($user)) return true;
        if (!self::active($user) || $user->mfa_recovery_required || !$request->hasSession()) return false;
        $proof = $request->session()->get('mfa.proof', []);
        if (!is_array($proof) || !is_int($proof['at'] ?? null)) return false;
        return ($proof['user'] ?? null) === (int) $user->id
            && ($proof['access'] ?? null) === (int) $user->access_version
            && ($proof['version'] ?? null) === (int) $user->mfa_version
            && ($proof['policy'] ?? null) === self::policy()
            && ($proof['at'] ?? PHP_INT_MAX) <= now()->timestamp
            && ($proof['at'] ?? 0) > now()->timestamp - config('mfa.session_seconds');
    }
    public static function prove(Request $request, User $user): void
    {
        $request->session()->put('mfa.proof', ['user' => (int) $user->id, 'access' => (int) $user->access_version,
            'version' => (int) $user->mfa_version, 'policy' => self::policy(), 'at' => now()->timestamp]);
    }
    public static function label(User $user): string
    {
        if ($user->mfa_recovery_required) return 'Új hitelesítő beállítása szükséges';
        if (self::broken($user)) return 'Hiányos hitelesítési állapot – ellenőrzött helyreállítás szükséges';
        if (self::active($user)) return 'Aktív';
        return self::required($user) ? 'Kötelező, még nincs beállítva' : 'Nincs beállítva';
    }
}
