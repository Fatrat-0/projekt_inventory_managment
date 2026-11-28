<div data-listing-table class="min-w-0 overflow-x-auto rounded-lg border border-gray-200 bg-white" role="region" aria-label="Járműtáblázat" tabindex="0">
    <table class="w-full text-left text-sm text-gray-700">
        <caption class="sr-only">Nyilvántartott járművek</caption>
        <thead class="border-b border-gray-200 bg-gray-50 text-xs text-gray-700">
            <tr>
                @foreach ($sortColumns as $key => $label)
                    @php($numeric = in_array($key, ['payload_capacity_grams', 'pallet_slots_capacity'], true))
                    <th scope="col" data-listing-column="{{ $key }}" x-show="columnVisible(@js($key))" :aria-sort="sortBy === @js($key) ? sortDirection : null"
                        @class(['px-3 py-1', 'text-right' => $numeric])>
                        @include('vehicles.sort-button', ['mobile' => false, 'numeric' => $numeric])
                    </th>
                @endforeach
                <x-listing-column-heading actions />
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            <tr x-show="!results.length"><td :colspan="visibleColumnCount()">@include('vehicles.empty')</td></tr>
            <template x-for="vehicle in results" :key="vehicle.id">
                <tr :data-vehicle-id="vehicle.id" class="hover:bg-gray-50">
                    <th scope="row" data-listing-column="name" class="px-3 py-3 font-semibold text-gray-900" x-text="vehicle.name"></th>
                    <td data-listing-column="registration_number" x-show="columnVisible('registration_number')" class="px-3 py-3 font-mono text-xs" x-text="vehicle.registration_number || '—'"></td>
                    <td data-listing-column="payload_capacity_grams" x-show="columnVisible('payload_capacity_grams')" class="px-3 py-3 text-right tabular-nums" x-text="massLabel(vehicle.payload_capacity_grams)"></td>
                    <td data-listing-column="pallet_slots_capacity" x-show="columnVisible('pallet_slots_capacity')" class="px-3 py-3 text-right tabular-nums" x-text="slotsLabel(vehicle.pallet_slots_capacity)"></td>
                    <td data-listing-column="active" class="px-3 py-3">@include('vehicles.status')</td>
                    <td data-listing-column="note" x-show="columnVisible('note')" class="max-w-sm whitespace-pre-line px-3 py-3" x-text="vehicle.note || '—'"></td>
                    <td data-listing-column="actions" class="px-1.5 py-2">@include('vehicles.actions', ['variant' => 'table'])</td>
                </tr>
            </template>
        </tbody>
    </table>
</div>
