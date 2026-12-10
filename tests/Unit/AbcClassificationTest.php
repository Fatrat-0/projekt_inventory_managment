<?php
namespace Tests\Unit;

use App\Support\AbcClassification;
use Tests\TestCase;

class AbcClassificationTest extends TestCase
{
    private function values(array $values): array { return array_map(fn($v,$i)=>['id'=>$i+1,'value'=>$v],$values,array_keys($values)); }
    public function test_exact_thresholds_and_crossing_ties_use_the_preceding_cumulative_share(): void
    {
        $r=AbcClassification::classify($this->values(['80','15','5','0']));
        $this->assertSame(['A','B','C','zero'],array_column($r['items'],'class'));
        $r=AbcClassification::classify($this->values(['40','30','15','15']));
        $this->assertSame(['A','A','A','A'],array_column($r['items'],'class'));
        $this->assertSame('100,0%',$r['groups']['A']['share']);
    }
    public function test_dominant_uniform_zero_unknown_and_large_decimal_values_are_explicit(): void
    {
        $this->assertSame('A',AbcClassification::classify($this->values(['99999999999999999.99']))['items'][0]['class']);
        $this->assertSame(['A','A','A'],array_column(AbcClassification::classify($this->values(['1','1','1']))['items'],'class'));
        $this->assertSame(['zero','zero'],array_column(AbcClassification::classify($this->values(['0','0']))['items'],'class'));
        $r=AbcClassification::classify($this->values(['10',null])); $this->assertNull($r['total']); $this->assertSame(['unknown','unknown'],array_column($r['items'],'class'));
        $this->assertSame('0.00',\App\Support\StockValue::add('0',AbcClassification::classify([])['known_total']));
    }
    public function test_invalid_thresholds_are_rejected(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class); AbcClassification::classify([], '95','80');
    }
}
