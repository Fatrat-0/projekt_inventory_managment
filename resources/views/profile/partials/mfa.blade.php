@php($activeMfa = \App\Support\MfaState::active($user))
<x-auth-session-status :status="session('status')" />
<div class="profile-workspace" data-mfa-settings>
    <section class="profile-card profile-state" aria-labelledby="mfa-state-title" data-profile-state data-active="{{ $activeMfa ? 'true' : 'false' }}">
        <div class="profile-state-title">
        <span aria-hidden="true" class="profile-state-icon {{ $activeMfa ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}"><x-icon name="shield" class="h-6 w-6" /></span>
        <div class="space-y-2">
        <h2 id="mfa-state-title" class="text-lg font-semibold text-gray-900">{{ $activeMfa ? 'A kétlépcsős hitelesítés aktív' : 'A kétlépcsős hitelesítés nincs beállítva' }}</h2>
        <span class="inline-flex rounded-full px-3 py-1 text-sm font-semibold {{ $activeMfa ? 'bg-green-50 text-green-800' : 'bg-gray-100 text-gray-700' }}" data-mfa-state>{{ $activeMfa ? 'Aktív' : 'Nincs beállítva' }}</span>
        @if($enrolling)<span class="inline-flex rounded-full bg-amber-50 px-3 py-1 text-sm font-semibold text-amber-900">{{ $activeMfa ? 'Hitelesítőcsere folyamatban' : 'Beállítás folyamatban' }}</span>@endif
        @if(\App\Support\MfaState::required($user))<p class="text-sm text-amber-900">Beállítása kötelező a szerepköröd alapján.</p>@endif
        </div></div>
        @if($activeMfa)
            <p class="profile-state-summary text-sm text-gray-600">A fiókod további hitelesítési védelemmel rendelkezik. Bejelentkezéskor a jelszavad mellett a hitelesítő alkalmazásod kódját is meg kell adnod.</p>
            <dl class="profile-state-meta"><div><dt>Hitelesítési mód</dt><dd>Hitelesítő alkalmazás</dd></div><div><dt>Beállítva</dt><dd>{{ \App\Support\BusinessTime::format($user->mfa_confirmed_at) }}</dd></div></dl>
        @else
            <p class="profile-state-summary text-sm text-gray-600">A kétlépcsős hitelesítés további védelmet biztosít a fiókod számára. A jelszavad mellett egy hitelesítő alkalmazás egyszer használatos kódját is kérjük majd.</p>
            <p class="profile-state-summary text-sm text-gray-600">Szabványos hitelesítő alkalmazás szükséges, például Google Authenticator, Microsoft Authenticator vagy Aegis.</p>
            <div><a href="{{ route('mfa.setup') }}" class="inline-flex min-h-11 max-w-full items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">{{ $enrolling ? 'Beállítás folytatása' : 'Kétlépcsős hitelesítés bekapcsolása' }}</a></div>
        @endif
    </section>
    @if($activeMfa)
        <div class="profile-management-grid">
        <section class="profile-card profile-management-card" aria-labelledby="mfa-app-title" data-profile-management-card>
            <h2 id="mfa-app-title" class="profile-heading"><x-icon name="phone" />Hitelesítő alkalmazás</h2>
            <div><span class="inline-flex rounded-full bg-green-50 px-3 py-1 text-xs font-semibold text-green-800">Párosítva</span></div>
            <p class="text-sm text-gray-600">A párosított alkalmazás időalapú, egyszer használatos kódokat készít a bejelentkezéshez.</p>
            <p class="text-sm text-gray-600">Telefoncsere esetén új hitelesítőt állíthatsz be. A jelenlegi a csere sikeres véglegesítéséig működik.</p>
            <div class="profile-card-action" data-profile-card-action><a href="{{ route('mfa.setup') }}" class="inline-flex min-h-11 items-center rounded-md border border-gray-300 px-4 py-2 text-sm font-semibold text-indigo-700">Hitelesítő alkalmazás cseréje</a></div>
        </section>
        <section class="profile-card profile-management-card" aria-labelledby="mfa-codes-title" data-profile-management-card>
            <h2 id="mfa-codes-title" class="profile-heading"><x-icon name="key" />Helyreállítási kódok</h2>
            <x-mfa-code-stock :remaining="$remainingCodes" />
            @if($remainingCodes === 0)<p role="status" class="text-sm font-semibold text-red-700">Nincs megmaradt helyreállítási kód. Készíts újakat, amíg hozzáférsz a hitelesítőhöz.</p>
            @elseif($remainingCodes <= 3)<p role="status" class="text-sm font-semibold text-amber-900">Kevés helyreállítási kód maradt. Érdemes újakat készítened.</p>@endif
            <p class="text-sm text-gray-600">A korábbi kódokat nem tudjuk újra megmutatni. Az új készlet érvényteleníti a régit.</p>
            <div class="profile-card-action" data-profile-card-action>
            <x-modal name="mfa-codes" native title="Új helyreállítási kódok készítése" trigger="Új helyreállítási kódok készítése" :show="$errors->mfaCodes->any()">
                <form x-show="!issuedCodes.length" method="POST" action="{{ route('mfa.sensitive','codes') }}" @submit="submit($event)" class="space-y-4">@csrf
                    <p class="text-sm text-gray-600">A régi kódok és a többi munkamenet érvénytelenné válnak. A tíz új kód csak a sikeres művelet után látható.</p>
                    <x-mfa-credentials prefix="codes" error-bag="mfaCodes" />
                    <x-input-error :messages="$errors->mfaCodes->all()" />
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirmed" value="1" required class="mt-1 rounded border-gray-300">Megértettem: a régi kódok és más munkameneteim érvénytelenné válnak.</label>
                    <x-primary-button variant="indigo" x-bind:disabled="saving || uncertain">Új kódok készítése</x-primary-button>
                </form>
                <div x-cloak x-show="issuedCodes.length"><x-alert type="success" class="mb-3">Az új helyreállítási kódok elkészültek. Mentsd el őket biztonságos helyre.</x-alert><h3 class="mb-3 font-semibold">Helyreállítási kódok mentése</h3><x-mfa-code-list dynamic /></div>
            </x-modal>
            </div>
        </section>
        </div>
        <section class="profile-card profile-info" aria-labelledby="mfa-help-title">
            <h2 id="mfa-help-title" class="mb-2 flex items-center gap-2 text-sm font-semibold text-gray-900"><x-icon name="info" />Mi történik, ha elveszítem a telefonomat?</h2>
            <p class="text-sm text-gray-600">A jelszavad mellett egy megmaradt helyreállítási kóddal is bejelentkezhetsz. Ha egyik hitelesítési lehetőség sem érhető el, kérj ellenőrzött adminisztrátori segítséget.</p>
        </section>
        <section class="profile-card profile-danger" aria-labelledby="mfa-danger-title" data-profile-danger>
            <div><h2 id="mfa-danger-title" class="mb-2 flex items-center gap-2 text-base font-semibold text-red-700"><x-icon name="warning" />Veszélyes műveletek</h2>
            @if(\App\Support\MfaState::required($user))
                <p class="text-sm text-gray-600">A szerepkörödhöz kötelező a kétlépcsős hitelesítés, ezért nem kapcsolható ki. Hitelesítőcserét kezdeményezhetsz.</p>
            @else
                <p class="text-sm text-gray-600">Kikapcsolás után a bejelentkezést csak a jelszó védi, és a helyreállítási kódok is megszűnnek.</p>
            @endif
            </div>
            @if(!\App\Support\MfaState::required($user))
                <x-modal name="mfa-disable" native danger title="Kétlépcsős hitelesítés kikapcsolása" trigger="Kétlépcsős hitelesítés kikapcsolása" :show="$errors->mfaDisable->any()">
                    <form method="POST" action="{{ route('mfa.sensitive','disable') }}" @submit="submit($event)" class="space-y-4">@csrf
                        <p class="text-sm text-gray-600">A második tényező és a helyreállítási kódok megszűnnek. A többi munkamenet érvényét veszti.</p>
                        <x-mfa-credentials prefix="disable" error-bag="mfaDisable" />
                        <x-input-error :messages="$errors->mfaDisable->all()" />
                        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirmed" value="1" required class="mt-1 rounded border-gray-300">Megértettem a védelem megszűnését és a hozzáférések visszavonását.</label>
                        <button type="submit" :disabled="saving || uncertain" class="min-h-11 rounded-md bg-red-700 px-4 py-2 text-sm font-semibold text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-red-600 disabled:opacity-50">Kikapcsolás megerősítése</button>
                    </form>
                </x-modal>
            @endif
        </section>
    @endif
</div>
