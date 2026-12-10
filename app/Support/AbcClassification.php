<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/** An ephemeral classification of a complete analytical scope, before detail filtering. */
final class AbcClassification
{
    public static function classify(array $items, string $a = '80', string $b = '95'): array
    {
        $a=BigDecimal::of($a); $b=BigDecimal::of($b);
        if ($a->isNegative() || $b->isGreaterThan(100) || !$a->isLessThan($b)) {
            throw ValidationException::withMessages(['thresholds'=>'A küszöbök 0 és 100 közé essenek, az A határ legyen kisebb a B határánál.']);
        }
        $total=BigDecimal::zero(); $unknown=false;
        foreach($items as $item){
            if($item['value']===null){$unknown=true;continue;}
            $value=BigDecimal::of($item['value']);
            if($value->isNegative()) throw ValidationException::withMessages(['value'=>'Az ABC-hozzájárulás nem lehet negatív.']);
            $total=$total->plus($value);
        }
        usort($items,fn($x,$y)=>($x['value']===null)<=>($y['value']===null) ?: ($x['value']===null?0:BigDecimal::of($y['value'])->compareTo($x['value'])) ?: $x['id']<=>$y['id']);
        $cumulative=BigDecimal::zero(); $groups=array_fill_keys(['A','B','C','zero','unknown'],null);
        foreach($groups as $key=>$_) $groups[$key]=['count'=>0,'value'=>'0.00'];
        $previous=null; $class=null;
        foreach($items as &$item){
            $value=$item['value']===null?null:BigDecimal::of($item['value']);
            if($value===null) $class='unknown';
            elseif($value->isZero()) $class='zero';
            elseif($unknown) $class='unknown';
            elseif($previous===null || !$value->isEqualTo($previous)) {
                // Compare exact cross-products, including ties on a threshold. No rounded ratio drives a class.
                $class=$cumulative->multipliedBy(100)->isLessThan($total->multipliedBy($a))?'A':($cumulative->multipliedBy(100)->isLessThan($total->multipliedBy($b))?'B':'C');
            }
            if($value!==null) $cumulative=$cumulative->plus($value);
            $item['class']=$class;
            $item['share']=$unknown || $total->isZero()?null:StatisticsPresentation::percentage($item['value'],(string)$total);
            $item['cumulative']=$unknown || $total->isZero()?null:StatisticsPresentation::percentage((string)$cumulative,(string)$total);
            $item['cumulative_value']=$unknown?null:(string)$cumulative;
            $groups[$class]['count']++;
            if($value!==null) $groups[$class]['value']=StockValue::add($groups[$class]['value'],(string)$value);
            $previous=$value;
        }
        unset($item);
        foreach($groups as &$group) $group['share']=$unknown || $total->isZero()?null:StatisticsPresentation::percentage($group['value'],(string)$total);
        return ['items'=>$items,'groups'=>$groups,'total'=>$unknown?null:(string)$total,'known_total'=>(string)$total,'complete'=>!$unknown];
    }
}
