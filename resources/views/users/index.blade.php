<x-user-layout :$context>
    <div class="app-page min-w-0 space-y-4 py-4" data-standard-list data-listing-page="users" x-data="listingView('users')" :data-listing-view="viewMode" @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)">
        <x-listing-heading title="Felhasználók" :rows="$users">
            <a href="{{ route('users.create',array_filter(['context'=>$context,'assign_warehouse'=>$filters['assign_warehouse']])) }}" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">+ Új felhasználó</a>
        </x-listing-heading>
        <x-operation-feedback />
        @if($assignmentWarehouse)<section data-assignment-picker class="rounded-lg border border-indigo-200 bg-indigo-50 p-4 text-sm"><h2 class="font-semibold">Munkatárs hozzárendelése · {{ $assignmentWarehouse->warehouse_name }}</h2><p class="mt-1">Válassz meglévő munkatársat a listából, majd a szerkesztőben állítsd be a helyi szerepkörét. A választás önmagában nem ad jogosultságot.</p></section>@endif
        @php($listOptions = \Illuminate\Support\Arr::only($filters, ['sort_by', 'sort_dir', 'per_page']))
        <section aria-labelledby="account-counts" class="space-y-2">
            <h2 id="account-counts" class="text-xs font-medium text-gray-600">Fiókösszesítők a teljes rendszerben</h2>
            <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,10rem),1fr))] gap-3">
                @foreach(['' => ['Összes fiók', $totals->total], 'active' => ['Aktív fiókok', $totals->total - $totals->inactive], 'inactive' => ['Inaktív fiókok', $totals->inactive], 'unassigned' => ['Aktív, tagság nélküli munkatársak', $totals->unassigned]] as $state => [$label, $count])
                    @php($selected = (string) $filters['state'] === $state && count($filterLabels) === ($state === '' ? 0 : 1))
                    <a href="{{ route('users.index', $listOptions + ['state' => $state ?: null]) }}"
                        @if($selected) aria-current="page" @endif
                        class="min-w-0 rounded-lg border p-4 hover:border-indigo-400 focus-visible:ring-2 focus-visible:ring-indigo-500 {{ $selected ? 'border-indigo-300 bg-indigo-50' : 'border-gray-200 bg-white' }}">
                        <p class="text-xs text-gray-600">{{ $label }}</p>
                        <p class="mt-2 text-2xl font-semibold tabular-nums {{ $state==='unassigned' && $count>0?'text-amber-800':'text-gray-900' }}">{{ number_format($count, 0, ',', ' ') }}</p>
                    </a>
                @endforeach
            </div>
        </section>
        <form id="user-filters" method="GET" action="{{ route('users.index') }}">
            @if($filters['assign_warehouse'])<input type="hidden" name="assign_warehouse" value="{{ $filters['assign_warehouse'] }}">@endif

            <x-listing-toolbar form="user-filters" :sorts="\App\Http\Controllers\UserController::SORTS" :$filters :labels="$filterLabels">
                <x-slot:search><x-input-label for="user-search" value="Név vagy e-mail-cím" />
                <x-listing-search :endpoint="route('users.index')" :query="$filters['search']" id="user-search"
                        label="Név vagy e-mail-cím" placeholder="Keresés név vagy e-mail-cím szerint…" input-class="min-h-11" /></x-slot:search>
                <div class="min-w-0 max-w-full"><x-input-label for="user-role" value="Globális szerepkör" />
                <select id="user-role" name="role" class="mt-1 max-w-full rounded-md border-gray-300 text-sm"><option value="">Minden szerepkör</option>@foreach(\App\Models\User::ROLES as $role => $label)<option value="{{ $role }}" @selected($filters['role'] === $role)>{{ $label }}</option>@endforeach</select>
            </div>
            <div class="min-w-0 max-w-full"><x-input-label for="user-state" value="Állapot" />
                <select id="user-state" name="state" class="mt-1 max-w-full rounded-md border-gray-300 text-sm"><option value="">Minden állapot</option>@foreach(\App\Http\Controllers\UserController::STATES as $state => $label)<option value="{{ $state }}" @selected($filters['state'] === $state)>{{ $label }}</option>@endforeach</select>
            </div>
            <div class="min-w-0 max-w-full"><x-input-label for="user-warehouse" value="Raktári tagság" />
                <select id="user-warehouse" name="warehouse" class="mt-1 w-full max-w-56 rounded-md border-gray-300 text-sm"><option value="">Minden raktári tagság</option><option value="none" @selected($filters['warehouse'] === 'none')>Tagság nélkül</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->getKey() }}" @selected((string) $filters['warehouse'] === (string) $warehouse->getKey())>{{ $warehouse->warehouse_name }}</option>@endforeach</select>
            </div>
            <div class="min-w-0"><x-input-label for="user-capability" value="Használható helyi képesség" /><select id="user-capability" name="capability" class="mt-1 w-full min-w-0 rounded-md border-gray-300 text-sm"><option value="">Minden képesség</option>@foreach(\App\Models\WarehouseMembership::CAPABILITIES as $key=>$cap)<option value="{{ $key }}" @selected($filters['capability']===$key)>{{ $cap['label'] }}</option>@endforeach</select></div>
            <div class="min-w-0"><x-input-label for="user-local-role" value="Tárolt helyi szerepkör" /><select id="user-local-role" name="local_role" class="mt-1 w-full min-w-0 rounded-md border-gray-300 text-sm"><option value="">Minden helyi szerepkör</option>@foreach(\App\Models\WarehouseMembership::ROLES as $key=>$label)<option value="{{ $key }}" @selected($filters['local_role']===$key)>{{ $label }}</option>@endforeach</select></div>
            </x-listing-toolbar>
        </form>

        <div data-listing-table class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-gray-200 bg-gray-50 text-xs text-gray-700"><tr>
                    @foreach(\App\Http\Controllers\UserController::SORTS as $key => $label)
                        @php($sorted = $filters['sort_by'] === $key)
                        @php($direction = $sorted && $filters['sort_dir'] === 'asc' ? 'desc' : 'asc')
                        <x-listing-sort-heading :field="$key" :$label :sorts="\App\Http\Controllers\UserController::SORTS" :$filters data-listing-column="{{ $key }}" x-show="columnVisible('{{ $key }}')" class="px-3 py-2" />
                    @endforeach
                    <x-listing-column-heading actions />
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($users as $user)
                        <tr data-user-id="{{ $user->id }}" class="hover:bg-gray-50">
                            <td data-listing-column="name" class="break-words px-3 py-3 font-semibold"><a href="{{ route('users.show', ['user' => $user, 'context' => $context ?: null]) }}" class="text-indigo-700 hover:underline">{{ $user->name }}</a><div>@include('users.assign-link')</div></td>
                            <td data-listing-column="email" x-show="columnVisible('email')" class="break-all px-3 py-3">{{ $user->email }}</td>
                            <td data-listing-column="role" class="px-3 py-3">@include('users.role-badge')</td>
                            <td data-listing-column="memberships_count" x-show="columnVisible('memberships_count')" class="break-words px-3 py-3">@include('users.warehouse-summary')</td>
                            <td data-listing-column="state" class="px-3 py-3">
                                @include('users.status')
                                @if($user->isActive() && $user->password_change_required)
                                    <p class="mt-1 text-xs text-gray-600">Saját jelszó beállítására vár.</p>
                                @endif
                            </td>
                            <td data-listing-column="created_at" x-show="columnVisible('created_at')" class="px-3 py-3">{{ ($user->created_at ? \App\Support\BusinessTime::format($user->created_at) : null) ?? '–' }}</td>
                            <td data-listing-column="actions" class="px-1 py-2">@include('users.actions', ['variant' => 'table'])</td>
                        </tr>
                    @empty
                        <tr><td :colspan="visibleColumnCount()" colspan="7" class="px-4 py-10 text-center text-gray-600">Nincs a feltételeknek megfelelő fiók.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('users.cards')
        <x-listing-footer :rows="$users" form="user-filters" select-id="user-page-size" :sizes="[10, 25, 50, 100]" />
    </div>
</x-user-layout>
