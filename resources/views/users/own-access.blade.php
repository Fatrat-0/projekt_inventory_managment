<section data-own-access class="min-w-0 space-y-3 rounded-lg border border-gray-200 bg-white p-4">
    <h2 class="font-semibold">Saját hozzáférésem</h2>
    <p class="text-sm">Globális szerepkör: <strong>{{ $own['role'] }}</strong></p>
    @if($own['global'])
        <p class="text-sm text-gray-600">Adminisztrátorként minden raktárhoz globális hozzáférésed van. Ehhez nem szükséges helyi hozzárendelés.</p>
    @else
        <p class="text-sm text-gray-600">A globális szerepkör a közös funkciókat, a helyi hozzárendelés az adott raktári feladatokat határozza meg. A raktárvezető nem automatikusan helyi felügyelő.</p>
    @endif
    @forelse($own['memberships'] as $membership)
        <details class="rounded-md border border-gray-200 px-3">
            <summary class="min-h-11 cursor-pointer py-3 text-sm"><strong class="break-words">{{ $membership['warehouse'] }}</strong><span class="mt-1 block text-gray-600">{{ implode(' · ', $membership['roles']) }}</span></summary>
            <ul class="space-y-2 border-t border-gray-100 py-3 text-sm text-gray-600">@foreach($membership['capabilities'] as $capability)<li>{{ $capability }}</li>@endforeach</ul>
        </details>
    @empty
        @unless($own['global'])
            <p class="text-sm text-gray-600">Nincs érvényes raktári hozzárendelésed. A közös katalógusokat és ezt a súgót használhatod, helyi raktári műveletet nem végezhetsz. A raktárvezető emellett a közös törzsadatokat, járműtörzset és hálózati vezetői összesítéseket is elérheti.</p>
        @endunless
    @endforelse
    <p class="text-xs text-gray-600">A felsorolás nem jelent feltétlen végrehajtási engedélyt: a készlet-, kapacitás-, erőforrás- és üzleti állapotfeltételeket minden műveletnél ellenőrizzük.</p>
</section>
