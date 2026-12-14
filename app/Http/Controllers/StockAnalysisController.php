<?php

namespace App\Http\Controllers;

use App\Models\{Stock, TransferIntent};
use App\Queries\{ReplenishmentSuggestions, StockAnalytics, StockShortages};
use App\Support\{InventoryReadSnapshot, ListingSuggestions, StockAnalysisScope};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class StockAnalysisController extends Controller
{
    public function statistics(Request $request)
    {
        return InventoryReadSnapshot::run(function()use($request){ $data=$this->statisticsData($request,true); return $data instanceof \Illuminate\Http\JsonResponse ? $data : response()->view('stock.statistics',$data)->header('Cache-Control','private, no-store'); });
    }

    /** Shared, read-only data for the screen and its report; caller owns the snapshot. */
    public function statisticsData(Request $request, bool $allowLookup = false): array|\Illuminate\Http\JsonResponse
    {
        $scope=new StockAnalysisScope($request,$request->user());
        $data=$request->validate(['metric'=>'nullable|in:physical,available,direct,stock_value','group'=>'nullable|in:category,warehouse','search'=>'nullable|string|max:200'],['metric.*'=>'Válassz érvényes készletmutatót.','group.*'=>'Válassz raktár vagy kategória szerinti csoportosítást.','search.*'=>'A keresés legfeljebb 200 karakter lehet.']);
        if ($allowLookup && $request->query('lookup')==='products') {
            $query=$scope->products();
            if ($scope->filters['warehouse_id'] !== null) $query->whereHas('stocks',fn($q)=>$q->where('warehouse_id',$scope->filters['warehouse_id']));
            foreach(preg_split('/\s+/u',trim($data['search'] ?? ''),-1,PREG_SPLIT_NO_EMPTY) as $word){
                $query->where(fn($q)=>\App\Support\ListingText::contains(\App\Support\ListingText::contains($q,'product_name',$word),'sku',$word,'or'));
            }
            return response()->json(['items'=>$query->orderBy('product_name')->orderBy('product_id')->limit(12)->get(['product_id','product_name','sku'])->map(fn($p)=>['value'=>(string)$p->getKey(),'label'=>$p->product_name.' · '.$p->sku])])->header('Cache-Control','private, no-store');
        }
        $filters=$scope->filters+['metric'=>$data['metric'] ?? 'available','group'=>$data['group'] ?? ($scope->network()?'category':'warehouse')];
        $analytics=(new StockAnalytics)->data($scope,$filters['metric']);
        $product=$filters['product_id'] === null ? null : $scope->products(false)->findOrFail($filters['product_id']);
        return compact('scope','filters','analytics','product');
    }

    public function shortages(Request $request)
    {
        return InventoryReadSnapshot::run(function()use($request){
            $scope=new StockAnalysisScope($request,$request->user()); $listing=new StockShortages($scope); $filters=$listing->filters;
            if(ListingSuggestions::requested($request)) return ListingSuggestions::response(ListingSuggestions::hasQuery($filters)?$listing->suggestions():collect(),fn($item)=>$item);
            $rows=$listing->query()->paginate($filters['per_page'])->withQueryString();
            if($rows->currentPage()>$rows->lastPage()) return redirect()->route('stock.shortages',$filters+['page'=>$rows->lastPage()]);
            $summary=$listing->summary();
            $context=Crypt::encryptString(json_encode($filters+['page'=>$rows->currentPage()],JSON_THROW_ON_ERROR));
            return response()->view('stock.shortages',compact('scope','filters','rows','summary','context'))->header('Cache-Control','private, no-store');
        });
    }

    public function replenishment(Request $request, Stock $stock)
    {
        return InventoryReadSnapshot::run(fn()=>response()->view('stock.replenishment',$this->replenishmentData($request,$stock))->header('Cache-Control','private, no-store'));
    }

    /** Same scoped alternatives and ongoing requests for the screen and its PDF. */
    public function replenishmentData(Request $request, Stock $stock): array
    {
        $scope=new StockAnalysisScope($request,$request->user());
        abort_unless(in_array((int)$stock->warehouse_id,$scope->warehouseIds,true) && $scope->canInspect((int)$stock->warehouse_id),403,'Az utánpótlás részletes áttekintéséhez a célraktárban átvételi vagy felügyelői jogosultság szükséges.');
        $balance=$scope->rows()->where('stock_balances.id',$stock->id)->first(); abort_unless($balance,404);
        $stock->load('product','warehouse');
        $proposal=ReplenishmentSuggestions::query()->where('needs.id',$stock->id)->first();
        $donors=ReplenishmentSuggestions::donors((int)$stock->product_id,(int)$stock->warehouse_id,$scope->warehouseIds)->get();
        $policy=app(\App\Policies\TransferIntentPolicy::class);
        $intents=$policy->visibleTo(TransferIntent::query(),$request->user())->where('product_id',$stock->product_id)->where('to_warehouse_id',$stock->warehouse_id)
            ->whereIn('status',['pending_approval','approved'])->where(fn($q)=>$q->whereDoesntHave('transitItem')->orWhereHas('transitItem',fn($t)=>$t->where('remaining_quantity','>',0))->orWhereHas('transitItem.receiptItems',fn($r)=>$r->where('pending_putaway_quantity','>',0)))->with('transitItem.receiptItems','stockReservations','pickingTasks')->orderByDesc('id')->get();
        $planned=$intents->filter(fn($i)=>!$i->transitItem)->sum('quantity');
        $incoming=\App\Queries\InventoryMetrics::transitRows($request->user())->where('product_id',$stock->product_id)->where('to_warehouse_id',$stock->warehouse_id)->sum('quantity');
        $currentShortage=$balance->pickable_quantity===null ? null : max(0,(int)$balance->min_quantity-(int)$balance->pickable_quantity);
        $requestIds=$policy->requestWarehouseIds($request->user());
        foreach($donors as $donor) {
            $donor->can_request=$scope->global() || in_array((string)$stock->warehouse_id,$requestIds,true) || in_array((string)$donor->warehouse_id,$requestIds,true);
            $donor->suggested_quantity=$balance->pickable_quantity === null ? null : ($proposal ? min((int)$proposal->shortage,(int)$donor->surplus) : 0);
            $donor->remaining_shortage=$donor->suggested_quantity === null ? null : max(0,(int)($proposal->shortage ?? 0)-$donor->suggested_quantity);
        }
        $back=route('stock.shortages');
        try {
            $saved=json_decode(Crypt::decryptString($scope->filters['context']),true,512,JSON_THROW_ON_ERROR);
            if(is_array($saved)) $back=route('stock.shortages',array_intersect_key($saved,array_flip(['mode','status','search','product_id','warehouse_id','category_id','sort_by','sort_dir','then_by','then_dir','per_page','page','context'])));
        }catch(\Throwable){}
        return compact('scope','stock','balance','proposal','donors','intents','planned','incoming','back','currentShortage');
    }
}
