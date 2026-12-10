@php
    $returnUrl = \App\Support\ListingReturnContext::url('products.index', $context);
    $initial = ['product_name' => $product?->product_name, 'sku' => $product?->sku,
        'category_id' => $product?->category_id,
        'price' => $product?->price, 'min_stock_override' => $product?->min_stock_override];
    $fieldLinks = ['product_name' => 'product-name', 'sku' => 'product-sku', 'category_id' => 'product-category',
        'price' => 'product-price', 'min_stock_override' => 'product-minimum'];
    foreach (['name', 'pieces_per_package', 'gross_weight_kg', 'width_cm', 'depth_cm', 'height_cm', 'barcode'] as $key) {
        $initial['packaging['.$key.']'] = $product?->defaultPackaging?->{$key};
        $fieldLinks['packaging.'.$key] = 'product-packaging-'.$key;
    }
    $value = fn ($key) => is_scalar(old($key, $initial[$key] ?? '')) ? old($key, $initial[$key] ?? '') : '';
@endphp
<x-product-layout :context="$context ?? ''">
    <div class="mx-auto min-w-0 max-w-4xl space-y-4 px-4 py-4 sm:px-6 [overflow-wrap:anywhere]">
        <a href="{{ $returnUrl }}" class="inline-flex min-h-10 items-center text-sm font-medium text-indigo-700 hover:underline">← Termékek</a>
        <x-page-toolbar :title="$product ? 'Termék szerkesztése' : 'Új termék'" :description="$product ? $product->product_name.' · '.$product->sku : 'A termék alapadatai és opcionális csomagolása.'" />
        <x-operation-feedback :fields="$fieldLinks" />
        <form action="{{ $product ? route('products.update', $product) : route('products.store') }}" method="POST"
              x-data="formState(@js($initial))" :aria-busy="submitting" data-native-form class="min-w-0 space-y-5 rounded-lg border border-gray-200 bg-white p-4 sm:p-5">
            @csrf
            @if($product) @method('PUT') @endif
            <input type="hidden" name="context" value="{{ $context }}">
            @if($product)
                    @php
                        $packagingDifferences = [];
                        foreach ([
                            'name' => 'Csomagolás neve',
                            'pieces_per_package' => 'Darab csomagolásonként',
                            'gross_weight_kg' => 'Csomagolás bruttó tömege (kg)',
                            'width_cm' => 'Csomagolás külső szélessége (cm)',
                            'depth_cm' => 'Csomagolás külső mélysége (cm)',
                            'height_cm' => 'Csomagolás külső magassága (cm)',
                            'barcode' => 'Csomagolási vonalkód',
                        ] as $key => $label) {
                            $current = $product->defaultPackaging?->{$key};
                            $submitted = old('packaging.'.$key);
                            if ((!is_scalar($submitted) && $submitted !== null) || (string) $submitted !== (string) $current) {
                                $packagingDifferences[$label] = $current;
                            }
                        }
                    @endphp
                    <div class="mb-6"><x-edit-conflict :record="$product" :values="['Terméknév' => $product->product_name, 'Cikkszám (SKU)' => $product->sku, 'Kategória' => $product->category?->category_name, 'Ár (Ft)' => $product->price, 'Egyedi minimum' => $product->min_stock_override] + $packagingDifferences"
                        :field-map="['Terméknév' => 'product_name', 'Cikkszám (SKU)' => 'sku', 'Kategória' => 'category_id', 'Ár (Ft)' => 'price', 'Egyedi minimum' => 'min_stock_override']" :reload-url="route('products.edit', ['product' => $product, 'context' => $context])" /></div>
            @endif
            <p class="text-xs text-gray-600">A <span aria-hidden="true" class="text-red-700">*</span> jelölt mezők kitöltése kötelező.</p>
            <div class="grid min-w-0 gap-5 sm:grid-cols-2">
                <div class="min-w-0">
                    <x-input-label for="product-name" value="Terméknév" required />
                    <x-text-input id="product-name" name="product_name" :value="$value('product_name')" maxlength="100" required class="mt-1 w-full" aria-describedby="product-name-error" :aria-invalid="$errors->has('product_name') ? 'true' : 'false'" />
                    <x-input-error id="product-name-error" :messages="$errors->get('product_name')" class="mt-1" />
                </div>
                <div class="min-w-0">
                    <x-input-label for="product-sku" value="Cikkszám (SKU)" required />
                    <x-text-input id="product-sku" name="sku" :value="$value('sku')" maxlength="50" required class="mt-1 w-full" aria-describedby="product-sku-error" :aria-invalid="$errors->has('sku') ? 'true' : 'false'" />
                    <x-input-error id="product-sku-error" :messages="$errors->get('sku')" class="mt-1" />
                </div>
                <div class="min-w-0">
                    <x-input-label for="product-category" value="Kategória" required />
                    <select id="product-category" name="category_id" required aria-describedby="product-category-error" @error('category_id') aria-invalid="true" @enderror class="mt-1 min-h-11 w-full min-w-0 rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">{{ $categories->isEmpty() ? 'Előbb hozz létre egy kategóriát.' : 'Válassz kategóriát…' }}</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->category_id }}" @selected((string) $category->category_id === (string) $value('category_id'))>{{ $category->category_name }}</option>
                        @endforeach
                    </select>
                    <x-input-error id="product-category-error" :messages="$errors->get('category_id')" class="mt-1" />
                </div>
                <div class="min-w-0">
                    <x-input-label for="product-price" value="Ár (Ft)" required />
                    <x-text-input id="product-price" name="price" type="number" min="0" step="0.01" :value="$value('price')" required class="mt-1 w-full" aria-describedby="product-price-error" :aria-invalid="$errors->has('price') ? 'true' : 'false'" />
                    <x-input-error id="product-price-error" :messages="$errors->get('price')" class="mt-1" />
                </div>
            </div>
            <div>
                <x-input-label for="product-minimum" value="Egyedi minimum készlet (opcionális, db)" />
                <x-text-input id="product-minimum" name="min_stock_override" type="number" min="0" step="1" :value="$value('min_stock_override')" class="mt-1 w-full" aria-describedby="product-minimum-help product-minimum-error" :aria-invalid="$errors->has('min_stock_override') ? 'true' : 'false'" />
                <p id="product-minimum-help" class="mt-1 text-xs text-gray-600">Üres mező: a kategória alapértéke. A 0 saját minimumérték, nem azonos az üres mezővel.</p>
                <x-input-error id="product-minimum-error" :messages="$errors->get('min_stock_override')" class="mt-1" />
            </div>
            @include('products.packaging-fields')
            <x-form-actions :cancel-url="$returnUrl" :label="$product ? 'Módosítások mentése' : 'Termék létrehozása'" />
        </form>
    </div>
</x-product-layout>
