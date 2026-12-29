<?php
namespace App\Queries;

use App\Support\{StockAnalysisScope, StockValue};
use App\Models\InventoryTransfer;
use App\Policies\InventoryTransferPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Current product projection and booked period activity; never reconstructs past stock. */
class ProductAnalytics
{
    public const FLOW_LABELS=['external_in'=>'Külső bevételezés','external_out'=>'Külső kiadás','return_in'=>'Bejövő visszáru','return_out'=>'Kimenő visszáru','internal_in'=>'Belső átvétel','internal_out'=>'Belső feladás','scrap'=>'Selejtezés'];

    public function data(StockAnalysisScope $scope, CarbonImmutable $from, CarbonImmutable $until, bool $includeTimeline = true): array
    {
        $balancesQuery=InventoryMetrics::totals($scope->rows(),['product_id']);
        if($scope->values()) $balancesQuery->selectRaw(StockValue::sumSql('price','quantity').' AS stock_value');
        $balances=$balancesQuery->get()->keyBy('product_id');
        $products=$scope->products()->when($scope->filters['product_id']!==null,fn($q)=>$q->whereKey($scope->filters['product_id']))
            ->when($scope->filters['warehouse_id']!==null,fn($q)=>$q->whereHas('stocks',fn($s)=>$s->where('warehouse_id',$scope->filters['warehouse_id'])))
            ->with('category')->orderBy('product_id')->get();
        $ids=$products->modelKeys();
        $movements=DB::table('inventory_movements')->whereIn('warehouse_id',$scope->selectedWarehouseIds())->whereIn('product_id',$ids);
        $ever=(clone $movements)->select('product_id')->selectRaw('MAX(created_at) AS latest')->groupBy('product_id')->get()->keyBy('product_id');
        $flowSql=\App\Support\MovementFlow::sql();
        $period=(clone $movements)->where('created_at','>=',\App\Support\BusinessTime::utc($from))->where('created_at','<',\App\Support\BusinessTime::utc($until));
        $totals=(clone $period)->select('product_id')->selectRaw('COUNT(*) AS movement_count');
        foreach(self::FLOW_LABELS as $key=>$label) $totals->selectRaw("SUM(CASE WHEN ({$flowSql}) = ? THEN quantity ELSE 0 END) AS {$key}",[$key]);
        $totals=$totals->groupBy('product_id')->get()->keyBy('product_id');
        // Legacy transfers do not create inventory_movements. Their creation records a real dispatch.
        $visibleTransfers=($scope->network()?InventoryTransfer::query():app(InventoryTransferPolicy::class)->visibleTo(InventoryTransfer::query(),$scope->actor))->select('inventory_transfers.id');
        $legacy=DB::table('inventory_transfers')->whereIn('id',clone $visibleTransfers)->whereIn('product_id',$ids)->whereIn('from_warehouse_id',$scope->selectedWarehouseIds());
        $legacyEver=DB::table('inventory_transfers')->whereIn('id',clone $visibleTransfers)->whereIn('product_id',$ids)->where(fn($q)=>$q->whereIn('from_warehouse_id',$scope->selectedWarehouseIds())->orWhere(fn($q)=>$q->where('status','completed')->whereIn('to_warehouse_id',$scope->selectedWarehouseIds())))->select('product_id')->selectRaw('MAX(created_at) AS latest')->groupBy('product_id')->get()->keyBy('product_id');
        $legacyPeriod=(clone $legacy)->where('created_at','>=',\App\Support\BusinessTime::utc($from))->where('created_at','<',\App\Support\BusinessTime::utc($until))->select('product_id')->selectRaw('SUM(quantity) AS quantity, COUNT(*) AS movement_count')->groupBy('product_id')->get()->keyBy('product_id');
        $legacyReceipts=DB::table('inventory_transfers')->whereIn('id',clone $visibleTransfers)->whereIn('product_id',$ids)->where(fn($q)=>$q
            ->where(fn($q)=>$q->where('status','completed')->whereIn('to_warehouse_id',$scope->selectedWarehouseIds()))
            ->orWhere(fn($q)=>$q->where('status','cancelled')->whereIn('from_warehouse_id',$scope->selectedWarehouseIds())))
            ->where('updated_at','>=',\App\Support\BusinessTime::utc($from))->where('updated_at','<',\App\Support\BusinessTime::utc($until));
        $legacyReceived=(clone $legacyReceipts)->select('product_id')->selectRaw('SUM(quantity) AS quantity, COUNT(*) AS movement_count')->groupBy('product_id')->get()->keyBy('product_id');
        $global=$scope->global() && $scope->filters['warehouse_id']===null;
        $globalMinimum=$global ? InventoryMetrics::products($scope->products())->get()->keyBy('product_id') : collect();
        $localLow=$global ? collect() : $scope->rows()->whereColumn('pickable_quantity','<','min_quantity')->select('stock_balances.product_id')->distinct()->pluck('product_id')->flip();
        $items=[];
        foreach($products as $p){
            $b=$balances->get($p->getKey()); $flow=$totals->get($p->getKey()); $old=$legacyPeriod->get($p->getKey());
            $item=['id'=>$p->getKey(),'name'=>$p->product_name,'sku'=>$p->sku,'category'=>$p->category?->category_name ?? 'Kategória nélkül',
                ...($scope->values() ? ['price'=>(string)$p->price] : []),'physical'=>$b ? (int)$b->physical : 0,'available'=>$b ? ($b->available===null?null:(int)$b->available) : 0,
                ...($scope->values() ? ['value'=>$b ? (string)$b->stock_value : '0.00'] : []),'movement_count'=>(int)($flow?->movement_count ?? 0)+(int)($old?->movement_count ?? 0),
                'never_moved'=>!$ever->has($p->getKey()) && !$legacyEver->has($p->getKey()),'new'=>$p->created_at && $p->created_at->gte($from) && $p->created_at->lt($until),
                'low'=>$global ? (($m=$globalMinimum->get($p->getKey())) && $m->minimum_quantity!==null && $m->total_available!==null && $m->total_available<$m->minimum_quantity) : $localLow->has($p->getKey())];
            foreach(self::FLOW_LABELS as $key=>$label) $item[$key]=(int)($flow?->$key ?? 0);
            $item['internal_out']+=(int)($old?->quantity ?? 0);
            $item['internal_in']+=(int)($legacyReceived->get($p->getKey())?->quantity ?? 0);
            $item['movement_count']+=(int)($legacyReceived->get($p->getKey())?->movement_count ?? 0);
            if($scope->values()) $item['issue_value']=StockValue::amount($item['price'],$item['external_out']);
            $items[]=$item;
        }
        $days=$from->diffInDays($until); $grain=$days<=62?'day':($days<=366?'week':'month');
        $timeline=[];
        // Stream only the selected period, not a client-side dump. Budapest bucketing handles DST boundaries.
        if($includeTimeline) {
        foreach((clone $period)->select('created_at','quantity')->selectRaw($flowSql.' AS flow')->orderBy('id')->cursor() as $row){
            $date=\App\Support\BusinessTime::local(CarbonImmutable::parse($row->created_at,'UTC'));
            $bucket=match($grain){'week'=>$date->startOfWeek(),'month'=>$date->startOfMonth(),default=>$date->startOfDay()};
            $key=$bucket->toDateString(); $timeline[$key] ??= array_fill_keys(array_keys(self::FLOW_LABELS),0); $timeline[$key][$row->flow]+=(int)$row->quantity;
        }
        foreach((clone $legacy)->where('created_at','>=',\App\Support\BusinessTime::utc($from))->where('created_at','<',\App\Support\BusinessTime::utc($until))->select('created_at','quantity')->orderBy('id')->cursor() as $row){
            $date=\App\Support\BusinessTime::local(CarbonImmutable::parse($row->created_at,'UTC')); $bucket=match($grain){'week'=>$date->startOfWeek(),'month'=>$date->startOfMonth(),default=>$date->startOfDay()}; $key=$bucket->toDateString(); $timeline[$key] ??=array_fill_keys(array_keys(self::FLOW_LABELS),0); $timeline[$key]['internal_out']+=(int)$row->quantity;
        }
        foreach((clone $legacyReceipts)->select('updated_at','quantity')->orderBy('id')->cursor() as $row){
            $date=\App\Support\BusinessTime::local(CarbonImmutable::parse($row->updated_at,'UTC')); $bucket=match($grain){'week'=>$date->startOfWeek(),'month'=>$date->startOfMonth(),default=>$date->startOfDay()}; $key=$bucket->toDateString(); $timeline[$key] ??=array_fill_keys(array_keys(self::FLOW_LABELS),0); $timeline[$key]['internal_in']+=(int)$row->quantity;
        }
        }
        ksort($timeline);
        return ['items'=>$items,'timeline'=>$timeline,'grain'=>$grain,'globalMinimum'=>$global,'from'=>$from,'until'=>$until];
    }
}
