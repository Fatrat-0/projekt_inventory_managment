<?php

namespace App\Queries;

use App\Models\Category;
use App\Support\{ListingSort, ListingText};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryListing
{
    public const SORTS = ['category_name' => 'Kategória neve', 'default_item_min_stock' => 'Termékenkénti minimum',
        'aggregate_min_stock' => 'Kategóriaág minimuma', 'products_count' => 'Közvetlen termékek', 'children_count' => 'Alkategóriák'];
    public array $filters;
    public static function sorts(): array
    {
        return \App\Support\BusinessReadAccess::current()?->values() === false ? array_diff_key(self::SORTS, array_flip(['default_item_min_stock', 'aggregate_min_stock'])) : self::SORTS;
    }

    public function __construct(Request $request)
    {
        $data = $request->validate([
            'search' => 'nullable|string|max:200', 'category_id' => 'nullable|integer|exists:categories,category_id',
            'type' => 'nullable|in:root,child', ...ListingSort::rules(self::sorts()), 'per_page' => ['nullable', 'integer', Rule::in([15,25,50,100])], 'page' => 'nullable|integer|min:1',
        ]);
        $this->filters = ListingSort::normalize(['search' => trim($data['search'] ?? ''), 'category_id' => $data['category_id'] ?? '', 'type' => $data['type'] ?? '',
            'sort_by' => $data['sort_by'] ?? 'category_name', 'sort_dir' => $data['sort_dir'] ?? 'asc',
            'per_page' => (int) ($data['per_page'] ?? 15)] + array_intersect_key($data, array_flip(['sort_by', 'sort_dir', 'then_by', 'then_dir'])), self::SORTS, 'category_name', 'asc');
    }

    public function query(bool $suggestions = false)
    {
        $f = $this->filters;
        $query = Category::query();
        if (\App\Support\BusinessReadAccess::current()?->values() === false) $query->select('categories.category_id','categories.category_name','categories.parent_id')->with('parent:category_id,category_name,parent_id');
        else $query->with('parent');
        if (!$suggestions) $query->withCount(['products', 'children']);
        if ($f['category_id'] !== '') $query->where('category_id', $f['category_id']);
        if ($f['type'] === 'root') $query->whereNull('parent_id');
        if ($f['type'] === 'child') $query->whereNotNull('parent_id');
        foreach (preg_split('/\s+/u', $f['search'], -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(fn ($q) => ListingText::contains($q, 'category_name', $word)
                ->orWhereHas('parent', fn ($p) => ListingText::contains($p, 'category_name', $word)));
        }
        if ($suggestions) return $query->orderBy('category_name')->orderBy('category_id');
        foreach (ListingSort::levels($this->filters, self::SORTS, 'category_name', 'asc') as ['field' => $field, 'direction' => $direction]) {
            if (in_array($field, ['default_item_min_stock', 'aggregate_min_stock'], true)) {
                $query->orderByRaw($field.' IS NULL');
            }
            $query->orderBy($field, $direction);
        }

        return $query->orderBy('category_id');
    }
}
