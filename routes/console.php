<?php

use Illuminate\Foundation\Inspiring;
use App\Models\User;
use App\Services\UserAccess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('inventory:create-admin {name} {email}', function () {
    if (UserAccess::activeAdmins()->where('password_change_required', false)->exists()) {
        $this->error('Már van aktív adminisztrátor.');
        return 1;
    }

    $validator = Validator::make([
        'name' => $this->argument('name'),
        'email' => $this->argument('email'),
        'password' => $this->output->askQuestion(\App\Support\PasswordPolicy::secretQuestion('Az adminisztrátor jelszava')),
        'password_confirmation' => $this->output->askQuestion(\App\Support\PasswordPolicy::secretQuestion('Jelszó megerősítése')),
    ], [
        'name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        'password' => \App\Support\PasswordPolicy::rules(),
    ]);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) $this->error($error);
        return 1;
    }

    $created = DB::transaction(function () use ($validator) {
        if (UserAccess::activeAdmins()->orderBy('id')->lockForUpdate()->get()->contains(fn (User $user) => !$user->password_change_required)) return false;

        $data = $validator->validated();
        $data['password'] = \Illuminate\Support\Facades\Hash::make($data['password']);
        User::create($data + ['role' => 'admin']);
        return true;
    }, 3);
    if (!$created) {
        $this->error('Már van aktív adminisztrátor.');
        return 1;
    }

    $this->info('Az adminisztrátori fiók létrejött.');
})->purpose('Az első aktív adminisztrátor létrehozása');

Artisan::command('inventory:auth-readiness {--production}', function () {
    try {
        $verifiedAdmins = UserAccess::activeAdmins()->where('password_change_required', false)
            ->where('password_reset_required', false)->whereNotNull('email_verified_at')->count();
        $unverified = User::whereNull('deactivated_at')->whereNull('email_verified_at')->count();
        $mail = UserAccess::mailAvailable();
        $origin = parse_url(config('app.url'));
        $https = ($origin['scheme'] ?? '') === 'https';
        $this->info('Használható, e-mailben igazolt adminisztrátorok: '.$verifiedAdmins);
        $this->line('Aktív, e-mailben még nem igazolt fiókok: '.$unverified);
        $this->line('Kézbesítő transport konfigurálva: '.($mail ? 'igen' : 'nem'));
        $this->line('Ez a vizsgálat nem küld levelet és nem igazolja az SMTP-kézbesítést vagy a helyreállítási eljárást.');
        if (!$mail || $verifiedAdmins < 1 || ($this->option('production') && !$https)) {
            $this->error('A kötelező bevezetés előfeltételei még nem teljesülnek.');
            return 1;
        }
        $this->info('A technikai előfeltételek teljesülnek. Az átállás előtt ellenőrizd a tényleges tesztkézbesítést, a fiókbesorolást és a helyreállítási tervet.');
        return 0;
    } catch (\Throwable) {
        $this->error('Az ellenőrzés nem végezhető el. Ellenőrizd a függő migrációkat és az adatbázis-kapcsolatot.');
        return 1;
    }
})->purpose('Titokmentes, csak olvasó fiókbiztonsági bevezetési ellenőrzés');

Artisan::command('inventory:password-policy-check', function () {
    try {
        $count = app(\App\Support\PasswordBlocklist::class)->readiness();
        $this->info('A helyi jelszóellenőrzés működik. Ellenőrzött listaelemek: '.$count.'.');
        return 0;
    } catch (\RuntimeException) {
        $this->error('A helyi jelszólista hiányzik vagy sérült. Új jelszó nem állítható be; a meglévő bejelentkezést ez nem tiltja.');
        return 1;
    }
})->purpose('A helyi jelszólista integritásának csak olvasó ellenőrzése');
