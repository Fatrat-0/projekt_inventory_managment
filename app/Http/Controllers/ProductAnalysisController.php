<?php
namespace App\Http\Controllers;

use App\Queries\ProductAnalytics;
use App\Support\{AbcClassification, InventoryReadSnapshot, ListingSort, ListingSuggestions, StockAnalysisScope, ProductAnalysisPresentation};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class ProductAnalysisController extends Controller
{
    public const SORTS=['name'=>'Termék','sku'=>'Cikkszám','category'=>'Kategória','quantity'=>'Elemzett mennyiség','price'=>'Egységár','value'=>'Elemzési érték','class'=>'ABC-osztály'];
    public const STAT_SORTS=['name'=>'Termék','sku'=>'Cikkszám','category'=>'Kategória','quantity'=>'Fizikai készlet','available'=>'Kitárolható készlet','value'=>'Fizikai készletérték','external_in'=>'Időszaki külső bevételezés','external_out'=>'Időszaki külső kiadás','movement_count'=>'Könyvelt mozgások száma','price'=>'Egységár'];
    public function statistics(Request $request){return $this->render($request,false);}
    public function abc(Request $request){return $this->render($request,true);}
    private function render(Request $request,bool $abc)
    {
        return InventoryReadSnapshot::run(function()use($request,$abc){
            $data=$this->analysisData($request,$abc,true);
            return $data instanceof \Illuminate\Http\JsonResponse ? $data : response()->view($abc?'products.abc':'products.statistics',$data)->header('Cache-Control','private, no-store');
        });
    }

    /** Shared screen/report reader. Caller owns the consistent InventoryReadSnapshot. */
    public function analysisData(Request $request,bool $abc,bool $allowLookup=false,bool $includeTimeline=true): array|\Illuminate\Http\JsonResponse
    {
            $scope=new StockAnalysisScope($request,$request->user());
            abort_unless($scope->read->quantitativeAnalysis(),403,'Ehhez a mennyiségi elemzéshez helyi felügyelői jogosultság szükséges.');
            $sorts=$abc?self::SORTS:self::STAT_SORTS;
            if(!$scope->values()) {
                abort_if($abc || $request->filled('class') || $request->filled('a') || $request->filled('b'),403,'Az értékalapú ABC-elemzés vezetői jogosultságot igényel.');
                $sorts=array_diff_key($sorts,array_flip(['price','value','class']));
            }
            $defaultSort=$scope->values()?'value':'name';
            $data=$request->validate([...\App\Support\ListingDates::rules($request),
                'activity'=>'nullable|in:all,none','basis'=>'nullable|in:stock,issue','a'=>'nullable|numeric|min:0|max:100|decimal:0,2','b'=>'nullable|numeric|min:0|max:100|decimal:0,2',
                'search'=>'nullable|string|max:200','class'=>'nullable|in:A,B,C,zero,unknown','per_page'=>'nullable|integer|in:10,25,50,100','page'=>'nullable|integer|min:1|max:2147483647',...ListingSort::rules($sorts)],
                ['date_from.*'=>'Adj meg érvényes kezdőnapot.','date_to.*'=>'A zárónap nem előzheti meg a kezdőnapot.','activity.*'=>'Válassz érvényes aktivitásszűrőt.','basis.*'=>'Válassz érvényes elemzési alapot.','a.*'=>'Az A határ 0 és 100 közötti, legfeljebb két tizedesjegyű szám legyen.','b.*'=>'A B határ 0 és 100 közötti, legfeljebb két tizedesjegyű szám legyen.','search.*'=>'Legfeljebb 200 karakterrel keress.','class.*'=>'Válassz érvényes ABC-osztályt.','per_page.*'=>'Válassz érvényes lapméretet.','page.*'=>'Adj meg érvényes oldalszámot.',...ListingSort::messages()]);
            $lastDate=\App\Support\BusinessTime::date($data['date_to'] ?? \App\Support\BusinessTime::today());
            $firstDate=$data['date_from'] ?? CarbonImmutable::parse($lastDate, config('time.business_timezone'))->subDays(29)->toDateString();
            try {
                $range=\App\Support\BusinessTime::range($firstDate,$lastDate);
            } catch (\InvalidArgumentException $exception) {
                throw \Illuminate\Validation\ValidationException::withMessages(['date_from'=>$exception->getMessage()]);
            }
            $from=\App\Support\BusinessTime::local($range['start']);
            $to=\App\Support\BusinessTime::local($range['end']);
            if($from->gte($to)||$from->diffInDays($to)>3660) throw \Illuminate\Validation\ValidationException::withMessages(['date_from'=>'Legfeljebb tízéves, érvényes időszak választható.']);
            $filters=ListingSort::normalize($scope->filters+['date_from'=>$from->toDateString(),'date_to'=>$to->subDay()->toDateString(),'basis'=>$abc?($data['basis'] ?? 'stock'):'stock','a'=>(string)($data['a'] ?? '80'),'b'=>(string)($data['b'] ?? '95'),'search'=>trim($data['search'] ?? ''),'activity'=>$data['activity'] ?? 'all','class'=>$abc?($data['class'] ?? null):null,'per_page'=>(int)($data['per_page'] ?? 25)]+array_intersect_key($data,array_flip(['sort_by','sort_dir','then_by','then_dir'])),$sorts,$defaultSort);
            if(!$scope->values()) unset($filters['a'],$filters['b']);
            $columns=ProductAnalysisPresentation::columns($abc,$filters['basis']);
            $sorts['quantity']=$columns['quantity'];if($scope->values()) $sorts['value']=$columns['value']; else $columns=array_diff_key($columns,array_flip(['price','value','shares','class']));
            $analytics=(new ProductAnalytics)->data($scope,$from,$to,$includeTimeline);
            $items=array_map(function($item)use($filters,$scope){$item['quantity']=$filters['basis']==='stock'?$item['physical']:$item['external_out'];if($scope->values()) $item['value']=$filters['basis']==='stock'?$item['value']:$item['issue_value'];return $item;},$analytics['items']);
            $classification=$scope->values()?AbcClassification::classify($items,$filters['a'],$filters['b']):['items'=>$items];
            $all=collect($classification['items']); $detail=$all; if($filters['activity']==='none') $detail=$detail->where('movement_count',0);
            foreach(preg_split('/\s+/u',$filters['search'],-1,PREG_SPLIT_NO_EMPTY) as $word) $detail=$detail->filter(fn($i)=>str_contains(\App\Support\ListingText::normalized($i['name'].' '.$i['sku'].' '.$i['category']),\App\Support\ListingText::normalized($word)));
            if($filters['class']) $detail=$detail->where('class',$filters['class']);
            $detail=$detail->sort(function($x,$y)use($filters,$sorts,$defaultSort){foreach(ListingSort::levels($filters,$sorts,$defaultSort) as $level){$key=$level['field'];$cmp=($x[$key]===null)<=>($y[$key]===null);if($cmp)return $cmp;$cmp=in_array($key,['value','price'],true)?\Brick\Math\BigDecimal::of($x[$key] ?? 0)->compareTo($y[$key] ?? 0):($x[$key]<=>$y[$key]);if($cmp)return $level['direction']==='desc'?-$cmp:$cmp;}return $x['id']<=>$y['id'];})->values();
            if($allowLookup && ListingSuggestions::requested($request))return ListingSuggestions::response($detail->take(9),fn($i)=>['value'=>$i['name'],'name'=>$i['name'],'detail'=>$i['sku']]);
            $page=min(max(1,$request->integer('page',1)),max(1,(int)ceil($detail->count()/$filters['per_page'])));
            $rows=new LengthAwarePaginator($detail->forPage($page,$filters['per_page'])->values(),$detail->count(),$filters['per_page'],$page,['path'=>$request->url(),'query'=>$request->except('page')]);
            $abcChart=$scope->values()?ProductAnalysisPresentation::abc($classification,$filters['a'],$filters['b']):[];
            $flowChart=$includeTimeline?ProductAnalysisPresentation::timeline($analytics):[];
            $selectedProduct=$scope->filters['product_id']===null?null:$scope->products(false)->find($scope->filters['product_id']);
            return compact('scope','filters','analytics','classification','all','rows','selectedProduct','abc','sorts','columns','abcChart','flowChart')+['detailRows'=>$detail];
    }
}
