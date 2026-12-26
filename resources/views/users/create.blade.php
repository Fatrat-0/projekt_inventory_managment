<x-user-layout :$context>
    @php
        $editing = $user->exists;
        $saved = $user->warehouseMemberships->map(fn ($membership) => [
            'warehouse_id' => (string) $membership->warehouse_id, 'roles' => $membership->roleCodes(),
        ])->values()->all();
        $draft = old('memberships_submitted') && in_array(old('memberships_complete'), [1, '1'], true) ? old('memberships', []) : $saved;
        $draft = collect(is_array($draft) ? $draft : [])->filter(fn ($row) => is_array($row) && is_scalar($row['warehouse_id'] ?? null))
            ->map(fn ($row) => ['warehouse_id' => (string) $row['warehouse_id'], 'roles' => collect($row['roles'] ?? [])
                ->filter(fn ($role) => is_string($role) && isset(\App\Models\WarehouseMembership::ROLES[$role]))->unique()->values()->all()])->values()->all();
        $choices = $warehouses->map(fn ($warehouse) => ['value' => (string) $warehouse->getKey(), 'name' => $warehouse->warehouse_name, 'label' => $warehouse->warehouse_name])->all();
        if($assignmentWarehouse && $user->role!=='admin' && !old('memberships_submitted') && !collect($draft)->contains('warehouse_id',(string)$assignmentWarehouse->getKey())) {
            $draft[]=['warehouse_id'=>(string)$assignmentWarehouse->getKey(),'roles'=>[]];
        }
        $roles = \App\Models\User::ROLES;
        $localRoles = \App\Models\WarehouseMembership::ROLES;
        $defaultDelivery = $mailAvailable ? 'link' : 'temporary';
        $returnUrl = $editing ? route('users.show', ['user' => $user, 'context' => $context ?: null]) : \App\Support\ListingReturnContext::url('users.index',$context);
        $state = [
            'accountName' => is_string(old('name', $user->name)) ? old('name', $user->name) : '',
            'email' => is_string(old('email', $user->email)) ? old('email', $user->email) : '',
            'role' => is_string(old('role', $user->role)) ? old('role', $user->role) : 'worker',
            'delivery' => old('password_delivery', $defaultDelivery) === 'link' && $mailAvailable ? 'link' : 'temporary',
            'initial' => ['role' => $user->role, 'memberships' => $saved, 'accountName' => $user->name ?? '', 'email' => $user->email ?? '', 'delivery' => $defaultDelivery],
            'memberships' => $draft, 'warehouses' => $choices, 'roles' => $roles, 'localRoles' => $localRoles,
            'roleHelp' => \App\Models\User::ROLE_DESCRIPTIONS, 'capabilities' => \App\Models\WarehouseMembership::CAPABILITIES,
            'editing' => $editing, 'isOwnAccount' => $editing && auth()->id() === $user->id,
        ];
    @endphp
    <div class="user-account-workspace mx-auto max-w-[78rem] space-y-3 px-4 py-3 sm:px-6" data-account-workspace>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-xl font-bold text-gray-900">{{ $editing ? 'Felhasználó szerkesztése' : 'Új felhasználó' }}</h1>
            <a class="inline-flex min-h-10 items-center text-sm text-gray-500 hover:text-indigo-600" href="{{ $returnUrl }}">← {{ $editing ? 'Adatlap' : 'Felhasználók' }}</a>
        </div>
        <x-operation-feedback :except="['password', 'password_confirmation']" />
        <form x-data="userForm(@js($state))" method="POST" action="{{ $editing ? route('users.update', $user) : route('users.store') }}"
            class="grid gap-3" data-account-form :data-form-dirty="dirty" @submit="confirm($event)" @pageshow.window="restore($event, $el)">
            @csrf
            <input type="hidden" name="context" value="{{ $context }}">
            @if($editing)
                @method('PATCH')
                <x-edit-conflict :record="$user" :reload-url="route('users.edit', ['user' => $user, 'context' => $context ?: null])"
                    :values="['Név' => $user->name, 'E-mail-cím' => $user->email, 'Globális szerepkör' => $roles[$user->role],
                        'Raktári tagságok' => $user->warehouseMemberships->map(fn ($membership) => $membership->warehouse->warehouse_name.' · '.\App\Models\WarehouseMembership::roleLabels($membership->roleCodes()))->implode('; ')]"
                    :field-map="['Név' => 'name', 'E-mail-cím' => 'email']" />
            @endif
            <div class="user-account-grid">
                <section class="user-account-panel space-y-4 {{ $editing ? 'user-account-full' : '' }}" data-account-details>
            <fieldset class="space-y-3">
                <legend class="font-semibold">Fiókadatok</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="min-w-0"><x-input-label for="account-name" value="Teljes név" /><x-text-input id="account-name" name="name" :value="$state['accountName']" x-model="accountName" maxlength="255" required class="mt-1 w-full" /><x-input-error :messages="$errors->get('name')" /></div>
                    <div class="min-w-0"><x-input-label for="account-email" value="E-mail-cím" /><x-text-input id="account-email" type="email" name="email" :value="$state['email']" x-model="email" maxlength="255" required class="mt-1 w-full" /><x-input-error :messages="$errors->get('email')" /></div>

                </div>
                @if($editing)
                    <div x-show="emailEdited" class="max-w-sm">
                        <x-input-label for="account-email-password" value="Saját jelenlegi jelszó e-mail-cím módosításához" />
                        <x-password-input id="account-email-password" name="current_password" autocomplete="current-password"
                            x-bind:required="emailEdited" x-bind:disabled="!emailEdited" class="mt-1 w-full" />
                        <x-input-error :messages="$errors->get('current_password')" />
                    </div>
                @endif

            </fieldset>
            <div class="space-y-3 border-t border-gray-100 pt-3">

                    <div class="min-w-0">
                        <x-input-label id="account-role-label" for="account-role" value="Globális szerepkör" />
                        <select id="account-role" name="role" x-model="role" aria-describedby="account-role-help" class="mt-1 w-full rounded-md border-gray-300 text-sm">
                            @foreach($roles as $value => $label)<option value="{{ $value }}" @selected($state['role'] === $value)>{{ $label }}</option>@endforeach
                        </select>
                        <x-input-error :messages="$errors->get('role')" />
                    </div>
                <p id="account-role-help" class="text-sm text-gray-600" aria-live="polite" x-text="roleHelp[role]">{{ \App\Models\User::ROLE_DESCRIPTIONS[$state['role']] ?? '' }}</p>
                @if($lastUsableAdmin)
                    <p class="text-sm text-gray-700">Ez az utolsó használható adminisztrátori fiók. A szerepkör akkor módosítható, ha egy másik aktív adminisztrátor már beállította saját jelszavát.</p>
                @endif
                <a data-user-role-help-link href="{{ route('users.roles',array_filter(['context'=>$context])) }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center gap-1 text-sm text-indigo-700 underline">Szerepkörök és részletes szabályok (új lapon) <x-icon name="shield" class="h-4 w-4" /></a>
            </div>
                </section>
            @unless($editing)
                <fieldset class="user-account-panel space-y-3" data-account-delivery>
                    <legend class="font-semibold">Első bejelentkezés</legend>
                    @if($mailAvailable)
                        <div class="flex flex-wrap gap-3">
                            <label class="inline-flex items-center gap-2 text-sm"><input type="radio" name="password_delivery" value="link" x-model="delivery" @checked($state['delivery'] === 'link')> E-mailes aktiválás – ajánlott</label>
                            <label class="inline-flex items-center gap-2 text-sm"><input type="radio" name="password_delivery" value="temporary" x-model="delivery" @checked($state['delivery'] === 'temporary')> Ideiglenes jelszó</label>
                        </div>
                    @else
                        <input type="hidden" name="password_delivery" value="temporary">
                        <p class="text-sm text-gray-600">Ebben a környezetben ideiglenes jelszóval adható ki fiók. A jelszólinkhez kézbesítő levelező szükséges.</p>
                    @endif
                    <x-input-error :messages="$errors->get('password_delivery')" />
                    <p x-show="delivery === 'link'" x-cloak class="text-sm text-gray-600">A felhasználó egyszer használható aktiváló hivatkozást kap, és maga állítja be a saját jelszavát. Az adminisztrátornak nem kell ismernie a végleges jelszót.</p>
                    <div class="grid gap-2" x-show="delivery === 'temporary'" x-cloak>
                        <p id="temporary-password-help" class="text-sm text-gray-600">A felhasználó az első bejelentkezéskor köteles saját jelszót beállítani. Addig az üzleti funkciókhoz nem férhet hozzá.</p>
                        <div class="flex flex-wrap gap-2">
                            <x-secondary-button variant="neutral" type="button" @click="generatePassword()">Jelszó generálása</x-secondary-button>
                            <x-secondary-button variant="neutral" type="button" @click="copyPassword()">Másolás</x-secondary-button>
                        </div>
                        <div class="password-feedback-slot text-xs text-gray-700" data-password-notice><span class="invisible password-feedback-reserve" aria-hidden="true" data-reserve="A 24 karakteres ideiglenes jelszót generáltuk. Szükség esetén módosíthatod."></span><p role="status" x-text="passwordNotice"></p></div>
                        <div class="min-w-0"><x-input-label for="temporary-password" value="Ideiglenes jelszó" /><x-password-input :new-password="true" id="temporary-password" name="password" :required="$state['delivery'] === 'temporary'" x-bind:required="delivery === 'temporary'" x-bind:disabled="delivery !== 'temporary'" autocomplete="new-password" aria-describedby="temporary-password-help" @input="passwordEntered = $el.value !== ''" class="mt-1 w-full" /><span data-password-server-errors><x-input-error :messages="$errors->get('password')" /></span></div>
                        <div class="min-w-0"><x-input-label for="temporary-confirmation" value="Jelszó megerősítése" /><x-password-input id="temporary-confirmation" name="password_confirmation" x-bind:required="delivery === 'temporary'" x-bind:disabled="delivery !== 'temporary'" autocomplete="new-password" @input="confirmationEntered = $el.value !== ''" class="mt-1 w-full" /></div>
                    </div>
                </fieldset>
            @endunless
            <x-warehouse-membership-editor :choices="$choices" :assignment-warehouse="$assignmentWarehouse" />

            @if($editing)
                <fieldset class="user-account-panel user-account-full space-y-2">
                    <legend class="font-semibold">Jelszókezelés</legend>
                    <p class="text-sm text-gray-600">{{ $user->password_change_required ? 'A fiók saját jelszó beállítására vár.' : 'A fiók első jelszóbeállítása befejeződött.' }} A fiókszerkesztés nem módosítja a jelszót.</p>
                    <p class="text-xs text-gray-600">A jelszóbeállító link a felhasználói adatlap műveleti menüjéből küldhető, ha a környezetben elérhető a kézbesítő levelező.</p>
                </fieldset>
            @endif
            </div>
            <div class="user-account-actions flex flex-wrap items-center justify-end gap-3" data-account-actions>
                <div class="mr-auto space-y-1 text-sm"><p role="status" class="font-medium text-amber-800" x-show="dirty" x-cloak>Mentetlen módosítások.</p><p x-show="hasEmptyMembership" x-cloak class="text-amber-900" data-membership-error-summary x-text="emptyMembershipCount + ' raktári tagsághoz válassz szerepkört, vagy távolítsd el a tagságot.'"></p></div>
                <a class="inline-flex min-h-10 items-center rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50" href="{{ $returnUrl }}">Mégse</a>
                <x-primary-button variant="indigo" disabled x-bind:disabled="submitting || hasEmptyMembership">{{ $editing ? 'Módosítások ellenőrzése' : 'Felhasználó létrehozása' }}</x-primary-button>
            </div>
            <noscript><p class="text-sm text-gray-700">A fiókszerkesztéshez engedélyezd a JavaScriptet.</p></noscript>
            <dialog x-ref="review" @close="if (!confirmed) $el.closest('form').querySelector('[type=submit]').focus()" aria-labelledby="account-review-title"
                class="m-auto max-h-[calc(100dvh-2rem)] w-[min(34rem,calc(100vw-2rem))] overflow-y-auto rounded-lg border border-gray-200 bg-white p-5 shadow-xl backdrop:bg-gray-950/40">
                <h2 id="account-review-title" class="font-semibold">Fiók mentésének megerősítése</h2>
                <p class="mt-2 break-words text-sm"><strong x-text="accountName"></strong> · <span class="break-all" x-text="email"></span></p>
                <p x-show="!editing" class="mt-2 text-sm">Globális szerepkör <strong x-text="roleLabel"></strong></p>
                <div x-show="!editing" class="mt-3 space-y-2 rounded-md bg-gray-50 p-3 text-sm [overflow-wrap:anywhere]" data-account-issuance-summary>
                    <p>Fiókkiadás: <strong x-text="delivery === 'link' ? 'E-mailes aktiválás' : 'Ideiglenes jelszó'"></strong></p>
                    <p x-text="delivery === 'link' ? 'A felhasználó e-mailben aktiváló hivatkozást kap.' : 'A felhasználónak az első bejelentkezéskor saját jelszót kell beállítania.'"></p>
                </div>
                <div class="mt-3 space-y-2 rounded-md border border-gray-200 p-3 text-sm [overflow-wrap:anywhere]" data-membership-review>
                    <h3 class="font-semibold">Raktári tagságok <span class="font-normal" x-text="memberships.length + ' raktár'"></span></h3>
                    <p x-show="role === 'admin'" class="text-gray-600">Az adminisztrátor minden raktárat elér. Az alábbi tárolt tagságok lefokozáskor határozzák meg a helyi hozzáférést.</p>
                    <p x-show="!memberships.length" class="text-gray-600">Nincs raktári tagság.</p>
                    <ul class="space-y-2">
                        <template x-for="membership in memberships" :key="membership.warehouse_id"><li><strong class="block" x-text="warehouseName(membership.warehouse_id)"></strong><span x-text="membershipRoleLabels(membership.roles)"></span></li></template>
                    </ul>
                </div>
                <ul x-show="changes.length" class="mt-3 space-y-2 text-sm">
                    <template x-for="change in changes" :key="change.key"><li class="rounded-md bg-gray-50 p-2 [overflow-wrap:anywhere]"><strong class="mr-1" x-text="change.label"></strong><span x-text="change.text"></span></li></template>
                </ul>
                <div x-show="changes.length" class="mt-3 space-y-1 text-sm [overflow-wrap:anywhere]">
                    <p class="font-medium">Tényleges hozzáférés változása</p>
                    <p x-show="!accessChanges.length" class="text-gray-600">A tényleges hozzáférés változatlan.</p>
                    <ul class="list-disc space-y-1 pl-5 text-gray-700">
                        <template x-for="change in accessChanges" :key="change.key"><li x-text="change.text"></li></template>
                    </ul>
                </div>
                <p x-show="editing && !dirty" class="mt-3 text-sm text-gray-600">A fiók adatai változatlanok.</p>
                <p x-show="revokesAccess" class="mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-900"
                    x-text="isOwnAccount ? 'A mentés után ki leszel jelentkeztetve. Az új szerepköröd és tagságaid a következő belépéskor érvényesülnek.' : 'Az érintett felhasználó korábbi munkamenetei megszűnnek. A folytatáshoz újra be kell jelentkeznie.'"></p>
                <div class="mt-4 flex flex-wrap justify-end gap-2">
                    <x-secondary-button variant="neutral" autofocus @click="$refs.review.close()">Mégse</x-secondary-button>
                    <x-primary-button variant="indigo" type="button" @click="save($event.currentTarget.form)" x-bind:disabled="submitting">Mentés megerősítése</x-primary-button>
                </div>
            </dialog>
            <input name="memberships_complete" type="hidden" value="1">
        </form>
    </div>
</x-user-layout>
