<?php

namespace Tests\Feature;

use App\Models\{ManualReceiptBatch, Shipment, ShipmentReceiptItem, User, WarehouseLocation};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\{ExecutableFinder, Process};
use Tests\TestCase;

class WorksheetPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Shipment $shipment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->admin = User::where('email','admin@raktar.hu')->sole());
        $this->shipment = Shipment::where('reference','4/A bemutató – Kapacitás rendben')->sole();
    }

    private function text(string $bytes): string
    {
        $this->assertStringStartsWith('%PDF-', $bytes);
        $file = tempnam(sys_get_temp_dir(),'inventory-worksheet-');
        try {
            file_put_contents($file,$bytes);
            $tool = (new ExecutableFinder)->find('pdftotext');
            $this->assertNotNull($tool);
            return (new Process([$tool,'-enc','UTF-8',$file,'-']))->mustRun()->getOutput();
        } finally { unlink($file); }
    }

    private function fingerprint(): string
    {
        $tables = ['stocks','inventory_movements','transfer_stock_reservations','warehouse_transfer_tasks','warehouse_transfer_allocations',
            'shipment_dispatches','shipment_transit_items','shipment_receipts','shipment_receipt_items','shipment_receipt_putaways','manual_receipt_batches','manual_receipt_putaways','warehouse_placements','warehouse_locations','shipments'];
        return hash('sha256',json_encode(collect($tables)->mapWithKeys(fn($table)=>[$table=>DB::table($table)->orderBy('id')->get()])));
    }

    private function dispatchAndReceive(int $quantity = 50): ShipmentReceiptItem
    {
        $this->postJson(route('shipment-plans.dispatch.store',$this->shipment), ['operation_key'=>(string)Str::uuid(),'version'=>$this->shipment->version,'confirmed'=>true])->assertOk();
        $transit = $this->shipment->transitItems()->where('dispatched_quantity',200)->sole();
        $stop = $transit->stop;
        $this->postJson(route('shipment-plans.stops.receipts.store',[$this->shipment,$stop]),[
            'operation_key'=>(string)Str::uuid(),'version'=>$stop->receiving_version,'confirmed'=>true,
            'items'=>[['transit_item_id'=>$transit->id,'quantity'=>$quantity]],
        ])->assertCreated();
        return $transit->receiptItems()->sole();
    }

    public function test_picking_and_draft_manifest_print_actual_state_and_do_not_mutate_any_stock_or_task(): void
    {
        $intent = $this->shipment->intentAssignments()->active()->firstOrFail()->intent;
        $before = $this->fingerprint();
        foreach (['reports.picking'=>$intent,'reports.manifest'=>$this->shipment] as $route=>$model) {
            $text = $this->text($this->get(route($route,$model))->assertOk()->getContent());
            $this->assertStringContainsString($route === 'reports.picking' ? 'Ténylegesen végrehajtott forrásbontás' : 'Tervezet – feladás még nem történt',$text);
            $again = $this->text($this->get(route($route,[$model,'preview'=>1]))->assertOk()->getContent());
            $this->assertStringContainsString('készítés időpontjának',$again);
        }
        $this->assertSame($before,$this->fingerprint());
        $this->assertDatabaseCount('shipment_dispatches',0);
    }

    public function test_receiving_and_putaway_show_partial_receipt_pending_quantity_and_read_only_history(): void
    {
        $item = $this->dispatchAndReceive();
        $before = $this->fingerprint();
        $text = $this->text($this->get(route('reports.receiving',[$this->shipment,$item->receipt->stop]))->assertOk()->getContent());
        foreach (['Részben átvéve','200 db','50 db','150 db','Ténylegesen átvett'] as $label) $this->assertStringContainsString($label,$text);
        $text = $this->text($this->get(route('reports.putaway',$item))->assertOk()->getContent());
        foreach (['50 db','Még nincs végrehajtott betárolás','ajánlás nem foglalás'] as $label) $this->assertStringContainsString($label,$text);
        $text = $this->text($this->get(route('reports.manifest',$this->shipment))->assertOk()->getContent());
        $this->assertStringContainsString('Részben átvéve',$text);
        $this->assertStringNotContainsString('Tervezet – feladás még nem történt',$text);
        $this->assertSame($before,$this->fingerprint());
    }

    public function test_manual_and_shipment_putaway_print_only_executed_targets_not_recommendations(): void
    {
        $item = $this->dispatchAndReceive();
        $created = $this->postJson(route('movements.store'),['type'=>'in','product_id'=>$item->product_id,'warehouse_id'=>$item->to_warehouse_id,
            'quantity'=>12,'confirmed'=>true,'request_key'=>(string)Str::uuid()])->assertCreated();
        $batch = ManualReceiptBatch::findOrFail($created->json('batch.id'));
        $bin = WarehouseLocation::create(['warehouse_id'=>$item->to_warehouse_id,'code'=>'PDF-TARGET','name'=>'Kijelölt hely','kind'=>'shelf','max_weight_grams'=>100000]);
        $bin->forceFill(['width_cm'=>100,'height_cm'=>100,'depth_cm'=>100])->save();
        $command = ['quantity'=>3,'version'=>1,'to_location_id'=>$bin->id,'confirmed'=>true,'cargo_weight_kg'=>1,'pallet_slots'=>0,
            'dimensions_cm'=>['width'=>10,'height'=>10,'depth'=>10], 'site_verified'=>true];
        $this->postJson(route('movements.in.receipts.putaway',$batch),$command+['operation_key'=>(string)Str::uuid()])->assertCreated();
        $this->postJson(route('shipment-receipt-items.putaway.store',$item),$command+['operation_key'=>(string)Str::uuid()])->assertCreated();
        $before = $this->fingerprint();
        foreach (['reports.manual-putaway'=>$batch,'reports.putaway'=>$item] as $route=>$model) {
            $text = $this->text($this->get(route($route,$model))->assertOk()->getContent());
            foreach (['PDF-TARGET','3 db','nem a jelenlegi rekeszkészlet'] as $label) $this->assertStringContainsString($label,$text);
        }
        $this->assertSame($before,$this->fingerprint());
    }

    public function test_stop_and_warehouse_access_is_rechecked_for_every_pdf_and_revoked_memberships(): void
    {
        $item = $this->dispatchAndReceive();
        $stop = $item->receipt->stop;
        $otherStop = $this->shipment->stops()->whereKeyNot($stop->id)->firstOrFail();
        $worker = User::factory()->create(['role'=>'worker']);
        $worker->addWarehouseMembership($stop->warehouse_id,['receiving_operator']);
        $this->actingAs($worker)->get(route('reports.receiving',[$this->shipment,$stop]))->assertOk();
        $this->get(route('reports.putaway',$item))->assertOk();
        $this->get(route('reports.receiving',[$this->shipment,$otherStop]))->assertForbidden();
        $this->get(route('reports.manifest',$this->shipment))->assertForbidden();
        $worker->warehouseMemberships()->delete();
        $this->get(route('reports.receiving',[$this->shipment,$stop]))->assertForbidden();
        $this->get(route('reports.putaway',$item))->assertForbidden();
        $worker->forceFill(['password_change_required'=>true])->save();
        $this->get(route('reports.stock'))->assertRedirect(route('password.setup'));
    }

    public function test_filtered_intent_report_reuses_screen_scope_sort_and_all_rows(): void
    {
        $params = ['status'=>'approved','sort_by'=>'quantity','sort_dir'=>'desc','per_page'=>1,'page'=>2];
        $text = $this->text($this->get(route('reports.intents',$params))->assertOk()->getContent());
        $screen = $this->get(route('transfer-intent-pages.index',$params))->assertOk()->viewData('intents');
        $this->assertStringContainsString('Igények száma: '.$screen->total(),$text);
        foreach ($this->shipment->intentAssignments()->active()->get() as $assignment) $this->assertStringContainsString($assignment->intent->reference,$text);
        $worker = User::factory()->create(['role'=>'worker']);
        $private = $this->text($this->actingAs($worker)->get(route('reports.intents'))->assertOk()->getContent());
        $this->assertStringContainsString('Nincs jogosult, szűrésnek megfelelő igény.',$private);
        foreach ($this->shipment->intentAssignments()->active()->get() as $assignment) $this->assertStringNotContainsString($assignment->intent->reference,$private);
    }

    public function test_cancelled_and_completed_manifest_states_and_recorded_labels(): void
    {
        $this->shipment->update(['status'=>'cancelled']);
        $text = $this->text($this->get(route('reports.manifest',$this->shipment))->assertOk()->getContent());
        $this->assertStringContainsString('Visszavonva',$text);
        $this->assertStringNotContainsString('Tényleges indulás: 2026',$text);
        $this->shipment->update(['status'=>'draft']);
        $this->dispatchAndReceive(200);
        foreach ($this->shipment->stops as $stop) {
            $remaining = $stop->transitItems()->where('remaining_quantity','>',0)->get();
            if ($remaining->isEmpty()) continue;
            $this->postJson(route('shipment-plans.stops.receipts.store',[$this->shipment,$stop]),[
                'operation_key'=>(string)Str::uuid(),'version'=>$stop->receiving_version,'confirmed'=>true,
                'items'=>$remaining->map(fn($row)=>['transit_item_id'=>$row->id,'quantity'=>$row->remaining_quantity])->all(),
            ])->assertCreated();
        }
        $this->shipment->origin->update(['warehouse_name'=>'Utólag átnevezett forrás']);
        $text = $this->text($this->get(route('reports.manifest',$this->shipment))->assertOk()->getContent());
        $this->assertStringContainsString('Teljesítve – minden áru átvéve',$text);
        $this->assertStringNotContainsString('Utólag átnevezett forrás',$text);
        $dispatch = $this->shipment->dispatch()->sole();
        $snapshot = $dispatch->snapshot;
        unset($snapshot['cargo']);
        // Historical dispatches are immutable. Exercise an incomplete legacy read model in memory, never edit its record.
        $this->shipment->load(['origin','vehicle','transitItems'])->setRelation('dispatch',$dispatch->setAttribute('snapshot',$snapshot));
        $unknown = view('pdf.manifest', ['shipment'=>$this->shipment,'plan'=>['stops'=>[]], 'readiness'=>[], 'cargo'=>[],
            'options'=>\App\Support\ReportPdfOptions::defaults('manifest'),'exportedAt'=>now()])->render();
        $this->assertStringContainsString('részletes feladáskori rakományadat nem állapítható meg',$unknown);
        $this->assertStringNotContainsString('Feladáskor ellenőrizve',$unknown);
    }
}
