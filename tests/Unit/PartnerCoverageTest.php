<?php
namespace Tests\Unit;
use App\Support\PartnerCoverage;
use Tests\TestCase;
class PartnerCoverageTest extends TestCase
{
    public function test_four_quantity_directions_zero_and_missing_data_are_distinct(): void
    {
        $r=PartnerCoverage::data(['summary'=>['external_in'=>10,'external_out'=>5,'return_in'=>0,'return_out'=>null],'unassigned'=>['external_in'=>10,'external_out'=>0,'return_in'=>0,'return_out'=>7]]);
        $this->assertSame('50,0%',$r['external_in']['share']);$this->assertSame('20',$r['external_in']['total']);$this->assertSame('100,0%',$r['external_out']['share']);$this->assertNull($r['return_in']['share']);$this->assertSame('0',$r['return_in']['total']);$this->assertNull($r['return_out']['share']);$this->assertNull($r['return_out']['total']);
        $this->assertNull(PartnerCoverage::data(['summary'=>[],'unassigned'=>null]));
    }
}
