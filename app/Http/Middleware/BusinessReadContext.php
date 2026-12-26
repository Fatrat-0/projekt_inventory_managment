<?php

namespace App\Http\Middleware;

use App\Support\{BusinessReadAccess, BusinessReadProjection};
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class BusinessReadContext
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user() && !$request->routeIs('home', 'password.*', 'verification.*', 'account.action.*', 'mfa.*', 'logout', 'login', 'session-timeout.*')) {
            $access = BusinessReadAccess::capture($request->user());
            $request->attributes->set(BusinessReadAccess::REQUEST_KEY, $access);
            Auth::guard('web')->setUser($access->actor);
            $request->setUserResolver(fn () => $access->actor);
            if ($request->isMethod('GET')) {
                $access->assertSorts($request);
                $this->authorizeRead($request, $access);
            }
        }
        $response = $next($request);
        if (isset($access)) {
            if ($response instanceof \Illuminate\Http\JsonResponse) $response->setData(BusinessReadProjection::data($response->getData(true), $access));
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('X-Read-Access', $access->fingerprint());
            $response->headers->set('Vary', trim($response->headers->get('Vary', '').', Cookie', ', '));
        }
        return $response;
    }

    private function authorizeRead(Request $request, BusinessReadAccess $access): void
    {
        if ($request->routeIs('products.abc', 'reports.product-abc', 'partners.statistics', 'reports.partner-statistics', 'partners.duplicates', 'partners.duplicates-edit')) abort_unless($access->values(), 403, 'Ehhez a vezetői nézethez nincs jogosultságod.');
        if ($request->routeIs('products.statistics', 'reports.product-statistics', 'categories.statistics', 'reports.category')) abort_unless($access->quantitativeAnalysis(), 403, 'Ehhez a mennyiségi elemzéshez helyi felügyelői jogosultság szükséges.');
        if ($request->routeIs('stock.index', 'movements.index', 'quality-returns.index', 'reports.stock', 'reports.quality', 'export.inventory', 'export.movements', 'warehouses.index')) $access->requireLocal();
        if ($request->routeIs('warehouses.*') && $request->route('warehouse') && !$request->routeIs('warehouses.edit')) {
            $warehouse = $request->route('warehouse');
            $access->assertWarehouse((int) ($warehouse instanceof \Illuminate\Database\Eloquent\Model ? $warehouse->getKey() : $warehouse));
        }
        if ($request->routeIs('movements.stock') && filter_var($request->input('warehouse_id'), FILTER_VALIDATE_INT) !== false) $access->assertWarehouse((int) $request->input('warehouse_id'));
        if ($request->routeIs('movements.show', 'movements.out.history')) {
            $movement = $request->route('movement');
            if (!$movement instanceof \App\Models\InventoryMovement) $movement = \App\Models\InventoryMovement::findOrFail($movement);
            $access->assertWarehouse((int) $movement->warehouse_id);
        }
        if ($request->routeIs('quality-returns.index', 'reports.quality')) abort_unless($access->admin() || $access->warehouseIds('operate'), 403, 'A minősítési munkalistához helyi operatív jogosultság szükséges.');
    }
}
