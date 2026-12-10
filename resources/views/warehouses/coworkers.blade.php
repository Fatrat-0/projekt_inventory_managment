<x-warehouse-layout :$warehouse>
    <div class="app-page min-w-0 space-y-4 py-4" data-warehouse-coworkers>
        <x-page-toolbar title="Raktári munkatársak" />
        <p class="break-words text-sm text-gray-600">{{ $warehouse->warehouse_name }} · A hozzárendeléseket az adminisztrátor kezeli.</p>
        <dl class="grid min-w-0 gap-3 sm:grid-cols-3">
            @foreach(['assigned'=>'Hozzárendelt helyi munkatársak','usable'=>'Használható helyi hozzáférések','supervisors'=>'Használható helyi felügyelők'] as $key=>$label)
                <div class="min-w-0 rounded-lg border border-gray-200 bg-white p-4"><dt class="text-sm text-gray-600">{{ $label }}</dt><dd data-coworker-total="{{ $key }}" class="mt-2 text-2xl font-semibold tabular-nums">{{ $totals[$key] }}</dd></div>
            @endforeach
        </dl>
        <form method="GET" action="{{ route('warehouses.coworkers', $warehouse) }}" class="grid min-w-0 gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
            <div class="min-w-0"><label for="coworker-search" class="text-xs font-medium">Név keresése</label><input id="coworker-search" name="search" type="search" maxlength="200" value="{{ $filters['search']??'' }}" class="mt-1 min-h-11 w-full rounded-md border-gray-300 text-sm"></div>
            <div class="min-w-0"><label for="coworker-role" class="text-xs font-medium">Helyi szerepkör</label><select id="coworker-role" name="role" class="mt-1 min-h-11 w-full rounded-md border-gray-300 text-sm"><option value="">Minden helyi szerepkör</option>@foreach(\App\Models\WarehouseMembership::ROLES as $role=>$label)<option value="{{ $role }}" @selected(($filters['role']??'')===$role)>{{ $label }}</option>@endforeach</select></div>
            <div class="min-w-0"><label for="coworker-state" class="text-xs font-medium">Hozzáférés</label><select id="coworker-state" name="state" class="mt-1 min-h-11 w-full rounded-md border-gray-300 text-sm"><option value="">Minden állapot</option>@foreach(['usable'=>'Használható','unusable'=>'Nem használható'] as $state=>$label)<option value="{{ $state }}" @selected(($filters['state']??'')===$state)>{{ $label }}</option>@endforeach</select></div>
            <button type="submit" class="min-h-11 self-end rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-600">Szűrés</button>
        </form>
        <x-input-error :messages="$errors->all()" />
        <div class="space-y-2">
            @forelse($members as $member)
                <article data-coworker class="min-w-0 rounded-lg border border-gray-200 bg-white p-4">
                    <div class="flex min-w-0 flex-wrap items-start justify-between gap-2"><div class="min-w-0"><h2 class="break-words font-semibold">{{ $member['name'] }}</h2><p class="mt-1 text-sm text-gray-600">{{ $member['global_role'] }} · {{ implode(' · ', $member['local_roles']) }}</p></div><span class="rounded-full px-2 py-1 text-xs {{ $member['usable']?'bg-green-50 text-green-800':'bg-amber-50 text-amber-900' }}">{{ $member['state'] }}</span></div>
                    @if($member['usable'])
                        <details class="mt-2"><summary class="min-h-11 cursor-pointer py-3 text-sm text-indigo-700">Használható helyi képességek</summary><ul class="space-y-1 text-sm text-gray-600">@foreach($member['capabilities'] as $capability)<li>{{ $capability }}</li>@endforeach</ul></details>
                    @else
                        <p class="mt-3 text-xs text-gray-600">A hozzárendelés tárolva van, de a fiók jelenlegi állapotában nem használható.</p>
                    @endif
                </article>
            @empty
                <p role="status" class="rounded-lg border border-gray-200 bg-white p-6 text-sm text-gray-600">Nincs a feltételeknek megfelelő helyi munkatárs. A globális adminisztrátorokat nem számítjuk helyi munkatársnak.</p>
            @endforelse
        </div>
        {{ $members->links() }}
        @if($readAccess->admin())<a href="{{ route('users.access-overview') }}" class="inline-flex min-h-11 items-center text-sm text-indigo-700 underline">Hozzárendelések kezelése az adminisztrációban</a>@endif
    </div>
</x-warehouse-layout>
