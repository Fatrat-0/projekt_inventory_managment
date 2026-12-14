<?php

namespace App\Queries;

use App\Models\TransferIntent;
use App\Support\{ListingSort, StockAnalysisScope};
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Local stock rows and global product thresholds deliberately have separate result sets. */
class StockShortages
{
    public const SORTS = ['product_name'=>'Termék','sku'=>'Cikkszám','warehouse_name'=>'Raktár','available'=>'Kitárolható készlet','minimum'=>'Minimum','shortage'=>'Hiány','incoming'=>'Úton lévő utánpótlás'];
    public const STATES = ['low'=>'Minimum alatt','out'=>'Kifogyott fizikai készlet','unavailable'=>'Van áru, nem kitárolható','unknown'=>'Nem állapítható meg','replenish'=>'További utánpótlásra szorul','all'=>'Minden készletállapot'];
    public array $filters;

    /** Same human-readable state in the screen and PDF; no additional stock arithmetic. */
    public static function stateLabel(object $row): string
    {
        if ($row->available===null) return 'Nem állapítható meg';
        if ($row->minimum!==null && $row->available<$row->minimum) return $row->physical==0 ? 'Kifogyott · minimum alatt' : 'Minimum alatt';
        if ($row->physical==0) return 'Kifogyott fizikai készlet';
        if ($row->available==0) return 'Van áru, nem kitárolható';
        return $row->minimum===null ? 'Nincs minimum' : 'Minimumot eléri';
    }

    public function __construct(public StockAnalysisScope $scope)
    {
        $data=$scope->request->validate(['mode'=>'nullable|in:local,global','status'=>['nullable',Rule::in(array_keys(self::STATES))],
            'search'=>'nullable|string|max:200','per_page'=>'nullable|integer|in:10,25,50,100','page'=>'nullable|integer|min:1|max:2147483647',...ListingSort::rules(self::SORTS)],
            ['mode.*'=>'Válassz helyi vagy globális nézetet.','status.*'=>'Válassz érvényes készletállapotot.','search.*'=>'A keresés legfeljebb 200 karakter lehet.','per_page.*'=>'Válassz 10, 25, 50 vagy 100 sort oldalanként.','page.*'=>'Adj meg érvényes oldalszámot.',...ListingSort::messages()]);
        $this->filters=ListingSort::normalize($scope->filters+['mode'=>$data['mode'] ?? ($scope->network() ? 'global' : 'local'),'status'=>$data['status'] ?? 'low',
            'search'=>trim($data['search'] ?? ''),'per_page'=>(int)($data['per_page'] ?? 25)]+array_intersect_key($data,array_flip(['sort_by','sort_dir','then_by','then_dir'])),self::SORTS,'shortage');
        abort_if($scope->network() && $this->filters['mode']!=='global',403,'A hálózati összesítés nem tartalmaz raktári készletsorokat.');
        abort_if($this->filters['mode']==='global' && !$scope->read->network(),403,'A teljes hálózat termékminimumaihoz vezetői jogosultság szükséges.');
        if ($this->filters['mode']==='global' && $this->filters['status']==='replenish') throw \Illuminate\Validation\ValidationException::withMessages(['status'=>'Az utánpótlási nézet raktári készletsorokra vonatkozik.']);
        if ($this->filters['mode']==='global' && $scope->filters['warehouse_id'] !== null) throw \Illuminate\Validation\ValidationException::withMessages(['warehouse_id'=>'A globális termékminimum minden raktárra vonatkozik. Töröld a raktárszűrőt.']);
    }

    public function base(?string $mode=null): Builder
    {
        $mode ??= $this->filters['mode']; $f=$this->filters;
        if ($mode==='global') {
            abort_unless($this->scope->read->network(),403);
            $products=InventoryMetrics::products(\App\Models\Product::query()->when($this->scope->categoryIds !== null,fn($q)=>$q->whereIntegerInRaw('category_id',$this->scope->categoryIds)))->toBase();
            $query=DB::query()->fromSub($products,'p')->leftJoin('categories as c','c.category_id','=','p.category_id')
                ->select('p.product_id as id','p.product_id','p.product_name','p.sku','c.category_name','p.category_id')
                ->selectRaw("NULL AS warehouse_id, 'Minden raktár' AS warehouse_name, p.total_stock AS physical, p.total_available AS available, p.minimum_quantity AS minimum, NULL AS incoming, NULL AS planned, NULL AS intent_count")
                ->selectRaw("CASE WHEN p.min_stock_override IS NOT NULL THEN 'Termék saját minimuma' WHEN p.minimum_quantity IS NOT NULL THEN 'Közvetlen kategória alapminimuma' ELSE 'Nincs beállítva' END AS minimum_source");
        } else {
            $incoming=$this->scope->transit()->select('product_id','to_warehouse_id')->selectRaw('SUM(quantity) AS quantity')->groupBy('product_id','to_warehouse_id');
            $planned=TransferIntent::query()->whereIn('status',['pending_approval','approved'])->whereDoesntHave('transitItem')
                ->select('product_id','to_warehouse_id')->selectRaw('SUM(quantity) AS quantity, COUNT(*) AS intent_count')->groupBy('product_id','to_warehouse_id');
            $receiptSql=implode(',',array_map('intval',$this->scope->receiptWarehouseIds())) ?: '0';
            $query=DB::query()->fromSub($this->scope->rows()->when($this->scope->network(),fn($q)=>$q->whereIntegerInRaw('stock_balances.warehouse_id',$this->scope->read->warehouseIds())),'b')->join('products as p','p.product_id','=','b.product_id')
                ->join('warehouses as w','w.warehouse_id','=','b.warehouse_id')->leftJoin('categories as c','c.category_id','=','p.category_id')
                ->leftJoinSub($incoming,'t',fn($j)=>$j->on('t.product_id','=','b.product_id')->on('t.to_warehouse_id','=','b.warehouse_id'))
                ->leftJoinSub($planned,'planned',fn($j)=>$j->on('planned.product_id','=','b.product_id')->on('planned.to_warehouse_id','=','b.warehouse_id'))
                ->select('b.id','b.product_id','b.warehouse_id','p.product_name','p.sku','p.category_id','c.category_name','w.warehouse_name','b.quantity as physical','b.pickable_quantity as available','b.min_quantity as minimum')
                ->selectRaw("'Helyi készletsor minimuma' AS minimum_source")
                ->selectRaw("CASE WHEN b.warehouse_id IN ({$receiptSql}) THEN COALESCE(t.quantity,0) ELSE NULL END AS incoming")
                ->selectRaw("CASE WHEN b.warehouse_id IN ({$receiptSql}) THEN COALESCE(planned.quantity,0) ELSE NULL END AS planned")
                ->selectRaw("CASE WHEN b.warehouse_id IN ({$receiptSql}) THEN COALESCE(planned.intent_count,0) ELSE NULL END AS intent_count");
        }
        if ($f['product_id'] !== null) $query->where('p.product_id',$f['product_id']);
        foreach (preg_split('/\s+/u',$f['search'],-1,PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(function($q)use($word,$mode){
                foreach(['p.product_name','p.sku','c.category_name',...($mode==='local'?['w.warehouse_name']:[])] as $column) \App\Support\ListingText::contains($q,$column,$word,'or');
            });
        }
        return DB::query()->fromSub($query,'shortages')->select('shortages.*')
            ->selectRaw('CASE WHEN available IS NULL OR minimum IS NULL THEN NULL WHEN minimum > available THEN minimum - available ELSE 0 END AS shortage');
    }

    public function query(bool $ordered=true): Builder
    {
        $query=$this->base();
        match($this->filters['status']) {
            'replenish'=>$query->whereRaw('available + incoming < minimum'),
            'low'=>$query->whereColumn('available','<','minimum'),
            'out'=>$query->where('physical',0)->whereNotNull('available'),
            'unavailable'=>$query->where('physical','>',0)->where('available',0),
            'unknown'=>$query->whereNull('available'), default=>null,
        };
        if ($ordered) {
            $query=DB::query()->fromSub($query,'ordered_shortages')->select('ordered_shortages.*');
            foreach(ListingSort::levels($this->filters,self::SORTS,'shortage') as $level) $query->orderByRaw($level['field'].' IS NULL')->orderBy($level['field'],$level['direction']);
            $query->orderBy('id');
        }
        return $query;
    }

    public function summary(): array
    {
        $counts=function($mode){ return DB::query()->fromSub($this->base($mode),'counted')->selectRaw('COALESCE(SUM(CASE WHEN available < minimum THEN 1 ELSE 0 END),0) AS low_count, COALESCE(SUM(CASE WHEN physical = 0 AND available IS NOT NULL THEN 1 ELSE 0 END),0) AS out_count, COALESCE(SUM(CASE WHEN available IS NULL THEN 1 ELSE 0 END),0) AS unknown_count')->first(); };
        return ['local'=>$this->scope->read->hasLocal() ? $counts('local') : null,'global'=>$this->scope->read->network() ? $counts('global') : null];
    }

    public function suggestions()
    {
        return $this->query(false)->select('product_id','product_name','sku')->distinct()->orderBy('product_name')->orderBy('product_id')->limit(9)->get()
            ->map(fn($p)=>['value'=>(string)$p->product_id,'name'=>$p->product_name,'detail'=>$p->sku]);
    }
}
