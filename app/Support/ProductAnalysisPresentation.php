<?php

namespace App\Support;

use App\Queries\ProductAnalytics;
use Brick\Math\{BigDecimal, RoundingMode};
use Carbon\CarbonImmutable;

/** Read-only chart geometry and labels; classification and inventory arithmetic stay in their owners. */
final class ProductAnalysisPresentation
{
    /** Same positive-only Top N ordering on screen and paper; no reclassification. */
    public static function rank(\Illuminate\Support\Collection $items,string $metric): \Illuminate\Support\Collection
    {
        return $items->filter(fn($item)=>$item[$metric]!==null && BigDecimal::of($item[$metric])->isPositive())
            ->sort(fn($a,$b)=>BigDecimal::of($b[$metric])->compareTo($a[$metric]) ?: $a['id']<=>$b['id'])->take(10);
    }
    public static function columns(bool $abc, string $basis): array
    {
        return $abc
            ? ['identity'=>'Termék és cikkszám','category'=>'Kategória','quantity'=>$basis==='issue'?'Időszaki külső kiadás':'Fizikai készlet','price'=>'Egységár','value'=>'Elemzési érték','shares'=>'Értékarányok','class'=>'ABC-osztály']
            : ['identity'=>'Termék és cikkszám','category'=>'Kategória','quantity'=>'Fizikai készlet','available'=>'Kitárolható készlet','value'=>'Fizikai készletérték','external_in'=>'Időszaki külső bevételezés','external_out'=>'Időszaki külső kiadás','status'=>'Készlet és aktivitás','price'=>'Egységár'];
    }

    public static function abc(array $classification, string $a, string $b): array
    {
        if (!$classification['complete'] || !BigDecimal::of($classification['known_total'])->isPositive()) return ['points'=>[], 'bands'=>[], 'ticks'=>[], 'count'=>0, 'thresholds'=>[]];
        $items=array_values(array_filter($classification['items'], fn($i)=>in_array($i['class'],['A','B','C'],true)));
        $n=count($items); $bands=[]; $start=0; $keep=[0=>true,$n=>true];
        foreach (['A','B','C'] as $class) {
            $count=$classification['groups'][$class]['count'];
            if (!$count) continue;
            $end=$start+$count; $item=$items[$end-1];
            $percent=(string)BigDecimal::of($item['cumulative_value'])->multipliedBy(100)->dividedBy($classification['total'],6,RoundingMode::HALF_UP);
            $bands[]=['class'=>$class,'start'=>$start,'end'=>$end,'x'=>$start*100/$n,'width'=>$count*100/$n,'percent'=>$percent,'label'=>$item['cumulative']];
            $keep[$end]=true; $start=$end;
        }
        $step=max(1,(int)ceil($n/180));
        for($rank=1;$rank<=$n;$rank+=$step) $keep[$rank]=true;
        ksort($keep); $points=[];
        foreach(array_keys($keep) as $rank) {
            $item=$rank?$items[$rank-1]:null;
            $percent=$item?(string)BigDecimal::of($item['cumulative_value'])->multipliedBy(100)->dividedBy($classification['total'],6,RoundingMode::HALF_UP):'0';
            $points[]=['rank'=>$rank,'x'=>$rank*100/$n,'y'=>100-(float)$percent,'percent'=>$percent,'class'=>$item['class']??null,
                'label'=>$rank?($item['name'].' · '.$item['sku']):'Rangsor kezdete','detail'=>$rank.' termék · Kumulált: '.($item['cumulative']??'0%'),'value'=>$item?StockValue::format($item['cumulative_value']).' Ft':'0 Ft'];
        }
        $ticks=array_values(array_unique([0,(int)round($n/4),(int)round($n/2),(int)round($n*3/4),$n]));
        return ['points'=>$points,'bands'=>$bands,'ticks'=>$ticks,'count'=>$n,'thresholds'=>[['value'=>$a,'label'=>'A célküszöb'],['value'=>$b,'label'=>'B célküszöb']]];
    }

    public static function timeline(array $analytics, array $series=ProductAnalytics::FLOW_LABELS): array
    {
        $date=match($analytics['grain']) {'week'=>$analytics['from']->startOfWeek(),'month'=>$analytics['from']->startOfMonth(),default=>$analytics['from']};
        $rows=[];
        while($date->lt($analytics['until'])) {
            $key=$date->toDateString();
            $flows=$analytics['timeline'][$key]??array_fill_keys(array_keys($series),0);
            $end=match($analytics['grain']) {'week'=>$date->addWeek(),'month'=>$date->addMonth(),default=>$date->addDay()};
            $startLabel=$date->max($analytics['from'])->format('Y.m.d.');$endLabel=$end->min($analytics['until'])->subDay()->format('Y.m.d.');
            $rows[]=['date'=>$key,'label'=>$startLabel=== $endLabel?$startLabel:$startLabel.' – '.$endLabel,'flows'=>$flows];
            $date=$end;
        }
        return $rows;
    }
}
