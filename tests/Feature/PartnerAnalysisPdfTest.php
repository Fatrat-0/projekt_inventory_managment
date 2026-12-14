<?php

namespace Tests\Feature;

use App\Models\{Category,InventoryMovement,Partner,Product,Stock,User,Warehouse};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PartnerAnalysisPdfTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(): array
    {
        $this->actingAs($admin=User::factory()->create(['role'=>'admin']));
        $warehouse=Warehouse::create(['warehouse_name'=>'Látható raktár']);$secret=Warehouse::create(['warehouse_name'=>'Idegen raktár']);
        $category=Category::create(['category_name'=>'Partnerág']);$child=Category::create(['category_name'=>'Leszármazott','parent_id'=>$category->getKey()]);
        $product=Product::create(['product_name'=>'Kapcsolt termék','sku'=>'PARTNER-P','price'=>2,'category_id'=>$child->getKey()]);
        Stock::create(['product_id'=>$product->getKey(),'warehouse_id'=>$warehouse->getKey(),'quantity'=>100]);
        $partners=[];foreach(['customer','supplier','both'] as $type)$partners[$type]=Partner::create(['name'=>'Partner '.$type,'type'=>$type,'email'=>'private-'.$type.'@example.test','phone'=>'private-phone','contact_name'=>'Titkos kapcsolattartó']);
        return compact('admin','warehouse','secret','category','child','product','partners');
    }
    private function movement(array $f,string $type,int $quantity,?Partner $partner=null,array $extra=[]): InventoryMovement
    {
        return InventoryMovement::forceCreate(array_replace(['product_id'=>$f['product']->getKey(),'warehouse_id'=>$f['warehouse']->getKey(),'user_id'=>$f['admin']->id,'type'=>$type,'quantity'=>$quantity,'partner_id'=>$partner?->id,'created_at'=>'2026-03-29 12:00:00'],$extra));
    }
    private function url(array $query=[]): string {return route('partners.statistics',$query+['date_from'=>'2026-03-28','date_to'=>'2026-03-30']);}

    private function pdf(array $q=[]): string
    {
        $r=$this->get(route('reports.partner-statistics',$q+['date_from'=>'2026-03-28','date_to'=>'2026-03-30']))->assertOk()->assertHeader('content-type','application/pdf');
        $this->assertStringContainsString('no-store',$r->headers->get('Cache-Control'));$this->assertStringStartsWith('%PDF-',$r->getContent());
        $file=tempnam(sys_get_temp_dir(),'partner-pdf-');try{file_put_contents($file,$r->getContent());$text=(new \Symfony\Component\Process\Process(['pdftotext','-layout','-enc','UTF-8',$file,'-']))->mustRun()->getOutput();}finally{unlink($file);}
        $this->assertDoesNotMatchRegularExpression('/@(if|endif|foreach|break)\b/u',$text);
        if(getenv('INVENTORY_PARTNER_PDF_QA')==='1'){$dir=storage_path('framework/testing/9d53-pdf-qa');if(!is_dir($dir))mkdir($dir);file_put_contents($dir.'/'.count(glob($dir.'/*.pdf')).'.pdf',$r->getContent());}
        return $text;
    }
    public function test_pdf_uses_screen_data_returns_and_minimal_projection(): void
    {
        $f=$this->fixture();$in=$this->movement($f,'in',10,$f['partners']['supplier']);$out=$this->movement($f,'out',7,$f['partners']['customer']);$this->movement($f,'in',2,null,['return_of_id'=>$out->id]);$this->movement($f,'out',3,null,['return_of_id'=>$in->id]);$this->movement($f,'out',50,null,['scrap_of_id'=>$out->id]);$f['partners']['supplier']->forceFill(['archived_at'=>now()])->save();
        $screen=$this->get($this->url())->assertOk()->viewData('analytics');$captured=[];\Illuminate\Support\Facades\View::composer('pdf.partner-statistics',function($v)use(&$captured){$captured=$v->getData();});
        foreach(['portrait','landscape'] as $orientation)foreach([0,1] as $preview){$text=$this->pdf(['orientation'=>$orientation,'preview'=>$preview,'show_details'=>1,'show_flow'=>1,'show_coverage'=>1,'document_title'=>str_repeat('Őrzött cím ',10)]);$this->assertEquals($screen,$captured['analytics']);foreach(['private-phone','Titkos kapcsolattartó','private-customer@example.test'] as $private)$this->assertStringNotContainsString($private,$text);$this->assertStringContainsString('Archivált',$text);}
    }
    public function test_children_empty_scope_and_all_independent_blocks(): void
    {
        $f=$this->fixture();$off=array_fill_keys(\App\Support\ReportPdfOptions::contentBlocks('partner-statistics'),0);
        $this->getJson(route('reports.partner-statistics',$off+['flow_return_in'=>1]))->assertUnprocessable();
        foreach(array_keys($off) as $block)$this->pdf(array_replace($off,[$block=>1]));
        $text=$this->pdf(['show_details'=>1,'search'=>'NINCS']);$this->assertStringContainsString('Nincs a részletes szűrésnek megfelelő partner.',$text);$this->assertStringNotContainsString('Partner / típus',$text);
        $text=$this->pdf(['type'=>'supplier','show_coverage'=>1]);$this->assertStringContainsString('nem rendelhetők a kiválasztáshoz',$text);
    }
    public function test_full_export_does_not_change_summary_and_has_stable_sort(): void
    {
        $f=$this->fixture();for($i=0;$i<32;$i++)Partner::create(['name'=>'Teljes partner '.sprintf('%03d',$i).' '.str_repeat('Hosszú név ',5),'type'=>'both']);
        $captured=[];\Illuminate\Support\Facades\View::composer('pdf.partner-statistics',function($v)use(&$captured){$captured=$v->getData();});
        foreach(['portrait','landscape'] as $orientation){$text=$this->pdf(['orientation'=>$orientation,'search'=>'Teljes partner','per_page'=>10,'page'=>2,'sort_by'=>'name','sort_dir'=>'desc','show_details'=>1]);$this->assertCount(32,$captured['detailRows']);$this->assertSame(35,$captured['analytics']['summary']['partners']);foreach(range(0,31) as $i)$this->assertStringContainsString('Teljes partner '.sprintf('%03d',$i),$text);}
    }
    public function test_direct_export_rechecks_role_warehouse_and_network_scope(): void
    {
        $f=$this->fixture();$worker=User::factory()->create(['role'=>'worker']);$worker->addWarehouseMembership($f['warehouse']->getKey(),['supervisor']);$this->actingAs($worker);$this->get(route('reports.partner-statistics'))->assertForbidden();
        $manager=User::factory()->create(['role'=>'manager']);$manager->addWarehouseMembership($f['warehouse']->getKey(),['requester']);$this->actingAs($manager);$this->pdf();$this->get(route('reports.partner-statistics',['scope'=>'network']))->assertForbidden();$this->get(route('reports.partner-statistics',['warehouse_id'=>$f['secret']->getKey()]))->assertNotFound();
        $manager->warehouseMemberships()->delete();$this->get(route('reports.partner-statistics'))->assertForbidden();
    }
    public function test_partner_labels_disambiguation_and_flow_chunk_ranges(): void
    {
        $f=$this->fixture();$this->movement($f,'in',10,$f['partners']['supplier']);$this->movement($f,'in',5,$f['partners']['both']);
        $q=['show_summary'=>0,'show_rankings'=>1,'show_flow'=>1,'show_coverage'=>1,'show_details'=>1,'date_from'=>'2026-03-01','date_to'=>'2026-03-30'];
        $text=$this->pdf($q);$flat=preg_replace('/\s+/u',' ',$text);
        $this->assertStringContainsString('Partnerhez rendelt mennyiség aránya',$flat);$this->assertStringContainsString('Könyvelési sorok / termékfajták',$flat);
        foreach(['1/3. diagramszakasz','2/3. diagramszakasz','3/3. diagramszakasz','03.01','03.30'] as $label)$this->assertStringContainsString($label,$text);
        $rankOnly=$this->pdf(array_replace($q,['show_flow'=>0,'show_coverage'=>0,'show_details'=>0]));$this->assertStringNotContainsString(' · #',$rankOnly);
        $f['partners']['both']->update(['name'=>$f['partners']['supplier']->name]);
        $duplicates=$this->pdf(array_replace($q,['show_flow'=>0,'show_coverage'=>0,'show_details'=>0]));
        foreach(['supplier','both'] as $type)$this->assertStringContainsString('#'.$f['partners'][$type]->id,$duplicates);
    }

    public function test_report_cost_is_measured_without_per_partner_queries(): void
    {
        $f=$this->fixture();$measurements=[];$counts=[];
        foreach([6,80] as $size){for($i=Partner::count();$i<$size;$i++){$partner=Partner::create(['name'=>'Mérési partner '.$i,'type'=>'both']);$this->movement($f,'in',2147483647,$partner);$this->movement($f,'out',5,$partner);}
        foreach(['summary','all'] as $variant)foreach([3,400] as $days){
            $render=null;\Illuminate\Support\Facades\View::composer('pdf.partner-statistics',function()use(&$render){$render=microtime(true);});
            DB::enableQueryLog();DB::flushQueryLog();memory_reset_peak_usage();$start=microtime(true);
            $q=['date_from'=>'2026-03-28','date_to'=>\Carbon\CarbonImmutable::parse('2026-03-28')->addDays($days-1)->toDateString(),'show_rankings'=>$variant==='all'?1:0,'show_flow'=>$variant==='all'?1:0,'show_details'=>$variant==='all'?1:0,'show_coverage'=>$variant==='all'?1:0];
            $r=$this->get(route('reports.partner-statistics',$q))->assertOk();$finish=microtime(true);$queries=count(DB::getQueryLog());DB::disableQueryLog();$counts[$size][$variant][$days]=$queries;
            $file=tempnam(sys_get_temp_dir(),'partner-perf-');try{file_put_contents($file,$r->getContent());$info=(new \Symfony\Component\Process\Process(['pdfinfo',$file]))->mustRun()->getOutput();preg_match('/^Pages:\s*(\d+)/m',$info,$m);}finally{unlink($file);}
            if(getenv('INVENTORY_PARTNER_PDF_QA')==='1')file_put_contents(storage_path('framework/testing/9d53-pdf-qa/performance-'.$size.'-'.$variant.'-'.$days.'.pdf'),$r->getContent());
            $measurements[]=['partners'=>$size,'variant'=>$variant,'days'=>$days,'queries'=>$queries,'read_ms'=>round(($render-$start)*1000,2),'render_ms'=>round(($finish-$render)*1000,2),'peak_mb'=>memory_get_peak_usage(true)/1048576,'pages'=>(int)$m[1]];
        }}
        foreach(['summary','all'] as $v)foreach([3,400] as $d)$this->assertSame($counts[6][$v][$d],$counts[80][$v][$d]);
        file_put_contents(storage_path('framework/testing/9d53-performance.json'),json_encode($measurements,JSON_PRETTY_PRINT));
    }
}
