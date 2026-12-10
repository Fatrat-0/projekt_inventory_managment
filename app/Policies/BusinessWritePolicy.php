<?php

namespace App\Policies;

use App\Models\User;

/** Business writes only. Read scopes and the five existing capabilities are unchanged. */
final class BusinessWritePolicy
{
    public function master(User $actor): bool
    {
        return $actor->isActive() && !$actor->password_change_required && in_array($actor->role, ['admin', 'manager'], true);
    }

    public function configuration(User $actor, int $warehouseId, bool $locked = false): bool
    {
        if (!$this->master($actor)) return false;
        if ($actor->role === 'admin') return true;
        if ($locked) return $actor->hasWarehouseCapability('supervise', $warehouseId, true);
        // Presentation only: one query for a list, never reused by critical write checks.
        $request = request();
        $key = 'business-write-supervisor-warehouses-'.$actor->getKey();
        if (!$request->attributes->has($key)) {
            $request->attributes->set($key, array_map('intval', $actor->warehouseMemberships()->withCapability('supervise')->pluck('warehouse_id')->all()));
        }
        return in_array($warehouseId, $request->attributes->get($key), true);
    }

    public function capability(User $actor, string $capability, int $warehouseId, bool $locked = false): bool
    {
        return $actor->isActive() && !$actor->password_change_required && ($actor->role === 'admin'
            || $actor->hasWarehouseCapability($capability, $warehouseId, $locked));
    }
}
