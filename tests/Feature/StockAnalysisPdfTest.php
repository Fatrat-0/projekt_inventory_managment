<?php

namespace Tests\Feature;

use App\Models\{Category, Product, Stock, User, Warehouse};
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, View};
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class StockAnalysisPdfTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->actingAs($admin=User::factory()->create(['role'=>'admin']));
        $category=Category::create(['category_name'=>'Őrzött gépek','default_item_min_stock'=>50]);
        $product=Product::create(['product_name'=>'Árvíztűrő tükörfúrógép','sku'=>'ANALYSIS-PDF','price'=>'531927.29','category_id'=>$category->getKey()]);
        [$source,$target,$foreign]=Warehouse::factory()->count(3)->create()->all();
        $source->update(['warehouse_name'=>'Jogosult forrás']); $target->update(['warehouse_name'=>'Átvevő cél']); $foreign->update(['warehouse_name'=>'TILTOTT-IDEGEN-7731']);
        $stock=Stock::create(['warehouse_id'=>$target->getKey(),'product_id'=>$product->getKey(),'quantity'=>2,'min_quantity'=>10]);
        $donor=Stock::create(['warehouse_id'=>$source->getKey(),'product_id'=>$product->getKey(),'quantity'=>15,'min_quantity'=>10]);
        Stock::create(['warehouse_id'=>$foreign->getKey(),'product_id'=>$product->getKey(),'quantity'=>76543,'min_quantity'=>1]);
        return compact('admin','category','product','source','target','foreign','stock','donor');
    }

    private function text(string $bytes, ?string $name=null): string
    {
        $this->assertStringStartsWith('%PDF-',$bytes);
        if (getenv('INVENTORY_STOCK_PDF_QA')==='1' && $name) {
            $dir=storage_path('framework/testing/9d51-pdf-qa');
            if (!is_dir($dir)) mkdir($dir);
            $this->assertSame(realpath(storage_path('framework/testing')),dirname(realpath($dir)));
            file_put_contents($dir.'/'.$name.'.pdf',$bytes);
        }
        $file=tempnam(sys_get_temp_dir(),'stock-pdf-');
        try { file_put_contents($file,$bytes); $text=(new Process(['pdftotext','-layout','-enc','UTF-8',$file,'-']))->mustRun()->getOutput(); }
        finally { unlink($file); }
        $this->assertDoesNotMatchRegularExpression('/@(if|endif|foreach|endforeach|break|include)\b/u',$text);
        return $text;
    }

    public static function variants(): iterable
    {
        foreach (['stock-statistics','stock-shortages','replenishment'] as $type) foreach (['portrait','landscape'] as $orientation) foreach ([false,true] as $preview)
            yield $type.'-'.$orientation.'-'.(int)$preview=>[$type,$orientation,$preview];
    }

    #[DataProvider('variants')]
    public function test_three_real_documents_use_the_shared_preview_and_download_contract(string $type,string $orientation,bool $preview): void
    {
        $f=$this->fixture();
        $response=$this->get(route('reports.'.$type,['stock'=>$f['stock']->id,'scope'=>'local','warehouse_id'=>$f['target']->getKey(),'orientation'=>$orientation,'preview'=>(int)$preview]))
            ->assertOk()->assertHeader('content-type','application/pdf')->assertHeader('X-Content-Type-Options','nosniff');
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $this->assertStringContainsString($preview?'inline':'attachment',$response->headers->get('Content-Disposition'));
        $text=$this->text($response->getContent(),$type.'-'.$orientation);
        $this->assertStringContainsString('Europe/Budapest',$text);
        if($type!=='replenishment') $this->assertStringNotContainsString('TILTOTT-IDEGEN-7731',$text);
        $this->assertStringNotContainsString('Ellenőrizte',$text);
    }

    public function test_statistics_and_shortages_share_screen_data_and_export_all_sorted_results(): void
    {
        $f=$this->fixture();
        for($i=0;$i<26;$i++){
            $p=Product::create(['product_name'=>'Szűrt termék '.sprintf('%02d',$i),'sku'=>'ROW-'.sprintf('%02d',$i),'price'=>1,'category_id'=>$f['category']->getKey()]);
            Stock::create(['product_id'=>$p->getKey(),'warehouse_id'=>$f['target']->getKey(),'quantity'=>$i,'min_quantity'=>30]);
        }
        $params=['scope'=>'local','warehouse_id'=>$f['target']->getKey(),'search'=>'ROW','sort_by'=>'sku','sort_dir'=>'desc','page'=>2,'per_page'=>10];
        $screen=$this->get(route('stock.shortages',$params))->assertOk()->viewData('rows');
        $text=$this->text($this->get(route('reports.stock-shortages',$params))->assertOk()->getContent(),'shortages-full');
        $this->assertSame(26,$screen->total());
        foreach(range(0,25) as $i) $this->assertStringContainsString('ROW-'.sprintf('%02d',$i),$text);
        $this->assertLessThan(strpos($text,'ROW-00'),strpos($text,'ROW-25'));
        $this->assertStringNotContainsString('ANALYSIS-PDF',$text);
        $a=$this->get(route('stock.statistics',['warehouse_id'=>$f['target']->getKey()]))->assertOk()->viewData('analytics');
        $captured=[];View::composer('pdf.stock-statistics',function($view)use(&$captured){$captured=$view->getData();});
        $this->get(route('reports.stock-statistics',['warehouse_id'=>$f['target']->getKey(),'show_details'=>1]))->assertOk();
        $this->assertSame($a['summary'],$captured['analytics']['summary']);
        $this->assertCount(27,$captured['rows']);
    }

    public function test_custom_sections_empty_content_and_manipulated_options(): void
    {
        $f=$this->fixture();
        $text=$this->text($this->get(route('reports.stock-statistics',['warehouse_id'=>$f['target']->getKey(),'document_title'=>'Egyedi őrzött kimutatás','show_composition'=>0,'show_states'=>0,'show_distribution'=>0,'show_value'=>0]))->assertOk()->getContent());
        $this->assertStringContainsString('Egyedi őrzött kimutatás',$text);$this->assertStringNotContainsString('Fizikai készletérték',$text);$this->assertStringNotContainsString('Lefoglalt',$text);
        foreach(['stock-statistics','stock-shortages','replenishment'] as $type){
            $off=array_fill_keys(\App\Support\ReportPdfOptions::contentBlocks($type),0);
            $this->getJson(route('reports.'.$type,['stock'=>$f['stock']->id]+$off))->assertUnprocessable()->assertJsonValidationErrors('sections');
            foreach([['orientation'=>'invalid'],['show_summary'=>'evil'],['document_title'=>str_repeat('x',121)]] as $bad) $this->getJson(route('reports.'.$type,['stock'=>$f['stock']->id]+$bad))->assertUnprocessable();
        }
    }

    public function test_worker_price_fields_foreign_rows_and_network_detail_cannot_leak_in_pdf_bytes(): void
    {
        $f=$this->fixture();$worker=User::factory()->create(['role'=>'worker']);$worker->addWarehouseMembership($f['target']->getKey(),['receiving_operator']);$this->actingAs($worker);
        foreach(['stock-statistics','stock-shortages','replenishment'] as $type) {
            $text=$this->text($this->get(route('reports.'.$type,['stock'=>$f['stock']->id,'show_details'=>1,'show_value'=>1,'show_prices'=>1]))->assertOk()->getContent());
            foreach(['Ft','531 927','TILTOTT-IDEGEN-7731','Jogosult forrás'] as $secret) $this->assertStringNotContainsString($secret,$text);
            $this->get(route('reports.'.$type,['stock'=>$f['stock']->id,'warehouse_id'=>$f['foreign']->getKey()]))->assertNotFound();
        }
        $this->get(route('reports.stock-statistics',['distribution_metric'=>'stock_value']))->assertForbidden();
        $this->get(route('reports.stock-shortages',['mode'=>'global']))->assertForbidden();
        $this->get(route('reports.replenishment',['stock'=>$f['donor']->id]))->assertForbidden();
        $manager=User::factory()->create(['role'=>'manager']);$this->actingAs($manager);
        $text=$this->text($this->get(route('reports.stock-statistics',['scope'=>'network','show_details'=>1]))->assertOk()->getContent());
        $this->assertStringNotContainsString('TILTOTT-IDEGEN-7731',$text);$this->assertStringNotContainsString('ANALYSIS-PDF',$text);
        $this->assertStringContainsString('Hálózati összesítés',$text);
        $this->get(route('reports.replenishment',['stock'=>$f['stock']->id,'scope'=>'network']))->assertForbidden();
    }

    public function test_local_capabilities_membershipless_accounts_and_permission_revocation(): void
    {
        $f=$this->fixture();$worker=User::factory()->create(['role'=>'worker']);$this->actingAs($worker);
        foreach(['stock-statistics','stock-shortages','replenishment'] as $type) $this->get(route('reports.'.$type,['stock'=>$f['stock']->id]))->assertForbidden();
        $membership=$worker->addWarehouseMembership($f['target']->getKey(),['requester']);
        $this->get(route('reports.stock-statistics'))->assertOk();$this->get(route('reports.stock-shortages'))->assertOk();
        $this->get(route('reports.replenishment',['stock'=>$f['stock']->id]))->assertForbidden();
        $membership->syncRoles(['receiving_operator']);$this->get(route('reports.replenishment',['stock'=>$f['stock']->id]))->assertOk();
        $membership->delete();$this->get(route('reports.replenishment',['stock'=>$f['stock']->id]))->assertForbidden();
        $worker->forceFill(['password_change_required'=>true])->save();$this->getJson(route('reports.stock-statistics'))->assertForbidden();
        $worker->forceFill(['password_change_required'=>false,'deactivated_at'=>now()])->save();$this->getJson(route('reports.stock-statistics'))->assertUnauthorized();
    }

    public function test_zero_exact_minimum_unknown_and_global_thresholds_stay_distinct(): void
    {
        $f=$this->fixture();$f['stock']->update(['quantity'=>10]);
        $params=['warehouse_id'=>$f['target']->getKey(),'product_id'=>$f['product']->getKey()];
        $text=$this->text($this->get(route('reports.stock-shortages',$params))->assertOk()->getContent(),'shortages-empty');
        $this->assertStringContainsString('Nincs a kiválasztott',$text);
        $f['stock']->update(['quantity'=>0]);
        $text=$this->text($this->get(route('reports.stock-shortages',$params+['status'=>'out']))->assertOk()->getContent());
        $this->assertStringContainsString('ANALYSIS-PDF',$text);
        $f['stock']->update(['quantity'=>2]);
        $bin=$f['target']->storageLocations()->create(['code'=>'BAD','name'=>'Eltérő','kind'=>'shelf','max_weight_grams'=>100000]);
        $bin->placements()->create(['stock_id'=>$f['stock']->id,'quantity'=>3,'cargo_weight_grams'=>100,'pallet_slots'=>0]);
        $text=$this->text($this->get(route('reports.stock-shortages',$params+['status'=>'unknown']))->assertOk()->getContent(),'shortages-unknown');
        $this->assertStringContainsString('Nem állapítható meg',$text);
        $text=$this->text($this->get(route('reports.replenishment',['stock'=>$f['stock']->id]))->assertOk()->getContent(),'replenishment-unknown');
        $this->assertStringContainsString('nem állapítható meg',$text);
        $this->getJson(route('reports.stock-shortages',['mode'=>'global','warehouse_id'=>$f['target']->getKey()]))->assertStatus(403);
        $f['product']->update(['min_stock_override'=>999999]);
        $text=$this->text($this->get(route('reports.stock-shortages',['scope'=>'network','mode'=>'global','product_id'=>$f['product']->getKey()]))->assertOk()->getContent(),'shortages-global');
        $this->assertStringContainsString('Globális termékminimumok',$text);$this->assertStringNotContainsString('TILTOTT-IDEGEN-7731',$text);
    }

    public function test_transit_quarantine_and_independent_partially_covering_sources_match_the_screen_without_writes(): void
    {
        $f=$this->fixture();$f['donor']->update(['quantity'=>18,'quarantined_quantity'=>3]);
        app(InventoryService::class)->startTransfer(['product_id'=>$f['product']->getKey(),'from_warehouse_id'=>$f['source']->getKey(),'to_warehouse_id'=>$f['target']->getKey(),'quantity'=>2,'user_id'=>$f['admin']->id]);
        $params=['scope'=>'local','warehouse_id'=>$f['target']->getKey()];
        $screen=$this->get(route('stock.replenishment',['stock'=>$f['stock']->id]+$params))->assertOk();
        $captured=[];View::composer('pdf.replenishment',function($v)use(&$captured){$captured=$v->getData();});
        $before=DB::table('stocks')->orderBy('id')->get()->toJson();
        $text=$this->text($this->get(route('reports.replenishment',['stock'=>$f['stock']->id]+$params))->assertOk()->getContent());
        $this->assertSame($screen->viewData('proposal')->shortage,$captured['proposal']->shortage);
        $this->assertSame(json_encode($screen->viewData('donors')),json_encode($captured['donors']));
        // A target filter does not narrow the actor's authorized alternative source warehouses.
        $this->get(route('reports.replenishment',['stock'=>$f['stock']->id,'scope'=>'local']))->assertOk();
        $this->assertSame(6,(int)$captured['proposal']->shortage);
        $this->assertSame(3,$captured['donors']->firstWhere('warehouse_id',$f['source']->getKey())->suggested_quantity);
        $this->assertSame(3,$captured['donors']->firstWhere('warehouse_id',$f['source']->getKey())->remaining_shortage);
        $this->assertSame($before,DB::table('stocks')->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('inventory_movements',0);$this->assertDatabaseCount('transfer_intents',0);$this->assertDatabaseCount('shipments',0);
        $this->assertStringContainsString('Nem hoz létre átmozgatási',$text);
    }

    public function test_long_report_does_not_truncate_and_query_count_does_not_grow_per_row(): void
    {
        $f=$this->fixture();
        $params=['scope'=>'local','warehouse_id'=>$f['target']->getKey(),'show_composition'=>0,'show_distribution'=>0,'show_states'=>0,'show_summary'=>0,'show_details'=>1];
        $measure=function()use($params){ DB::enableQueryLog();DB::flushQueryLog();$r=$this->get(route('reports.stock-statistics',$params))->assertOk();$count=count(DB::getQueryLog());DB::disableQueryLog();return [$r,$count]; };
        [, $small]=$measure();
        for($i=0;$i<360;$i++){
            $p=Product::create(['product_name'=>'Hosszú őrzött terméknév '.str_repeat('Árvíztűrő ',6).sprintf('%04d',$i),'sku'=>'LONG-'.sprintf('%04d',$i),'price'=>1,'category_id'=>$f['category']->getKey()]);
            Stock::create(['product_id'=>$p->getKey(),'warehouse_id'=>$f['target']->getKey(),'quantity'=>$i,'min_quantity'=>400]);
        }
        $start=microtime(true);[$r,$large]=$measure();$elapsed=microtime(true)-$start;
        $this->assertLessThanOrEqual($small+1,$large,'N+1 lekérdezés jelent meg.');
        $text=$this->text($r->getContent(),'statistics-long');
        foreach(['LONG-0000','LONG-0359'] as $last)$this->assertStringContainsString($last,$text);
        $this->assertGreaterThan(10,substr_count($text,"\f"));
        if(getenv('INVENTORY_STOCK_PDF_QA')==='1')file_put_contents(storage_path('framework/testing/9d51-pdf-performance.json'),json_encode(['rows'=>361,'small_queries'=>$small,'large_queries'=>$large,'seconds'=>$elapsed,'peak_bytes'=>memory_get_peak_usage(true)]));
    }

    public function test_shared_source_alternatives_do_not_become_a_combined_allocation_or_mutate_stock(): void
    {
        $f=$this->fixture();$other=Warehouse::factory()->create();
        $second=Stock::create(['product_id'=>$f['product']->getKey(),'warehouse_id'=>$other->getKey(),'quantity'=>1,'min_quantity'=>10]);
        $manager=User::factory()->create(['role'=>'manager']);
        foreach([$f['source'],$f['target'],$other] as $w)$manager->addWarehouseMembership($w->getKey(),['receiving_operator']);
        $this->actingAs($manager);$captured=[];View::composer('pdf.replenishment',function($v)use(&$captured){$captured=$v->getData();});
        $before=DB::table('stocks')->orderBy('id')->get()->toJson();
        foreach([$f['stock'],$second] as $target){
            $text=$this->text($this->get(route('reports.replenishment',['stock'=>$target->id]))->assertOk()->getContent());
            $this->assertCount(1,$captured['donors']);$this->assertSame(5,$captured['donors']->sole()->suggested_quantity);
            $this->assertStringContainsString('nem összegezhetők',$text);
            $this->assertStringNotContainsString('TILTOTT-IDEGEN-7731',$text);
        }
        $this->assertSame($before,DB::table('stocks')->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('transfer_stock_reservations',0);
    }

    public function test_direct_parameter_manipulation_and_access_version_are_rechecked(): void
    {
        $f=$this->fixture();$worker=User::factory()->create(['role'=>'worker']);$worker->addWarehouseMembership($f['target']->getKey(),['receiving_operator']);
        $hidden=Product::create(['product_name'=>'TILTOTT-TERMEK','sku'=>'FOREIGN-ONLY','price'=>1,'category_id'=>$f['category']->getKey()]);Stock::create(['product_id'=>$hidden->getKey(),'warehouse_id'=>$f['foreign']->getKey(),'quantity'=>1]);$this->actingAs($worker);
        foreach(['stock-statistics','stock-shortages'] as $type){
            $this->get(route('reports.'.$type,['product_id'=>$hidden->getKey()]))->assertForbidden();
            $this->getJson(route('reports.'.$type,['category_id'=>999999]))->assertUnprocessable();
        }
        $this->get(route('reports.stock-statistics',['scope'=>'network']))->assertForbidden();
        $this->get(route('reports.stock-shortages',['mode'=>'global']))->assertForbidden();
        $this->get(route('reports.replenishment',['stock'=>999999]))->assertNotFound();
        $this->get(route('reports.stock-statistics'))->assertOk();
        DB::table('users')->where('id',$worker->id)->increment('access_version');
        $r=$this->getJson(route('reports.stock-statistics'));$this->assertContains($r->status(),[401,403]);
    }

    public function test_long_names_notes_and_zero_known_stock_print_in_both_orientations(): void
    {
        $f=$this->fixture();$f['source']->update(['warehouse_name'=>mb_substr(str_repeat('Hosszú őrzött forrás ',9),0,100)]);
        $f['product']->update(['product_name'=>mb_substr(str_repeat('Árvíztűrő tükörfúrógép ',8),0,100),'sku'=>'HOSSZU-'.str_repeat('ABC',14)]);
        foreach(['stock-shortages','replenishment'] as $type)foreach(['portrait','landscape'] as $orientation){
            $text=$this->text($this->get(route('reports.'.$type,['stock'=>$f['stock']->id,'warehouse_id'=>$f['target']->getKey(),'show_notes'=>1,'orientation'=>$orientation]))->assertOk()->getContent(),$type.'-notes-'.$orientation);
            $this->assertStringContainsString('Megjegyzés',$text);$this->assertStringContainsString('HOSSZU-',$text);
        }
        $f['stock']->update(['quantity'=>0]);
        $text=$this->text($this->get(route('reports.stock-statistics',['warehouse_id'=>$f['target']->getKey()]))->assertOk()->getContent(),'statistics-zero');
        $this->assertStringContainsString('Nincs fizikai készlet.',$text);
        // The known amount is zero; its percentage of a zero total is undefined (0/0), not a missing stock value.
        foreach(['Tárhelyen','Elkülönítve','Összekészítve','Betárolásra vár'] as $label)
            $this->assertMatchesRegularExpression('/'.preg_quote($label,'/').'\s+0 db/u',$text);
    }
    public function test_dependent_options_are_ineffective_without_the_parent_and_network_choice_is_preserved(): void
    {
        $f=$this->fixture();
        foreach(['stock-statistics','stock-shortages','replenishment'] as $type){
            $off=array_fill_keys(\App\Support\ReportPdfOptions::contentBlocks($type),0);
            foreach(\App\Support\ReportPdfOptions::dependencies($type) as $child=>$parent)$off[$child]=1;
            $this->getJson(route('reports.'.$type,['stock'=>$f['stock']->id]+$off))->assertUnprocessable()->assertJsonValidationErrors('sections');
        }
        $captured=[];View::composer('pdf.stock-statistics',function($v)use(&$captured){$captured=$v->getData();});
        $text=$this->text($this->get(route('reports.stock-statistics',['scope'=>'network','distribution_group'=>'warehouse']))->assertOk()->getContent(),'network-summary');
        $this->assertSame('warehouse',$captured['options']['distribution_group']);
        $this->assertStringContainsString('nem raktárankénti megoszlás',$text);
        $this->get(route('reports.stock-statistics',['scope'=>'network']))->assertOk();$this->assertSame('category',$captured['options']['distribution_group']);
        $this->get(route('reports.stock-statistics',['scope'=>'network','group'=>'']))->assertOk();$this->assertSame('category',$captured['options']['distribution_group']);
        $text=$this->text($this->get(route('reports.stock-statistics',['show_summary'=>0,'show_value'=>1,'distribution_metric'=>'stock_value']))->assertOk()->getContent());
        $this->assertStringContainsString('Készletmegoszlás',$text);$this->assertFalse((bool)$captured['options']['show_value']);
    }

    public function test_twenty_eight_shortages_end_in_data_not_a_detached_explanation(): void
    {
        $f=$this->fixture();
        for($i=0;$i<28;$i++){
            $p=Product::create(['product_name'=>'Nyomtatási hiány '.sprintf('%02d',$i),'sku'=>'PRINT28-'.sprintf('%02d',$i),'price'=>1,'category_id'=>$f['category']->getKey()]);
            Stock::create(['product_id'=>$p->getKey(),'warehouse_id'=>$f['target']->getKey(),'quantity'=>1,'min_quantity'=>30]);
        }
        foreach(['portrait','landscape'] as $orientation)foreach([0,1] as $incoming)foreach([0,1] as $notes){
            $text=$this->text($this->get(route('reports.stock-shortages',['search'=>'PRINT28','orientation'=>$orientation,'show_incoming'=>$incoming,'show_notes'=>$notes]))->assertOk()->getContent(),'rows28-'.$orientation.'-'.$incoming.'-'.$notes);
            $pages=array_values(array_filter(explode("\f",$text),fn($p)=>trim($p)!==''));
            $this->assertStringContainsString('PRINT28-',end($pages));
            foreach($pages as $page)if(str_contains($page,'PRINT28-'))$this->assertStringContainsString('Kitárolható',$page);
            $this->assertStringContainsString('A hiány a jelenlegi',$pages[0]);
            foreach(range(0,27) as $i)$this->assertStringContainsString('PRINT28-'.sprintf('%02d',$i),$text);
        }
    }

}
