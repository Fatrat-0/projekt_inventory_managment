<?php

namespace App\Support;

use App\Models\{User, Warehouse, WarehouseMembership};
use App\Services\TransferWorkflowOperations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** A request's permission snapshot; separate from inventory snapshots and write authorization. */
final class BusinessReadAccess
{
    public const REQUEST_KEY = 'business-read-access';
    private ?array $allWarehouseIds = null;

    private function __construct(public readonly User $actor, private readonly array $roles) {}

    public static function capture(User $actor): self
    {
        abort_unless($actor->role === null || array_key_exists($actor->role, User::ROLES), 403, 'A fiók szerepköre nem használható.');
        // HTTP calls capture this BEFORE opening an inventory snapshot, so these locks are short lived.
        return DB::transaction(function () use ($actor) {
            $current = app(TransferWorkflowOperations::class)->currentActor($actor);
            abort_unless(array_key_exists($current->role, User::ROLES), 403, 'A fiók szerepköre nem használható.');
            abort_if($current->password_change_required, 403, 'A folytatáshoz állíts be saját jelszót.');
            $rows = $current->warehouseMemberships()->join('warehouse_membership_roles as read_roles', 'read_roles.warehouse_membership_id', '=', 'warehouse_memberships.id')
                ->whereIn('read_roles.role', array_keys(WarehouseMembership::ROLES))->orderBy('warehouse_memberships.warehouse_id')->orderBy('read_roles.id')
                ->sharedLock()->get(['warehouse_memberships.warehouse_id', 'read_roles.role']);
            return new self($current, $rows->groupBy('warehouse_id')->map(fn ($rows) => $rows->pluck('role')->all())->all());
        });
    }

    public static function current(): ?self
    {
        $request = request();
        return $request->attributes->get(self::REQUEST_KEY);
    }

    public function admin(): bool { return $this->actor->role === 'admin'; }
    public function values(): bool { return in_array($this->actor->role, ['admin', 'manager'], true); }
    public function contacts(): bool { return $this->values(); }
    public function fleet(): bool { return $this->values() || $this->warehouseIds('pick') !== []; }
    public function coworkers(int $warehouseId): bool
    {
        return $this->admin() || ($this->actor->role === 'manager' && in_array($warehouseId, $this->warehouseIds('supervise'), true));
    }
    /** Only the actor's canonical memberships; never manufacture local memberships for admins. */
    public function ownMemberships(): array
    {
        $names = Warehouse::whereIntegerInRaw('warehouse_id', array_keys($this->roles))->pluck('warehouse_name', 'warehouse_id');
        $result = [];
        foreach ($this->roles as $id => $roles) {
            if (!isset($names[$id])) continue;
            $result[] = ['warehouse' => $names[$id], 'roles' => array_values(array_map(fn ($role) => WarehouseMembership::ROLES[$role], array_unique($roles))),
                'capabilities' => array_values(array_map(fn ($cap) => $cap['label'], array_filter(WarehouseMembership::CAPABILITIES, fn ($cap) => array_intersect($roles, $cap['roles']) !== [])))];
        }
        return $result;
    }
    public function network(): bool { return $this->values(); }
    public function fingerprint(): string
    {
        $roles=$this->roles;
        foreach($roles as &$assigned) sort($assigned, SORT_STRING);
        unset($assigned);ksort($roles,SORT_NUMERIC);
        return hash('sha256',json_encode([$this->actor->getKey(),$this->actor->role,$this->actor->access_version,$roles],JSON_THROW_ON_ERROR));
    }

    public function warehouseIds(?string $capability = null): array
    {
        if ($this->admin()) return $this->allWarehouseIds ??= array_map('intval', Warehouse::orderBy('warehouse_id')->pluck('warehouse_id')->all());
        $roles = $capability === null ? array_keys(WarehouseMembership::ROLES) : WarehouseMembership::CAPABILITIES[$capability]['roles'];
        return array_map('intval', array_keys(array_filter($this->roles, fn ($assigned) => array_intersect($assigned, $roles) !== [])));
    }

    public function analysisIds(): array { return $this->warehouseIds($this->values() ? null : 'supervise'); }
    public function hasLocal(): bool { return $this->admin() || $this->warehouseIds() !== []; }
    public function quantitativeAnalysis(): bool { return $this->values() || $this->analysisIds() !== []; }
    public function assertWarehouse(int $id, ?string $capability = null): void
    {
        abort_unless($this->admin() || in_array($id, $this->warehouseIds($capability), true), 404, 'A kért raktári adat nem érhető el.');
    }
    public function requireLocal(): void { abort_unless($this->hasLocal(), 403, 'Ehhez a nézethez érvényes raktári tagság szükséges.'); }
    public function warehouses(?string $capability = null)
    {
        return Warehouse::whereIntegerInRaw('warehouse_id', $this->warehouseIds($capability))->orderBy('warehouse_name')->orderBy('warehouse_id');
    }
    public function local($query, string $column = 'warehouse_id', ?string $capability = null)
    {
        return $this->admin() ? $query : $query->whereIntegerInRaw($column, $this->warehouseIds($capability));
    }
    public function assertSorts(Request $request): void
    {
        if ($this->values()) return;
        foreach (['sort_by', 'then_by', 'metric', 'distribution_metric'] as $key) {
            abort_if(in_array($request->input($key), ['price', 'stock_value', 'value', 'issue_value', 'shares', 'class'], true), 403, 'Ár- és értékalapú rendezéshez vagy elemzéshez vezetői jogosultság szükséges.');
        }
    }
}
