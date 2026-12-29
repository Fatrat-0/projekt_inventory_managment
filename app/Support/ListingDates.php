<?php

namespace App\Support;

use Illuminate\Http\Request;
use Carbon\CarbonImmutable;

class ListingDates
{
    public static function rules(Request $request): array
    {
        $date = ['nullable', 'date_format:Y-m-d', static function ($attribute, $value, $fail): void {
            try {
                BusinessTime::date($value);
            } catch (\InvalidArgumentException|\TypeError) {
                $fail('Adj meg érvényes dátumot 1000 és 9999 közötti évszámmal.');
            }
        }];
        return [
            'date_from' => $date,
            'date_to' => array_merge($date, $request->filled('date_from') ? ['after_or_equal:date_from'] : []),
        ];
    }

    public static function apply($query, array $filters, string $column): void
    {
        if ($filters['date_from'] ?? null) $query->where($column, '>=', BusinessTime::range($filters['date_from'], $filters['date_from'])['start']);
        if ($filters['date_to'] ?? null) $query->where($column, '<', BusinessTime::range($filters['date_to'], $filters['date_to'])['end']);
    }

    public static function presets(string $route, array $filters): array
    {
        $today = CarbonImmutable::parse(BusinessTime::today(), config('time.business_timezone'));
        $ranges = [
            'today' => ['Ma', $today, $today],
            'last7' => ['Elmúlt 7 nap', $today->copy()->subDays(6), $today],
            'last30' => ['Elmúlt 30 nap', $today->copy()->subDays(29), $today],
            'month' => ['Ez a hónap', $today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
        ];
        $presets = [];
        foreach ($ranges as $key => [$label, $from, $to]) {
            $from = $from->toDateString(); $to = $to->toDateString();
            $params = array_replace($filters, ['date_from' => $from, 'date_to' => $to]);
            unset($params['page']);
            $presets[$key] = ['label' => $label, 'from' => $from, 'to' => $to, 'url' => route($route, $params),
                'active' => ($filters['date_from'] ?? null) === $from && ($filters['date_to'] ?? null) === $to];
        }
        return $presets;
    }
}
