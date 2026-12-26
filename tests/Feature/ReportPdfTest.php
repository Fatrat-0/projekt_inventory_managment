<?php

namespace Tests\Feature;

use App\Models\{Category, InventoryMovement, Product, Stock, TransferIntent, User, Warehouse};
use App\Queries\StockListing;
use App\Services\{InventoryService, TransferIntentService, TransferStockReservationService, WarehouseTransferTaskService};
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\{ExecutableFinder, Process};
use Tests\TestCase;

class ReportPdfTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(int $quantity = 100): array
    {
        $this->actingAs($admin = User::factory()->create(['role'=>'admin']));
        $category = Category::create(['category_name'=>'Őrzött áruk és különleges gyűjtőcikkek', 'aggregate_min_stock'=>110]);
        $product = Product::create(['product_name'=>'Árvíztűrő tükörfúrógép', 'sku'=>'PDF-ARVIZ', 'price'=>'0.29', 'category_id'=>$category->getKey()]);
        $warehouse = Warehouse::create(['warehouse_name'=>'Központi őrzött raktár']);
        $stock = Stock::create(['product_id'=>$product->getKey(), 'warehouse_id'=>$warehouse->getKey(), 'quantity'=>$quantity, 'quarantined_quantity'=>10, 'min_quantity'=>95]);
        return compact('admin','category','product','warehouse','stock');
    }

    protected function pdfText(string $bytes, bool $layout = false): string
    {
        $this->assertStringStartsWith('%PDF-', $bytes);
        $binary = (new ExecutableFinder)->find('pdftotext');
        $this->assertNotNull($binary, 'A dokumentumtartalmi teszthez Poppler pdftotext szükséges.');
        $file = tempnam(sys_get_temp_dir(), 'inventory-pdf-test-');
        try {
            file_put_contents($file, $bytes);
            $process = new Process(array_values(array_filter([$binary, $layout ? '-layout' : null, '-enc', 'UTF-8', $file, '-'])));
            $process->mustRun();
            return $process->getOutput();
        } finally { unlink($file); }
    }

    public function test_stock_report_uses_screen_metrics_and_all_filtered_rows_in_order(): void
    {
        $f = $this->fixture();
        for ($i=0; $i<29; $i++) {
            $product = Product::create(['product_name'=>'Árvíztűrő hosszú magyar terméknév '.sprintf('%02d', $i), 'sku'=>'PDF-LIST-'.$i, 'price'=>'0.29', 'category_id'=>$f['category']->getKey()]);
            Stock::create(['product_id'=>$product->getKey(), 'warehouse_id'=>$f['warehouse']->getKey(), 'quantity'=>$i]);
        }
        $query = ['search'=>'PDF-LIST', 'sort_by'=>'quantity', 'sort_dir'=>'desc', 'page'=>2, 'per_page'=>10];
        $bytes = $this->get(route('reports.stock', $query))->assertOk()->assertHeader('content-type','application/pdf')->getContent();
        $text = $this->pdfText($bytes);
        foreach (['PDF-LIST-28','PDF-LIST-0','29 készletsor'] as $label) {
            $this->assertStringContainsString($label, $text);
        }
        $this->assertLessThan(strpos($text, 'PDF-LIST-0'), strpos($text, 'PDF-LIST-28'));
        $this->assertStringNotContainsString('PDF-ARVIZ', $text);
        $this->assertStringContainsString('117,74 Ft', preg_replace('/\s+/u',' ', $text));
        $this->assertGreaterThanOrEqual(2, substr_count($text, "\f"));
        $this->assertGreaterThanOrEqual(2, substr_count($text, 'Termék / cikkszám')); // repeated header
    }

    public function test_stock_quantities_values_and_unknown_are_not_replaced_with_zero(): void
    {
        $f = $this->fixture();
        $bin = $f['warehouse']->storageLocations()->create(['code'=>'PDF-A', 'name'=>'Inaktív hely', 'kind'=>'shelf', 'active'=>false, 'max_weight_grams'=>100000]);
        $bin->placements()->create(['stock_id'=>$f['stock']->id,'quantity'=>20,'cargo_weight_grams'=>1000,'pallet_slots'=>0]);
        $listing = (new StockListing(new Request))->query()->sole();
        $this->assertSame(70, (int)$listing->pickable_quantity);
        $text = $this->pdfText($this->get(route('reports.stock'))->assertOk()->getContent());
        foreach (['Árvíztűrő tükörfúrógép','100 db','70 db','29 Ft','Minimum alatt','Elkülönített áruval'] as $label) $this->assertStringContainsString($label,$text);
        $bin->placements()->update(['quantity'=>150]);
        $text = $this->pdfText($this->get(route('reports.stock'))->assertOk()->getContent());
        $this->assertStringContainsString('Nem állapítható meg',$text);
        $this->assertStringContainsString('100 db',$text);
    }

    public function test_category_analysis_and_detail_filters_remain_separate_without_double_count(): void
    {
        $f = $this->fixture();
        $child = Category::create(['category_name'=>'Gyermekág', 'parent_id'=>$f['category']->getKey()]);
        $f['product']->update(['category_id'=>$child->getKey()]);
        $url = route('reports.category',['category_id'=>$f['category']->getKey(),'search'=>'nincs ilyen részletes kategória','distribution_metric'=>'stock_value']);
        $text = $this->pdfText($this->get($url)->assertOk()->getContent());
        $this->assertStringContainsString('100 db',$text);
        $this->assertStringContainsString('90 db',$text);
        $this->assertStringContainsString('29 Ft',$text);
        $this->assertStringContainsString('Nincs részletes találat.',$text);
        $this->assertStringContainsString('Gyermekág',$text); // upper distribution unaffected
        $this->assertStringNotContainsString('200 db',$text);
        $this->assertStringContainsString('kategóriaminimum',$text);
    }

    public function test_category_export_has_every_group_and_exact_small_positive_percentages(): void
    {
        $f = $this->fixture(2000000);
        for ($i=0;$i<18;$i++) {
            $child = Category::create(['category_name'=>'Rekeszcsoport '.sprintf('%02d',$i),'parent_id'=>$f['category']->getKey()]);
            $product = Product::create(['product_name'=>'Apró alkatrész '.$i,'sku'=>'SMALL-'.$i,'price'=>'0.01','category_id'=>$child->getKey()]);
            Stock::create(['product_id'=>$product->getKey(),'warehouse_id'=>$f['warehouse']->getKey(),'quantity'=>1]);
        }
        $text = $this->pdfText($this->get(route('reports.category',['category_id'=>$f['category']->getKey(),'show_details'=>0]))->assertOk()->getContent());
        $this->assertStringContainsString('Rekeszcsoport 17',$text);
        $this->assertStringContainsString('<0,01%',$text);
        $this->assertStringContainsString('580 000,18 Ft',preg_replace('/\s+/u',' ',$text));
    }

    public function test_preview_and_download_have_identical_text_with_same_state_and_orientation(): void
    {
        $this->fixture(); $this->freezeTime();
        foreach (['reports.stock','reports.category','warehouses.statistics-pdf','export.inventory','export.movements'] as $route) {
            $query = ['orientation'=>'landscape','document_title'=>'Őrségi ellenőrző riport'];
            $a = $this->get(route($route,$query))->assertOk()->assertHeader('content-type','application/pdf');
            $this->assertStringContainsString('no-store',$a->headers->get('Cache-Control'));
            $b = $this->get(route($route,$query+['preview'=>1]))->assertOk();
            $this->assertSame($this->pdfText($a->getContent()),$this->pdfText($b->getContent()));
            $this->assertStringContainsString('/MediaBox [0.000 0.000 841.890 595.280]', $a->getContent());
        }
    }

    public function test_blind_inventory_hides_physical_counts_totals_and_values_in_actual_pdf(): void
    {
        $f = $this->fixture(13579);
        $text = $this->pdfText($this->get(route('export.inventory',['blind_mode'=>1,'show_prices'=>1,'show_warehouses'=>1,'show_filters'=>1]))->assertOk()->getContent());
        foreach (['13579','13 579','3 937,91','Mindösszesen','Egységár','Összérték'] as $secret) $this->assertStringNotContainsString($secret,$text);
        $this->assertStringContainsString('VAKLELTÁR',$text);
        $this->assertStringContainsString('Számolt (Tényleges)',$text);
        $this->assertStringContainsString('Központi őrzött raktár',$text);
    }

    public function test_warehouse_capacity_unknown_and_overload_are_not_normal_charts(): void
    {
        $f = $this->fixture();
        $unknown = $this->pdfText($this->get(route('warehouses.statistics-pdf'))->assertOk()->getContent());
        $this->assertStringContainsString('Hiányzó kapacitásadat',$unknown);
        $bin = $f['warehouse']->storageLocations()->create(['code'=>'OVER','name'=>'Túlterhelt','kind'=>'pallet','max_weight_grams'=>1000,'max_pallet_slots'=>1]);
        $bin->placements()->create(['stock_id'=>$f['stock']->id,'quantity'=>2,'cargo_weight_grams'=>2000,'pallet_slots'=>2]);
        $other = Warehouse::create(['warehouse_name'=>'Szabad raktár']);
        $other->storageLocations()->create(['code'=>'FREE','name'=>'Szabad','kind'=>'pallet','max_weight_grams'=>100000,'max_pallet_slots'=>100]);
        $text = $this->pdfText($this->get(route('warehouses.statistics-pdf'))->assertOk()->getContent());
        $this->assertStringContainsString('Kapacitástúllépés legalább egy raktárban',$text);
        $this->assertStringContainsString('Más raktár szabad helye',$text);
        $local = $this->pdfText($this->get(route('warehouses.statistics-pdf',['warehouse_id'=>$f['warehouse']->getKey()]))->assertOk()->getContent());
        $this->assertStringContainsString('200,0%',$local);
    }

    public function test_exports_reject_guests_inactive_accounts_password_change_and_wrong_global_role(): void
    {
        $this->get(route('reports.stock'))->assertRedirect('/login');
        $this->fixture();
        $worker = User::factory()->create(['role'=>'worker']);
        $this->actingAs($worker)->get(route('reports.category'))->assertForbidden();
        $worker->forceFill(['deactivated_at'=>now()])->save();
        $this->get(route('reports.stock'))->assertUnauthorized()->assertJsonPath('reason','security_change');
    }

    public function test_invalid_parameters_are_rejected_and_export_never_opens_render_transaction(): void
    {
        $this->fixture();
        $this->getJson(route('reports.category',['distribution_metric'=>'invented']))->assertUnprocessable();
        $this->getJson(route('reports.stock',['show_value'=>['bad']]))->assertUnprocessable();
        $before = DB::transactionLevel();
        Pdf::shouldReceive('loadView')->once()->withArgs(function($view,$data) use ($before) {
            $this->assertSame($before,DB::transactionLevel()); // RefreshDatabase owns the enclosing test transaction
            $this->assertCount(1,$data['stocks']); return true;
        })->andReturnSelf();
        Pdf::shouldReceive('setPaper')->once()->with('a4','landscape')->andReturnSelf();
        Pdf::shouldReceive('download')->once()->andReturn(response('test'));
        $this->get(route('reports.stock'))->assertOk();
    }

    public function test_movement_pdf_does_not_leak_hidden_actor_or_partner_and_separates_internal_flow(): void
    {
        $f = $this->fixture();
        $actor = User::factory()->create(['name'=>'Titkos Magánszemély']);
        $movement = InventoryMovement::create(['product_id'=>$f['product']->getKey(), 'warehouse_id'=>$f['warehouse']->getKey(),
            'user_id'=>$actor->id, 'type'=>'in', 'quantity'=>25, 'reference'=>'Nyilvános bizonylat']);
        $url = route('export.movements',['user_id'=>$actor->id,'show_user'=>0,'show_partner'=>0]);
        $text = $this->pdfText($this->get($url)->assertOk()->getContent());
        $this->assertStringNotContainsString('Titkos Magánszemély',$text);
        $this->assertStringContainsString($movement->movement_number,$text);
        $this->assertStringContainsString('nem beszerzési vagy értékesítési kimutatás',$text);
        $this->assertStringContainsString('Belső fuvarátvétel: 0 db',preg_replace('/\s+/u',' ',$text));
    }

    public function test_quality_pdf_prints_actual_decisions_and_remaining_quantity(): void
    {
        $f = $this->fixture();
        $original = InventoryMovement::create(['product_id'=>$f['product']->getKey(),'warehouse_id'=>$f['warehouse']->getKey(),'user_id'=>$f['admin']->id,'type'=>'out','quantity'=>15]);
        $return = InventoryMovement::create(['product_id'=>$f['product']->getKey(),'warehouse_id'=>$f['warehouse']->getKey(),'user_id'=>$f['admin']->id,'type'=>'in','quantity'=>12,'quarantined_quantity'=>10,'return_of_id'=>$original->id]);
        $return->qualityActions()->create(['action'=>'release','quantity'=>3,'user_id'=>$f['admin']->id,'reason'=>'Ellenőrizve, sérülésmentes', 'payload_hash'=>hash('sha256','pdf-quality-fixture'), 'stock_before'=>100,'stock_after'=>100,'quarantined_before'=>10,'quarantined_after'=>7]);
        $text = $this->pdfText($this->get(route('reports.quality',['status'=>'all']))->assertOk()->getContent());
        foreach (['10 db','3 db','7 db','Felszabadítás','Ellenőrizve, sérülésmentes'] as $label) $this->assertStringContainsString($label,$text);
        $this->assertDatabaseCount('return_quality_actions',1);
    }

    public function test_invalid_category_hierarchy_and_empty_inventory_have_honest_pdf_states(): void
    {
        $f = $this->fixture();
        $child = Category::create(['category_name'=>'Körkörös gyermek','parent_id'=>$f['category']->getKey()]);
        $f['category']->update(['parent_id'=>$child->getKey()]);
        $text = $this->pdfText($this->get(route('reports.category'))->assertOk()->getContent());
        $this->assertStringContainsString('Hibás kategóriahierarchia',$text);
        $this->assertStringContainsString('Nem állapítható meg',$text);
        $this->assertStringNotContainsString('Nem állapítható meg Ft',$text);
        Stock::query()->delete();
        $empty = $this->pdfText($this->get(route('warehouses.statistics-pdf'))->assertOk()->getContent());
        $this->assertStringContainsString('Nincs fizikai készlet.',$empty);
    }

    public function test_reports_include_reservations_staged_and_pending_stock_without_inventing_transit(): void
    {
        $f = $this->fixture();
        $key = fn() => (string) Str::uuid();
        app(InventoryService::class)->receiveManual(['product_id'=>$f['product']->getKey(), 'warehouse_id'=>$f['warehouse']->getKey(), 'user_id'=>$f['admin']->id, 'quantity'=>7], $key());
        $target = Warehouse::create(['warehouse_name'=>'Fogadóraktár']);
        $service = app(TransferIntentService::class);
        $created = $service->create($f['admin'],['operation_key'=>$key(),'product_id'=>$f['product']->getKey(),'from_warehouse_id'=>$f['warehouse']->getKey(),'to_warehouse_id'=>$target->getKey(),'quantity'=>20]);
        $intent = TransferIntent::findOrFail($created['intent']['id']);
        $command = fn()=>['operation_key'=>$key(),'version'=>$intent->refresh()->version];
        $service->approve($f['admin'],$intent,$command());
        app(TransferStockReservationService::class)->reserve($f['admin'],$intent,$command());
        $tasks = app(WarehouseTransferTaskService::class);
        $tasks->create($f['admin'],$intent,$command());
        $tasks->pick($f['admin'],$intent,$command()+['quantity'=>10,'source_allocations'=>[['source_type'=>'unassigned','location_id'=>null,'quantity'=>10]],'unassigned_confirmation'=>['found'=>true,'description'=>'A kiadóhelyen megszámolt tíz darab.']]);
        $text = preg_replace('/\s+/u',' ',$this->pdfText($this->get(route('reports.stock'))->assertOk()->getContent()));
        $this->assertStringContainsString('Fizikai készlet: 107 db',$text);
        $this->assertStringContainsString('Kitárolható: 70 db',$text);
        $category = preg_replace('/\s+/u',' ',$this->pdfText($this->get(route('reports.category'))->assertOk()->getContent()));
        foreach (['Összekészítve','Betárolásra vár','7 db','Úton lévő készlet 0 db'] as $label) $this->assertStringContainsString($label,$category);
    }
}
