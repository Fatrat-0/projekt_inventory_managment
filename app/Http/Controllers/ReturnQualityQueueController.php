<?php

namespace App\Http\Controllers;

use App\Models\{Partner, Product, Warehouse};
use App\Queries\ReturnQualityListing;
use App\Support\{ListingSuggestions, MovementListContext};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReturnQualityQueueController extends Controller
{
    public function index(Request $request)
    {
        try {
            $listing = new ReturnQualityListing($request);
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) throw $exception;
            return redirect()->route('quality-returns.index')->withErrors(['filters' => 'A keresési feltételek már nem érvényesek. A szűrőket visszaállítottuk.']);
        }
        $filters = $listing->filters;
        if (ListingSuggestions::requested($request)) {
            if (!ListingSuggestions::hasQuery($filters)) return ListingSuggestions::response();
            $productIds = $listing->query()->reorder()->select('inventory_movements.product_id')->distinct();
            $products = Product::whereIn('product_id', $productIds)->orderBy('product_name')->orderBy('product_id')->limit(9)->get();

            return ListingSuggestions::response($products, fn ($product) => [
                'value' => (string) $product->product_id, 'name' => $product->product_name, 'detail' => $product->sku,
            ]);
        }
        $returns = $listing->query()->paginate($filters['per_page'])->withQueryString();
        if ($returns->currentPage() > $returns->lastPage()) {
            $params = $filters;
            if ($returns->lastPage() > 1) $params['page'] = $returns->lastPage();
            return redirect()->route('quality-returns.index', $params);
        }
        return view('quality-returns.index', [
            'returns' => $returns, 'filters' => $filters, 'summary' => $listing->summary(), 'filterLabels' => $listing->labels(),
            'warehouses' => (\App\Support\BusinessReadAccess::current()?->warehouses('operate') ?? Warehouse::orderBy('warehouse_name')->orderBy('warehouse_id'))->get(), 'partners' => Partner::orderBy('name')->orderBy('id')->get(),
            'listContext' => MovementListContext::encodeQuality($filters + ['page' => $returns->currentPage()]),
        ]);
    }
}
