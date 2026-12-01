<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Product extends Model
{
    use HasFactory;

    protected $primaryKey = 'product_id';
    protected $fillable = ['product_name', 'sku', 'price', 'category_id', 'min_stock_override'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2'];
    }

    public function getPhysicalStockValueAttribute(): string
    {
        return \App\Support\StockValue::amount($this->price, (int) ($this->total_stock ?? 0));
    }

    public function getStockStateLabelAttribute(): string
    {
        return ['unknown' => 'Nem állapítható meg', 'out' => 'Kifogyott', 'unavailable' => 'Nem kiadható',
            'low' => 'Minimum alatt', 'ok' => 'Készlet'][$this->stock_state] ?? 'Nem állapítható meg';
    }

    // Egy termék EGY kategóriához tartozik
    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id', 'category_id');
    }

    public function defaultPackaging(): HasOne
    {
        return $this->hasOne(ProductPackaging::class, 'product_id', 'product_id');
    }

    // Egy termék TÖBB raktárban is lehet (Készletsorok)
    public function stocks()
    {
        return $this->hasMany(Stock::class, 'product_id', 'product_id');
    }
}
