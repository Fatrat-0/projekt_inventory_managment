<?php

namespace Tests\Feature;

use App\Models\{Category, User, Warehouse};
use App\Support\{InventoryHelp, ListingColumns, StatisticsPresentation, StockStatisticsCharts, WarehouseStatisticsReport};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContextHelpAndChartsTest extends TestCase
{
    use RefreshDatabase;

    public function test_help_definitions_distinguish_scopes_and_leave_identifiers_and_preferences_unchanged(): void
    {
        $columns = fn ($route) => collect(ListingColumns::forRoute($route))->keyBy('key');
        $this->assertSame(InventoryHelp::text('direct'), $columns('stock.index')['available']['help']);
        $this->assertSame(InventoryHelp::text('positive_types'), $columns('warehouses.index')['products_count']['help']);
        $this->assertSame(InventoryHelp::text('catalog_types'), $columns('categories.statistics')['products_count']['help']);
        $this->assertNull($columns('users.index')['email']['help']);
        $this->assertTrue($columns('users.index')['role']['required']);
        $this->assertSame(InventoryHelp::text('global_role'), $columns('users.index')['role']['help']);
        $this->assertSame('Úton lévő készlet', $columns('categories.statistics')['transit']['label']);
        $this->assertSame('transit', $columns('categories.statistics')['transit']['key']);
        $this->assertSame(['available'=>'Kitárolható','physical'=>'Fizikai'], $columns('categories.statistics')['stock']['fields']);
    }

    public function test_help_markup_is_escaped_optional_and_accessible_without_an_interactive_checkbox_label(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin']));
        Category::create(['category_name'=>'Súgópróba']);
        $this->get(route('categories.index'))->assertOk()->assertSee('Termékek és alkategóriák értelmezése')->assertSee('popover="manual"', false);
        $rendered = $this->blade('<x-context-help text="<script>bad()</script>" label="Segítség" />')->__toString();
        $this->assertStringContainsString('&lt;script&gt;', $rendered);
        $this->assertStringNotContainsString('<script>', $rendered);
        $this->assertStringContainsString('role="tooltip"', $rendered);
        $this->assertStringNotContainsString('title=', $rendered);
        $this->assertStringNotContainsString('data-context-help', $this->blade('<x-context-help />')->__toString());
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_local_category_help_explains_destination_transit_and_local_product_count(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin']));
        $warehouse=Warehouse::create(['warehouse_name'=>'Helyi']); Category::create(['category_name'=>'Ág']);
        $this->get(route('categories.statistics',['warehouse_id'=>$warehouse->getKey()]))->assertOk()
            ->assertSee(InventoryHelp::text('incoming'))->assertSee(InventoryHelp::text('local_types'))
            ->assertSee(InventoryHelp::text('category_minimum'))->assertSee('Beérkező úton lévő készlet');
    }

    public function test_percentage_handles_tiny_positive_zero_unknown_and_over_one_hundred_without_changing_parts(): void
    {
        foreach ([[794,3610,'22,0%'],[2432,3610,'67,4%'],[63,3610,'1,7%'],[320,3610,'8,9%'],[1,3610,'0,03%'],[1,1000000000,'<0,01%'],[0,100,'0%'],[120,100,'120,0%'],[null,100,'Nem állapítható meg'],[0,0,'Nem állapítható meg']] as [$value,$total,$expected]) {
            $this->assertSame($expected, StatisticsPresentation::percentage($value,$total));
        }
        $metrics=['physical'=>3610,'assigned'=>794,'loose'=>2432,'quarantined'=>63,'staged'=>320,'pending'=>1];
        $chart=StockStatisticsCharts::composition($metrics); $before=$chart;
        $this->assertTrue(StatisticsPresentation::chart($chart,'stock')['draw']);
        $this->assertSame($before,$chart);
        $chart['parts'][0]++;
        $this->assertFalse(StatisticsPresentation::chart($chart,'stock')['draw']);
        // The separate physical total is required to reject an otherwise self-consistent false sum.
        $chart['physical_total']=3610; $chart['total']=array_sum($chart['parts']);
        $this->assertSame('unknown',StatisticsPresentation::chart($chart,'stock')['state']);
        $chart=StockStatisticsCharts::composition(array_fill_keys(array_keys($metrics),0));
        $this->assertSame('empty',StatisticsPresentation::chart($chart,'stock')['state']);
    }

    private function capacity(array $changes=[]): array
    {
        $row=(new Warehouse)->forceFill(array_replace(['max_weight'=>100000,'max_slots'=>10,'occupied_weight'=>40000,'reserved_weight'=>10000,
            'occupied_slots'=>4,'reserved_slots'=>1,'physical_units'=>0,'assigned_units'=>0,'loose_units'=>0,'quarantined_units'=>0,
            'staged_units'=>0,'pending_units'=>0,'unknown_count'=>0,'open_load_discrepancy'=>0],$changes));
        $report=new WarehouseStatisticsReport(collect([$row]),true);
        return $report->charts;
    }

    public function test_capacity_overload_missing_data_zero_and_restrictions_are_never_normal_full_rings(): void
    {
        $regular=$this->capacity();
        $this->assertTrue(StatisticsPresentation::chart($regular['weight'],'weight')['draw']);
        $this->assertSame('50,0%',StatisticsPresentation::chart($regular['weight'],'weight')['value']);
        $over=$this->capacity(['occupied_weight'=>120000]);
        $view=StatisticsPresentation::chart($over['weight'],'weight');
        $this->assertFalse($view['draw']); $this->assertSame('overloaded',$view['state']); $this->assertSame('130,0%',$view['value']);
        $this->assertSame([120000,10000,0],$over['weight']['parts']);
        $missing=$this->capacity(['max_weight'=>null]);
        $this->assertSame('unknown',StatisticsPresentation::chart($missing['weight'],'weight')['state']);
        $zero=$this->capacity(['max_weight'=>0,'occupied_weight'=>0,'reserved_weight'=>0]);
        $this->assertSame('empty',StatisticsPresentation::chart($zero['weight'],'weight')['state']);
        $blocked=$this->capacity(['open_load_discrepancy'=>1,'usable_free_weight'=>0,'usable_free_slots'=>0]);
        $this->assertSame('restricted',StatisticsPresentation::chart($blocked['weight'],'weight')['state']);
        $this->assertSame(0,$blocked['weight']['parts'][2]);
        $partial=$regular['weight']; $partial['capacity']['warehouses']=2;
        $this->assertSame('unknown',StatisticsPresentation::chart($partial,'weight')['state']);
        $pallets=$this->capacity(['occupied_slots'=>12]);
        $this->assertSame('130,0%',StatisticsPresentation::chart($pallets['pallets'],'pallets')['value']);
        $rows=collect([
            (new Warehouse)->forceFill(['max_weight'=>100000,'max_slots'=>1,'occupied_weight'=>120000,'reserved_weight'=>0,'occupied_slots'=>0,'reserved_slots'=>0]),
            (new Warehouse)->forceFill(['max_weight'=>100000,'max_slots'=>1,'occupied_weight'=>0,'reserved_weight'=>0,'occupied_slots'=>0,'reserved_slots'=>0]),
        ]);
        $report=new WarehouseStatisticsReport($rows,false);
        $mixed=StatisticsPresentation::chart($report->charts['weight'],'weight');
        $this->assertSame('overloaded',$mixed['state']); $this->assertFalse($mixed['draw']);
        $this->assertSame('60,0%',$mixed['value']); // Spare capacity elsewhere cannot hide an individual overload.
    }
}
