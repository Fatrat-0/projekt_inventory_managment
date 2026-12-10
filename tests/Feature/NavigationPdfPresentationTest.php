<?php

namespace Tests\Feature;

use App\Models\{Category,Product,Stock,User,Warehouse};
use App\Support\{RoleReference,WarehouseStockContext};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavigationPdfPresentationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $role='admin'): array
    {
        $actor=User::factory()->create(['role'=>$role]);$warehouse=Warehouse::factory()->create();
        $actor->addWarehouseMembership($warehouse->getKey(),['supervisor']);
        $category=Category::create(['category_name'=>'Leltárkategória']);
        $product=Product::create(['product_name'=>'Szűrt helyi termék','sku'=>'NAV-PDF-TEST','price'=>100,'category_id'=>$category->getKey()]);
        Stock::create(['product_id'=>$product->getKey(),'warehouse_id'=>$warehouse->getKey(),'quantity'=>5]);
        $this->actingAs($actor);return compact('actor','warehouse','product');
    }

    public function test_local_inventory_pdf_is_an_action_with_applied_filters_not_a_module_tab(): void
    {
        $f=$this->fixture();
        $r=$this->get(route('warehouses.show',[$f['warehouse'],'search'=>'Szűrt','stock'=>'all','sort_by'=>'quantity','sort_dir'=>'desc','per_page'=>25]))->assertOk();
        $dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$r->getContent());$xpath=new \DOMXPath($dom);
        $this->assertSame(1,$xpath->query('//*[@data-module-navigation]')->length);
        $this->assertSame(0,$xpath->query('//nav[@aria-label="Raktári nézetek"]//a[contains(@href,"inventory-preview")]')->length);
        $this->assertSame(1,$xpath->query('//button[contains(text(),"Leltárív (PDF)")]')->length);
        $this->assertSame(1,$xpath->query('//dialog[@aria-labelledby="warehouse-inventory-pdf-title"]')->length);
        $r->assertSee('search=Sz')->assertSee('sort_by=quantity')->assertSee('sort_dir=desc')->assertSee('stock=all')->assertSee('Vakleltár');
        $this->assertDatabaseCount('stocks',1);$this->assertDatabaseCount('inventory_movements',0);
    }

    public function test_existing_direct_preview_remains_an_inline_fallback_with_the_same_options(): void
    {
        $f=$this->fixture();$detail=WarehouseStockContext::encode(['search'=>'Szűrt','stock'=>'all','sort_by'=>'quantity','sort_dir'=>'desc','per_page'=>25,'page'=>2]);
        $r=$this->get(route('warehouses.inventory-preview',[$f['warehouse'],'detail_context'=>$detail]))->assertOk();
        $r->assertSee('warehouse-inventory-pdf-settings')->assertSee('Vakleltár')->assertSee('search=Sz')->assertSee('sort_dir=desc');
        $dom=new \DOMDocument();@$dom->loadHTML($r->getContent());$xpath=new \DOMXPath($dom);
        $this->assertSame(1,$xpath->query('//section[@aria-labelledby="warehouse-inventory-pdf-title"]')->length);
        $this->assertSame(1,$xpath->query('//nav[@aria-label="Raktári nézetek"]//a[@aria-label="Áttekintés" and @aria-current="page"]')->length);
        $this->assertSame(0,$xpath->query('//nav[@aria-label="Raktári nézetek"]//a[contains(@href,"inventory-preview")]')->length);
    }

    public function test_navigation_contains_only_permitted_targets_and_no_pdf_tab_for_worker(): void
    {
        $f=$this->fixture('worker');$r=$this->get(route('warehouses.show',$f['warehouse']))->assertOk();
        $r->assertDontSee('Leltárív (PDF)')->assertDontSee('Munkatársak</span>',false)->assertDontSee('Raktár szerkesztése');
        $this->assertCount(61,collect(RoleReference::groups())->flatMap(fn($g)=>$g['rows']));
    }

    public function test_no_javascript_fallback_contains_the_same_authorized_module_destinations(): void
    {
        $this->fixture();
        foreach(['/products','/stock','/movements','/categories','/warehouses','/partners','/users','/atmozgatasok'] as $url) {
            $r=$this->get($url)->assertOk()->assertSee('data-module-fallback',false);
            $dom=new \DOMDocument();@$dom->loadHTML($r->getContent());$xpath=new \DOMXPath($dom);
            $this->assertGreaterThan(0,$xpath->query('//*[@data-module-fallback]//a[@href]')->length,$url);
            $this->assertSame(0,$xpath->query('//*[@data-module-measure]//a')->length,$url);
        }
    }
}
