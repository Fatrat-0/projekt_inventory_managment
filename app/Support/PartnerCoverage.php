<?php
namespace App\Support;

use App\Queries\PartnerAnalytics;
use Brick\Math\BigDecimal;

final class PartnerCoverage
{
    public static function data(array $analytics): ?array
    {
        if($analytics['unassigned']===null)return null;
        $rows=[];
        foreach(PartnerAnalytics::FLOWS as $key=>$label){
            $linked=$analytics['summary'][$key]??null;$unassigned=$analytics['unassigned'][$key]??null;
            $total=$linked===null || $unassigned===null?null:(string)BigDecimal::of($linked)->plus($unassigned);
            $rows[$key]=['label'=>$label,'linked'=>$linked,'total'=>$total,'share'=>$total===null || BigDecimal::of($total)->isZero()?null:StatisticsPresentation::percentage($linked,$total)];
        }
        return $rows;
    }
}
