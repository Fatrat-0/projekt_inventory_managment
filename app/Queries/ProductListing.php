<?php

namespace App\Queries;

use App\Services\WarehouseStockAvailability;
use App\Models\Category;
use App\Models\Product;
use App\Models\Warehouse;
use App\Support\{ListingSort, ListingText};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Shared filtering contract for the product list and inventory export. */
class ProductListing
{
    public const SORTS = [
        'created_at' => 'Létrehozás ideje', 'product_name' => 'Terméknév',
        'sku' => 'Cikkszám', 'category_name' => 'Kategória',
        'total_stock' => 'Összkészlet', 'price' => 'Egységár', 'stock_value' => 'Készletérték',
    ];

    public array $filters;
    private ?Collection $categories = null;

    public function __construct(Request $request)
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'product_id' => ['nullable', 'integer', 'exists:products,product_id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,category_id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,warehouse_id'],
            'stock_status' => ['nullable', Rule::in(['low', 'out', 'ok'])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ] + ListingSort::rules(self::SORTS), ListingSort::messages());
        $this->filters = ListingSort::normalize([
            'search' => trim($data['search'] ?? ''),
            'product_id' => $data['product_id'] ?? null,
            'category_id' => $data['category_id'] ?? null,
            'warehouse_id' => $data['warehouse_id'] ?? null,
            'stock_status' => $data['stock_status'] ?? null,
            'per_page' => (int) ($data['per_page'] ?? 10),
        ] + $data, self::SORTS, 'created_at');
    }

    public function categories(): Collection
    {
        return $this->categories ??= Category::orderBy('category_name')->orderBy('category_id')->get();
    }

    public function categoryOptions(): array
    {
        $options = [];
        $visited = [];
        $byParent = $this->categories()->groupBy('parent_id');
        $walk = function ($parentId, int $depth) use (&$walk, &$options, &$visited, $byParent) {
            foreach ($byParent->get($parentId, []) as $category) {
                if (isset($visited[$category->category_id])) {
                    continue;
                }
                $visited[$category->category_id] = true;
                $options[] = ['id' => $category->category_id, 'name' => $category->category_name, 'depth' => $depth];
                $walk($category->category_id, $depth + 1);
            }
        };
        $walk(null, 0);
        return $options;
    }

    private function descendantIds(int $id): array
    {
        return (new \App\Support\CategoryTree($this->categories()))->branchIds($id);
    }

    public function query(bool $suggestions = false): Builder
    {
        $f = $this->filters;
        $usableStock = WarehouseStockAvailability::usableStockSql();
        $query = $suggestions ? Product::with('category') : Product::with(['category.parent', 'stocks' => fn ($stock) => $stock->withPendingPutaway()->with('warehouse')])
            ->withSum('stocks as total_stock', 'quantity')
            ->withSum('stocks as total_quarantined', 'quarantined_quantity')
            ->withSum('stocks as total_available', DB::raw($usableStock));
        foreach (preg_split('/\s+/u', $f['search'], -1, PREG_SPLIT_NO_EMPTY) as $token) {
            $query->where(function (Builder $q) use ($token) {
                ListingText::contains(ListingText::contains($q, 'products.product_name', $token), 'products.sku', $token, 'or')
                    ->orWhereHas('category', fn (Builder $c) => ListingText::contains($c, 'category_name', $token));
            });
        }
        if ($f['product_id']) $query->whereKey($f['product_id']);
        if ($f['category_id']) {
            $query->whereIn('products.category_id', $this->descendantIds((int) $f['category_id']));
        }
        // Warehouse filters product presence; quantities and thresholds remain global.
        if ($f['warehouse_id']) {
            $query->whereHas('stocks', fn (Builder $q) => $q
                ->where('warehouse_id', $f['warehouse_id'])->where('quantity', '>', 0));
        }
        $sum = '(SELECT COALESCE(SUM(stocks.quantity), 0) FROM stocks WHERE stocks.product_id = products.product_id)';
        $available = "(SELECT COALESCE(SUM({$usableStock}), 0) FROM stocks WHERE stocks.product_id = products.product_id)";
        $min = 'COALESCE(products.min_stock_override, (SELECT categories.default_item_min_stock FROM categories WHERE categories.category_id = products.category_id), 0)';
        match ($f['stock_status']) {
            'low' => $query->whereRaw("{$available} < {$min}"),
            'out' => $query->whereRaw("{$available} = 0"),
            'ok' => $query->whereRaw("{$available} >= {$min} AND {$available} > 0"),
            default => null,
        };
        if ($suggestions) return $query->orderBy('products.product_name')->orderBy('products.product_id');
        foreach (ListingSort::levels($f, self::SORTS, 'created_at') as ['field' => $field, 'direction' => $direction]) {
            match ($field) {
                'category_name' => $query->orderBy(Category::select('category_name')->whereColumn('categories.category_id', 'products.category_id'), $direction),
                'total_stock' => $query->orderByRaw("$sum $direction"),
                'stock_value' => $query->orderByRaw("($sum * products.price) $direction"),
                default => $query->orderBy('products.'.$field, $direction),
            };
        }
        return $query->orderBy('products.product_id', $f['sort_dir']);
    }

    public function filterInfo(): array
    {
        $f = $this->filters;
        $info = [];
        if ($f['search'] !== '') {
            $info[] = 'Keresés: '.$f['search'];
        }
        if ($f['product_id']) $info[] = 'Termék: '.Product::findOrFail($f['product_id'])->sku;
        if ($f['category_id']) {
            $info[] = 'Kategória és alkategóriái: '.$this->categories()->firstWhere('category_id', $f['category_id'])->category_name;
        }
        if ($f['warehouse_id']) {
            $info[] = 'Készleten ebben a raktárban: '.Warehouse::findOrFail($f['warehouse_id'])->warehouse_name.' (a mennyiségek minden raktárt tartalmaznak)';
        }
        if ($f['stock_status']) {
            $info[] = 'Kiadható készlet állapota: '.['low' => 'Minimum alatt', 'out' => 'Nincs kiadható készlet', 'ok' => 'Megfelelő'][$f['stock_status']];
        }
        return $info;
    }
}
