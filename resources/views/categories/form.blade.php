<x-category-layout :context="$context">
    <div class="mx-auto min-w-0 max-w-3xl space-y-4 [overflow-wrap:anywhere] px-4 py-4 sm:px-6">
        <a href="{{ $returnUrl }}" class="text-sm text-gray-500 hover:text-indigo-600">← Kategóriák</a>
        <h1 class="text-xl font-bold text-gray-900">{{ $category ? 'Kategória szerkesztése' : 'Új kategória' }}</h1>
        @if($category)
            <div><a href="{{ route('products.index', ['category_id' => $category->category_id, 'sort_by' => 'product_name', 'sort_dir' => 'asc']) }}" class="inline-flex items-center gap-2 rounded-md border border-indigo-200 bg-indigo-50 px-3 py-2 text-sm font-semibold text-indigo-800 hover:bg-indigo-100">Termékek az ágban: <span class="tabular-nums">{{ number_format($branchProductCount, 0, ',', ' ') }}</span></a>
                <p class="mt-1 text-xs text-gray-500">A mentett kategória és összes alkategóriája termékei, készlettől függetlenül.</p></div>
        @endif
        <x-operation-feedback :fields="['category_name' => 'category-name', 'parent_id' => 'category-parent', 'default_item_min_stock' => 'default_item_min_stock', 'aggregate_min_stock' => 'aggregate_min_stock']" />
        <form method="POST" action="{{ $category ? route('categories.update', $category) : route('categories.store') }}" x-data="formState(@js(['category_name' => $category?->category_name, 'parent_id' => $category?->parent_id, 'default_item_min_stock' => $category?->default_item_min_stock, 'aggregate_min_stock' => $category?->aggregate_min_stock]))" :aria-busy="submitting" data-native-form class="space-y-5 rounded-lg border border-gray-200 bg-white p-5">
            @csrf @if($category) @method('PUT') @endif
            <input type="hidden" name="context" value="{{ $context }}">
            @if($category)
                <x-edit-conflict :record="$category" :values="['Kategória neve' => $category->category_name, 'Szülő kategória' => $category->parent?->category_name ?? 'Főkategória', 'Termékenkénti minimum' => $category->default_item_min_stock, 'Kategória minimum' => $category->aggregate_min_stock]"
                    :field-map="['Kategória neve' => 'category_name', 'Szülő kategória' => 'parent_id', 'Termékenkénti minimum' => 'default_item_min_stock', 'Kategória minimum' => 'aggregate_min_stock']"
                    :reload-url="route('categories.edit', ['category' => $category, 'context' => $context])" />
            @endif
            <p class="text-xs text-gray-600">A * jelölt mezők kitöltése kötelező.</p>
            <div><x-input-label for="category-name" value="Kategória neve" required class="mb-1" />
                <input id="category-name" name="category_name" maxlength="100" required autofocus value="{{ is_scalar(old('category_name', $category?->category_name ?? '')) ? old('category_name', $category?->category_name ?? '') : '' }}" aria-describedby="category-name-error" @error('category_name') aria-invalid="true" @enderror class="w-full rounded-md border-gray-300">
                <p id="category-name-error" class="mt-1 text-sm text-red-700">@error('category_name'){{ $message }}@enderror</p>
            </div>
            <div><label for="category-parent" class="mb-1 block text-sm font-medium text-gray-700">Szülő kategória</label>
                <x-autocomplete-picker :items="$parentItems" id="category-parent" name="parent_id" :value="old('parent_id', $category?->parent_id ?? '')"
                    placeholder="Főkategória – vagy keress szülőt…" clear-label="Szülő kategória törlése a mezőből" results-label="Szülőkategória-találatok"
                    invalid-value-label="A korábbi szülő nem választható. Válassz másikat, vagy töröld a mezőt." described-by="category-parent-help" />
                <p id="category-parent-help" class="mt-1 text-xs text-gray-500">Keress névre vagy kategóriaútvonalra, majd válassz találatot. Üres mező: főkategória. Önmaga, a saját ága és a hibás, körkörös ágak nem választhatók.</p>
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                @foreach(['default_item_min_stock' => 'Termékenkénti minimum (db)', 'aggregate_min_stock' => 'Kategóriaág minimuma (db)'] as $key => $label)
                <div><label for="{{ $key }}" class="mb-1 block text-sm font-medium text-gray-700">{{ $label }}</label><input id="{{ $key }}" name="{{ $key }}" type="number" min="0" max="2147483647" step="1" value="{{ is_scalar(old($key, $category?->$key ?? '')) ? old($key, $category?->$key ?? '') : '' }}" aria-describedby="{{ $key }}-help {{ $key }}-error" @error($key) aria-invalid="true" @enderror class="w-full rounded-md border-gray-300">
                    <p id="{{ $key }}-help" class="mt-1 text-xs text-gray-500">{{ $key === 'default_item_min_stock' ? 'A közvetlenül ide sorolt termékek alapértéke, ha nincs saját minimumuk. Nem öröklődik tovább az alkategóriákba.' : 'A teljes kategóriarészfa kitárolható készletének minimuma, minden raktárból; az összes alkategóriát is tartalmazza.' }}</p>
                    <p id="{{ $key }}-error" class="mt-1 text-sm text-red-700">@error($key){{ $message }}@enderror</p>
                </div>
                @endforeach
            </div>
            <p class="text-xs text-gray-500">Üres mező: nincs beállított minimum. A 0 kifejezetten beállított érték; nem azonos az üres mezővel.</p>
            <x-form-actions :cancel-url="$returnUrl" label="Kategória mentése" />
        </form>
    </div>
</x-category-layout>
