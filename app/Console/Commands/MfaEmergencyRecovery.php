<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Mfa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class MfaEmergencyRecovery extends Command
{
    protected $signature = 'mfa:emergency-recovery {user} {--confirm=} {--identity-verified} {--reason=}';
    protected $description = 'Kizárólag ellenőrzött szerverüzemeltetői MFA-vészhelyreállítás, korlátozás fenntartásával';
    public function handle(Mfa $mfa): int
    {
        if (PHP_SAPI !== 'cli' || !config('mfa.emergency_enabled') || !$this->option('identity-verified')
            || (string) $this->option('confirm') !== (string) $this->argument('user')
            || !in_array($this->option('reason'), ['lost_authenticator', 'compromised'], true)) {
            $this->error('A vészhelyreállítás nincs engedélyezve vagy hiányzik az ellenőrzött indok/megerősítés.');
            return self::FAILURE;
        }
        DB::transaction(function () use ($mfa) {
            $admins = \App\Services\UserAccess::activeAdmins()->orderBy('id')->lockForUpdate()->get();
            $user = $admins->firstWhere('id', (int) $this->argument('user'));
            abort_unless($user, 422, 'Csak aktív adminisztrátor állítható helyre.');
            $mfa->recoveryRestriction($user, null, (string) $this->option('reason'));
        }, 3);
        $this->warn('A régi hozzáféréseket visszavontuk. Új jelszó és új MFA-regisztráció szükséges; a fiók továbbra is korlátozott.');
        return self::SUCCESS;
    }
}
