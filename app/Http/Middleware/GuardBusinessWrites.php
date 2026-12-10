<?php

namespace App\Http\Middleware;

use App\Policies\BusinessWritePolicy;
use App\Services\TransferWorkflowOperations;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The actor/membership locks live until the outermost business write commits. */
final class GuardBusinessWrites
{
    public function handle(Request $request, Closure $next)
    {
        $rule = $this->rule($request);
        if ($rule === null) return $next($request);
        $execute = function () use ($request, $next, $rule) {
            $actor = app(TransferWorkflowOperations::class)->currentActor($request->user());
            $policy = app(BusinessWritePolicy::class);
            [$kind, $warehouseId] = $rule;
            $allowed = match ($kind) {
                'master' => $policy->master($actor),
                'configuration' => $policy->configuration($actor, $warehouseId, true),
                default => $policy->capability($actor, $kind, $warehouseId, true),
            };
            abort_unless($allowed, 403, match ($kind) {
                'master' => 'A törzsadat létrehozásához vagy módosításához vezetői jogosultság szükséges.',
                'configuration' => 'A raktári konfigurációhoz adminisztrátori vagy helyi felügyelői joggal rendelkező raktárvezetői hozzáférés szükséges.',
                default => 'Ehhez a művelethez nincs megfelelő jogosultságod az érintett raktárban. A hozzáférés időközben is megváltozhatott.',
            });
            return $next($request);
        };
        return DB::transaction($execute, 3);
    }

    private function rule(Request $request): ?array
    {
        if ($request->routeIs('products.create', 'products.edit', 'products.store', 'products.update', 'products.destroy',
            'partners.create', 'partners.edit', 'partners.store', 'partners.update', 'partners.destroy', 'partners.archive', 'partners.restore',
            'categories.create', 'categories.edit', 'categories.store', 'categories.update', 'categories.destroy', 'warehouses.create', 'warehouses.store')) return ['master', 0];
        if ($request->routeIs('warehouses.edit', 'warehouses.update', 'warehouses.destroy', 'warehouses.floor-plan.update',
            'warehouses.floor-plan.systems.*', 'warehouses.storage-systems.bins.update', 'warehouses.locations.store', 'warehouses.locations.update')) {
            return ['configuration', (int) $request->route('warehouse')->getKey()];
        }
        if ($request->routeIs('stock.minimum')) return ['configuration', (int) $request->route('stock')->warehouse_id];
        if ($request->routeIs('movements.store') && $request->input('type') === 'in') return ['receive', (int) $request->input('warehouse_id')];
        if ($request->routeIs('movements.return.create', 'movements.return.store', 'movements.quality.store')) {
            $movement = $request->route('movement')->fresh();
            abort_unless($movement, 404);
            return [$request->routeIs('movements.quality.store') ? 'supervise' : ($movement->type === 'out' ? 'receive' : 'pick'), (int) $movement->warehouse_id];
        }
        return null;
    }
}
