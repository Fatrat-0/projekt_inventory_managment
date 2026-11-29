<x-warehouse-task-layout>
    @php
        $statuses = ['pending' => 'Várakozik', 'in_progress' => 'Folyamatban', 'picked' => 'Kitárolva', 'cancelled' => 'Visszavonva'];
        $styles = ['pending' => 'bg-gray-100 text-gray-800', 'in_progress' => 'bg-indigo-50 text-indigo-800', 'picked' => 'bg-emerald-50 text-emerald-800', 'cancelled' => 'bg-amber-50 text-amber-900'];
        $priorities = \App\Support\TransferIntentDisplay::PRIORITY;
        $filtered = filled($filters['search'] ?? null) || filled($filters['warehouse_id'] ?? null) || ($filters['status'] ?? 'open') !== 'open';
        $field = 'mt-1 min-h-11 w-full min-w-0 rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500';
        $link = 'inline-flex min-h-11 items-center rounded-md px-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600';
        $sorts = \App\Http\Controllers\WarehousePickingPageController::SORTS;

        $columns = \App\Support\ListingColumns::forRoute('warehouse-picking-pages');
        $quantity = fn ($value) => number_format($value, 0, ',', ' ').' db';
        $listContext = \App\Support\ListingReturnContext::encode('warehouse-picking-pages.index', array_replace($filters, ['page' => $tasks->currentPage()]));
        $labels = [
            'search' => $filters['search'] ?? null,
            'warehouse_id' => $warehouses->firstWhere('warehouse_id', $filters['warehouse_id'] ?? null)?->warehouse_name,
            'status' => ($filters['status'] ?? 'open') === 'all' ? 'Minden állapot' : ($statuses[$filters['status'] ?? 'open'] ?? null),
        ];
    @endphp
    <div data-standard-list data-listing-page="warehouse-picking-pages" x-data="listingView('warehouse-picking-pages')" :data-listing-view="viewMode"
        @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)" class="app-page space-y-4 py-4" data-picking-task-list>
        <x-listing-heading title="Kitárolási feladatok" :rows="$tasks" />

        <form id="picking-filters" x-data method="get" action="{{ route('warehouse-picking-pages.index') }}" aria-label="Raktári feladatok szűrése">
            <x-listing-toolbar form="picking-filters" :$sorts :$filters :$labels :$columns>
                <x-slot:search>
                    <div class="min-w-0 sm:col-span-2 xl:col-span-1">
                    <label for="task-search" class="block text-xs font-medium text-gray-700">Keresés</label>
                    <x-listing-search :endpoint="route('warehouse-picking-pages.index')" :query="$filters['search'] ?? ''"
                        id="task-search" label="Keresés" placeholder="Termék, SKU, igényazonosító…"
                        selection-hint="Enter: a kijelölt javaslatra keresés" input-class="min-h-11" class="mt-1" />
                </div>
                </x-slot:search>
                <div class="min-w-0">
                    <label for="task-status" class="block text-xs font-medium text-gray-700">Állapot</label>
                    <select id="task-status" name="status" class="{{ $field }}">
                        <option value="open" @selected(($filters['status'] ?? 'open') === 'open')>Nyitott feladatok</option>
                        <option value="all" @selected(($filters['status'] ?? null) === 'all')>Minden állapot</option>
                        @foreach ($statuses as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['status'] ?? null) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-0">
                    <label for="task-warehouse" class="block text-xs font-medium text-gray-700">Forrásraktár</label>
                    <select id="task-warehouse" name="warehouse_id" class="{{ $field }} truncate">
                        <option value="">Minden jogosult raktár</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->warehouse_id }}" @selected((string) ($filters['warehouse_id'] ?? '') === (string) $warehouse->warehouse_id)>{{ $warehouse->warehouse_name }}</option>
                        @endforeach
                    </select>
                </div>
            </x-listing-toolbar>
            @if ($filterErrors->any())
                <ul role="alert" class="mt-3 list-inside list-disc text-sm text-red-700">
                    @foreach ($filterErrors->all() as $message)<li>{{ $message }}</li>@endforeach
                </ul>
            @endif
        </form>

        @php
            $records = $tasks->map(function ($task) use ($statuses, $styles, $priorities, $quantity, $listContext) {
                $intent = $task->intent;
                return [
                    'id' => $task->id,
                    'links' => ['reference' => route('warehouse-picking-pages.show', ['transferIntent' => $intent, 'task' => $task->id, 'list_context' => $listContext])],
                    'badges' => ['status' => $styles[$task->status], 'priority' => $intent->priority === 'normal' ? '' : 'bg-red-50 text-red-800'],
                    'values' => [
                        'reference' => $intent->reference, 'product_name' => $intent->product->product_name, 'sku' => $intent->product->sku,
                        'from_warehouse' => $intent->fromWarehouse->warehouse_name, 'to_warehouse' => $intent->toWarehouse->warehouse_name,
                        'expected_quantity' => $quantity($task->expected_quantity), 'staged_quantity' => $quantity($task->staged_quantity),
                        'remaining_quantity' => $quantity(max(0, $task->expected_quantity - $task->staged_quantity)),
                        'status' => $statuses[$task->status], 'priority' => $priorities[$intent->priority].' prioritás',
                    ],
                ];
            });
        @endphp
        <x-listing-results :$records :$sorts :$filters :$columns label="Kitárolási feladatok">
            <x-slot:empty>
                <div class="rounded-lg border border-gray-200 bg-white p-6 text-center text-sm text-gray-700" role="status">
                    {{ $filtered ? 'Nincs a szűrésnek megfelelő kitárolási feladat.' : 'Nincs nyitott kitárolási feladat a raktáraidban.' }}
                    @if ($tasks->total())<a href="{{ $tasks->url(1) }}" class="{{ $link }}">Első oldal</a>@endif
                </div>
            </x-slot:empty>
        </x-listing-results>

        <x-listing-footer :rows="$tasks" form="picking-filters" select-id="picking-filters-size" :sizes="[10, 15, 20, 25, 50, 100]" />
    </div>
</x-warehouse-task-layout>
