<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\InventoryTransfer;
use App\Models\Warehouse;
use App\Queries\WarehouseStockListing;
use App\Queries\WarehouseStatistics;
use App\Support\WarehouseInventoryPdfOptions;
use App\Support\{WarehouseStatisticsPdfOptions, WarehouseStatisticsReport};
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use App\Support\{InventoryReadSnapshot, StockStatisticsCharts};
use App\Queries\StockDistribution;

class ExportController extends Controller
{
    public function warehouseStatisticsPdf(Request $request)
    {
        $scopeAccess = new \App\Support\StockAnalysisScope($request,$request->user());
        try {
            $options = WarehouseStatisticsPdfOptions::fromRequest($request);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) throw $e;
            abort(422, $e->validator->errors()->first());
        }

        $warehouseId = $options['warehouse_id'] ?? null;
        $data = InventoryReadSnapshot::run(function () use ($warehouseId, $options, $scopeAccess) {
            $rows = WarehouseStatistics::reportRows($warehouseId);
            if ($warehouseId !== null && $rows->isEmpty()) abort(404);

            $report = new WarehouseStatisticsReport($rows, $warehouseId !== null);
            $scope = $scopeAccess->label();
            $exportedAt = \App\Support\BusinessTime::local(now());
            $distribution = StockDistribution::warehouses(null, $warehouseId);
            $inventorySummary = StockDistribution::summary($distribution);
            $warehouseBars = StockStatisticsCharts::bars($distribution->map(fn ($row) => ['id'=>$row->warehouse_id, 'name'=>$row->warehouse_name,
                'hint'=>'Raktár #'.$row->warehouse_id, 'metrics'=>['physical'=>(int)$row->physical, 'available'=>$row->available === null ? null : (int)$row->available, 'stock_value'=>(string)$row->stock_value]])->all());
            return compact('report', 'scope', 'options', 'exportedAt', 'inventorySummary', 'warehouseBars');
        });
        $exportedAt = $data['exportedAt'];
        $pdf = Pdf::loadView('pdf.warehouse-statistics', $data)->setPaper('a4', $options['orientation']);
        $filename = 'raktari-statisztika'.($warehouseId !== null ? '-'.$warehouseId : '').'-'.$exportedAt->format('Y-m-d').'.pdf';

        return !empty($options['preview']) ? $pdf->stream($filename) : $pdf->download($filename);
    }

    public function warehouseInventoryPdf(Request $request, Warehouse $warehouse)
    {
        $options = WarehouseInventoryPdfOptions::fromRequest($request);
        $data = InventoryReadSnapshot::run(function () use ($request, $warehouse, $options) {
            $warehouse = $warehouse->fresh();
            $listing = new WarehouseStockListing($request, $warehouse);
            $stocks = $listing->query()->with('product.category')->get();
            $filterInfo = $listing->filterInfo(!$options['blind_mode'], $options['show_sku']);
            $partial = $listing->filters['search'] !== '' || $listing->filters['product_id'] !== '' || $listing->filters['stock'] !== 'all';
            $exportedAt = \App\Support\BusinessTime::local(now());
            return compact('warehouse', 'stocks', 'options', 'filterInfo', 'partial', 'exportedAt');
        });
        $exportedAt = $data['exportedAt'];
        $pdf = Pdf::loadView('pdf.warehouse-inventory', $data)
            ->setPaper('a4', $options['orientation']);
        $filename = 'raktar_'.$warehouse->warehouse_id.'_leltariv_'.$exportedAt->format('Y-m-d').'.pdf';
        return $request->boolean('preview') ? $pdf->stream($filename) : $pdf->download($filename);
    }

    // 1. HIVATALOS LELTÁRÍV PDF (Szinkronizálva az intelligens szűrőkkel és rendezéssel)
    public function inventoryPdf(Request $request)
    {
        $request->validate(['orientation' => ['nullable', 'in:portrait,landscape'], 'document_title'=>'nullable|string|max:120', 'preview'=>'nullable|boolean']
            + array_fill_keys(['show_filters','show_sku','show_category','show_warehouses','show_prices','show_count_col','blind_mode','show_signatures'], 'sometimes|boolean'));
        $data = InventoryReadSnapshot::run(function () use ($request) {
            $listing = new \App\Queries\ProductListing($request);
            $products = $listing->query()->get();
            $filterInfo = $listing->filterInfo();

            $options = [
                'show_filters'    => $request->boolean('show_filters'),
                'show_sku'        => $request->boolean('show_sku', true),
                'show_category'   => $request->boolean('show_category', true),
                'show_warehouses' => $request->boolean('show_warehouses', true),
                'show_prices'     => (\App\Support\BusinessReadAccess::current()?->values() ?? true) && $request->boolean('show_prices'),
                'show_count_col'  => $request->boolean('show_count_col'),
                'blind_mode'      => $request->boolean('blind_mode'),
                'show_signatures' => $request->boolean('show_signatures'),
                'orientation'     => $request->input('orientation') ?? 'portrait',
                'document_title' => $request->input('document_title', ''),
            ];
            // A stock-state filter or hidden SKU must not leak via the blind count's filter summary.
            if ($options['blind_mode'] || !$options['show_sku']) {
                $filterInfo = array_values(array_filter($filterInfo, fn ($label) =>
                    !str_starts_with($label, 'Kiadható készlet állapota:') && !str_starts_with($label, 'Termék:')));
            }
            $partial = collect($listing->filters)->only(['search','product_id','category_id','warehouse_id','stock_status'])->filter()->isNotEmpty();
            return compact('products', 'filterInfo', 'options', 'partial') + ['exportedAt'=>\App\Support\BusinessTime::local(now())];
        });
        $pdf = Pdf::loadView('pdf.inventory', $data)->setPaper('a4', $data['options']['orientation']);

        if ($request->boolean('preview')) {
            return $pdf->stream('leltariv_elonezet.pdf');
        }

        return $pdf->download('leltariv_' . $data['exportedAt']->format('Y-m-d') . '.pdf');
    }

    public function movementsPdf(Request $request)
    {
        $request->validate(['orientation' => ['nullable', 'in:portrait,landscape'], 'document_title'=>'nullable|string|max:120', 'preview'=>'nullable|boolean']
            + array_fill_keys(['show_warehouse','show_reference','show_partner','show_user','show_summary','show_signatures'], 'sometimes|boolean'));
        $data = InventoryReadSnapshot::run(function () use ($request) {
            $listing = new \App\Queries\MovementListing($request);
            $movements = $listing->query()->get();
            $options = [
                'type_filter'     => $listing->filters['type'] ?? 'all',
                'show_warehouse'  => $request->boolean('show_warehouse', true),
                'show_reference'  => $request->boolean('show_reference', true),
                'show_partner'    => $request->boolean('show_partner', true),
                'show_user'       => $request->boolean('show_user', true),
                'show_summary'    => $request->boolean('show_summary', true),
                'show_signatures' => $request->boolean('show_signatures', true),
                'orientation'     => $request->input('orientation') ?? 'portrait',
                'document_title' => $request->input('document_title', ''),
            ];
            $filters = $listing->labels();
            // Search may include names or free text even when those columns are hidden.
            $hiddenLabels = array_keys(array_filter([
                'warehouse_id' => !$options['show_warehouse'],
                'user_id' => !$options['show_user'],
                'partner_id' => !$options['show_partner'],
                'search' => !($options['show_reference'] && $options['show_partner'] && $options['show_user'] && $options['show_warehouse']),
            ]));
            $filterInfo = array_values(Arr::except($filters, $hiddenLabels));
            if (count($filterInfo) < count($filters)) {
                $filterInfo[] = 'Egyes szűrőértékek elrejtve a megjelenítési beállítások szerint.';
            }

            return compact('movements', 'options', 'filterInfo') + ['exportedAt'=>\App\Support\BusinessTime::local(now())];
        });
        $pdf = Pdf::loadView('pdf.movements', $data)->setPaper('a4', $data['options']['orientation']);

        if ($request->boolean('preview')) {
            return $pdf->stream('mozgasnaplo_elonezet.pdf');
        }

        return $pdf->download('keszletmozgasok_' . $data['exportedAt']->format('Y-m-d') . '.pdf');
    }

    // 3. RAKTÁRKÖZI SZÁLLÍTÓLEVÉL (EGYEDI BIZONYLAT) PDF
    public function transferPdf(Request $request, InventoryTransfer $transfer)
    {
        Gate::authorize('view', $transfer);
        $data = InventoryReadSnapshot::run(fn () => ['transfer'=>$transfer->fresh(['product.category', 'fromWarehouse', 'toWarehouse']), 'exportedAt'=>\App\Support\BusinessTime::local(now())]);

        $pdf = Pdf::loadView('pdf.transfer', $data)
                  ->setPaper('a4', 'portrait');

        if ($request->boolean('preview')) {
            return $pdf->stream('szallitolevel_' . $transfer->getKey() . '.pdf');
        }

        return $pdf->download('szallitolevel_' . $transfer->getKey() . '.pdf');
    }
}
