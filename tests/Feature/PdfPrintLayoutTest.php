<?php

namespace Tests\Feature;

use App\Models\{InventoryTransfer, Shipment, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Optional QA output contains actual HTTP PDFs, always from an isolated test database. */
class PdfPrintLayoutTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Support\ChecksPdfSignatureGeometry;

    protected function setUp(): void
    {
        parent::setUp();$this->trackSignatureGeometry();
    }

    private function savePdf(string $name, string $route, array $parameters = []): void
    {
        $this->signatureFrames=[];
        $response = $this->get(route($route, $parameters))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSignatureGeometry();
        if(array_key_exists('show_signatures',$parameters))$this->assertCount($parameters['show_signatures']?2:0,$this->signatureFrames['signature-line']??[]);
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        if ($name === 'unknown-warehouse-landscape') $this->assertSingleDistributionDoesNotLeaveItsTitleBehind($response->getContent());
        $directory = getenv('INVENTORY_PDF_QA_DIR');
        if (!$directory) return;
        $root = realpath(storage_path('framework/testing'));
        $this->assertMatchesRegularExpression('/^pdf-qa-9c31-[a-z]+$/D', $directory);
        $target = $root.DIRECTORY_SEPARATOR.$directory;
        if (!is_dir($target)) mkdir($target);
        $this->assertSame($root, dirname(realpath($target)));
        file_put_contents($target.DIRECTORY_SEPARATOR.$name.'.pdf', $response->getContent());
    }

    private function assertSingleDistributionDoesNotLeaveItsTitleBehind(string $bytes): void
    {
        $file = tempnam(sys_get_temp_dir(),'inventory-print-pagination-');
        try {
            file_put_contents($file,$bytes);
            $binary = (new \Symfony\Component\Process\ExecutableFinder)->find('pdftotext');
            $text = (new \Symfony\Component\Process\Process([$binary,'-enc','UTF-8',$file,'-']))->mustRun()->getOutput();
            foreach (explode("\f",$text) as $page) {
                $headerCount = substr_count($page,'Raktári statisztika') > 1 ? 1 : 0;
                $hasData = substr_count($page,'Nyomtatási próba – terhelési és üres állapot') > $headerCount;
                $hasTitle = str_contains($page,'Készletmegoszlás');
                if ($hasTitle || $hasData) $this->assertSame($hasTitle,$hasData,'A megoszlás címe és első sora külön oldalra került.');
            }
        } finally { unlink($file); }
    }

    public function test_all_fifteen_document_types_render_from_isolated_demonstration_data(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(12));
        $this->seed();
        $this->actingAs($admin = User::where('email','admin@raktar.hu')->sole());
        $shipment = Shipment::where('reference','4/A bemutató – Kapacitás rendben')->sole();
        $intent = $shipment->intentAssignments()->active()->firstOrFail()->intent;
        foreach (['portrait','landscape'] as $orientation) {
            $this->savePdf('category-'.$orientation,'reports.category',['orientation'=>$orientation]);
            $this->savePdf('category-full-'.$orientation,'reports.category',['orientation'=>$orientation,'show_minimums'=>1,'show_transit'=>1]);
            $this->savePdf('warehouse-'.$orientation,'warehouses.statistics-pdf',['orientation'=>$orientation]);
        }
        foreach (['inventory'=>'export.inventory','stock'=>'reports.stock','movements'=>'export.movements','quality'=>'reports.quality','intents'=>'reports.intents'] as $name=>$route) $this->savePdf($name,$route);
        $this->savePdf('warehouse-inventory','warehouses.inventory-pdf',['warehouse'=>$shipment->origin_warehouse_id]);
        $this->savePdf('blind-inventory','export.inventory',['blind_mode'=>1,'show_prices'=>1,'show_count_col'=>1]);
        $this->savePdf('picking','reports.picking',['transferIntent'=>$intent]);
        $this->savePdf('loading','shipments.pdf',['shipment'=>$shipment]);
        $this->savePdf('manifest-draft','reports.manifest',['shipment'=>$shipment]);
        $this->postJson(route('shipment-plans.dispatch.store',$shipment),['operation_key'=>(string)Str::uuid(),'version'=>$shipment->version,'confirmed'=>true])->assertOk();
        $transit = $shipment->transitItems()->where('dispatched_quantity',200)->sole();
        $stop = $transit->stop;
        $receipt = $this->postJson(route('shipment-plans.stops.receipts.store',[$shipment,$stop]),['operation_key'=>(string)Str::uuid(),'version'=>$stop->receiving_version,'confirmed'=>true,'items'=>[['transit_item_id'=>$transit->id,'quantity'=>20]]])->assertCreated();
        $item = $receipt->json('items.0.id');
        $manual = $this->postJson(route('movements.store'),['type'=>'in','product_id'=>$transit->product_id,'warehouse_id'=>$stop->warehouse_id,'quantity'=>12,'confirmed'=>true,'request_key'=>(string)Str::uuid()])->assertCreated()->json('batch.id');
        $before = DB::table('stocks')->orderBy('id')->get()->toJson();
        $this->savePdf('receiving','reports.receiving',['shipment'=>$shipment,'stop'=>$stop]);
        $this->savePdf('putaway','reports.putaway',['item'=>$item]);
        $this->savePdf('manual-putaway','reports.manual-putaway',['batch'=>$manual]);
        $this->savePdf('manifest-partial','reports.manifest',['shipment'=>$shipment]);
        $transfer = InventoryTransfer::create(['product_id'=>$transit->product_id,'from_warehouse_id'=>$shipment->origin_warehouse_id,'to_warehouse_id'=>$stop->warehouse_id,'quantity'=>2,'status'=>'pending','user_id'=>$admin->id]);
        $this->savePdf('legacy-transfer','export.transfer',['transfer'=>$transfer]);
        foreach (['inventory'=>'export.inventory','movements'=>'export.movements','quality'=>'reports.quality'] as $name=>$route) {
            $this->savePdf($name.'-landscape',$route,['orientation'=>'landscape']);
        }
        foreach (['stock'=>'reports.stock','intents'=>'reports.intents'] as $name=>$route) $this->savePdf($name.'-portrait',$route,['orientation'=>'portrait']);
        $this->savePdf('blind-inventory-landscape','export.inventory',['orientation'=>'landscape','blind_mode'=>1,'show_prices'=>1,'show_count_col'=>1]);
        $this->savePdf('warehouse-inventory-landscape','warehouses.inventory-pdf',['warehouse'=>$shipment->origin_warehouse_id,'orientation'=>'landscape']);
        $this->savePdf('picking-landscape','reports.picking',['transferIntent'=>$intent,'orientation'=>'landscape']);
        $this->savePdf('loading-landscape','shipments.pdf',['shipment'=>$shipment,'orientation'=>'landscape']);
        $this->savePdf('receiving-landscape','reports.receiving',['shipment'=>$shipment,'stop'=>$stop,'orientation'=>'landscape']);
        $this->savePdf('putaway-landscape','reports.putaway',['item'=>$item,'orientation'=>'landscape']);
        $this->savePdf('manual-putaway-landscape','reports.manual-putaway',['batch'=>$manual,'orientation'=>'landscape']);
        $this->savePdf('manifest-partial-landscape','reports.manifest',['shipment'=>$shipment,'orientation'=>'landscape']);
        foreach(['portrait','landscape'] as $orientation)foreach([0,1] as $enabled) {
            $params=['orientation'=>$orientation,'show_signatures'=>$enabled];
            $suffix=$orientation.'-signatures-'.$enabled;
            $this->savePdf('inventory-'.$suffix,'export.inventory',$params);
            $this->savePdf('warehouse-inventory-'.$suffix,'warehouses.inventory-pdf',['warehouse'=>$shipment->origin_warehouse_id]+$params);
            $this->savePdf('loading-'.$suffix,'shipments.pdf',['shipment'=>$shipment]+$params);
            $this->savePdf('picking-'.$suffix,'reports.picking',['transferIntent'=>$intent]+$params);
        }
        $this->assertSame($before,DB::table('stocks')->orderBy('id')->get()->toJson());
    }

    public function test_extreme_names_empty_and_overloaded_reports_render(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin']));
        $warehouse=\App\Models\Warehouse::create(['warehouse_name'=>'Nyomtatási próba – terhelési és üres állapot']);
        $this->savePdf('empty-category','reports.category');
        $this->savePdf('empty-warehouse','warehouses.statistics-pdf');
        $root=\App\Models\Category::create(['category_name'=>mb_substr('Különösen hosszú magyar kategórianév – '.str_repeat('Árvíztűrő tükörfúrógépek ',4),0,100),'aggregate_min_stock'=>200]);
        foreach (range(1,45) as $n) {
            $child=\App\Models\Category::create(['category_name'=>'Alkategória '.sprintf('%02d',$n).' – '.str_repeat('Precíziós készülékek ',3),'parent_id'=>$root->getKey(),'aggregate_min_stock'=>$n%3===0 ? null : ($n%2===0 ? 0 : 20)]);
            $product=\App\Models\Product::create(['category_id'=>$child->getKey(),'sku'=>'QA-PRINT-'.$n,'product_name'=>mb_substr('Hosszú őrségi termék '.str_repeat('tartozék ',7).$n,0,100),'price'=>$n===1?'99999999.99':'0.29']);
            $stock=\App\Models\Stock::create(['warehouse_id'=>$warehouse->getKey(),'product_id'=>$product->getKey(),'quantity'=>$n===1?2000000000:$n]);
            if ($n===1) {
                $bin=$warehouse->storageLocations()->create(['code'=>'QA-OVERLOAD','name'=>'Túlterhelt tároló','kind'=>'pallet','max_weight_grams'=>1000,'max_pallet_slots'=>1]);
                $bin->placements()->create(['stock_id'=>$stock->id,'quantity'=>2,'cargo_weight_grams'=>2500,'pallet_slots'=>2]);
            }
        }
        foreach (['portrait','landscape'] as $orientation) {
            $this->savePdf('long-'.$orientation,'reports.category',['orientation'=>$orientation,'category_id'=>$root->getKey(),'show_minimums'=>1,'show_transit'=>1,'document_title'=>str_repeat('Őrségi statisztikai összesítő ',4)]);
            $this->savePdf('overload-'.$orientation,'warehouses.statistics-pdf',['orientation'=>$orientation,'warehouse_id'=>$warehouse->getKey()]);
        }
        $this->savePdf('distribution-only','reports.category',['category_id'=>$root->getKey(),'show_summary'=>0,'show_composition'=>0,'show_distribution'=>1,'show_alerts'=>0,'show_details'=>0]);
        $this->savePdf('summary-only','reports.category',['show_summary'=>1,'show_composition'=>0,'show_distribution'=>0,'show_alerts'=>0,'show_details'=>0]);
        // Deliberately inconsistent isolated data must remain visibly unknown, never a fake zero.
        $bin->placements()->create(['stock_id'=>$stock->id,'quantity'=>60,'cargo_weight_grams'=>100,'pallet_slots'=>0]);
        foreach (['portrait','landscape'] as $orientation) {
            $this->savePdf('unknown-category-'.$orientation,'reports.category',['orientation'=>$orientation,'category_id'=>$root->getKey()]);
            $this->savePdf('unknown-warehouse-'.$orientation,'warehouses.statistics-pdf',['orientation'=>$orientation,'warehouse_id'=>$warehouse->getKey()]);
        }
    }
}
