<?php

namespace App\Http\Controllers;

use App\Models\{ManualReceiptBatch, Shipment, ShipmentReceiptItem, ShipmentStop, TransferIntent};
use App\Queries\{CategoryAnalytics, CategoryStatisticsListing, ReturnQualityListing, StockListing};
use App\Services\{ManualReceiptPutawayService, ShipmentPlanReader, ShipmentReceivingReader, ShipmentReceiptPutawayReader, WarehouseTransferTaskService};
use App\Support\{InventoryReadSnapshot, PdfDocument, ReportPdfOptions};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Read-only reports; authorization and calculations are shared with the corresponding workspace. */
class ReportPdfController extends Controller
{
    public function partnerStatistics(Request $request, PartnerAnalysisController $reader)
    {
        $data=InventoryReadSnapshot::run(function()use($request,$reader){
            $options=ReportPdfOptions::fromRequest($request,'partner-statistics');
            return $reader->analysisData($request,false,(bool)$options['show_flow'])+['options'=>$options,'exportedAt'=>\App\Support\BusinessTime::local(now())];
        });
        return PdfDocument::response($request,'pdf.partner-statistics',$data,'partnerstatisztika.pdf');
    }
    public function productStatistics(Request $request, ProductAnalysisController $reader) { return $this->productAnalysis($request,$reader,false); }
    public function productAbc(Request $request, ProductAnalysisController $reader) { return $this->productAnalysis($request,$reader,true); }

    private function productAnalysis(Request $request, ProductAnalysisController $reader, bool $abc)
    {
        $data=InventoryReadSnapshot::run(function()use($request,$reader,$abc){
            $options=ReportPdfOptions::fromRequest($request,$abc?'product-abc':'product-statistics');
            $data=$reader->analysisData($request,$abc,false,(bool)$options['show_flow']);
            return $data+['options'=>$options,'exportedAt'=>\App\Support\BusinessTime::local(now())];
        });
        return PdfDocument::response($request,'pdf.product-analysis',$data,$abc?'abc-elemzes.pdf':'termekstatisztika.pdf');
    }

    public function stockStatistics(Request $request, StockAnalysisController $reader)
    {
        $data = InventoryReadSnapshot::run(function () use ($request, $reader) {
            $data=$reader->statisticsData($request);
            $options=ReportPdfOptions::fromRequest($request,'stock-statistics');
            $rows=$options['show_details'] ? $data['scope']->rows()->join('products as report_products','report_products.product_id','=','stock_balances.product_id')
                ->join('warehouses as report_warehouses','report_warehouses.warehouse_id','=','stock_balances.warehouse_id')
                ->addSelect('report_products.product_name','report_products.sku','report_warehouses.warehouse_name')
                ->orderBy('report_warehouses.warehouse_name')->orderBy('report_products.product_name')->orderBy('stock_balances.id')->get() : collect();
            return $data+compact('options','rows')+['exportedAt'=>\App\Support\BusinessTime::local(now())];
        });
        return PdfDocument::response($request,'pdf.stock-statistics',$data,'keszletstatisztika.pdf');
    }

    public function stockShortages(Request $request)
    {
        $data=InventoryReadSnapshot::run(function () use ($request) {
            $scope=new \App\Support\StockAnalysisScope($request,$request->user());
            $listing=new \App\Queries\StockShortages($scope);
            $options=ReportPdfOptions::fromRequest($request,'stock-shortages');
            return ['scope'=>$scope,'filters'=>$listing->filters,'summary'=>$listing->summary(),
                'rows'=>$options['show_details'] ? $listing->query()->get() : collect(),'options'=>$options,'exportedAt'=>\App\Support\BusinessTime::local(now())];
        });
        return PdfDocument::response($request,'pdf.stock-shortages',$data,'keszlethianyok.pdf');
    }

    public function replenishment(Request $request, \App\Models\Stock $stock, StockAnalysisController $reader)
    {
        $data=InventoryReadSnapshot::run(function () use ($request,$stock,$reader) {
            return $reader->replenishmentData($request,$stock)+['options'=>ReportPdfOptions::fromRequest($request,'replenishment'),'exportedAt'=>\App\Support\BusinessTime::local(now())];
        });
        return PdfDocument::response($request,'pdf.replenishment',$data,'utanpotlasi-javaslatok.pdf');
    }

    public function intents(Request $request, TransferIntentPageController $reader, \App\Policies\TransferIntentPolicy $policy)
    {
        $options = ReportPdfOptions::fromRequest($request, 'intents');
        $data = InventoryReadSnapshot::run(function () use ($request, $policy, $reader, $options) {
            $data = $reader->reportRows($request, $policy);
            $id = $data['filters']['warehouse_id'] ?? null;
            // Only name a warehouse that occurs in the authorized result, never resolve arbitrary identifiers.
            $warehouseName = $id ? $data['intents']->flatMap(fn ($intent)=>[$intent->fromWarehouse, $intent->toWarehouse])->firstWhere('warehouse_id',(int)$id)?->warehouse_name : 'Összes jogosult raktár';
            return $data + ['warehouseName'=>$warehouseName ?? 'A szűrt jogosult találatok között nem szereplő raktár', 'options'=>$options, 'exportedAt'=>\App\Support\BusinessTime::local(now())];
        });
        return PdfDocument::response($request, 'pdf.intents', $data, 'atmozgatasi-igenykimutatas.pdf');
    }

    public function stock(Request $request)
    {
        $options = ReportPdfOptions::fromRequest($request, 'stock');
        $data = InventoryReadSnapshot::run(function () use ($request, $options) {
            $listing = new StockListing($request);
            return ['stocks' => $listing->query()->get(), 'filterInfo' => $listing->labels(), 'options' => $options, 'exportedAt' =>\App\Support\BusinessTime::local(now())];
        });
        return PdfDocument::response($request, 'pdf.stock', $data, 'keszletkimutatas.pdf');
    }

    public function category(Request $request)
    {
        $data = InventoryReadSnapshot::run(function () use ($request) {
            $listing = new CategoryStatisticsListing($request);
            $options = ReportPdfOptions::fromRequest($request, 'category');
            $data = $listing->data($request->user());
            $f = $listing->filters;
            $scopeMode = $listing->readScope?->mode ?? 'network';
            return $data + ['options' => $options, 'filters' => $f, 'analytics' => CategoryAnalytics::data($data['categories'], $f['category_id'], $f['warehouse_id']),
                'scopeMode'=>$scopeMode, 'warehouseName' => $f['warehouse_id'] ? \App\Models\Warehouse::findOrFail($f['warehouse_id'])->warehouse_name : 'Összes raktár', 'exportedAt' =>\App\Support\BusinessTime::local(now())];
        });
        return PdfDocument::response($request, 'pdf.category-statistics', $data, 'kategoriastatisztika.pdf');
    }

    public function quality(Request $request)
    {
        $options = ReportPdfOptions::fromRequest($request, 'quality');
        $data = InventoryReadSnapshot::run(function () use ($request, $options) {
            $listing = new ReturnQualityListing($request);
            return ['returns' => $listing->query()->with('qualityActions')->get(), 'filterInfo' => [...$listing->labels(), 'Állapot: '.ReturnQualityListing::STATUSES[$listing->filters['status']]], 'options' => $options, 'exportedAt' =>\App\Support\BusinessTime::local(now())];
        });
        return PdfDocument::response($request, 'pdf.quality', $data, 'minositesi-kimutatas.pdf');
    }

    public function picking(Request $request, TransferIntent $transferIntent, WarehouseTransferTaskService $reader)
    {
        $options = ReportPdfOptions::fromRequest($request, 'worksheet');
        $data = InventoryReadSnapshot::run(function () use ($request, $transferIntent, $reader, $options) {
            $snapshot = $reader->status($request->user(), $transferIntent, WarehouseTransferTaskController::selectedTaskId($request));
            abort_if($snapshot['task'] === null, 404);
            $intent = $transferIntent->fresh(['product', 'fromWarehouse', 'toWarehouse']);
            return compact('snapshot', 'intent', 'options') + ['exportedAt' =>\App\Support\BusinessTime::local(now())];
        });
        return PdfDocument::response($request, 'pdf.picking', $data, 'kitarolasi-munkalap-'.$transferIntent->id.'.pdf');
    }

    public function receiving(Request $request, Shipment $shipment, ShipmentStop $stop, ShipmentReceivingReader $reader)
    {
        $options = ReportPdfOptions::fromRequest($request, 'worksheet');
        $data = InventoryReadSnapshot::run(fn () => ['snapshot' => $reader->show($request->user(), $shipment, $stop, false), 'options' => $options, 'exportedAt' =>\App\Support\BusinessTime::local(now())]);
        return PdfDocument::response($request, 'pdf.receiving', $data, 'atveteli-munkalap-'.$shipment->id.'-'.$stop->id.'.pdf');
    }

    public function putaway(Request $request, ShipmentReceiptItem $item, ShipmentReceiptPutawayReader $reader)
    {
        $options = ReportPdfOptions::fromRequest($request, 'worksheet');
        $data = InventoryReadSnapshot::run(function () use ($request, $item, $reader, $options) {
            $detail = $reader->show($request->user(), $item); // includes current warehouse-role and stop authorization
            $placed = $item->putaways()->orderBy('id')->get(['location_code', 'location_name', 'quantity', 'placed_at']);
            return ['item' => $detail['item'], 'reference' => $detail['shipment']['shipment_number'].' · Átvétel #'.$detail['item']['receipt_id'],
                'placed' => $placed, 'options' => $options, 'exportedAt' =>\App\Support\BusinessTime::local(now())];
        });
        return PdfDocument::response($request, 'pdf.putaway', $data, 'betarolasi-munkalap-'.$item->id.'.pdf');
    }

    public function manualPutaway(Request $request, ManualReceiptBatch $batch, ManualReceiptPutawayService $service)
    {
        $options = ReportPdfOptions::fromRequest($request, 'worksheet');
        $data = InventoryReadSnapshot::run(function () use ($request, $batch, $service, $options) {
            $batch = $batch->fresh(['product', 'warehouse']);
            $service->authorize($request->user(), $batch);
            return ['item' => $batch->state() + ['product_name' => $batch->product->product_name, 'sku' => $batch->product->sku, 'warehouse_name' => $batch->warehouse->warehouse_name, 'note' => null],
                'reference' => 'Kézi bevételezés · MOZ-'.str_pad((string) $batch->movement_id, 6, '0', STR_PAD_LEFT),
                'placed' => $batch->putaways()->orderBy('id')->get(['location_code', 'location_name', 'quantity', 'placed_at']), 'options' => $options, 'exportedAt' =>\App\Support\BusinessTime::local(now())];
        });
        return PdfDocument::response($request, 'pdf.putaway', $data, 'kezi-betarolasi-munkalap-'.$batch->id.'.pdf');
    }

    public function manifest(Request $request, Shipment $shipment, ShipmentPlanReader $reader)
    {
        $options = ReportPdfOptions::fromRequest($request, 'manifest');
        $data = InventoryReadSnapshot::run(function () use ($shipment, $reader, $options) {
            $shipment = $shipment->fresh(['origin', 'vehicle', 'dispatch', 'transitItems.product']);
            Gate::authorize('viewPlan', $shipment); // recipients get their own stop worksheet, never the entire route
            abort_unless($shipment->isTransferIntentPlan(), 404);
            $plan = $reader->detail($shipment);
            // After dispatch use recorded identifiers, names, route and quantities rather than mutable master data.
            if ($shipment->dispatch) {
                $recorded = $shipment->dispatch->snapshot;
                $plan['stops'] = collect($recorded['stops'] ?? [])->sortBy('position')->values()->all();
                $plan['assignments'] = collect($recorded['intents'] ?? [])->map(fn ($row) => [
                    'shipment_stop_id'=>$row['shipment_stop_id'], 'intent'=>['id'=>$row['transfer_intent_id'], 'reference'=>$row['reference'],
                        'product_name'=>$row['product_name'] ?? 'Termék #'.$row['product_id'], 'sku'=>$row['sku'] ?? '—', 'quantity'=>$row['quantity']],
                ])->all();
            }
            $readiness = app(\App\Services\ShipmentPlanReadiness::class)->assess($shipment, $shipment->intentAssignments()->active()->with('intent')->get());
            $cargo = $shipment->status === 'draft' ? app(\App\Services\ShipmentCargoPreparation::class)->details($shipment, $shipment->intentAssignments()->active()->with('intent')->get()) : [];
            return compact('shipment', 'plan', 'readiness', 'cargo', 'options') + ['exportedAt' =>\App\Support\BusinessTime::local(now())];
        });
        return PdfDocument::response($request, 'pdf.manifest', $data, 'szallitmanyjegyzek-'.$shipment->id.'.pdf');
    }
}
