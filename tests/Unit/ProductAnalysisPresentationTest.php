<?php

namespace Tests\Unit;

use App\Support\{AbcClassification, ProductAnalysisPresentation};
use App\Queries\ProductAnalytics;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class ProductAnalysisPresentationTest extends TestCase
{
    private function classification(array $values, string $a='80', string $b='95'): array
    {
        return AbcClassification::classify(array_map(fn($v,$i)=>['id'=>$i+1,'name'=>'Termék '.$i,'sku'=>'SKU-'.$i,'value'=>$v],$values,array_keys($values)),$a,$b);
    }

    public function test_chart_uses_real_classes_positive_rank_and_exact_boundaries(): void
    {
        foreach ([[80,15,5,0],[40,30,15,15,0],[99999999999999,1,0],[1],[1,1,1]] as $values) {
            foreach ([['80','95'],['20','60'],['0','100']] as [$a,$b]) {
                $classification=$this->classification($values,$a,$b);
                $before=$classification;$chart=ProductAnalysisPresentation::abc($classification,$a,$b);
                $this->assertSame($before,$classification);
                $count=count(array_filter($values,fn($v)=>$v>0));$this->assertSame($count,$chart['count']);
                $this->assertSame(0,$chart['points'][0]['rank']);$this->assertSame($count,end($chart['points'])['rank']);
                $this->assertSame('100.000000',end($chart['points'])['percent']);
                $end=0;
                foreach($chart['bands'] as $band) {
                    $this->assertSame($end,$band['start']);$end+=$classification['groups'][$band['class']]['count'];$this->assertSame($end,$band['end']);
                    $point=collect($chart['points'])->firstWhere('rank',$end);$this->assertSame($band['class'],$point['class']);$this->assertSame($band['percent'],$point['percent']);
                }
                $this->assertSame([$a,$b],array_column($chart['thresholds'],'value'));
            }
        }
        $chart=ProductAnalysisPresentation::abc($this->classification([80,15,5,0]),'80','95');
        $this->assertSame([1,2,3],array_column($chart['bands'],'end'));$this->assertSame(['80.000000','95.000000','100.000000'],array_column($chart['bands'],'percent'));
    }

    public function test_downsampling_preserves_all_class_endpoints_and_never_classifies_zero_or_unknown(): void
    {
        $classification=$this->classification([...range(1000,1),0]);$chart=ProductAnalysisPresentation::abc($classification,'80','95');
        $this->assertLessThanOrEqual(185,count($chart['points']));$this->assertSame(1000,$chart['count']);
        foreach($chart['bands'] as $band)$this->assertContains($band['end'],array_column($chart['points'],'rank'));
        foreach([[0,0],[null,1],[]] as $values)$this->assertSame([],ProductAnalysisPresentation::abc($this->classification($values),'80','95')['points']);
    }

    public function test_all_period_buckets_and_seven_series_survive_day_week_and_month_presentation(): void
    {
        foreach ([['day','2026-03-28','2026-03-31',3],['week','2026-04-02','2026-04-18',3],['month','2026-01-31','2026-04-02',4]] as [$grain,$from,$until,$count]) {
            $from=CarbonImmutable::parse($from,'Europe/Budapest');$until=CarbonImmutable::parse($until,'Europe/Budapest');
            $key=(match($grain){'week'=>$from->startOfWeek(),'month'=>$from->startOfMonth(),default=>$from})->toDateString();
            $flows=array_fill_keys(array_keys(ProductAnalytics::FLOW_LABELS),2147483647);
            $rows=ProductAnalysisPresentation::timeline(compact('from','until','grain')+['timeline'=>[$key=>$flows]]);
            $this->assertCount($count,$rows);$this->assertSame($flows,$rows[0]['flows']);
            foreach(array_slice($rows,1) as $row)$this->assertSame(array_fill_keys(array_keys(ProductAnalytics::FLOW_LABELS),0),$row['flows']);
            $this->assertStringStartsWith($from->format('Y.m.d.'),$rows[0]['label']);
            $this->assertStringEndsWith($until->subDay()->format('Y.m.d.'),end($rows)['label']);
        }
    }
}
