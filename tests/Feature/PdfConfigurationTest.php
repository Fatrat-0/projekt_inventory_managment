<?php

namespace Tests\Feature;

use App\Models\{Category, Product, Stock, User, Warehouse};
use App\Support\{ReportPdfOptions, WarehouseStatisticsPdfOptions};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\{ExecutableFinder, Process};
use Tests\TestCase;

class PdfConfigurationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->actingAs(User::factory()->create(['role'=>'admin']));
        $warehouse = Warehouse::create(['warehouse_name'=>'Nyomtatási próbaraktár']);
        $category = Category::create(['category_name'=>'Őrzött nyomtatási kategória']);
        $product = Product::create(['product_name'=>'Árvíztűrő próbaáru','sku'=>'PRINT-ONE','price'=>'0.29','category_id'=>$category->getKey()]);
        $stock = Stock::create(['warehouse_id'=>$warehouse->getKey(),'product_id'=>$product->getKey(),'quantity'=>100]);
        return compact('warehouse','category','product','stock');
    }

    private function text(string $bytes): string
    {
        $this->assertStringStartsWith('%PDF-', $bytes);
        $file = tempnam(sys_get_temp_dir(),'inventory-print-');
        try {
            file_put_contents($file,$bytes);
            return (new Process([(new ExecutableFinder)->find('pdftotext'),'-enc','UTF-8',$file,'-']))->mustRun()->getOutput();
        } finally { unlink($file); }
    }

    public function test_defaults_split_charts_and_hide_the_full_minimum_list(): void
    {
        $defaults = ReportPdfOptions::defaults('category');
        $this->assertTrue($defaults['show_composition']); $this->assertTrue($defaults['show_distribution']);
        $this->assertTrue($defaults['show_alerts']); $this->assertFalse($defaults['show_minimums']);
        $this->assertArrayNotHasKey('show_charts',$defaults);
    }

    public function test_all_category_blocks_off_is_rejected_even_with_transit_on(): void
    {
        $this->fixture();
        $off = array_fill_keys(ReportPdfOptions::contentBlocks('category'),0);
        $this->getJson(route('reports.category',$off+['show_transit'=>1]))->assertUnprocessable()->assertJsonValidationErrors('sections');
        $off = array_fill_keys(WarehouseStatisticsPdfOptions::contentBlocks(),0);
        $this->getJson(route('warehouses.statistics-pdf',$off+['show_notes'=>1]))->assertUnprocessable()->assertJsonValidationErrors('sections');
    }

    public function test_each_category_content_block_can_be_exported_alone(): void
    {
        $this->fixture();
        $this->freezeTime();
        $off = array_fill_keys(ReportPdfOptions::contentBlocks('category'),0);
        $expected = ['show_summary'=>'Minimum alatti kategóriák','show_composition'=>'Fizikai készlet összetétele','show_distribution'=>'Készletmegoszlás',
            'show_alerts'=>'Figyelmet igénylő kategóriák','show_minimums'=>'Minimumteljesülés minden kategóriánál','show_details'=>'Részletes kategóriaelemzés'];
        foreach ($expected as $enabled=>$title) {
            $query = array_replace($off,[$enabled=>1,'show_transit'=>1]);
            $a = $this->get(route('reports.category',$query))->assertOk();
            $this->assertStringContainsString('no-store',$a->headers->get('Cache-Control'));
            $text = $this->text($a->getContent());
            $this->assertStringContainsString($title,$text);
            foreach ($expected as $other=>$label) if ($other !== $enabled) $this->assertStringNotContainsString($label,$text);
            $this->assertSame($text,$this->text($this->get(route('reports.category',$query+['preview'=>1]))->assertOk()->getContent()));
        }
    }

    public function test_no_diagrams_and_no_details_keep_only_the_requested_summary(): void
    {
        $this->fixture();
        $text = $this->text($this->get(route('reports.category',['show_composition'=>0,'show_distribution'=>0,'show_details'=>0,'show_alerts'=>0,'show_minimums'=>0]))->assertOk()->getContent());
        foreach (['Fizikai készlet összetétele','Készletmegoszlás','Részletes kategóriaelemzés','PRINT-ONE'] as $label) $this->assertStringNotContainsString($label,$text);
        $this->assertStringContainsString('100 db',$text);
    }

    public function test_minimum_null_zero_and_unknown_stock_remain_distinct(): void
    {
        $f = $this->fixture();
        $query = array_fill_keys(ReportPdfOptions::contentBlocks('category'),0)+['show_transit'=>1]; $query['show_details']=1;
        $text = $this->text($this->get(route('reports.category',$query))->assertOk()->getContent());
        $this->assertStringContainsString('Nincs beállítva',$text);
        $this->assertStringNotContainsString('Nem állapítható meg',$text);
        $this->assertStringNotContainsString('Hiányos leszármazott: 0',$text);
        $f['category']->update(['aggregate_min_stock'=>0]);
        $text = $this->text($this->get(route('reports.category',$query))->assertOk()->getContent());
        $this->assertStringContainsString('0 db',$text); $this->assertStringNotContainsString('Nincs beállítva',$text);
        $f['category']->update(['aggregate_min_stock'=>200]);
        $bin=$f['warehouse']->storageLocations()->create(['code'=>'PRINT-BAD','name'=>'Eltérő adatok','kind'=>'shelf','max_weight_grams'=>100000]);
        $bin->placements()->create(['stock_id'=>$f['stock']->id,'quantity'=>200,'cargo_weight_grams'=>1000,'pallet_slots'=>0]);
        $text=$this->text($this->get(route('reports.category',$query))->assertOk()->getContent());
        $this->assertStringContainsString('Nem állapítható meg',$text); $this->assertStringContainsString('200 db',$text);
    }

    public function test_product_warehouse_filter_is_global_and_offers_a_separate_local_inventory(): void
    {
        $f=$this->fixture(); $other=Warehouse::create(['warehouse_name'=>'Másik próbaraktár']);
        Stock::create(['warehouse_id'=>$other->getKey(),'product_id'=>$f['product']->getKey(),'quantity'=>23]);
        $this->get(route('products.index',['warehouse_id'=>$f['warehouse']->getKey()]))->assertOk()->assertSeeText('Leltár hatóköre: jogosult raktárak.')->assertSee(route('warehouses.inventory-preview',$f['warehouse']));
        $all=$this->text($this->get(route('export.inventory',['warehouse_id'=>$f['warehouse']->getKey()]))->assertOk()->getContent());
        foreach (['123 db','Másik próbaraktár'] as $label) $this->assertStringContainsString($label,$all);
        $local=$this->text($this->get(route('warehouses.inventory-pdf',$f['warehouse']))->assertOk()->getContent());
        $this->assertStringNotContainsString('Másik próbaraktár',$local); $this->assertStringContainsString('100',$local);
        $worker=User::factory()->create(['role'=>'worker']);
        $worker->addWarehouseMembership($f['warehouse']->getKey(),['requester']);
        $this->actingAs($worker)->get(route('products.index',['warehouse_id'=>$f['warehouse']->getKey()]))->assertOk()->assertDontSeeText('Csak ennek a raktárnak a leltáríve');
        $this->get(route('warehouses.inventory-pdf',$f['warehouse']))->assertOk();
    }
    public function test_distribution_header_stays_with_data_and_repeats_on_continuation_pages(): void
    {
        $bars = collect(range(1,40))->map(fn ($n)=>[
            'name'=>'Nyomtatási adatsor '.sprintf('%02d',$n), 'hint'=>'',
            'display'=>['available'=>$n.' db'], 'known'=>['available'=>true], 'width'=>['available'=>$n*2],
        ]);
        $html = '<html><head>'.view('pdf.shared-style')->render().'</head><body>'
            .'<div style="height:650px">Előző szakasz</div>'
            .view('pdf.distribution',['bars'=>$bars,'metric'=>'available'])->render().'</body></html>';
        $bytes = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4','landscape')->output();
        $pages = explode("\f",$this->text($bytes));
        $this->assertGreaterThan(2,count($pages));
        $tablePages = 0;
        foreach ($pages as $page) {
            $hasTitle = str_contains($page,'Készletmegoszlás');
            $hasData = str_contains($page,'Nyomtatási adatsor');
            if ($hasTitle || $hasData) {
                $this->assertTrue($hasTitle, 'A folytatáson hiányzik a diagram fejléce.');
                $this->assertTrue($hasData, 'A diagram címe tartalom nélkül maradt az oldal alján.');
                $tablePages++;
            }
        }
        $this->assertGreaterThan(1,$tablePages);
    }

    public function test_only_known_positive_shortage_counts_receive_critical_emphasis(): void
    {
        foreach ([3=>true,0=>false,-1=>false,'Nem állapítható meg'=>false] as $value=>$expected) {
            $html = view('pdf.summary',['metrics'=>['Minimum alatti kategóriák'=>$value], 'criticalLabels'=>['Minimum alatti kategóriák']])->render();
            $this->assertSame($expected,str_contains($html,'metric-value metric-critical'));
        }
        $html = view('pdf.summary',['metrics'=>['Fizikai készlet'=>3], 'criticalLabels'=>['Minimum alatti kategóriák']])->render();
        $this->assertStringNotContainsString('metric-critical',$html);
    }

    public function test_attention_table_explains_why_it_contains_a_parent_above_its_own_minimum(): void
    {
        $f=$this->fixture();
        $f['category']->update(['aggregate_min_stock'=>10]);
        $child=Category::create(['category_name'=>'Hiányos gyermekág','parent_id'=>$f['category']->getKey(),'aggregate_min_stock'=>10]);
        $product=Product::create(['category_id'=>$child->getKey(),'product_name'=>'Gyermekág áru','sku'=>'PRINT-CHILD','price'=>1]);
        Stock::create(['warehouse_id'=>$f['warehouse']->getKey(),'product_id'=>$product->getKey(),'quantity'=>2]);
        $options=array_fill_keys(ReportPdfOptions::contentBlocks('category'),0);
        $options['show_alerts']=1;
        $text=$this->text($this->get(route('reports.category',$options))->assertOk()->getContent());
        foreach (['Őrzött nyomtatási kategória','Hiányos gyermekág','Minimumot eléri','Minimum alatt',
            'hiányos leszármazottal rendelkező','eltérhet a minimum alatti kategóriák számától'] as $label) {
            $this->assertStringContainsString($label,preg_replace('/\s+/u',' ',$text));
        }
    }

}
