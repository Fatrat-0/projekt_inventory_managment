<?php

namespace App\Http\Controllers;

use App\Models\Partner;
use App\Queries\PartnerAnalytics;
use App\Support\{InventoryReadSnapshot, ListingSort, ListingSuggestions, ListingText, PartnerListContext, ProductAnalysisPresentation, StockAnalysisScope};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class PartnerAnalysisController extends Controller
{
    public const SORTS=['name'=>'Partner neve','type'=>'Partnertípus','external_in'=>'Külső bevételezés','external_out'=>'Külső kiadás','return_in'=>'Bejövő visszáru','return_out'=>'Kimenő visszáru','movement_count'=>'Könyvelési sorok','product_count'=>'Termékfajták','latest'=>'Utolsó könyvelt mozgás'];

    public function __invoke(Request $request)
    {
        return InventoryReadSnapshot::run(function()use($request){$data=$this->analysisData($request,true);return $data instanceof \Illuminate\Http\JsonResponse?$data:response()->view('partners.statistics',$data)->header('Cache-Control','private, no-store');});
    }
    /** Shared read-only screen/report data. Caller owns the snapshot. */
    public function analysisData(Request $request,bool $allowLookup=false,bool $includeTimeline=true): array|\Illuminate\Http\JsonResponse
    {
            $scope=new StockAnalysisScope($request,$request->user());
            $data=$request->validate([
                'type'=>'nullable|in:customer,supplier,both','partner_id'=>'nullable|integer|exists:partners,id',
                ...\App\Support\ListingDates::rules($request),
                'search'=>'nullable|string|max:200','lookup'=>'nullable|in:partners','list_type'=>'nullable|in:customer,supplier,both','activity'=>'nullable|in:all,with,without',
                'per_page'=>'nullable|integer|in:10,25,50,100','page'=>'nullable|integer|min:1|max:2147483647',...ListingSort::rules(self::SORTS),
            ],[
                'type.*'=>'Válassz érvényes partnertípust.','partner_id.*'=>'Válassz létező partnert.','date_from.*'=>'Adj meg érvényes kezdőnapot.','date_to.*'=>'Adj meg a kezdőnapnál nem korábbi érvényes zárónapot.',
                'search.*'=>'Legfeljebb 200 karakterrel keress.','lookup.*'=>'Érvénytelen keresés.','list_type.*'=>'Válassz érvényes partnertípust.','activity.*'=>'Válassz érvényes forgalomszűrőt.','per_page.*'=>'Válassz érvényes lapméretet.','page.*'=>'Adj meg érvényes oldalszámot.',...ListingSort::messages(),
            ]);
            $lastDate=\App\Support\BusinessTime::date($data['date_to'] ?? \App\Support\BusinessTime::today());
            $firstDate=$data['date_from'] ?? CarbonImmutable::parse($lastDate, config('time.business_timezone'))->subDays(29)->toDateString();
            try {
                $range=\App\Support\BusinessTime::range($firstDate,$lastDate);
            } catch (\InvalidArgumentException $exception) {
                throw \Illuminate\Validation\ValidationException::withMessages(['date_from'=>$exception->getMessage()]);
            }
            $from=\App\Support\BusinessTime::local($range['start']);
            $until=\App\Support\BusinessTime::local($range['end']);
            if($from->gte($until)||$from->diffInDays($until)>3660)throw \Illuminate\Validation\ValidationException::withMessages(['date_from'=>'Legfeljebb tízéves, érvényes időszak választható.']);
            $filters=ListingSort::normalize($scope->filters+['type'=>$data['type']??null,'partner_id'=>isset($data['partner_id'])?(int)$data['partner_id']:null,'date_from'=>$from->toDateString(),'date_to'=>$until->subDay()->toDateString(),
                'search'=>trim($data['search']??''),'list_type'=>$data['list_type']??null,'activity'=>$data['activity']??'all','per_page'=>(int)($data['per_page']??25)]+array_intersect_key($data,array_flip(['sort_by','sort_dir','then_by','then_dir'])),self::SORTS,'external_out','desc');
            $filters['context']=PartnerListContext::token($filters['context']);
            if($allowLookup && ($data['lookup']??null)==='partners'){
                $query=PartnerAnalytics::partners(['type'=>$filters['type']]);
                foreach(preg_split('/\s+/u',$filters['search'],-1,PREG_SPLIT_NO_EMPTY) as $word)ListingText::contains($query,'name',$word);
                return response()->json(['items'=>$query->orderBy('name')->orderBy('id')->limit(12)->get(['id','name','type'])->map(fn($p)=>['value'=>(string)$p->id,'label'=>$p->name.' · #'.$p->id.' · '.PartnerAnalytics::TYPES[$p->type]])])->header('Cache-Control','private, no-store');
            }
            $analytics=(new PartnerAnalytics)->data($scope,$filters,$from,$until,$includeTimeline);$all=collect($analytics['items']);$detail=$all;
            if($filters['list_type'])$detail=$detail->where('type',$filters['list_type']);
            if($filters['activity']==='with')$detail=$detail->where('movement_count','>',0);
            if($filters['activity']==='without')$detail=$detail->where('movement_count',0);
            foreach(preg_split('/\s+/u',$filters['search'],-1,PREG_SPLIT_NO_EMPTY) as $word)$detail=$detail->filter(fn($i)=>str_contains(ListingText::normalized($i['name']),ListingText::normalized($word)));
            $detail=$detail->sort(function($x,$y)use($filters){foreach(ListingSort::levels($filters,self::SORTS,'external_out','desc') as $level){$key=$level['field'];$null=($x[$key]===null)<=>($y[$key]===null);if($null)return $null;$cmp=$x[$key]<=>$y[$key];if($cmp)return $level['direction']==='desc'?-$cmp:$cmp;}return $x['id']<=>$y['id'];})->values();
            if($allowLookup && ListingSuggestions::requested($request))return ListingSuggestions::response($detail->take(9),fn($i)=>['value'=>$i['name'],'name'=>$i['name'],'detail'=>PartnerAnalytics::TYPES[$i['type']]]);
            $page=min(max(1,$request->integer('page',1)),max(1,(int)ceil($detail->count()/$filters['per_page'])));
            $rows=new LengthAwarePaginator($detail->forPage($page,$filters['per_page'])->values(),$detail->count(),$filters['per_page'],$page,['path'=>$request->url(),'query'=>$request->except('page')]);
            $flowChart=$includeTimeline?ProductAnalysisPresentation::timeline($analytics,PartnerAnalytics::FLOWS):[];
            $selectedPartner=$filters['partner_id']?Partner::select('id','name','type')->find($filters['partner_id']):null;
            $selectedProduct=$scope->filters['product_id']?$scope->products(false)->find($scope->filters['product_id']):null;
            return compact('scope','filters','analytics','all','rows','flowChart','selectedPartner','selectedProduct')+['detailRows'=>$detail];
    }
}
