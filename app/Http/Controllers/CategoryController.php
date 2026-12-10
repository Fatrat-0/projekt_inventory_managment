<?php

namespace App\Http\Controllers;

use App\Http\Requests\CategoryRequest;
use App\Models\{Category, Product};
use App\Queries\CategoryListing;
use App\Services\MasterDataEditor;
use App\Support\{CategoryListContext, CategoryTree, ListingSuggestions};
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function statistics(Request $request)
    {
        return \App\Support\InventoryReadSnapshot::run(fn () => $this->statisticsSnapshot($request));
    }

    private function statisticsSnapshot(Request $request)
    {
        $context = CategoryListContext::token($request->query('context'));
        try { $listing = new \App\Queries\CategoryStatisticsListing($request); }
        catch (ValidationException $error) {
            if ($request->expectsJson()) throw $error;
            return redirect()->route('categories.statistics')->withErrors(['filters' => 'A statisztika szűrése már nem érvényes. Válassz új feltételeket.']);
        }
        if ($context !== '') $listing->filters['context'] = $context;
        $data = $listing->data($request->user(), $request->integer('page', 1));
        $analytics = \App\Queries\CategoryAnalytics::data($data['categories'],
            $listing->filters['category_id'] === null ? null : (int) $listing->filters['category_id'],
            $listing->filters['warehouse_id'] === null ? null : (int) $listing->filters['warehouse_id']);
        if ($listing->filters['mode'] === 'flat' && $request->integer('page', 1) > $data['rows']->lastPage()) {
            return redirect()->route('categories.statistics', $listing->filters + ['page' => $data['rows']->lastPage()]);
        }
        return response()->view('categories.statistics', $data + ['analytics' => $analytics, 'filters' => $listing->filters, 'context' => $context,
            'scopeLabel'=>$listing->readScope?->label() ?? 'Teljes raktárhálózat – összesített nézet', 'scopeMode'=>$listing->readScope?->mode ?? 'network', 'warehouses' => $listing->readScope?->warehouses ?? \App\Models\Warehouse::orderBy('warehouse_name')->orderBy('warehouse_id')->get()])->header('Cache-Control', 'no-store, private');
    }

    public function index(Request $request)
    {
        try { $listing = new CategoryListing($request); }
        catch (ValidationException $e) {
            if ($request->expectsJson()) throw $e;
            return redirect()->route('categories.index')->withErrors(['filters' => 'A keresési feltételek már nem érvényesek. A szűrőket visszaállítottuk.']);
        }
        $filters = $listing->filters;
        if (ListingSuggestions::requested($request)) {
            if (!ListingSuggestions::hasQuery($filters)) return ListingSuggestions::response();
            return ListingSuggestions::response($listing->query(true)->limit(9)->get(), fn ($category) => [
                'value' => (string) $category->category_id, 'name' => $category->category_name,
                'detail' => ($category->parent?->category_name ?? 'Főkategória').' · #'.$category->category_id,
            ]);
        }
        $categories = $listing->query()->paginate($filters['per_page'])->withQueryString();
        if ($request->integer('page', 1) > $categories->lastPage()) return redirect()->route('categories.index', $filters + ($categories->lastPage() > 1 ? ['page' => $categories->lastPage()] : []));
        $all = Category::orderBy('category_name')->orderBy('category_id')->get(\App\Support\BusinessReadAccess::current()?->values() === false ? ['category_id','category_name','parent_id'] : ['*']);
        $tree = new CategoryTree($all);
        $selectedCategory = $all->firstWhere('category_id', $filters['category_id']);
        $context = CategoryListContext::encode($filters + ['page' => $request->integer('page', 1)]);
        return view('categories.index', compact('filters', 'categories', 'tree', 'selectedCategory', 'context'));
    }

    public function create(Request $request) { return $this->form($request); }
    public function edit(Request $request, Category $category) { return $this->form($request, $category); }

    private function form(Request $request, ?Category $category = null)
    {
        $categories = Category::orderBy('category_name')->orderBy('category_id')->get();
        $tree = new CategoryTree($categories);
        $branchProductCount = $category ? Product::whereIn('category_id', $tree->branchIds($category->category_id))->count() : null;
        $categories = $categories->reject(fn ($candidate) => $tree->wouldCreateCycle($category?->category_id, $candidate->category_id));
        $parentItems = $categories->map(fn ($candidate) => ['value' => (string) $candidate->category_id, 'label' => $tree->path($candidate->category_id).' · #'.$candidate->category_id])->values();
        $context = CategoryListContext::token(old('context', $request->query('context', '')));
        $returnUrl = CategoryListContext::url($context);
        return view('categories.form', compact('category', 'categories', 'parentItems', 'branchProductCount', 'context', 'returnUrl'));
    }

    public function store(CategoryRequest $request) { return $this->save($request); }
    public function update(CategoryRequest $request, Category $category) { return $this->save($request, $category); }

    private function save(CategoryRequest $request, ?Category $category = null)
    {
        DB::transaction(function () use ($request, $category) {
            // Serialize hierarchy edits in a common order before checking ancestry.
            $all = Category::orderBy('category_id')->lockForUpdate()->get();
            $data = array_replace(['parent_id' => null, 'default_item_min_stock' => null, 'aggregate_min_stock' => null],
                $request->safe()->only(['category_name', 'parent_id', 'default_item_min_stock', 'aggregate_min_stock']));
            $editUrl = $category ? route('categories.edit', ['category' => $category, 'context' => CategoryListContext::token($request->input('context'))]) : '';
            if ($category) MasterDataEditor::assertCurrent($all->firstWhere('category_id', $category->category_id) ?? Category::findOrFail($category->category_id), $request, $editUrl);
            if ($data['parent_id'] !== null && !$all->contains('category_id', $data['parent_id'])) throw ValidationException::withMessages(['parent_id' => 'A kiválasztott szülő kategória már nem létezik.']);
            if ((new CategoryTree($all))->wouldCreateCycle($category?->category_id, $data['parent_id'] === null ? null : (int) $data['parent_id'])) {
                throw ValidationException::withMessages(['parent_id' => 'A kiválasztott szülő körkörös hierarchiát eredményezne, vagy már egy hibás, körkörös ág része. Válassz másik szülőt.']);
            }
            if ($category) {
                MasterDataEditor::update($category, $request, $data, $editUrl);
            } else Category::create($data);
        }, 3);
        return redirect(CategoryListContext::url($request->input('context')))->with('success', $category ? 'Kategória frissítve.' : 'Kategória létrehozva.');
    }

    public function destroy(Request $request, Category $category)
    {
        $message = 'A kategória nem törölhető, amíg termék, alkategória vagy raktári rekesz szabálya hivatkozik rá.';
        try {
            DB::transaction(function () use ($category, $message) {
                Category::orderBy('category_id')->lockForUpdate()->get();
                $locked = Category::findOrFail($category->category_id);
                if ($locked->products()->exists() || $locked->children()->exists()) throw ValidationException::withMessages(['category' => $message]);
                $locked->delete();
            }, 3);
        } catch (QueryException $e) {
            if (!in_array($e->errorInfo[0] ?? null, ['23000', '23503'], true)) throw $e;
            throw ValidationException::withMessages(['category' => $message]);
        }
        return redirect(CategoryListContext::url($request->input('context'), ['category_id', 'page']))->with('success', 'Kategória törölve.');
    }
}
