<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\MasterDataEditor;
use App\Services\WarehouseStockAvailability;
use App\Queries\ProductListing;
use App\Support\{ListingReturnContext, ListingSuggestions};
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        return \App\Support\InventoryReadSnapshot::run(fn () => $this->indexSnapshot($request));
    }

    private function indexSnapshot(Request $request)
    {
        try {
            $listing = new ProductListing($request);
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) throw $exception;
            return redirect()->route('products.index')->withErrors(['filters' => 'A keresési feltételek már nem érvényesek.']);
        }
        $filters = $listing->filters;
        if (ListingSuggestions::requested($request)) {
            if (!ListingSuggestions::hasQuery($filters)) return ListingSuggestions::response();
            return ListingSuggestions::response($listing->query(true)->limit(9)->get(['product_id', 'product_name', 'sku', 'category_id']),
                fn ($product) => ['value' => (string) $product->product_id, 'name' => $product->product_name,
                    'detail' => implode(' · ', array_filter([$product->sku, $product->category?->category_name]))]);
        }
        $products = $listing->query()->paginate($filters['per_page'])->appends($filters);
        if ($request->integer('page', 1) > $products->lastPage()) {
            return redirect()->route('products.index', Arr::except($filters, 'page') + ($products->lastPage() > 1 ? ['page' => $products->lastPage()] : []));
        }

        return view('products.index', [
            'products' => $products,
            'filters' => $filters,
            'selectedProduct' => $filters['product_id'] ? Product::find($filters['product_id']) : null,
            'context' => ListingReturnContext::encode('products.index', $filters),
            'search' => $filters['search'],
            'categoryId' => $filters['category_id'],
            'warehouseId' => $filters['warehouse_id'],
            'stockStatus' => $filters['stock_status'],
            'perPage' => $filters['per_page'],
            'sortBy' => $filters['sort_by'],
            'sortDir' => $filters['sort_dir'],
            'categoryOptions' => $listing->categoryOptions(),
            'selectedCategoryObj' => $listing->categories()->firstWhere('category_id', $filters['category_id']),
            'sortOptions' => $listing->sorts(),
            'warehouses' => (\App\Support\BusinessReadAccess::current()?->warehouses() ?? Warehouse::orderBy('warehouse_name'))->get(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $categories = Category::orderBy('category_name')->get();
        return view('products.create', compact('categories'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_name'       => 'required|string|max:100',
            'sku'                => 'required|string|unique:products,sku|max:50',
            'price'              => 'required|numeric|min:0',
            'category_id'        => 'required|exists:categories,category_id',
            'min_stock_override' => 'nullable|integer|min:0',
        ] + $this->packagingRules(), $this->formMessages());
        $packaging = Arr::pull($validated, 'packaging');

        DB::transaction(function () use ($validated, $packaging) {
            $this->savePackaging(Product::create($validated), $packaging);
        });

        return redirect()->route('products.index')->with('success', 'Termék sikeresen hozzáadva!');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        return \App\Support\InventoryReadSnapshot::run(fn () => $this->showSnapshot($request, $id));
    }

    private function showSnapshot(Request $request, string $id)
    {
        $product = \App\Queries\InventoryMetrics::products(null, \App\Support\BusinessReadAccess::current()?->admin() ? null : \App\Support\BusinessReadAccess::current()?->warehouseIds())->with(['category', 'defaultPackaging'])
            ->withCount(['stocks' => fn ($q) => \App\Support\BusinessReadAccess::current()?->local($q)])->findOrFail($id);
        if (\App\Support\BusinessReadAccess::current() && !\App\Support\BusinessReadAccess::current()->hasLocal()) { foreach (['total_stock','total_available','total_quarantined','minimum_quantity'] as $key) $product->setAttribute($key, null); }
        $context = ListingReturnContext::token($request->query('context'));
        return response()->view('products.show', compact('product', 'context'))->header('Cache-Control', 'no-store, private');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, $id)
    {
        $product = Product::with(['category', 'defaultPackaging'])->findOrFail($id);
        $categories = Category::orderBy('category_name')->get();
        $context = ListingReturnContext::token(old('context', $request->query('context')));
        return view('products.edit', compact('product', 'categories', 'context'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $product = Product::findOrFail($id);

        $validated = $request->validate([
            'product_name'       => 'required|string|max:100',
            'sku'                => 'required|string|max:50|unique:products,sku,' . $product->product_id . ',product_id',
            'price'              => 'required|numeric|min:0',
            'category_id'        => 'required|exists:categories,category_id',
            'min_stock_override' => 'nullable|integer|min:0',
        ] + $this->packagingRules() + MasterDataEditor::rules(),
            $this->formMessages() + MasterDataEditor::messages(), MasterDataEditor::attributes());
        $packaging = Arr::pull($validated, 'packaging');
        $productData = Arr::except($validated, ['lock_version', 'review_version', 'confirm_edit_conflict']);

        DB::transaction(function () use ($product, $request, $productData, $packaging) {
            $current = MasterDataEditor::update($product, $request, $productData, route('products.edit', ['product' => $product, 'context' => ListingReturnContext::token($request->input('context')) ?: null]));
            $this->savePackaging($current, $packaging);
        }, 3);

        return redirect(ListingReturnContext::url('products.index', $request->input('context')))->with('success', 'Termék sikeresen frissítve!');
    }

    private function formMessages(): array
    {
        return [
            'product_name.required' => 'Add meg a termék nevét.',
            'product_name.*' => 'A terméknév legfeljebb 100 karakteres szöveg lehet.',
            'sku.unique' => 'Ez a cikkszám már használatban van.',
            'sku.*' => 'Adj meg legfeljebb 50 karakteres cikkszámot.',
            'price.*' => 'Adj meg 0 vagy annál nagyobb árat.',
            'category_id.*' => 'Válassz egy létező kategóriát.',
            'min_stock_override.*' => 'A minimumkészlet üres vagy nemnegatív egész szám lehet.',
        ] + $this->packagingMessages();
    }

    private function packagingRules(): array
    {
        $physicalFields = 'packaging.gross_weight_kg,packaging.width_cm,packaging.depth_cm,packaging.height_cm,packaging.barcode';
        $dimension = 'nullable|numeric|decimal:0,2|min:0.01|max:10000';

        return [
            'packaging' => 'sometimes|array:name,pieces_per_package,gross_weight_kg,width_cm,depth_cm,height_cm,barcode',
            'packaging.name' => 'required_with:packaging.pieces_per_package,'.$physicalFields.'|nullable|string|max:100',
            'packaging.pieces_per_package' => 'required_with:packaging.name,'.$physicalFields.'|nullable|integer|min:1|max:2147483647',
            'packaging.gross_weight_kg' => 'nullable|numeric|decimal:0,3|min:0.001|max:1000000',
            'packaging.width_cm' => $dimension,
            'packaging.depth_cm' => $dimension,
            'packaging.height_cm' => $dimension,
            'packaging.barcode' => 'nullable|string|max:100',
        ];
    }

    private function packagingMessages(): array
    {
        $dimension = 'Adj meg 0,01 és 10 000 cm közötti méretet, legfeljebb két tizedesjeggyel.';

        return [
            'packaging.array' => 'Érvénytelen csomagolási adatok.',
            'packaging.name.required_with' => 'Add meg a csomagolás nevét.',
            'packaging.name.*' => 'A csomagolás neve legfeljebb 100 karakterből állhat.',
            'packaging.pieces_per_package.required_with' => 'Add meg a csomagolásonkénti darabszámot.',
            'packaging.pieces_per_package.*' => 'A csomagolásonkénti darabszám 1 és 2 147 483 647 közötti egész szám lehet.',
            'packaging.gross_weight_kg.*' => 'Adj meg 0,001 és 1 000 000 kg közötti bruttó tömeget, legfeljebb három tizedesjeggyel.',
            'packaging.width_cm.*' => $dimension,
            'packaging.depth_cm.*' => $dimension,
            'packaging.height_cm.*' => $dimension,
            'packaging.barcode.*' => 'A vonalkód legfeljebb 100 karakterből állhat.',
        ];
    }

    private function savePackaging(Product $product, ?array $packaging): void
    {
        if ($packaging === null) return;

        $relation = $product->defaultPackaging();
        $current = $relation->lockForUpdate()->first();
        if (!array_filter($packaging, static fn ($value) => $value !== null)) {
            $current?->delete();
        } elseif ($current) {
            $current->update($packaging);
        } else {
            $relation->create($packaging);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, $id)
    {
        $product = Product::findOrFail($id);
        try {
            $product->delete();
        } catch (QueryException $e) {
            if (!in_array($e->errorInfo[0] ?? null, ['23000', '23503'], true)) throw $e;
            throw ValidationException::withMessages(['product' => 'A termék nem törölhető, mert készlet vagy készletkezelési bizonylat kapcsolódik hozzá.']);
        }

        return redirect(ListingReturnContext::url('products.index', $request->input('context'), ['product_id']))->with('success', 'Termék sikeresen törölve!');
    }
}
