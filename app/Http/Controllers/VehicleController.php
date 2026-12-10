<?php

namespace App\Http\Controllers;

use App\Models\{Shipment, Vehicle};
use App\Policies\ShipmentPolicy;
use App\Queries\VehicleListing;
use App\Services\VehicleRegistry;
use App\Support\BusinessReadAccess;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Validation\ValidationException;

class VehicleController extends Controller
{
    public function page(Request $request)
    {
        abort_unless(BusinessReadAccess::current()->fleet(), 403, 'A járműtörzs megtekintéséhez vezetői vagy helyi kitárolási jogosultság szükséges.');

        $canManage = BusinessReadAccess::current()->values();
        try {
            $filters = VehicleListing::filters($request, $canManage);
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) throw $exception;
            return redirect()->route('vehicle-pages.index')->withErrors(['filters' => 'A járműlista szűrői már nem érvényesek.']);
        }

        return response()->view('vehicles.index', ['canManageVehicles' => $canManage, 'filters' => $filters])
            ->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless(BusinessReadAccess::current()->fleet(), 403, 'A járműtörzs megtekintéséhez vezetői vagy helyi kitárolási jogosultság szükséges.');
        if ($request->boolean('registry')) {
            return $this->response(VehicleListing::paginate(VehicleListing::filters($request, BusinessReadAccess::current()->values()))->toArray());
        }

        $vehicles = Vehicle::query()
            ->when(!BusinessReadAccess::current()->values() || $request->boolean('active_only'), fn ($query) => $query->where('active', true))
            ->orderBy('name')->orderBy('id')->get()->map(fn (Vehicle $vehicle) => $vehicle->registrySnapshot());

        return $this->response(['data' => $vehicles]);
    }

    public function relatedShipments(Request $request, Vehicle $vehicle, ShipmentPolicy $policy): JsonResponse
    {
        abort_unless(BusinessReadAccess::current()->fleet(), 403, 'A járműtörzs megtekintéséhez vezetői vagy helyi kitárolási jogosultság szükséges.');
        abort_unless($vehicle->active || BusinessReadAccess::current()->values(), 404, 'A jármű nem található.');

        $filters = $request->validate([
            'status' => 'sometimes|in:all,draft,in_transit,history',
            'page' => 'sometimes|integer|min:1|max:2147483647',
        ], [
            'status.*' => 'Válassz érvényes fuvarállapotot.',
            'page.*' => 'Adj meg érvényes oldalszámot.',
        ]);
        $statuses = match ($filters['status'] ?? 'all') {
            'draft' => ['draft'],
            'in_transit' => ['in_transit'],
            'history' => ['completed', 'cancelled'],
            default => null,
        };

        $shipments = $policy->visiblePlans(Shipment::query(), $request->user())->whereBelongsTo($vehicle)
            ->when($statuses, fn ($query) => $query->whereIn('status', $statuses))
            ->with('origin:warehouse_id,warehouse_name')->latest('id')
            ->paginate(12, ['id', 'reference', 'status', 'origin_warehouse_id'], 'page', $filters['page'] ?? 1)
            ->through(fn (Shipment $shipment) => [
                'id' => $shipment->id,
                'shipment_number' => $shipment->shipment_number,
                'reference' => $shipment->reference,
                'status' => $shipment->status,
                'status_label' => Shipment::STATUSES[$shipment->status] ?? 'Ismeretlen állapot',
                'origin_warehouse_name' => $shipment->origin->warehouse_name,
                'url' => route('shipments.show', $shipment),
            ]);

        return $this->response($shipments->toArray());
    }

    public function store(Request $request, VehicleRegistry $registry): JsonResponse
    {
        return $this->response($registry->save($request->user(), $request->all()), 201);
    }

    public function update(Request $request, Vehicle $vehicle, VehicleRegistry $registry): JsonResponse
    {
        return $this->response($registry->save($request->user(), $request->all(), $vehicle));
    }

    private function response(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
