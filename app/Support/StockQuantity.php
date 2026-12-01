<?php

namespace App\Support;

class StockQuantity
{
    public static function format(int|string|null $quantity): string
    {
        return $quantity === null ? 'Nem állapítható meg' : number_format((int) $quantity, 0, ',', ' ').' db';
    }
}
