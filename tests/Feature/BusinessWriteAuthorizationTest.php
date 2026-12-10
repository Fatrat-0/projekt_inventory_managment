<?php

namespace Tests\Feature;

use App\Models\{User, Warehouse, Product, Stock, Partner};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BusinessWriteAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public static function actors(): array
    {
        $rows = [['admin', [], true, true, true, true]];
        foreach (['manager', 'worker'] as $role) foreach ([[], ['requester'], ['dispatch_operator'], ['receiving_operator'], ['supervisor'], ['dispatch_operator', 'receiving_operator']] as $roles) {
            $rows[] = [$role, $roles, $role === 'manager', $role === 'manager' && in_array('supervisor', $roles), (bool) array_intersect($roles, ['receiving_operator', 'supervisor']), in_array('supervisor', $roles)];
        }
        return $rows;
    }

    #[DataProvider('actors')]
    public function test_direct_master_configuration_receipt_and_quality_boundaries(string $role, array $roles, bool $master, bool $configure, bool $receive, bool $quality): void
    {
        $actor = User::factory()->create(['role' => $role]);
        $warehouse = Warehouse::factory()->create(); $other = Warehouse::factory()->create();
        if ($roles) $actor->addWarehouseMembership($warehouse->getKey(), $roles);
        \App\Models\Category::factory()->create();
        $product = Product::factory()->create();
        $partner = Partner::create(['name' => 'Jogosultsági partner', 'type' => 'supplier']);
        $stock = Stock::create(['warehouse_id' => $warehouse->getKey(), 'product_id' => $product->getKey(), 'quantity' => 10]);
        $this->actingAs($actor);
        if (!$master) {
            $snapshot=[$product->fresh()->getAttributes(),$partner->fresh()->getAttributes()];
            foreach ([['PUT','/products/'.$product->getKey()],['DELETE','/products/'.$product->getKey()],['PUT','/partners/'.$partner->id],['DELETE','/partners/'.$partner->id],['PATCH','/partners/'.$partner->id.'/archive'],['PATCH','/partners/'.$partner->id.'/restore']] as [$method,$url]) {
                $this->json($method,$url,['price'=>1,'min_stock_override'=>999,'packaging'=>['pieces_per_package'=>999]])->assertForbidden();
                $this->assertSame($snapshot,[$product->fresh()->getAttributes(),$partner->fresh()->getAttributes()]);
            }
        }
        foreach ([['POST', '/products'], ['PATCH', '/products/'.$product->getKey()], ['POST', '/partners'], ['PATCH', '/partners/'.$partner->id]] as [$method, $url]) {
            $before = $product->fresh()->getAttributes();
            $this->json($method, $url, [])->assertStatus($master ? 422 : 403);
            $this->assertSame($before, $product->fresh()->getAttributes());
        }
        foreach (['/products/create', '/products/'.$product->getKey().'/edit', '/partners/create', '/partners/'.$partner->id.'/edit'] as $url) $this->get($url)->assertStatus($master ? 200 : 403);
        $this->get('/warehouses/'.$warehouse->getKey().'/edit')->assertStatus($configure || $role === 'admin' ? 200 : 403);
        foreach ([$warehouse, $other] as $target) {
            $allowed = $role === 'admin' || ($target->is($warehouse) && $configure);
            $this->putJson('/warehouses/'.$target->getKey(), [])->assertStatus($allowed ? 422 : 403);
            $this->putJson('/warehouses/'.$target->getKey().'/floor-plan', [])->assertStatus($allowed ? 422 : 403);
            $this->postJson('/warehouses/'.$target->getKey().'/locations',[])->assertStatus($allowed ? 422 : 403);
            $this->postJson('/warehouses/'.$target->getKey().'/floor-plan/systems',[])->assertStatus($allowed ? 422 : 403);
            if (!$allowed) {
                $this->patchJson('/warehouses/'.$target->getKey().'/floor-plan/systems/999',[])->assertForbidden();
                $this->patchJson('/warehouses/'.$target->getKey().'/storage-systems/999/bins/999',[])->assertForbidden();
                $this->deleteJson('/warehouses/'.$target->getKey())->assertForbidden();
                $this->assertNotNull($target->fresh());
            }
        }
        $this->patchJson('/stock/'.$stock->id.'/minimum', [])->assertStatus($configure || $role === 'admin' ? 422 : 403);
        $before = DB::table('stocks')->orderBy('id')->get()->toJson();
        $payload = ['request_key' => (string) Str::uuid(), 'product_id' => $product->getKey(), 'warehouse_id' => $warehouse->getKey(), 'type' => 'in', 'quantity' => 3, 'confirmed' => true];
        $this->postJson('/movements', $payload)->assertStatus($receive ? 201 : 403);
        if (!$receive) $this->assertSame($before, DB::table('stocks')->orderBy('id')->get()->toJson());
        else $this->assertDatabaseHas('stocks', ['id' => $stock->id, 'quantity' => 13]);
        $this->postJson('/movements', $payload + [])->assertStatus($receive ? 201 : 403);
        if ($receive) $this->assertDatabaseHas('stocks', ['id' => $stock->id, 'quantity' => 13]);
        $this->assertDatabaseCount('inventory_movements', $receive ? 1 : 0);
        $payload['request_key'] = (string) Str::uuid(); $payload['warehouse_id'] = $other->getKey();
        $this->postJson('/movements', $payload)->assertStatus($role === 'admin' ? 201 : 403);
    }

    #[DataProvider('actors')]
    public function test_returns_and_quality_use_original_warehouse_and_replay_stays_single(string $role, array $roles, bool $master, bool $configure, bool $receive, bool $quality): void
    {
        $actor=User::factory()->create(['role'=>$role]);$warehouse=Warehouse::factory()->create();
        if($roles)$actor->addWarehouseMembership($warehouse->getKey(),$roles);
        \App\Models\Category::factory()->create();$product=Product::factory()->create();
        $stock=Stock::create(['product_id'=>$product->getKey(),'warehouse_id'=>$warehouse->getKey(),'quantity'=>20]);
        $base=['product_id'=>$product->getKey(),'warehouse_id'=>$warehouse->getKey(),'user_id'=>$actor->id,'quantity'=>5,'stock_before'=>20,'stock_after'=>15];
        $out=\App\Models\InventoryMovement::create($base+['type'=>'out']);
        $in=\App\Models\InventoryMovement::create($base+['type'=>'in']);
        $this->actingAs($actor);
        $pick=$role==='admin'||(bool)array_intersect($roles,['dispatch_operator','supervisor']);
        foreach([[$out,$receive],[$in,$pick]] as [$original,$allowed]){
            $before=$stock->fresh()->getAttributes();$count=\App\Models\InventoryMovement::count();
            $data=['quantity'=>1,'request_key'=>(string)Str::uuid(),'return_reason'=>'Jogosultsági próba','warehouse_id'=>999999];
            $this->postJson(route('movements.return.store',$original),$data)->assertStatus($allowed?302:403);
            $this->postJson(route('movements.return.store',$original),$data)->assertStatus($allowed?302:403);
            $this->assertDatabaseCount('inventory_movements',$count+($allowed?1:0));
            if(!$allowed)$this->assertSame($before,$stock->fresh()->getAttributes());
            else $this->assertDatabaseHas('inventory_movements',['return_of_id'=>$original->id,'warehouse_id'=>$warehouse->getKey()]);
        }
        $return=\App\Models\InventoryMovement::create($base+['type'=>'in','return_of_id'=>$out->id,'quarantined_quantity'=>3]);
        $stock->refresh();$stock->quarantined_quantity+=3;$stock->save();
        foreach(['release','scrap'] as $action){
            $before=$stock->fresh()->getAttributes();$count=\App\Models\ReturnQualityAction::count();
            $data=['quantity'=>1,'request_key'=>(string)Str::uuid(),'action'=>$action,'reason'=>'Ellenőrzött minősítés'];
            $url=route('movements.quality.store',$return);
            $response=$this->post($url,$data);
            if(!$quality){$response->assertForbidden();$this->assertSame($before,$stock->fresh()->getAttributes());}
            elseif($action==='scrap'){
                $response->assertOk();$data['confirmation']=$response->viewData('confirmation');
                $this->post($url,$data)->assertRedirect();$this->post($url,$data)->assertRedirect();
            }else{$response->assertRedirect();$this->post($url,$data)->assertRedirect();}
            $this->assertDatabaseCount('return_quality_actions',$count+($quality?1:0));
        }
    }

    public function test_expired_actor_and_direct_service_replay_cannot_write_after_revocation(): void
    {
        $actor=User::factory()->create(['role'=>'worker']);$warehouse=Warehouse::factory()->create();
        $membership=$actor->addWarehouseMembership($warehouse->getKey(),['receiving_operator','dispatch_operator']);
        \App\Models\Category::factory()->create();$product=Product::factory()->create();
        $data=['product_id'=>$product->getKey(),'warehouse_id'=>$warehouse->getKey(),'user_id'=>$actor->id,'quantity'=>1];$key=(string)Str::uuid();
        $service=app(\App\Services\InventoryService::class);$service->receiveManual($data,$key,$actor);
        $membership->syncRoles(['dispatch_operator']);
        try{$service->receiveManual($data,$key,$actor);$this->fail('A visszavont átvételi jog nem használható replayre.');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->assertDatabaseCount('inventory_movements',1);$this->assertDatabaseHas('stocks',['product_id'=>$product->getKey(),'quantity'=>1]);
        $this->assertTrue($actor->hasWarehouseCapability('pick',$warehouse->getKey(),false));
    }

    public static function unusableActors(): array
    {
        return [['deactivated_at', '2026-12-05 10:00:00'], ['password_change_required', true], ['access_version', 2]];
    }

    public function test_worker_readonly_partner_names_render_exactly_in_both_lists_and_movement_details(): void
    {
        $actor = User::factory()->create(['role' => 'worker']);
        $partner = Partner::create(['name' => 'Ékezetes olvasható partner', 'type' => 'customer']);
        $warehouse = Warehouse::factory()->create();
        $actor->addWarehouseMembership($warehouse->getKey(), ['requester']);
        \App\Models\Category::factory()->create();
        $product = Product::factory()->create();
        $movement = \App\Models\InventoryMovement::create([
            'product_id' => $product->getKey(), 'warehouse_id' => $warehouse->getKey(), 'user_id' => $actor->id,
            'partner_id' => $partner->id, 'partner_name' => $partner->name, 'type' => 'out', 'quantity' => 1,
        ]);
        $this->actingAs($actor);
        $cases = [
            ['/partners', '//tr[@data-partner-id="'.$partner->id.'"]/td[@data-listing-column="name"]/span', $partner->name],
            ['/partners', '//article[@data-partner-id="'.$partner->id.'"]//h3/span', $partner->name],
            ['/movements', '//tr[@data-movement-id="'.$movement->id.'"]/td[@data-listing-column="reference"]/span', 'Partner: '.$partner->name],
            ['/movements', '//article[@data-movement-id="'.$movement->id.'"]//div[@data-listing-column="reference"]/span', 'Partner: '.$partner->name],
            ['/movements/'.$movement->id, '//dt[text()="Partner a rögzítéskor"]/following-sibling::dd/span', $partner->name],
        ];
        foreach ($cases as [$url, $selector, $expected]) {
            $response = $this->get($url)->assertOk()->assertDontSee(route('partners.edit', $partner), false);
            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
            $nodes = (new \DOMXPath($dom))->query($selector);
            $this->assertCount(1, $nodes);
            $this->assertSame($expected, trim($nodes->item(0)->textContent));
            $this->assertDoesNotMatchRegularExpression('/@(can|endcan|endif)\b|\}\}/', $nodes->item(0)->textContent);
        }
    }

    #[DataProvider('unusableActors')]
    public function test_fresh_service_boundary_rejects_unusable_or_stale_actor(string $field, mixed $value): void
    {
        $actor = User::factory()->create(['role' => 'manager', 'access_version' => 1]);
        $warehouse = Warehouse::factory()->create();
        $actor->addWarehouseMembership($warehouse->getKey(), ['supervisor']);
        \App\Models\Category::factory()->create();
        $product = Product::factory()->create();
        $before = $product->fresh()->getAttributes();
        // Keep the loaded actor stale, as with a form opened before the access change.
        DB::table('users')->where('id', $actor->id)->update([$field => $value]);
        $request = \Illuminate\Http\Request::create('/products/'.$product->getKey(), 'PATCH', ['lock_version' => $product->lock_version]);
        $request->setUserResolver(fn () => $actor);
        foreach (['master', 'receipt'] as $operation) {
            try {
                if ($operation === 'master') \App\Services\MasterDataEditor::update($product, $request, ['price' => 1], '/products/'.$product->getKey().'/edit');
                else app(\App\Services\InventoryService::class)->receiveManual([
                    'user_id' => $actor->id, 'product_id' => $product->getKey(), 'warehouse_id' => $warehouse->getKey(), 'quantity' => 1,
                ], (string) Str::uuid(), $actor);
                $this->fail('A használhatatlan vagy elavult fiók nem írhat.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
        $this->assertSame($before, $product->fresh()->getAttributes());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stocks', 0);
    }
}
