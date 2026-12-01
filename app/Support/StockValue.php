<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** Current product price, not historical accounting cost. No binary-float arithmetic. */
class StockValue
{
    public static function amount(string|int $price, int $quantity): string
    {
        return (string) BigDecimal::of($price)->multipliedBy($quantity)->toScale(2);
    }

    public static function add(string|int $left, string|int $right): string
    {
        return (string) BigDecimal::of($left)->plus($right)->toScale(2);
    }

    public static function format(string|int $amount): string
    {
        [$whole, $fraction] = explode('.', (string) BigDecimal::of($amount)->toScale(2));
        return preg_replace('/\B(?=(\d{3})+(?!\d))/', ' ', $whole).($fraction === '00' ? '' : ','.$fraction);
    }

    public static function sortSql(string $quantitySql): string
    {
        if (DB::getDriverName() !== 'sqlite') return "({$quantitySql} * products.price)";

        // SQLite has no native DECIMAL multiplication. A fixed-width lexical key preserves even a one-cent difference.
        DB::connection()->getPdo()->sqliteCreateFunction('inventory_stock_value', static function ($price, $quantity) {
            $minor = str_replace('.', '', self::amount((string) $price, (int) $quantity));
            $negative = str_starts_with($minor, '-');
            $digits = str_pad(ltrim($minor, '-'), 50, '0', STR_PAD_LEFT);
            return $negative ? '0'.strtr($digits, '0123456789', '9876543210') : '1'.$digits;
        }, 2);
        return "inventory_stock_value(products.price, ({$quantitySql}))";
    }

    public static function sumSql(string $price, string $quantity): string
    {
        if (DB::getDriverName() !== 'sqlite') return "COALESCE(SUM({$price} * {$quantity}), 0)";

        DB::connection()->getPdo()->sqliteCreateAggregate('inventory_stock_value_sum',
            static fn ($sum, $row, $unitPrice, $units) => self::add($sum ?? '0', self::amount((string) $unitPrice, (int) $units)),
            static fn ($sum, $rows) => $sum ?? '0.00', 2);
        return "inventory_stock_value_sum({$price}, {$quantity})";
    }
}
