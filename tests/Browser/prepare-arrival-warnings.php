<?php

// Reuse the real, isolated three-intent/two-stop dispatch fixture and receiving service.
require dirname(__DIR__, 2).'/vendor/autoload.php';
\Illuminate\Support\Carbon::setTestNow('2026-12-24T12:00:00Z');
ob_start();
require __DIR__.'/prepare-shipment-receiving.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$shipment = \App\Models\Shipment::findOrFail($fixture['id']);
$mode = $argv[1] ?? 'long';
if (!in_array($mode, ['long','current','history','both'], true)) throw new RuntimeException('Ismeretlen próbafolyamat.');
$shipment->reference = 'Érkezési próba · '.$mode;
if ($mode === 'both') $shipment->planned_departure_at = '2026-12-24 11:00:00';
$shipment->save();
if ($mode !== 'long') {
    foreach ($shipment->transitItems as $line) $line->intent()->update(['requested_arrival_at'=>'2026-12-25 12:00:00','requested_arrival_date'=>null]);
}
if ($mode === 'history') {
    \Illuminate\Support\Carbon::setTestNow('2026-12-26T12:00:00Z');
    $actor = \App\Models\User::where('email','warehouse-admin@example.test')->sole();
    foreach ($shipment->stops as $stop) {
        $items = $stop->transitItems->map(fn ($line) => ['transit_item_id'=>$line->id,'quantity'=>$line->remaining_quantity])->all();
        app(\App\Services\ShipmentReceiving::class)->receive($actor,$shipment,$stop,[
            'operation_key'=>(string)\Illuminate\Support\Str::uuid(),'version'=>$stop->receiving_version,'confirmed'=>true,'items'=>$items,
        ]);
    }
}
echo json_encode(['id'=>$shipment->id,'number'=>$shipment->shipment_number,'mode'=>$mode], JSON_THROW_ON_ERROR);
