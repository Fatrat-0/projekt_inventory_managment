<x-warehouse-layout :$warehouse :$context :$detailContext>
    <div class="mx-auto min-w-0 max-w-3xl space-y-4 [overflow-wrap:anywhere] px-4 py-4 sm:px-6">
        <a href="{{ $returnUrl }}" class="text-sm text-gray-500 hover:text-indigo-600">{{ $fromDetails ? '← Raktáradatlap' : '← Raktárak' }}</a>
        <div><h1 class="text-xl font-bold text-gray-900">{{ $warehouse ? 'Raktár szerkesztése' : 'Új raktár' }}</h1><p class="mt-1 text-sm text-gray-500">A raktár neve és címe minden készletkezelési műveletnél azonosítja a helyszínt.</p></div>
        <x-operation-feedback :fields="['warehouse_name' => 'warehouse-name', 'location' => 'warehouse-location']" />
        <form method="POST" action="{{ $warehouse ? route('warehouses.update', $warehouse) : route('warehouses.store') }}" x-data="formState(@js(['warehouse_name' => $warehouse?->warehouse_name, 'location' => $warehouse?->location]))" :aria-busy="submitting" data-native-form class="space-y-5 rounded-lg border border-gray-200 bg-white p-5">
            @csrf
            @if($warehouse) @method('PUT') @endif
            <input type="hidden" name="context" value="{{ $context }}">
            @if($fromDetails)<input type="hidden" name="from" value="details"><input type="hidden" name="detail_context" value="{{ $detailContext }}">@endif
            @if($warehouse)
                <x-edit-conflict :record="$warehouse" :values="['Raktár neve' => $warehouse->warehouse_name, 'Cím / lokáció' => $warehouse->location]"
                    :field-map="['Raktár neve' => 'warehouse_name', 'Cím / lokáció' => 'location']"
                    :reload-url="route('warehouses.edit', ['warehouse' => $warehouse, 'context' => $context, 'from' => $fromDetails ? 'details' : '', 'detail_context' => $detailContext])" />
            @endif
            <p class="text-xs text-gray-600">A * jelölt mezők kitöltése kötelező.</p>
            <div>
                <x-input-label for="warehouse-name" value="Raktár neve" required class="mb-1" />
                <input id="warehouse-name" name="warehouse_name" value="{{ is_scalar(old('warehouse_name', $warehouse?->warehouse_name ?? '')) ? old('warehouse_name', $warehouse?->warehouse_name ?? '') : '' }}" maxlength="100" required autofocus aria-describedby="warehouse-name-error" @error('warehouse_name') aria-invalid="true" @enderror class="w-full rounded-md border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                <p id="warehouse-name-error" class="mt-1 text-sm text-red-700">@error('warehouse_name'){{ $message }}@enderror</p>
            </div>
            <div>
                <x-input-label for="warehouse-location" value="Cím / lokáció" required class="mb-1" />
                <textarea id="warehouse-location" name="location" rows="3" maxlength="255" required aria-describedby="warehouse-location-error" @error('location') aria-invalid="true" @enderror class="w-full rounded-md border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">{{ is_scalar(old('location', $warehouse?->location ?? '')) ? old('location', $warehouse?->location ?? '') : '' }}</textarea>
                <p id="warehouse-location-error" class="mt-1 text-sm text-red-700">@error('location'){{ $message }}@enderror</p>
            </div>
            @if($warehouse)<p class="text-xs text-gray-500">A módosítás a meglévő raktár adatait frissíti; a készletek és bizonylatok kapcsolatai megmaradnak.</p>@endif
            <x-form-actions :cancel-url="$returnUrl" label="Raktár mentése" />
        </form>
    </div>
</x-warehouse-layout>
