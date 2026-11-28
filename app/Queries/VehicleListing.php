<?php

namespace App\Queries;

use App\Support\ListingSort;

use App\Models\Vehicle;
use App\Support\ListingText;
use Illuminate\Http\Request;

final class VehicleListing
{
    public const SORTS = [
        'name' => 'Megnevezés', 'registration_number' => 'Rendszám',
        'payload_capacity_grams' => 'Hasznos teherbírás', 'pallet_slots_capacity' => 'Raklaphelykapacitás',
        'active' => 'Állapot', 'note' => 'Megjegyzés',
    ];

    public static function filters(Request $request, bool $canManage): array
    {
        $data = $request->validate([
            'search' => 'nullable|string|max:200', 'status' => 'nullable|in:all,active,inactive',
            ...ListingSort::rules(self::SORTS),
            'per_page' => 'nullable|integer|in:15,25,50,100', 'page' => 'nullable|integer|min:1|max:2147483647',
        ]);

        return ListingSort::normalize([
            'search' => trim($data['search'] ?? ''), 'status' => $canManage ? ($data['status'] ?? 'active') : 'active',
            'per_page' => (int) ($data['per_page'] ?? 15), 'page' => (int) ($data['page'] ?? 1),
        ] + array_intersect_key($data, array_flip(['sort_by', 'sort_dir', 'then_by', 'then_dir'])), self::SORTS, 'name', 'asc');
    }

    public static function paginate(array $filters)
    {
        $query = Vehicle::query()->when($filters['status'] !== 'all', fn ($q) => $q->where('active', $filters['status'] === 'active'));
        foreach (preg_split('/\s+/u', $filters['search'], -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(fn ($q) => ListingText::contains(ListingText::contains($q, 'name', $word), 'registration_number', $word, 'or'));
        }
        foreach (ListingSort::levels($filters, self::SORTS, 'name', 'asc') as ['field' => $field, 'direction' => $direction]) {
            if (!in_array($field, ['name', 'active'], true)) $query->orderByRaw("$field IS NULL");
            if ($field === 'active') $direction = $direction === 'asc' ? 'desc' : 'asc';
            $query->orderBy($field, $direction);
        }

        $query->orderBy('name')->orderBy('id');

        $page = $query->paginate($filters['per_page'], page: $filters['page']);
        if ($page->currentPage() > $page->lastPage()) {
            $page = $query->paginate($filters['per_page'], page: $page->lastPage(), total: $page->total());
        }

        return $page->through(fn (Vehicle $vehicle) => $vehicle->registrySnapshot());
    }
}
