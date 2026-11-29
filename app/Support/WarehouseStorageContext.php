<?php

namespace App\Support;

use App\Models\Warehouse;
use Illuminate\Support\Arr;

final class WarehouseStorageContext
{
    public static function url(Warehouse $warehouse, mixed $token, array $context = []): string
    {
        $url = ListingReturnContext::url('warehouses.locations.index', $token,
            fallback: ['warehouse' => $warehouse],
            scope: ['warehouse' => (int) $warehouse->getKey()]);
        // Keep outer list tokens separate instead of repeatedly encrypting tokens inside tokens.
        $context = array_filter([
            'context' => WarehouseListContext::token($context['context'] ?? ''),
            'detail_context' => WarehouseStockContext::token($context['detail_context'] ?? ''),
        ]);

        return $context ? $url.(str_contains($url, '?') ? '&' : '?').Arr::query($context) : $url;
    }
}
