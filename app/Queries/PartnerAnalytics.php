<?php

namespace App\Queries;

use App\Models\Partner;
use App\Support\{MovementFlow, StockAnalysisScope};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PartnerAnalytics
{
    public const FLOWS=['external_in'=>'Külső bevételezés','external_out'=>'Külső kiadás','return_in'=>'Bejövő visszáru','return_out'=>'Kimenő visszáru'];
    public const TYPES=['customer'=>'Csak vevő','supplier'=>'Csak beszállító','both'=>'Vevő és beszállító'];

    public static function partners(array $filters): Builder
    {
        return Partner::query()->when($filters['type']??null,fn($q,$type)=>$q->where('type',$type))
            ->when($filters['partner_id']??null,fn($q,$id)=>$q->whereKey($id));
    }

    public function data(StockAnalysisScope $scope, array $filters, CarbonImmutable $from, CarbonImmutable $until, bool $includeTimeline=true): array
    {
        $partners=self::partners($filters);
        $catalog=(clone $partners)->orderBy('id')->get(['id','name','type','archived_at']);
        $source=DB::table('inventory_movements as m')->whereIn('m.warehouse_id',$scope->selectedWarehouseIds())
            ->when($scope->categoryIds!==null,fn($q)=>$q->whereIn('m.product_id',DB::table('products')->whereIn('category_id',$scope->categoryIds)->select('product_id')))
            ->when($scope->filters['product_id']!==null,fn($q)=>$q->where('m.product_id',$scope->filters['product_id']))
            ->where('m.created_at','>=',\App\Support\BusinessTime::utc($from))->where('m.created_at','<',\App\Support\BusinessTime::utc($until))
            ->select('m.id','m.product_id','m.created_at','m.quantity')
            ->selectRaw(MovementFlow::sql('m').' AS flow')->selectRaw(MovementFlow::partnerSql('m').' AS partner_id');
        $base=DB::query()->fromSub($source,'booked')->whereIn('flow',array_keys(self::FLOWS));
        $linked=(clone $base)->whereIn('partner_id',(clone $partners)->select('id'));
        $aggregate=(clone $linked)->select('partner_id')->selectRaw('COUNT(*) AS movement_count, COUNT(DISTINCT product_id) AS product_count, MAX(created_at) AS latest');
        foreach(self::FLOWS as $key=>$label)$aggregate->selectRaw('SUM(CASE WHEN flow = ? THEN quantity ELSE 0 END) AS '.$key,[$key]);
        $aggregates=$aggregate->groupBy('partner_id')->get()->keyBy('partner_id');
        $items=[];$summary=['partners'=>$catalog->count(),'active'=>0]+array_fill_keys(array_keys(self::FLOWS),0);$types=array_fill_keys(array_keys(self::TYPES),0);
        foreach($catalog as $partner){
            $row=$aggregates->get($partner->id);$types[$partner->type]++;
            $item=['id'=>$partner->id,'name'=>$partner->name,'type'=>$partner->type,'archived'=>$partner->archived_at!==null,
                'movement_count'=>(int)($row?->movement_count??0),'product_count'=>(int)($row?->product_count??0),'latest'=>$row?->latest];
            foreach(self::FLOWS as $key=>$label){$item[$key]=(int)($row?->$key??0);$summary[$key]+=$item[$key];}
            if($item['movement_count']>0)$summary['active']++;
            $items[]=$item;
        }
        $unassigned=null;
        if(!$filters['type'] && !$filters['partner_id']){
            $unassignedQuery=(clone $base)->whereNull('partner_id')->selectRaw('COUNT(*) AS movement_count');
            foreach(self::FLOWS as $key=>$label)$unassignedQuery->selectRaw('COALESCE(SUM(CASE WHEN flow = ? THEN quantity ELSE 0 END),0) AS '.$key,[$key]);
            $unassigned=(array)$unassignedQuery->first();
        }
        $days=$from->diffInDays($until);$grain=$days<=62?'day':($days<=366?'week':'month');$timeline=[];
        if($includeTimeline) foreach((clone $linked)->orderBy('id')->select('created_at','quantity','flow')->cursor() as $row){
            $date=\App\Support\BusinessTime::local(CarbonImmutable::parse($row->created_at,'UTC'));
            $bucket=match($grain){'week'=>$date->startOfWeek(),'month'=>$date->startOfMonth(),default=>$date->startOfDay()};$key=$bucket->toDateString();
            $timeline[$key]??=array_fill_keys(array_keys(self::FLOWS),0);$timeline[$key][$row->flow]+=(int)$row->quantity;
        }
        ksort($timeline);
        return compact('items','summary','types','unassigned','timeline','grain','from','until');
    }
}
