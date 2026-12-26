@props(['choices', 'assignmentWarehouse' => null, 'id' => 'account-memberships'])
@php($localRoles = \App\Models\WarehouseMembership::ROLES)
<section aria-labelledby="{{ $id }}-title" id="raktari-tagsagok" class="user-account-panel user-account-memberships space-y-3" data-membership-editor>
    <h2 id="{{ $id }}-title" class="font-semibold">Raktári tagságok <span class="ml-2 text-sm font-normal text-gray-600" x-text="memberships.length + ' raktár'" data-membership-count></span></h2>
    @if($assignmentWarehouse)<p data-assignment-target class="rounded-md bg-indigo-50 p-3 text-sm text-indigo-900">Hozzárendelési raktár: <strong>{{ $assignmentWarehouse->warehouse_name }}</strong>. Válassz helyi szerepkört, majd ellenőrizd és mentsd a módosítást. A megnyitás még nem ad jogosultságot.</p>@endif
    <input name="memberships_submitted" type="hidden" value="1">
    <div class="flex min-w-0 flex-wrap items-end justify-between gap-3">
        <div x-show="role !== 'admin'" class="w-full min-w-0 sm:max-w-sm" @warehouse-selected.stop="add($event.detail.value)">
            <x-input-label for="account-warehouse-picker" value="Raktár hozzáadása" />
            <x-autocomplete-picker :items="$choices" id="account-warehouse-picker" :name="null" event-name="warehouse-selected" model-value="warehouseSelection" available-values="availableWarehouses" disabled-when="role === 'admin'" placeholder="Keresés raktárnév alapján…" />
        </div>
        <details class="membership-help min-w-0 text-sm" data-membership-help>
            <summary class="min-h-11 cursor-pointer py-3 text-indigo-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600">Helyi szerepkörök súgója</summary>
            <div class="mt-1 grid min-w-0 gap-3 rounded-md border border-gray-200 bg-gray-50 p-3 sm:grid-cols-2">
                @foreach($localRoles as $code => $label)
                    <p id="{{ $id }}-help-{{ $code }}" class="min-w-0 [overflow-wrap:anywhere]"><strong>{{ $label }}</strong><span class="mt-1 block text-gray-600">{{ \App\Models\WarehouseMembership::ROLE_DESCRIPTIONS[$code] }}</span></p>
                @endforeach
                <p class="text-gray-600 sm:col-span-2">Több helyi szerepkör jogosultságai összeadódnak. Egy szerepkör kiválasztása nem jelöli ki automatikusan a többit. A tárolt szerepkörök használhatóságát a fiókállapot és a meglévő üzleti feltételek is korlátozzák.</p>
            </div>
        </details>
    </div>
    <p x-show="role === 'admin'" x-cloak class="text-sm text-gray-700">Az adminisztrátor minden raktárat elér. A megtartott tagságok lefokozáskor ismét meghatározzák a helyi hozzáférést.</p>
    <p x-show="role !== 'admin' && !memberships.length" x-cloak class="text-sm text-gray-600">Tagság nélkül is elérhetők a globális szerepkör közös nézetei; ez nem teljes raktári jogosultság. A helyi raktári műveletekhez megfelelő tagság és helyi szerepkör szükséges.</p>
    <div role="table" aria-label="Raktári jogosultságok szerkesztése" class="membership-matrix" x-show="memberships.length" x-cloak>
        <div role="rowgroup" class="membership-matrix-head">
            <div role="row" class="membership-matrix-row border-b border-gray-200 bg-gray-50 text-sm font-semibold">
                <div role="columnheader" class="p-2">Raktár</div>
                @foreach($localRoles as $code => $label)
                    <div role="columnheader" id="{{ $id }}-column-{{ $code }}" class="flex items-center justify-center gap-1 p-2">{{ $label }}<x-context-help :text="\App\Models\WarehouseMembership::ROLE_DESCRIPTIONS[$code]" :label="$label.' szerepkör részletei'" /></div>
                @endforeach
                <div role="columnheader" class="p-2">Műveletek</div>
            </div>
        </div>
        <template x-for="(membership, index) in memberships" :key="membership.key">
            <div role="rowgroup" :aria-label="'Helyi szerepkörök · ' + warehouseName(membership.warehouse_id)" class="membership-record" :data-membership-warehouse="membership.warehouse_id">
                <div role="row" class="membership-matrix-row">
                    <div role="rowheader" class="membership-name min-w-0 p-2 text-sm">
                        <input type="hidden" :name="'memberships[' + index + '][warehouse_id]'" :value="membership.warehouse_id">
                        <span class="font-semibold [overflow-wrap:anywhere]" x-text="warehouseName(membership.warehouse_id)"></span>
                        <p :id="'membership-error-' + membership.warehouse_id" x-show="!membership.roles.length" class="mt-1 text-xs text-amber-900">Válassz legalább egy helyi szerepkört, vagy távolítsd el a tagságot.</p>
                    </div>
                    @foreach($localRoles as $code => $label)
                        <div role="cell" class="membership-role-cell">
                            <template x-if="role === 'admin' && membership.roles.includes(@js($code))"><input type="hidden" :name="'memberships[' + index + '][roles][]'" value="{{ $code }}"></template>
                            <label class="membership-role-label flex min-h-11 min-w-0 cursor-pointer items-center justify-center gap-2 rounded-md p-2 text-sm">
                                <input type="checkbox" value="{{ $code }}" x-model="membership.roles" :id="'local-role-' + membership.key + '-{{ $code }}'" :name="'memberships[' + index + '][roles][]'" :disabled="role === 'admin'"
                                    :aria-label="warehouseName(membership.warehouse_id) + ' – {{ $label }}'" aria-describedby="{{ $id }}-help-{{ $code }}" class="h-4 w-4 shrink-0 rounded border-gray-300 text-indigo-600">
                                <span class="membership-mobile-role min-w-0 [overflow-wrap:anywhere]">{{ $label }}</span>
                            </label>
                        </div>
                    @endforeach
                    <div role="cell" class="membership-actions flex flex-wrap items-center gap-1 p-1">
                        <button type="button" @click="toggleMembershipDetails(membership.warehouse_id)" :aria-expanded="membershipExpanded(membership.warehouse_id)" :aria-controls="'membership-details-' + membership.warehouse_id" :aria-label="'Tagság részletei · ' + warehouseName(membership.warehouse_id)" class="inline-flex min-h-11 items-center gap-1 rounded-md px-2 text-sm text-indigo-700 hover:bg-indigo-50 focus-visible:ring-2 focus-visible:ring-indigo-500"><span>Részletek</span><svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" class="h-3 w-3 shrink-0" :class="{'rotate-180': membershipExpanded(membership.warehouse_id)}"><path d="m5 7.5 5 5 5-5" /></svg></button>
                        <button type="button" @click="remove(index)" :aria-label="'Tagság eltávolítása · ' + warehouseName(membership.warehouse_id)" class="min-h-11 rounded-md px-2 text-sm text-red-700 hover:bg-red-50 focus-visible:ring-2 focus-visible:ring-red-500">Eltávolítás</button>
                    </div>
                </div>
                <div role="row" x-show="membershipExpanded(membership.warehouse_id)" :id="'membership-details-' + membership.warehouse_id" x-cloak>
                    <div role="cell" aria-colspan="6" class="border-t border-gray-100 bg-gray-50 p-3 text-sm">
                        <div role="group" :aria-label="(role === 'admin' ? 'Helyi jogosultságok lefokozás után' : 'Együttes helyi jogosultságok') + ' · ' + warehouseName(membership.warehouse_id)">
                            <p class="font-medium" x-text="role === 'admin' ? 'Helyi jogosultságok lefokozás után' : 'Együttes helyi jogosultságok'"></p>
                            <p class="mt-1 text-xs text-gray-600">A kijelölt helyi szerepkörök alapján. A használhatóságot a fiókállapot és a további üzleti feltételek is meghatározzák.</p>
                            <p x-show="!membership.roles.length" class="mt-2 text-gray-600">Még nincs kiválasztott helyi szerepkör.</p>
                            <ul class="mt-2 list-disc space-y-1 pl-5 text-gray-700">
                                <template x-for="capability in capabilitiesFor(membership.roles)" :key="capability.key"><li><span x-text="capability.label"></span><span x-show="capability.overlaps" class="text-gray-500"> · Több szerepkör is megadja</span></li></template>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>
    <x-input-error :messages="collect($errors->getMessages())->filter(fn ($messages, $key) => in_array($key, ['memberships', 'memberships_complete'], true) || str_starts_with($key, 'memberships.'))->flatten()->all()" />
</section>
