<?php

namespace App\Http\Controllers;

use App\Models\Warehouse;
use App\Services\WarehouseStockAvailability;
use App\Support\{BusinessReadAccess, InventoryReadSnapshot};
use Illuminate\Http\Request;

/** Purpose-limited cross-warehouse availability. Never exposes stock rows or placement/reservation details. */
final class TransferIntentAvailabilityController extends Controller
{
    public function __invoke(Request $request)
    {
        $read = BusinessReadAccess::current();
        abort_unless($read && ($read->admin() || $read->warehouseIds('request')), 403, 'Az igénylési elérhetőséghez helyi igénylési jogosultság szükséges.');
        $data = $request->validate([
            'product_id'=>'required|integer|exists:products,product_id',
            'request_warehouse_id'=>'required|integer|min:1',
            'warehouse_id'=>'prohibited', 'columns'=>'prohibited',
        ]);
        $read->assertWarehouse((int)$data['request_warehouse_id'], 'request');
        return InventoryReadSnapshot::run(function () use ($data) {
            $availability = WarehouseStockAvailability::listingRows()->where('balances.product_id', $data['product_id']);
            $rows = Warehouse::query()->leftJoinSub($availability, 'request_stock', 'request_stock.warehouse_id', '=', 'warehouses.warehouse_id')
                ->orderBy('warehouse_name')->orderBy('warehouses.warehouse_id')
                ->get(['warehouses.warehouse_id','warehouses.warehouse_name','request_stock.id as stock_present','request_stock.pickable_quantity']);
            return response()->json(['product_id'=>(int)$data['product_id'], 'items'=>$rows->map(fn ($row)=>[
                'warehouse_id'=>(string)$row->getKey(), 'warehouse_name'=>$row->warehouse_name,
                'requestable_quantity'=>$row->stock_present===null?0:($row->pickable_quantity===null?null:(int)$row->pickable_quantity),
            ]), 'notice'=>'Az elérhetőség tájékoztató adat, nem foglalás és nem garantált teljesítés.']);
        });
    }
}
