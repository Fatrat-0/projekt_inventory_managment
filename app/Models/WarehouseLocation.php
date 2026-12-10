<?php

namespace App\Models;

use App\Support\WarehouseStorageOverview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class WarehouseLocation extends Model
{
    public const KINDS = ['shelf' => 'Polc', 'pallet' => 'Raklaphely'];

    protected $fillable = ['warehouse_id', 'code', 'name', 'kind', 'max_weight_grams', 'max_pallet_slots', 'active'];

    protected function casts(): array
    {
        return ['max_weight_grams' => 'integer', 'max_pallet_slots' => 'integer', 'active' => 'boolean', 'lock_version' => 'integer',
            'floor_x' => 'integer', 'floor_y' => 'integer', 'floor_width' => 'integer', 'floor_height' => 'integer'];
    }

    public function placements()
    {
        return $this->hasMany(WarehousePlacement::class);
    }

    public function system() { return $this->belongsTo(WarehouseStorageSystem::class, 'system_id'); }
    public function level() { return $this->belongsTo(WarehouseStorageLevel::class, 'level_id'); }

    public function pickingPosition(): array
    {
        return [
            'zone' => $this->system?->zone?->name,
            'system' => $this->system ? $this->system->displayCode().' · '.$this->system->name : null,
            'level' => $this->level ? $this->level->number.'. szint' : null,
            'bin' => $this->bin_number ? $this->bin_number.($this->system?->kind === 'floor' ? '. padlóhely' : '. rekesz') : null,
        ];
    }

    public function allowedCategories()
    {
        return $this->belongsToMany(Category::class, 'warehouse_location_categories', 'location_id', 'category_id');
    }

    public function reservations()
    {
        return $this->hasMany(InventoryTransfer::class, 'to_location_id')->where('status', 'pending');
    }

    public function openLoadDiscrepancies()
    {
        return $this->hasMany(WarehouseLoadVerification::class, 'location_id')->openDiscrepancies();
    }

    public function scopeWithCapacityUsage(Builder $query): Builder
    {
        return $query->withSum('placements as occupied_weight', 'cargo_weight_grams')
            ->withSum('placements as occupied_slots', 'pallet_slots')
            ->withSum('reservations as reserved_weight', 'cargo_weight_grams')
            ->withSum('reservations as reserved_slots', 'pallet_slots')
            ->with('openLoadDiscrepancies.placement');
    }

    public function freeWeight(): int
    {
        $free = $this->remainingWeight();

        return $this->openLoadDiscrepancies->isEmpty() ? $free : min(0, $free);
    }

    public function freeSlots(): ?int
    {
        $free = $this->remainingSlots();

        return $free === null || $this->openLoadDiscrepancies->isEmpty() ? $free : min(0, $free);
    }

    public function remainingWeight(): int
    {
        return $this->max_weight_grams - $this->effectiveOccupiedWeight() - (int) $this->reserved_weight;
    }

    public function remainingSlots(): ?int
    {
        return $this->max_pallet_slots === null ? null
            : $this->max_pallet_slots - $this->effectiveOccupiedSlots() - (int) $this->reserved_slots;
    }

    public function effectiveOccupiedWeight(): int
    {
        return (int) $this->occupied_weight + (int) $this->openLoadDiscrepancies->sum(fn ($event) => $event->placement
            ? max(0, $event->measured_weight_grams - $event->placement->cargo_weight_grams) : 0);
    }

    public function effectiveOccupiedSlots(): int
    {
        return (int) $this->occupied_slots + (int) $this->openLoadDiscrepancies->sum(fn ($event) => $event->placement
            ? max(0, $event->measured_pallet_slots - $event->placement->pallet_slots) : 0);
    }

    public static function pickerOptions(?callable $details = null, ?array $warehouseIds = null): array
    {
        $query = self::withCapacityUsage()->when($warehouseIds!==null,fn($q)=>$q->whereIntegerInRaw('warehouse_id',$warehouseIds))->orderBy('code');
        if ($details) $query->with(['system.zone', 'level']);
        $locations = $query->get();
        $free = WarehouseStorageOverview::locationAvailability($locations, allBinsLoaded: true);

        return $locations->groupBy('warehouse_id')
            ->map(fn ($locations) => $locations->where('active', true)->map(function (self $location) use ($details, $free) {
                $extra = $details ? $details($location) : [];
                $capacity = $free[$location->id];
                $label = $capacity['discrepancies'] ? 'terhelési eltérés' : self::formatWeight($capacity['weight']).' kg'
                    .($capacity['slots'] === null ? '' : ', '.$capacity['slots'].' raklaphely').' szabad';

                return [
                    'id' => (string) $location->id,
                    'kind' => $location->kind,
                    'label' => $location->code.' · '.($extra['position_label'] ?? $location->name).' ('.$label.')',
                ] + $extra;
            })->values()->all())->all();
    }

    public static function formatWeight(int $grams): string
    {
        return rtrim(rtrim(number_format($grams / 1000, 3, ',', ' '), '0'), ',');
    }
}
