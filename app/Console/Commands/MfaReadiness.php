<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\UserAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Crypt, Schema};

final class MfaReadiness extends Command
{
    protected $signature = 'mfa:readiness';
    protected $description = 'Csak olvasó MFA-bevezetési ellenőrzés, titkok megjelenítése nélkül';
    public function handle(): int
    {
        $schema = Schema::hasColumns('users', ['mfa_secret', 'mfa_version', 'mfa_recovery_required', 'mfa_confirmed_at', 'mfa_last_step']) && Schema::hasTable('mfa_recovery_codes');
        $this->line('MFA-adatbázisséma: '.($schema ? 'rendben' : 'hiányzik'));
        try { $encryption = hash_equals('mfa-readiness', Crypt::decryptString(Crypt::encryptString('mfa-readiness'))); }
        catch (\Throwable) { $encryption = false; }
        $this->line('Titkosítási konfiguráció: '.($encryption ? 'rendben' : 'nem használható'));
        $roles = config('mfa.required_roles', []);
        $this->line('Kötelező szerepkörpolicy: '.($roles ? implode(', ', $roles) : 'kikapcsolva'));
        if (!$schema) return self::FAILURE;
        $admins = UserAccess::usableAdmins()->count();
        $mfaAdmins = UserAccess::usableAdmins()->whereNotNull('mfa_confirmed_at')->whereNotNull('mfa_secret')->count();
        $this->line('Használható adminisztrátorok: '.$admins);
        $this->line('Aktív MFA-val rendelkező használható adminisztrátorok: '.$mfaAdmins);
        $this->line('MFA-helyreállításra várók: '.User::where('mfa_recovery_required', true)->count());
        $this->line('Kötelező beállításra várók: '.User::whereIn('role', $roles)->whereNull('mfa_confirmed_at')->count());
        $drill = !empty(config('mfa.recovery_drill_at'));
        $this->line('Dokumentált helyreállítási gyakorlat megadva: '.($drill ? 'igen (kézzel ellenőrizendő)' : 'nem'));
        $this->warn('Ez a parancs nem bizonyít személyazonosságot, szerveróra-pontosságot, mentés-visszaállíthatóságot vagy a helyreállítási gyakorlat tényleges sikerét.');
        if ($roles && (!$drill || $mfaAdmins < 2)) {
            $this->error('A kötelező MFA éles aktiválása blokkolt: legalább két MFA-s admin és ellenőrzött helyreállítási gyakorlat szükséges.');
            return self::FAILURE;
        }
        return $encryption && $admins > 0 && !array_diff($roles, array_keys(User::ROLES)) ? self::SUCCESS : self::FAILURE;
    }
}
