<?php

namespace App\Queries;

use App\Models\User;
use App\Support\{CategoryTree, InventoryReadSnapshot, ListingSort, ListingText};
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class CategoryStatisticsListing
{
    public const SORTS = ['category_name' => 'Kategória', 'physical' => 'Fizikai készlet', 'available' => 'Kitárolható készlet',
        'aggregate_min_stock' => 'Kategóriaág minimuma (globális)', 'transit' => 'Úton lévő készlet', 'stock_value' => 'Fizikai készletérték', 'products_count' => 'Termékfajták'];
    public array $filters;
    public ?\App\Support\StockAnalysisScope $readScope = null;

    public function __construct(Request $request)
    {
        if ($request->user()) $this->readScope = new \App\Support\StockAnalysisScope($request, $request->user());
        abort_if($this->readScope && !$this->readScope->global() && ($request->input('stock_status')==='low' || $request->input('sort_by')==='aggregate_min_stock' || $request->input('then_by')==='aggregate_min_stock'),403,'A globális kategóriaminimumok vizsgálatához hálózati vezetői nézet szükséges.');
        $data = $request->validate([
            'search' => 'nullable|string|max:200', 'warehouse_id' => 'nullable|integer|exists:warehouses,warehouse_id',
            'category_id' => 'nullable|integer|exists:categories,category_id', 'stock_status' => 'nullable|in:all,low,unknown,positive,zero',
            'detail_category_id' => 'nullable|integer|exists:categories,category_id',
            'mode' => 'nullable|in:tree,flat', 'page' => 'nullable|integer|min:1|max:2147483647',
            'per_page' => ['nullable', 'integer', Rule::in([15,25,50,100])], ...ListingSort::rules(self::SORTS),
        ], ListingSort::messages() + [
            'warehouse_id.*' => 'Válassz elérhető raktárt.', 'category_id.*' => 'Válassz elérhető kategóriát.',
            'detail_category_id.*' => 'Válassz elérhető kategóriát a részletes elemzéshez.',
            'search.*' => 'A keresés legfeljebb 200 karakteres szöveg lehet.',
            'stock_status.*' => 'Válassz érvényes készletállapotot.', 'mode.*' => 'Válassz hierarchikus vagy lapos nézetet.',
            'page.*' => 'Az oldalszám 1 és 2 147 483 647 közötti egész szám lehet.',
            'per_page.*' => 'Oldalanként 15, 25, 50 vagy 100 kategória jeleníthető meg.',
        ]);
        $this->filters = ListingSort::normalize(['scope'=>$this->readScope?->mode ?? 'network', 'search' => trim($data['search'] ?? ''), 'warehouse_id' => $data['warehouse_id'] ?? null,
            'category_id' => $data['category_id'] ?? null, 'stock_status' => $data['stock_status'] ?? 'all', 'mode' => $data['mode'] ?? 'tree',
            'detail_category_id' => $data['detail_category_id'] ?? null,
            'per_page' => (int) ($data['per_page'] ?? 25)] + array_intersect_key($data, array_flip(['sort_by', 'sort_dir', 'then_by', 'then_dir'])), self::SORTS, 'category_name', 'asc');
    }

    public function data(?User $actor, int $requestedPage = 1): array
    {
        return InventoryReadSnapshot::run(function () use ($actor, $requestedPage) {
            $f = $this->filters;
            $categories = (new CategoryStatistics)->rows($f['warehouse_id'] === null ? null : (int) $f['warehouse_id'], $actor);
            $tree = new CategoryTree($categories);
            $scope = $f['category_id'] === null ? $categories->keys()->all() : $tree->branchIds((int) $f['category_id']);
            $scope = array_fill_keys($scope, true);
            $detailScope = $f['detail_category_id'] === null ? $scope : array_fill_keys($tree->branchIds((int) $f['detail_category_id']), true);
            $words = preg_split('/\s+/u', ListingText::normalized($f['search']), -1, PREG_SPLIT_NO_EMPTY);
            $matches = $categories->filter(function ($category, $id) use ($f, $scope, $detailScope, $words) {
                if (!isset($scope[$id], $detailScope[$id])) return false;
                $path = ListingText::normalized($category->path);
                foreach ($words as $word) if (!str_contains($path, $word)) return false;
                return match ($f['stock_status']) {
                    'low' => $category->stock_status === 'low', 'unknown' => $category->stock_status === 'unknown' || $category->metrics['available'] === null,
                    'positive' => $category->metrics['physical'] !== null && $category->metrics['physical'] > 0,
                    'zero' => $category->metrics['physical'] === 0,
                    default => true,
                };
            });
            $summaryIds = $tree->branchIdsFor($matches->keys()->all());
            $summary = CategoryStatistics::emptyMetrics();
            foreach ($summaryIds as $id) if (isset($scope[$id]) && $categories->has($id)) $summary = CategoryStatistics::combine($summary, $categories[$id]->direct_metrics);
            $matchedIds = array_fill_keys($matches->keys()->all(), true);
            $visible = $matchedIds;
            foreach ($matches as $category) {
                $parent = $category->parent_id; $visited = [];
                while ($parent !== null && isset($scope[$parent]) && $categories->has($parent) && !isset($visited[$parent])) {
                    $visited[$parent] = true; $visible[$parent] = true; $parent = $categories[$parent]->parent_id;
                }
            }
            $compare = $this->compare(...);
            $sorted = $categories->filter(fn ($category, $id) => isset($visible[$id]))->sort($compare);
            $children = [];
            foreach ($sorted as $id => $category) $children[isset($visible[$category->parent_id]) ? $category->parent_id : 0][] = $id;
            $outline = []; $visited = [];
            $roots = array_merge($children[0] ?? [], $sorted->keys()->all()); // fallback also makes legacy cycles finite and visible
            foreach ($roots as $root) {
                if (isset($visited[$root])) continue;
                $stack = [[$root, []]];
                while ($stack) {
                    [$id, $ancestors] = array_pop($stack);
                    if (isset($visited[$id])) continue;
                    $visited[$id] = true;
                    $row = clone $categories[$id];
                    $row->setAttribute('ancestors', $ancestors);
                    $row->setAttribute('has_children', !empty($children[$id]));
                    $row->setAttribute('is_context', !isset($matchedIds[$id]));
                    $outline[] = $row;
                    foreach (array_reverse($children[$id] ?? []) as $child) $stack[] = [$child, [...$ancestors, $id]];
                }
            }
            $matches = $matches->sort($compare)->values();
            $page = min(max(1, $requestedPage), max(1, (int) ceil($matches->count() / $f['per_page'])));
            $pages = new LengthAwarePaginator($matches->forPage($page, $f['per_page'])->values(), $matches->count(), $f['per_page'], $page,
                ['path' => route('categories.statistics'), 'query' => $f]);
            return ['categories' => $categories, 'tree' => $tree, 'outline' => collect($outline), 'allRows' => $matches, 'rows' => $pages, 'summary' => $summary,
                'lowCount' => $matches->where('stock_status', 'low')->count(), 'issueCount' => $categories->where('hierarchy_issue', true)->count(),
                'expandIds' => $f['search'] !== '' || $f['stock_status'] !== 'all' ? collect($outline)->flatMap->ancestors->unique()->values()->all() : [],
                'categoryOptions' => $categories->map(fn ($category) => ['value' => (string) $category->getKey(), 'name' => $category->path, 'detail' => '#'.$category->getKey(), 'label' => $category->path.' · #'.$category->getKey()])->values()];
        });
    }

    private function compare($left, $right): int
    {
        foreach (ListingSort::levels($this->filters, self::SORTS, 'category_name', 'asc') as ['field' => $field, 'direction' => $direction]) {
            $a = in_array($field, ['category_name', 'aggregate_min_stock'], true) ? $left->$field : $left->metrics[$field];
            $b = in_array($field, ['category_name', 'aggregate_min_stock'], true) ? $right->$field : $right->metrics[$field];
            if ($a === null || $b === null) { if ($a !== $b) return $a === null ? 1 : -1; continue; }
            $order = match ($field) {
                'category_name' => strcmp(ListingText::normalized($a), ListingText::normalized($b)),
                'stock_value' => BigDecimal::of($a)->compareTo(BigDecimal::of($b)), default => $a <=> $b,
            };
            if ($order) return $direction === 'asc' ? $order : -$order;
        }
        return $left->getKey() <=> $right->getKey();
    }
}
