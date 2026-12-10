<?php

namespace Tests\Feature;

use App\Models\{Category, InventoryMovement, Partner, Product, Stock, User, Warehouse};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class BusinessReadAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function fixtures(string $role = 'worker', array $roles = ['receiving_operator']): array
    {
        $actor = User::factory()->create(['role' => $role]);
        $warehouses = collect(['Saját olvasási raktár','Második jogosult raktár','TILTOTT-RAKTAR-7731'])->map(fn ($name) => Warehouse::create(['warehouse_name'=>$name]));
        if ($roles) $actor->addWarehouseMembership($warehouses[0]->getKey(), $roles);
        $category = Category::create(['category_name'=>'Olvasási katalógus']);
        $product = Product::create(['product_name'=>'Közös termék','sku'=>'READ-SHARED','price'=>'531927.42','category_id'=>$category->getKey()]);
        $partner = Partner::create(['name'=>'Közös partner','type'=>'both','email'=>'TILTOTT-KONTAKT-7731@example.test','phone'=>'+36 77 310 7731','notes'=>'TILTOTT-MEGJEGYZES-7731']);
        foreach ($warehouses as $i=>$warehouse) {
            Stock::create(['warehouse_id'=>$warehouse->getKey(),'product_id'=>$product->getKey(),'quantity'=>[11,22,7731][$i]]);
            InventoryMovement::create(['warehouse_id'=>$warehouse->getKey(),'product_id'=>$product->getKey(),'user_id'=>$actor->id,'partner_id'=>$partner->id,'partner_name'=>$partner->name,'quantity'=>[11,22,7731][$i],'type'=>'in','reference'=>['SAJAT-MOZGAS','MASODIK-MOZGAS','TILTOTT-MOZGAS-7731'][$i]]);
        }
        $this->actingAs($actor);
        return compact('actor','warehouses','product','partner');
    }

    public function test_worker_catalog_and_local_lists_do_not_contain_prices_contacts_or_foreign_stock(): void
    {
        $f=$this->fixtures();
        $this->get('/products')->assertOk()->assertDontSee('531 927')->assertDontSee('Egységár')->assertDontSee('TILTOTT-RAKTAR-7731');
        $this->get('/products/'.$f['product']->getKey())->assertOk()->assertDontSee('531 927')->assertDontSee('Egységár');
        $this->get('/partners')->assertOk()->assertSee('Közös partner')->assertDontSee('TILTOTT-KONTAKT-7731')->assertDontSee('TILTOTT-MEGJEGYZES-7731');
        $this->get('/stock')->assertOk()->assertSee('Saját olvasási raktár')->assertDontSee('TILTOTT-RAKTAR-7731')->assertDontSee('Második jogosult raktár');
        $this->get('/movements')->assertOk()->assertSee('SAJAT-MOZGAS')->assertDontSee('TILTOTT-MOZGAS-7731')->assertDontSee('TILTOTT-RAKTAR-7731');
        foreach (['/stock?warehouse_id=','/products?warehouse_id=','/movements?warehouse_id=','/warehouses/'] as $path) $this->get($path.$f['warehouses'][2]->getKey())->assertNotFound();
        $this->get('/products?sort_by=price')->assertForbidden();
        $this->get('/products/abc')->assertForbidden();
        $this->get('/partners/statistics')->assertForbidden();
        $dashboard=$this->get('/dashboard')->assertOk();
        $dashboard->assertDontSee('0 kategóriahiány')->assertSee('A blokk adatai ebben az olvasási körben nem elérhetők.');
    }

    public function test_admin_projection_and_restricted_projection_do_not_contaminate_each_other_or_the_source_models(): void
    {
        $f=$this->fixtures('admin',[]);
        $worker=User::factory()->create(['role'=>'worker']);
        $other=User::factory()->create(['email'=>'projection-other@example.test']);
        $source=collect(['product'=>$f['product'],'partner'=>$f['partner'],'other'=>$other]);
        $admin=\App\Support\BusinessReadAccess::capture($f['actor']);
        $restricted=\App\Support\BusinessReadAccess::capture($worker);
        $project=fn($access)=>\App\Support\BusinessReadProjection::data($source,$access)->toArray();
        $full=$project($admin);
        $this->assertArrayHasKey('price',$full['product']);
        $this->assertArrayHasKey('email',$full['partner']);
        $this->assertSame('projection-other@example.test',$full['other']['email']);
        $limited=$project($restricted);
        $this->assertArrayNotHasKey('price',$limited['product']);
        $this->assertArrayNotHasKey('email',$limited['partner']);
        $this->assertArrayNotHasKey('notes',$limited['partner']);
        $this->assertArrayNotHasKey('email',$limited['other']);
        $this->assertSame($full,$project($admin));
        $this->assertNotNull($f['product']->getAttribute('price'));
        $this->assertNotNull($f['partner']->getAttribute('email'));
        $this->assertSame('projection-other@example.test',$other->email);
    }

    public function test_membershipless_worker_keeps_minimal_catalog_without_fake_stock_or_general_warehouse_read(): void
    {
        $f=$this->fixtures('worker',[]);
        $this->get('/products')->assertOk()->assertSee('Közös termék')->assertDontSee('TILTOTT-RAKTAR-7731')->assertDontSee('531 927');
        $this->get('/products/'.$f['product']->getKey())->assertOk()->assertSee('készletadat nélkül')->assertDontSee('7731 db');
        $this->get('/stock')->assertForbidden();
        $this->get('/movements')->assertForbidden();
        $this->get('/warehouses/'.$f['warehouses'][0]->getKey().'/floor-plan')->assertNotFound();
    }

    public static function readProfiles(): array
    {
        $profiles=[['admin',[]],['manager',[]],['worker',[]]];
        foreach(['manager','worker'] as $role) foreach([['requester'],['dispatch_operator'],['receiving_operator'],['supervisor'],['dispatch_operator','receiving_operator']] as $roles) $profiles[]=[$role,$roles];
        return $profiles;
    }

    #[DataProvider('readProfiles')]
    public function test_analysis_permissions_and_actual_financial_projection(string $role,array $roles): void
    {
        $f=$this->fixtures($role,$roles);
        $manager=in_array($role,['admin','manager'],true);
        $detail=$manager || in_array('supervisor',$roles,true);
        if ($detail && !$manager) $this->withSession(['_token'=>'audit-CsrfFt-nem-penzugyi-adat']);
        foreach(['/products/statistics','/categories/statistics'] as $url) {
            $response=$this->get($url)->assertStatus($detail?200:403);
            if($detail && !$manager) {
                $response->assertSee('audit-CsrfFt-nem-penzugyi-adat', false)
                    ->assertDontSee('Egységár')->assertDontSee('stock_value')->assertDontSee('TILTOTT-RAKTAR-7731');
                // Random CSRF/context tokens can contain "Ft"; they are not monetary output.
                $this->assertStringNotContainsString('Ft', html_entity_decode(strip_tags($response->getContent()), ENT_QUOTES, 'UTF-8'));
            }
        }
        $this->get('/products/abc')->assertStatus($manager?200:403);
        $this->get('/partners/statistics')->assertStatus($manager && ($role==='admin'||$roles)?200:403);
        $this->get('/warehouses/statistics')->assertStatus($manager || $roles ? 200 : 403);
        $this->get('/dashboard')->assertOk()->assertDontSee('TILTOTT-MOZGAS-7731');
    }

    public function test_network_manager_sees_aggregates_without_foreign_warehouse_records_or_drillthrough(): void
    {
        $f=$this->fixtures('manager',['requester']);
        foreach(['/stock/statistics?scope=network','/products/statistics?scope=network','/products/abc?scope=network','/categories/statistics?scope=network','/warehouses/statistics?scope=network','/dashboard?scope=network'] as $url) {
            $response=$this->get($url)->assertOk()->assertSee('Teljes raktárhálózat')->assertDontSee('TILTOTT-RAKTAR-7731')->assertDontSee('TILTOTT-MOZGAS-7731');
        }
        $this->get('/stock/statistics?scope=network&warehouse_id='.$f['warehouses'][2]->getKey())->assertForbidden();
        $this->get('/stock/shortages?scope=network&mode=local')->assertForbidden();
        $foreignStock=Stock::where('warehouse_id',$f['warehouses'][2]->getKey())->sole();
        $this->get(route('stock.replenishment',[$foreignStock,'scope'=>'network']))->assertForbidden();
        $this->get('/partners/statistics?scope=network')->assertForbidden();
        $this->get('/warehouses/'.$f['warehouses'][2]->getKey().'/floor-plan')->assertNotFound();
        $this->get('/movements?warehouse_id='.$f['warehouses'][2]->getKey())->assertNotFound();
    }

    public function test_view_projection_and_json_do_not_include_hidden_fields_or_foreign_option_counts(): void
    {
        $f=$this->fixtures();
        $response=$this->get('/products')->assertOk();
        $product=$response->viewData('products')->first();
        $this->assertSame(11,(int)$product->total_stock);
        $this->assertArrayNotHasKey('price',$product->getAttributes());
        $this->assertSame([$f['warehouses'][0]->getKey()],$product->stocks->pluck('warehouse_id')->all());
        $this->getJson('/partners?suggestions=1&search=TILTOTT-KONTAKT-7731')->assertOk()->assertJsonCount(0,'items');
        $json=$this->getJson('/partners?suggestions=1&search=Közös')->assertOk()->getContent();
        $this->assertStringNotContainsString('TILTOTT-KONTAKT-7731',$json);
        $this->getJson('/stock?suggestions=1&search=TILTOTT-RAKTAR-7731')->assertOk()->assertJsonCount(0,'items');
        $this->getJson('/movements/stock?product_id='.$f['product']->getKey().'&warehouse_id='.$f['warehouses'][2]->getKey())->assertNotFound();
    }

    public function test_minimal_request_availability_is_purpose_bound_and_never_opens_foreign_stock_records(): void
    {
        $f=$this->fixtures('worker',['requester']);
        $url='/transfer-intents/availability?product_id='.$f['product']->getKey().'&request_warehouse_id=';
        $response=$this->getJson($url.$f['warehouses'][0]->getKey())->assertOk();
        $rows=$response->json('items');
        $this->assertCount(3,$rows);
        $this->assertSame(['warehouse_id','warehouse_name','requestable_quantity'],array_keys($rows[0]));
        $this->assertSame(7731,collect($rows)->firstWhere('warehouse_id',(string)$f['warehouses'][2]->getKey())['requestable_quantity']);
        $this->getJson($url.$f['warehouses'][2]->getKey())->assertNotFound();
        $this->getJson($url.$f['warehouses'][0]->getKey().'&warehouse_id='.$f['warehouses'][2]->getKey())->assertUnprocessable();
        $f['actor']->warehouseMemberships()->delete();
        $this->getJson($url.$f['warehouses'][0]->getKey())->assertForbidden();
        $this->get('/atmozgatasok/uj-igeny')->assertForbidden();
    }

    private function pdfText(string $bytes): string
    {
        $this->assertStringStartsWith('%PDF-',$bytes);
        $binary=(new \Symfony\Component\Process\ExecutableFinder)->find('pdftotext');
        $this->assertNotNull($binary);
        $file=tempnam(sys_get_temp_dir(),'read-scope-pdf-');
        try {
            file_put_contents($file,$bytes);
            $process=new \Symfony\Component\Process\Process([$binary,'-enc','UTF-8',$file,'-']);
            $process->mustRun();return $process->getOutput();
        } finally {unlink($file);}
    }

    public function test_existing_worker_pdf_preview_and_download_have_the_same_local_quantity_only_projection(): void
    {
        $f=$this->fixtures('worker',['supervisor']);
        $this->get('/categories/statistics?stock_status=low')->assertForbidden();
        $this->get('/categories/statistics?sort_by=aggregate_min_stock')->assertForbidden();
        foreach(['/export-inventory?show_prices=1&show_warehouses=1','/riportok/keszlet.pdf?show_value=1','/export-movements','/riportok/kategoriastatisztika.pdf','/warehouses/statistics.pdf'] as $url) {
            foreach([0,1] as $preview) {
                $bytes=$this->get($url.(str_contains($url,'?')?'&':'?').'preview='.$preview)->assertOk()->getContent();
                $text=$this->pdfText($bytes);
                $this->assertStringNotContainsString('TILTOTT-RAKTAR-7731',$text);
                $this->assertStringNotContainsString('TILTOTT-MOZGAS-7731',$text);
                $this->assertStringNotContainsString('531 927',$text);
                $this->assertDoesNotMatchRegularExpression('/\bFt\b/u',$text);
                $this->assertStringContainsString('11',$text);
                if (str_starts_with($url, '/export-inventory')) {
                    $this->assertStringContainsString('jogosult raktárakból összesített fizikai készlete', $text);
                    $this->assertStringNotContainsString('minden raktárból összesített', $text);
                }
            }
        }
    }

    public function test_fresh_permission_snapshot_rejects_stale_version_and_restricts_demoted_or_partially_revoked_actor(): void
    {
        $f=$this->fixtures('manager',['supervisor','receiving_operator']);
        $this->get('/products/abc')->assertOk();
        \Illuminate\Support\Facades\DB::table('users')->where('id',$f['actor']->id)->update(['role'=>'worker']);
        $this->get('/products')->assertOk()->assertDontSee('Egységár');
        $this->get('/products/abc')->assertForbidden();
        $f['actor']->warehouseMemberships()->first()->syncRoles(['receiving_operator']);
        $this->get('/products/statistics')->assertForbidden();
        $this->get('/stock')->assertOk();
        \Illuminate\Support\Facades\DB::table('users')->where('id',$f['actor']->id)->increment('access_version');
        $response=$this->getJson('/products');
        $this->assertContains($response->status(),[401,403]);
        $response->assertDontSee('Közös termék');
    }

    public function test_different_warehouse_roles_scope_detailed_analysis_without_changing_general_local_read(): void
    {
        $f=$this->fixtures('worker',['supervisor']);
        $f['actor']->addWarehouseMembership($f['warehouses'][1]->getKey(),['receiving_operator']);
        $this->get('/stock')->assertOk()->assertViewHas('stocks',fn($rows)=>$rows->total()===2);
        foreach(['/products/statistics','/categories/statistics'] as $url) {
            $response=$this->get($url)->assertOk();
            $this->assertSame(11,($url==='/categories/statistics' ? $response->viewData('summary')['physical'] : $response->viewData('all')->sum('physical')));
            $response->assertDontSee('TILTOTT-RAKTAR-7731');
        }
        $f['actor']->warehouseMemberships()->where('warehouse_id',$f['warehouses'][0]->getKey())->delete();
        $this->get('/products/statistics')->assertForbidden();
        $this->get('/stock')->assertOk()->assertViewHas('stocks',fn($rows)=>$rows->total()===1 && (int)$rows->first()->quantity===22);
    }

    public function test_membershipless_manager_network_views_have_no_local_drilldown_or_false_local_zero(): void
    {
        $this->fixtures('manager',[]);
        $response=$this->get('/stock/shortages')->assertOk();
        $this->assertNull($response->viewData('summary')['local']);
        $response->assertDontSee('data-shortage-summary="local_low"',false)->assertDontSee('Helyi készletsorok');
        $this->get('/stock/statistics')->assertOk()->assertViewHas('analytics',fn($data)=>$data['summary']['physical']===7764);
        $this->get('/stock')->assertForbidden();
        $this->get('/partners/statistics')->assertForbidden();
    }

    public function test_network_pdf_contains_approved_totals_without_foreign_warehouse_names(): void
    {
        $this->fixtures('manager',[]);
        foreach(['/riportok/kategoriastatisztika.pdf?scope=network','/warehouses/statistics.pdf?scope=network'] as $url) {
            $text=$this->pdfText($this->get($url)->assertOk()->getContent());
            $this->assertStringNotContainsString('TILTOTT-RAKTAR-7731',$text);
            $this->assertStringNotContainsString('TILTOTT-MOZGAS-7731',$text);
            $this->assertStringContainsString('7 764',$text);
        }
    }

    public function test_inactive_and_first_password_accounts_cannot_receive_cached_read_payloads(): void
    {
        $f=$this->fixtures('manager',['supervisor']);
        $this->get('/products')->assertOk();
        \Illuminate\Support\Facades\DB::table('users')->where('id',$f['actor']->id)->update(['password_change_required'=>true]);
        $this->get('/products')->assertRedirect(route('password.setup'));
        $this->getJson('/products')->assertForbidden()->assertDontSee('Közös termék');
        \Illuminate\Support\Facades\DB::table('users')->where('id',$f['actor']->id)->update(['password_change_required'=>false,'deactivated_at'=>now()]);
        $this->getJson('/products')->assertUnauthorized()->assertDontSee('Közös termék');
    }

    public function test_membershipless_manager_can_create_a_warehouse_and_returns_to_an_authorized_page_without_inventing_membership(): void
    {
        $f=$this->fixtures('manager',[]);
        $this->get('/warehouses/create')->assertOk()->assertViewHas('returnUrl',route('warehouses.statistics'));
        $response=$this->post('/warehouses',['warehouse_name'=>'Új, még nem hozzárendelt raktár','location'=>'Próba']);
        $response->assertRedirect(route('warehouses.statistics'));
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Raktár sikeresen hozzáadva.');
        $this->assertSame(0,$f['actor']->warehouseMemberships()->count());
        $this->get('/warehouses')->assertForbidden();
    }
}
