<x-user-layout :$context>
    @php
        $roles = \App\Models\User::ROLES;
        $localRoles = \App\Models\WarehouseMembership::ROLES;
    @endphp
    <div class="app-page mx-auto max-w-5xl space-y-4 py-4">
        <a class="inline-block text-sm text-gray-500 hover:text-indigo-600" href="{{ \App\Support\ListingReturnContext::url('users.index', $context) }}">← Felhasználók</a>
        <x-page-toolbar title="Felhasználói adatlap">
            <a class="inline-flex min-h-10 items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500" href="{{ route('users.edit', ['user' => $user, 'context' => $context ?: null]) }}">Szerkesztés</a>
        </x-page-toolbar>
        <x-operation-feedback />
        <x-auth-session-status :status="session('status')" />
        <section aria-labelledby="account-title" class="rounded-lg border border-gray-200 bg-white p-4 sm:p-5">
            <div class="mb-4 flex items-start justify-between gap-2">
                <h2 id="account-title" class="min-w-0 [overflow-wrap:anywhere] text-lg font-semibold">{{ $user->name }}</h2>
                @include('users.actions', ['variant' => 'detail'])
            </div>
            <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div class="min-w-0"><dt class="text-gray-600">E-mail-cím</dt><dd class="mt-1 break-all">{{ $user->email }}</dd></div>
                <div><dt class="text-gray-600">Globális szerepkör</dt><dd class="mt-1">@include('users.role-badge')</dd></div>
                <div><dt class="text-gray-600">Állapot</dt><dd class="mt-1">@include('users.status')@if($user->deactivated_at)<p class="mt-1">Inaktiválva {{ \App\Support\BusinessTime::format($user->deactivated_at) }}</p>@endif @if($user->password_change_required)<p class="mt-1">Saját jelszó beállítására vár.</p>@endif</dd></div>
                <div><dt class="text-gray-600">Fiók létrehozása</dt><dd class="mt-1">{{ ($user->created_at ? \App\Support\BusinessTime::format($user->created_at) : null) ?? '–' }}</dd></div>
            </dl>
        </section>
        <section class="rounded-lg border border-gray-200 bg-white p-4 space-y-3" aria-label="Fiókbiztonság">
            <h2 class="font-semibold">Fiókbiztonság</h2>
            <p>E-mail: {{ $user->email_verified_at ? 'Igazolt' : 'Még nincs igazolva' }}</p>
            @if($user->password_reset_required)<p>Biztonsági jelszóbeállítás szükséges; a régi jelszó nem oldja fel.</p>@endif
            @if($pendingEmail ?? null)<p class="break-all">Új e-mail igazolásra vár: {{ $pendingEmail }}</p>@endif
            @php
                $delivery = $securityDelivery ?? null;
            @endphp
            @if($delivery)<p>Legutóbbi levél: {{ ['accepted'=>'A levelező átvette (nem kézbesítési igazolás)', 'failed'=>'Az átadás sikertelen, újraküldés szükséges', 'pending'=>'Átadásra vár'][$delivery] ?? 'Ismeretlen' }}</p>@endif
            @if($user->isActive())
                <div x-data="{ saving: false }" @pageshow.window="if ($event.persisted) { saving = false; $refs.forceDialog.close(); $refs.forceForm.reset() }">
                    <button type="button" class="min-h-10 rounded-md border border-red-300 px-3 py-2 text-sm font-semibold text-red-700 focus-visible:ring-2 focus-visible:ring-red-500" @click="$refs.forceDialog.showModal()">Jelszóváltoztatás kikényszerítése</button>
                    <dialog x-ref="forceDialog" aria-labelledby="force-password-title" :aria-busy="saving"
                        class="m-auto max-h-[calc(100dvh-2rem)] w-[min(32rem,calc(100vw-2rem))] overflow-y-auto rounded-lg border border-gray-200 bg-white p-5 shadow-xl backdrop:bg-gray-950/40 [overflow-wrap:anywhere]"
                        x-init="if (@js($errors->forcePassword->any())) $nextTick(() => $el.showModal())"
                        @cancel="if (saving) $event.preventDefault()" @close="saving = false; $refs.forceForm.reset(); $el.previousElementSibling.focus()">
                        <h3 id="force-password-title" class="font-semibold">Biztonsági jelszócsere megerősítése</h3>
                        <div class="my-3 rounded-md bg-gray-50 p-3 text-sm"><p class="font-semibold">{{ $user->name }}</p><p class="break-all">{{ $user->email }}</p></div>
                        <p class="my-3 text-sm">Minden korábbi munkamenet érvényét veszti. A régi jelszó nem oldja fel a korlátozást. Új jelszóbeállító levelet küldünk; a levél hibája nem állítja vissza a hozzáférést.</p>
                        <form x-ref="forceForm" method="POST" action="{{ route('users.force-password', $user) }}" class="space-y-4" @submit="if (saving) $event.preventDefault(); else saving = true">
                            @csrf
                            <input type="hidden" name="lock_version" value="{{ $user->lock_version }}">
                            <div><x-input-label for="force-reason" value="Indok" required />
                                <select id="force-reason" name="reason" required class="mt-1 w-full rounded-md border-gray-300"><option value="">Válassz indokot</option><option value="compromised" @selected(old('reason') === 'compromised')>Feltételezett kompromittálódás</option><option value="administrator_request" @selected(old('reason') === 'administrator_request')>Adminisztrátori biztonsági intézkedés</option></select>
                            </div>
                            @if(!\App\Http\Middleware\RequireRecentAccountPassword::confirmed(request()) || $errors->forcePassword->any())
                                <div><x-input-label for="force-current-password" value="Saját adminisztrátori jelszó" required />
                                    <x-password-input error-bag="forcePassword" id="force-current-password" name="current_password" autocomplete="current-password" required class="mt-1 block w-full" aria-describedby="force-password-error" />
                                    <x-input-error id="force-password-error" :messages="$errors->forcePassword->get('current_password')" class="mt-2" />
                                </div>
                            @else
                                <p class="text-sm text-gray-600">Az adminisztrátori jelszómegerősítés még érvényes.</p>
                            @endif
                            <div class="flex flex-wrap justify-end gap-2">
                                <x-secondary-button type="button" @click="$refs.forceDialog.close()" x-bind:disabled="saving">Mégse</x-secondary-button>
                                <button type="submit" class="min-h-10 rounded-md bg-red-700 px-3 py-2 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-red-500 disabled:opacity-50" :disabled="saving">Jelszócsere kikényszerítése</button>
                            </div>
                        </form>
                    </dialog>
                </div>
            @endif
        </section>
        <section aria-labelledby="account-mfa" class="space-y-3 rounded-lg border border-gray-200 bg-white p-4 sm:p-5">
            <h2 id="account-mfa" class="font-semibold">Kétlépcsős hitelesítés</h2>
            <p>Állapot: <strong>{{ \App\Support\MfaState::label($user) }}</strong></p>
            @if($user->mfa_confirmed_at)<p class="text-sm text-gray-600">Beállítva: {{ \App\Support\BusinessTime::format($user->mfa_confirmed_at) }}.</p>@endif
            @if(auth()->id() !== $user->id && (\App\Support\MfaState::configured($user) || $user->mfa_recovery_required))
                <x-modal name="admin-mfa" native danger title="Ellenőrzött hitelesítő-helyreállítás" trigger="Ellenőrzött hitelesítő-helyreállítás" :show="$errors->mfaAdmin->any()">
                    <p class="my-3 text-sm">Csak külön személyazonosság-ellenőrzés után használd. Minden korábbi hozzáférés megszűnik; új jelszó és új hitelesítő beállítása szükséges.</p>
                    <form method="POST" action="{{ route('mfa.admin-reset', $user) }}" class="space-y-3" @submit="submit($event)">@csrf
                        <input type="hidden" name="lock_version" value="{{ $user->lock_version }}">
                        <x-mfa-credentials prefix="admin-mfa" error-bag="mfaAdmin" :factor="\App\Support\MfaState::active(auth()->user())" />
                        <div><x-input-label for="admin-mfa-reason" value="Indok" /><select id="admin-mfa-reason" name="reason" required class="mt-1 block w-full rounded-md border-gray-300"><option value="">Válassz indokot</option><option value="lost_authenticator">Elveszett hitelesítő és helyreállítási kódok</option><option value="compromised">Feltételezett kompromittálódás</option></select></div>
                        <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="identity_verified" value="1" required>Külön eljárásban igazoltam a célfiók birtokosának személyazonosságát.</label>
                        <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="confirmed" value="1" required>Megerősítem az összes korábbi hozzáférés visszavonását.</label>
                        <x-input-error :messages="$errors->mfaAdmin->all()" />
                        <button type="submit" :disabled="saving || uncertain" class="min-h-11 rounded-md bg-red-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">Helyreállítás és korlátozás megerősítése</button>
                    </form>
                </x-modal>
            @elseif(auth()->id() === $user->id)<p class="text-sm text-gray-600">A saját kétlépcsős hitelesítésedet a profilban kezelheted. Saját adminisztrátori helyreállítás itt nem végezhető.</p>@endif
        </section>
        <section aria-labelledby="account-warehouses" class="space-y-3 rounded-lg border border-gray-200 bg-white p-4 sm:p-5">
            <div class="flex flex-wrap justify-between gap-2"><h2 id="account-warehouses" class="font-semibold">Raktári hozzáférések</h2><a class="text-sm font-medium text-indigo-700 underline" href="{{ route('users.edit', ['user' => $user, 'context' => $context ?: null]) }}#raktari-tagsagok">Tagságok szerkesztése</a></div>
            @if($user->role === 'admin')
                <p class="text-sm text-gray-700">Az adminisztrátori szerepkör minden raktárra kiterjed. A megtartott tagságok lefokozáskor ismét meghatározzák a helyi hozzáférést.</p>
            @elseif($user->warehouseMemberships->isEmpty())
                <p class="text-sm text-gray-600">Tagság nélkül a fiók elérheti a szerepköréhez tartozó közös nézeteket. A helyi raktári műveletekhez megfelelő tagság szükséges.</p>
            @endif
            @if($user->warehouseMemberships->isNotEmpty())
                <ul class="divide-y divide-gray-100 text-sm">@foreach($user->warehouseMemberships->sortBy(fn ($membership) => $membership->warehouse->warehouse_name) as $membership)
                    <li class="grid min-w-0 gap-x-6 gap-y-1 py-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                        <span class="[overflow-wrap:anywhere] font-medium">{{ $membership->warehouse->warehouse_name }}</span>
                        <ul class="space-y-1">@foreach($membership->roleCodes() as $role)
                            <li><span class="font-medium">{{ $localRoles[$role] }}</span><span class="block text-gray-600">{{ \App\Models\WarehouseMembership::ROLE_DESCRIPTIONS[$role] }}</span></li>
                        @endforeach</ul>
                    </li>
                @endforeach</ul>
            @endif
        </section>
        <section aria-labelledby="jogosultsagi-elozmenyek" class="space-y-3 rounded-lg border border-gray-200 bg-white p-4 sm:p-5">
            <h2 id="jogosultsagi-elozmenyek" class="font-semibold">Jogosultsági előzmények</h2>
            <p class="text-sm text-gray-600">A lista a jogosultsági napló bevezetése óta rögzített eseményeket mutatja.</p>
            <ol class="divide-y divide-gray-100">
                @forelse($history as $event)
                    <li class="space-y-1 py-3 text-sm">
                        <div class="flex flex-wrap justify-between gap-1"><strong>{{ \App\Models\UserAccessEvent::LABELS[$event->action] ?? 'Fiókbiztonsági esemény' }}</strong><time datetime="{{ $event->occurred_at->toIso8601String() }}" class="text-gray-600">{{ \App\Support\BusinessTime::format($event->occurred_at) }}</time></div>
                        <p class="break-words text-gray-700">{{ $event->actorLabel() }}</p>
                        @if($event->action === 'account_delivery')
                            <p>{{ ['accepted' => 'A levelező átvette (nem kézbesítési igazolás)', 'failed' => 'A levél átadása sikertelen, újraküldés szükséges'][$event->changes['status'] ?? ''] ?? 'Ismeretlen átadási állapot' }}</p>
                        @endif
                        @if($event->changes['role'] ?? null)
                            @php
                                $role = $event->changes['role'];
                            @endphp
                            <p class="text-gray-700">Globális szerepkör · {{ $roles[$role['before']] ?? '–' }} → {{ $roles[$role['after']] }}</p>
                        @endif
                        @foreach($event->changes['memberships'] ?? [] as $change)
                            @php
                                $before = \App\Models\WarehouseMembership::roleLabels($change['before']);
                                $after = \App\Models\WarehouseMembership::roleLabels($change['after']);
                            @endphp
                            <p class="[overflow-wrap:anywhere] text-gray-700"><strong>{{ $before === '' ? 'Hozzáadás' : ($after === '' ? 'Eltávolítás' : 'Módosítás') }}</strong> · {{ $warehouseNames[$change['warehouse_id']] ?? 'Raktár #'.$change['warehouse_id'] }} · {{ $before ?: 'Tagság nélkül' }} → {{ $after ?: 'Tagság nélkül' }}</p>
                        @endforeach
                        @if(!empty($event->changes['fields']))
                            <p class="text-gray-700">Módosított adatok · {{ collect($event->changes['fields'])->map(fn ($field) => ['name' => 'név', 'email' => 'e-mail-cím'][$field] ?? $field)->implode(', ') }}</p>
                        @endif
                    </li>
                @empty
                    <li class="text-sm text-gray-600">Ehhez a fiókhoz még nincs naplózott jogosultságváltozás.</li>
                @endforelse
            </ol>
            {{ $history->links('pagination.inventory') }}
        </section>
    </div>
</x-user-layout>
