@if(!$user->isActive() || $user->password_change_required)
    <span class="text-xs text-gray-600">{{ $user->role==='admin'?'Globális adminisztrátori szerepkör':('Tárolt tagság: '.$user->memberships_count.' raktár') }}</span>
    <p class="mt-1 text-xs text-gray-500">{{ !$user->isActive()?'Inaktív fiók; a hozzáférés nem használható.':'Saját jelszó beállításáig nem használható hozzáférés.' }}</p>
@elseif($user->role === 'admin')
    <span class="text-xs font-medium text-gray-700">Minden raktár · globális hozzáférés</span>
    <x-context-help text="Az adminisztrátor helyi tagság nélkül is hozzáfér minden raktárhoz. A megtartott tagságok külön tárolt hozzárendelések, nem növelik a helyi munkatársak létszámát." label="Globális raktári hozzáférés értelmezése" />
@elseif($user->memberships_count === 1)
    {{ $user->warehouseMemberships->first()->warehouse->warehouse_name }}
@elseif($user->memberships_count)
    <details class="max-w-xs text-sm"><summary class="cursor-pointer py-1">{{ $user->memberships_count }} raktár</summary><ul class="mt-1 space-y-1 text-xs text-gray-600">@foreach($user->warehouseMemberships as $membership)<li class="break-words">{{ $membership->warehouse?->warehouse_name }} · {{ \App\Models\WarehouseMembership::roleLabels($membership->roleCodes()) }}</li>@endforeach</ul></details>
@else
    <span class="inline-flex rounded-md bg-amber-50 px-2 py-1 text-xs text-amber-900">Tagság nélkül</span>
    <x-context-help text="Lehet szándékos hozzáférési korlátozás. A közös készlet-, termék-, partner- és mozgásnézetek elérhetők; a tagsághoz kötött elemzésekhez és helyi műveletekhez megfelelő raktári szerepkör szükséges." label="Tagság nélküli hozzáférés értelmezése" />
@endif
