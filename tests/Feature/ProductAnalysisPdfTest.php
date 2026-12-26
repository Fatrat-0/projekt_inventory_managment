<?php
namespace Tests\Feature;

use App\Models\{Category,Product,Stock,User,Warehouse,InventoryMovement};
use App\Support\{AbcClassification,ReportPdfOptions};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,View};
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ProductAnalysisPdfTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->actingAs($admin=User::factory()->create(['role'=>'admin']));
        $category=null;for($i=0;$i<6;$i++)$category=Category::create(['category_name'=>'Kategóriaág '.$i,'parent_id'=>$category?->getKey()]);
        [$own,$foreign]=Warehouse::factory()->count(2)->create()->all();$foreign->update(['warehouse_name'=>'TILTOTT-RAKTÁR-88371']);
        $products=[];
        foreach([80,15,5,0] as $i=>$price){
            $p=Product::create(['product_name'=>'Elemzett próba '.$i,'sku'=>'PDF-PRODUCT-'.$i,'price'=>$price,'category_id'=>$category->getKey()]);
            Stock::create(['product_id'=>$p->getKey(),'warehouse_id'=>$own->getKey(),'quantity'=>1,'min_quantity'=>0]);$products[]=$p;
        }
        Stock::create(['product_id'=>$products[0]->getKey(),'warehouse_id'=>$foreign->getKey(),'quantity'=>11]);
        InventoryMovement::create(['product_id'=>$products[0]->getKey(),'warehouse_id'=>$own->getKey(),'user_id'=>$admin->id,'type'=>'out','quantity'=>2]);
        return compact('admin','category','own','foreign','products');
    }

    private function pdf(string $route,array $query=[],?string $qa=null): string
    {
        $response=$this->get(route($route,$query))->assertOk()->assertHeader('content-type','application/pdf')->assertHeader('X-Content-Type-Options','nosniff');
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $this->assertStringContainsString(!empty($query['preview'])?'inline':'attachment',$response->headers->get('Content-Disposition'));
        $bytes=$response->getContent();$this->assertStringStartsWith('%PDF-',$bytes);
        if(getenv('INVENTORY_PRODUCT_PDF_QA')==='1' && $qa){$dir=storage_path('framework/testing/9d52-pdf-qa');if(!is_dir($dir))mkdir($dir);$this->assertSame(realpath(storage_path('framework/testing')),dirname(realpath($dir)));file_put_contents($dir.'/'.$qa.'.pdf',$bytes);}
        $file=tempnam(sys_get_temp_dir(),'product-pdf-');try{file_put_contents($file,$bytes);$text=(new Process(['pdftotext','-layout','-enc','UTF-8',$file,'-']))->mustRun()->getOutput();}finally{unlink($file);}
        $this->assertDoesNotMatchRegularExpression('/@(if|endif|foreach|endforeach|break|include)\b/u',$text);
        return $text;
    }

    public function test_summary_value_is_a_metric_card_and_normalized_title_is_pdf_metadata(): void
    {
        $f=$this->fixture();$metrics=[];
        View::composer('pdf.summary',function($v)use(&$metrics){$metrics=$v->getData()['metrics'];});
        $response=$this->get(route('reports.product-statistics',['warehouse_id'=>$f['own']->getKey(),'document_title'=>"  Árvíztűrő\t  összegzés  ",'show_summary'=>1,'show_rankings'=>0]))->assertOk();
        $html=view('pdf.summary',['metrics'=>$metrics,'options'=>['orientation'=>'portrait']])->render();
        $this->assertStringContainsString('metric-label">Fizikai készletérték, aktuális áron</div><div class="metric-value">100 Ft</div>',$html);
        $this->assertSame(6,substr_count($html,'class="metric-label"'));
        $file=tempnam(sys_get_temp_dir(),'pdf-title-');
        try {file_put_contents($file,$response->getContent());$info=(new Process(['pdfinfo','-enc','UTF-8',$file]))->mustRun()->getOutput();$this->assertMatchesRegularExpression('/^Title:\s+Árvíztűrő összegzés\r?$/mu',$info);}
        finally {unlink($file);}
        $this->assertSame('Termékstatisztika',\App\Support\PdfPresentation::title(['document_title'=>" \u{00a0}  "],'Termékstatisztika'));
        $this->assertSame('0',\App\Support\PdfPresentation::title(['document_title'=>'0'],'Termékstatisztika'));
        $this->getJson(route('reports.product-statistics',['document_title'=>str_repeat('Ő',121)]))->assertUnprocessable()->assertJsonValidationErrors('document_title');
    }

    public static function variants(): iterable
    {
        foreach(['product-statistics','product-abc'] as $type)foreach(['stock','issue'] as $basis)foreach(['portrait','landscape'] as $orientation)foreach([0,1] as $preview)yield "$type-$basis-$orientation-$preview"=>[$type,$basis,$orientation,$preview];
    }

    #[DataProvider('variants')]
    public function test_real_pdf_matches_the_screen_and_preserves_classification(string $type,string $basis,string $orientation,int $preview): void
    {
        $f=$this->fixture();$abc=$type==='product-abc';$q=['warehouse_id'=>$f['own']->getKey(),'basis'=>$basis,'orientation'=>$orientation,'preview'=>$preview,'document_title'=>str_repeat('Őrzött cím ',10),'show_abc'=>1,'show_abc_details'=>1];
        $screen=$this->get(route($abc?'products.abc':'products.statistics',$q))->assertOk();
        $captured=[];View::composer('pdf.product-analysis',function($v)use(&$captured){$captured=$v->getData();});
        $before=Stock::orderBy('id')->get()->toJson();$text=$this->pdf('reports.'.$type,$q,$type.'-'.$basis.'-'.$orientation);
        $this->assertSame($screen->viewData('classification'),$captured['classification']);$this->assertSame($screen->viewData('filters'),$captured['filters']);
        $this->assertSame($screen->viewData('all')->toArray(),$captured['all']->toArray());$this->assertSame($before,Stock::orderBy('id')->get()->toJson());
        $this->assertStringContainsString('PDF-PRODUCT-0',$text);$this->assertStringContainsString('Europe/Budapest',$text);$this->assertStringNotContainsString($f['foreign']->warehouse_name,$text);
        $this->assertSame($abc?$basis:'stock',$captured['filters']['basis']);
    }

    public function test_detail_filtering_sorting_and_pagination_never_reclassify_or_truncate_export(): void
    {
        $f=$this->fixture();for($i=0;$i<36;$i++){$p=Product::create(['product_name'=>'Hosszú magyar termék '.str_repeat('árvíztűrő ',5).$i,'sku'=>'ALL-PAGES-'.sprintf('%03d',$i),'price'=>'1.29','category_id'=>$f['category']->getKey()]);Stock::create(['product_id'=>$p->getKey(),'warehouse_id'=>$f['own']->getKey(),'quantity'=>$i+1]);}
        $q=['warehouse_id'=>$f['own']->getKey(),'per_page'=>10,'page'=>2,'search'=>'ALL-PAGES','sort_by'=>'sku','sort_dir'=>'desc','then_by'=>'quantity','then_dir'=>'asc','show_summary'=>0,'show_rankings'=>0,'show_abc'=>1,'show_abc_chart'=>0,'show_details'=>1];
        $base=$this->get(route('products.abc',['warehouse_id'=>$f['own']->getKey()]))->assertOk()->viewData('classification');
        $captured=[];View::composer('pdf.product-analysis',function($v)use(&$captured){$captured=$v->getData();});
        foreach(['portrait','landscape'] as $orientation){$text=$this->pdf('reports.product-abc',$q+['orientation'=>$orientation],'full-details-'.$orientation);$this->assertSame($base,$captured['classification']);foreach(range(0,35) as $i)$this->assertStringContainsString('ALL-PAGES-'.sprintf('%03d',$i),$text);$this->assertLessThan(strpos($text,'ALL-PAGES-000'),strpos($text,'ALL-PAGES-035'));$pages=array_filter(explode("\f",$text),fn($p)=>trim($p)!=='');foreach($pages as $page)if(str_contains($page,'ALL-PAGES-'))$this->assertStringContainsString('Kitárolható',$page);}
        $this->pdf('reports.product-abc',array_replace($q,['search'=>'','class'=>'B','show_abc_details'=>1]));$this->assertSame($base,$captured['classification']);$this->assertTrue($captured['detailRows']->every(fn($i)=>$i['class']==='B'));$this->assertSame(count($base['items']),$captured['all']->count());
    }

    public function test_child_only_empty_and_manipulated_options_cannot_generate_content(): void
    {
        $f=$this->fixture();foreach(['product-statistics','product-abc'] as $type){$q=array_fill_keys(ReportPdfOptions::contentBlocks($type),0)+['show_value'=>1,'show_abc_chart'=>1,'show_abc_details'=>1,'flow_scrap'=>1];$this->getJson(route('reports.'.$type,$q))->assertUnprocessable()->assertJsonValidationErrors('sections');}
        $this->getJson(route('reports.product-abc',['a'=>95,'b'=>80]))->assertUnprocessable()->assertJsonValidationErrors('thresholds');
        $this->getJson(route('reports.product-statistics',['show_flow'=>'yes']))->assertUnprocessable();
    }

    public function test_abc_only_and_each_independent_block_work_and_empty_results_have_no_detail_headers(): void
    {
        $f=$this->fixture();$off=array_fill_keys(ReportPdfOptions::contentBlocks('product-statistics'),0);
        foreach(array_keys($off) as $block){$text=$this->pdf('reports.product-statistics',array_replace($off,[$block=>1,'warehouse_id'=>$f['own']->getKey()]),'only-'.$block);$this->assertStringContainsString('Termékstatisztika',$text);}
        $text=$this->pdf('reports.product-abc',['warehouse_id'=>$f['own']->getKey(),'search'=>'NINCS','show_details'=>1],'empty-details');$this->assertStringContainsString('Nincs a kiválasztott szűrésnek megfelelő termék.',$text);$this->assertStringNotContainsString('Termék / cikkszám / kategória',$text);$this->assertStringContainsString('100 Ft',$text);
        InventoryMovement::query()->delete();Stock::query()->delete();Product::query()->delete();$text=$this->pdf('reports.product-abc',[],'empty-scope');$this->assertStringContainsString('Nulla vagy ismeretlen teljes értéknél',$text);
    }

    public function test_worker_financial_data_and_foreign_details_are_not_exported(): void
    {
        $f=$this->fixture();$worker=User::factory()->create(['role'=>'worker']);$worker->addWarehouseMembership($f['own']->getKey(),['supervisor']);$this->actingAs($worker);
        $q=['scope'=>'local','show_value'=>1,'show_abc'=>1,'show_abc_chart'=>1,'show_abc_details'=>1,'show_details'=>1,'show_flow'=>1];
        foreach([0,1] as $preview){$text=$this->pdf('reports.product-statistics',$q+['preview'=>$preview],'worker-'.$preview);foreach(['Ft','80%','95%','TILTOTT-RAKTÁR-88371','A osztály'] as $forbidden)$this->assertStringNotContainsString($forbidden,$text);}
        foreach(['reports.product-statistics','reports.product-abc'] as $route){$this->get(route($route,['warehouse_id'=>$f['foreign']->getKey()]))->assertStatus($route==='reports.product-abc'?403:404);$this->get(route($route,['scope'=>'network']))->assertForbidden();}
        foreach(['requester','dispatch_operator','receiving_operator'] as $role){$worker->warehouseMemberships()->first()->syncRoles([$role]);$this->get(route('reports.product-statistics'))->assertForbidden();}
    }

    public function test_manager_network_has_only_product_totals_and_next_request_rechecks_access(): void
    {
        $f=$this->fixture();$manager=User::factory()->create(['role'=>'manager']);$this->actingAs($manager);
        $text=$this->pdf('reports.product-statistics',['scope'=>'network','show_details'=>1,'show_abc'=>1],'network');$this->assertStringContainsString('Teljes raktárhálózat',$text);$this->assertStringNotContainsString($f['foreign']->warehouse_name,$text);
        $this->get(route('reports.product-statistics',['scope'=>'local']))->assertForbidden();$this->get(route('reports.product-statistics',['scope'=>'network','warehouse_id'=>$f['foreign']->getKey()]))->assertForbidden();
        $manager->update(['role'=>'worker']);$this->get(route('reports.product-statistics'))->assertForbidden();$this->get(route('reports.product-abc'))->assertForbidden();
        User::whereKey($manager->id)->update(['deactivated_at'=>now()]);$this->get(route('reports.product-statistics'))->assertUnauthorized()->assertJsonPath('reason','security_change');
    }

    public function test_ties_zero_and_unknown_classifications_render_without_invented_classes(): void
    {
        $f=$this->fixture();$captured=$this->get(route('products.abc',['warehouse_id'=>$f['own']->getKey()]))->assertOk()->viewData('classification');
        $this->assertSame(['A','B','C','zero'],array_column($captured['items'],'class'));
        View::composer('pdf.product-analysis',function($v){$data=$v->getData();$items=$data['classification']['items'];$items[0]['value']=null;$classification=AbcClassification::classify($items);$v->with('classification',$classification)->with('all',collect($classification['items']))->with('abcChart',\App\Support\ProductAnalysisPresentation::abc($classification,'80','95'));});
        $text=$this->pdf('reports.product-abc',[],'unknown');$this->assertStringContainsString('Nem állapítható meg',$text);$this->assertStringContainsString('nincs értelmezhető ABC-görbe',$text);
    }

    public function test_equal_values_cross_the_threshold_together_and_a_single_product_is_not_split(): void
    {
        $f=$this->fixture();foreach($f['products'] as $p)$p->update(['price'=>50]);
        $captured=[];View::composer('pdf.product-analysis',function($v)use(&$captured){$captured=$v->getData();});
        $this->pdf('reports.product-abc',['warehouse_id'=>$f['own']->getKey(),'show_abc_details'=>1],'ties');
        $this->assertSame(['A','A','A','A'],array_column($captured['classification']['items'],'class'));
        $this->pdf('reports.product-abc',['warehouse_id'=>$f['own']->getKey(),'product_id'=>$f['products'][0]->getKey()],'single-product');
        $this->assertCount(1,$captured['classification']['items']);$this->assertSame('A',$captured['classification']['items'][0]['class']);
    }

    public function test_all_flow_series_and_zero_periods_use_the_screen_timeline(): void
    {
        $f=$this->fixture();$q=['warehouse_id'=>$f['own']->getKey(),'show_summary'=>0,'show_rankings'=>0,'show_flow'=>1,'date_from'=>'2026-03-29','date_to'=>'2026-03-30'];
        foreach(array_keys(\App\Queries\ProductAnalytics::FLOW_LABELS) as $key)$q['flow_'.$key]=1;
        $screen=$this->get(route('products.statistics',$q))->assertOk()->viewData('flowChart');
        $captured=[];View::composer('pdf.product-analysis',function($v)use(&$captured){$captured=$v->getData();});
        $text=$this->pdf('reports.product-statistics',$q,'all-flow');$this->assertSame($screen,$captured['flowChart']);$this->assertCount(2,$captured['flowChart']);
        foreach(\App\Queries\ProductAnalytics::FLOW_LABELS as $label)$this->assertStringContainsString($label,$text);
        foreach($captured['flowChart'] as $row)$this->assertSame(0,array_sum($row['flows']));
    }

    public function test_small_and_larger_reports_have_constant_queries_and_measured_render_cost(): void
    {
        $f=$this->fixture();$measurements=[];$counts=[];
        foreach([8,120] as $size){
            for($i=Product::count();$i<$size;$i++){$p=Product::create(['product_name'=>'Mérési termék '.$i,'sku'=>'PERF-PRODUCT-'.$i,'price'=>'17.29','category_id'=>$f['category']->getKey()]);Stock::create(['product_id'=>$p->getKey(),'warehouse_id'=>$f['own']->getKey(),'quantity'=>$i+1]);}
            foreach(['summary','details'] as $variant){
                $renderStart=null;View::composer('pdf.product-analysis',function()use(&$renderStart){$renderStart=microtime(true);});
                DB::enableQueryLog();DB::flushQueryLog();memory_reset_peak_usage();$start=microtime(true);
                $q=['warehouse_id'=>$f['own']->getKey(),'show_summary'=>1,'show_rankings'=>0,'show_flow'=>0,'show_abc'=>0,'show_details'=>(int)($variant==='details')];
                $response=$this->get(route('reports.product-statistics',$q))->assertOk();$finish=microtime(true);$queries=count(DB::getQueryLog());DB::disableQueryLog();
                $counts[$size][$variant]=$queries;$bytes=$response->getContent();$this->assertNotNull($renderStart);
                $file=tempnam(sys_get_temp_dir(),'product-perf-');try{file_put_contents($file,$bytes);$info=(new Process(['pdfinfo',$file]))->mustRun()->getOutput();preg_match('/^Pages:\s*(\d+)/m',$info,$match);}finally{unlink($file);}
                $measurements[]=['products'=>$size,'variant'=>$variant,'sql_queries'=>$queries,'read_ms'=>round(($renderStart-$start)*1000,2),'render_ms'=>round(($finish-$renderStart)*1000,2),'peak_mb'=>round(memory_get_peak_usage(true)/1048576,2),'pages'=>(int)$match[1],'bytes'=>strlen($bytes)];
                if(getenv('INVENTORY_PRODUCT_PDF_QA')==='1')file_put_contents(storage_path('framework/testing/9d52-pdf-qa/performance-'.$size.'-'.$variant.'.pdf'),$bytes);
            }
        }
        foreach(['summary','details'] as $variant)$this->assertLessThanOrEqual($counts[8][$variant]+1,$counts[120][$variant]);
        file_put_contents(storage_path('framework/testing/9d52-performance.json'),json_encode($measurements,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    }
}
