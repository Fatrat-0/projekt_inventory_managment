<?php

namespace App\Queries;

use App\Support\{StockAnalysisScope, StockStatisticsCharts, StockValue};
use Brick\Math\BigDecimal;

class StockAnalytics
{
    public const METRICS = ['physical'=>'Fizikai készlet','available'=>'Kitárolható készlet','direct'=>'Közvetlenül kiadható készlet','stock_value'=>'Fizikai készletérték'];

    public function data(StockAnalysisScope $scope, string $metric): array
    {
        $summary = (array) InventoryMetrics::totals($scope->rows())->when($scope->values(),fn($q)=>$q->selectRaw(StockValue::sumSql('price','quantity').' AS stock_value'),fn($q)=>$q->selectRaw('NULL AS stock_value'))->first();
        foreach (array_keys($summary) as $key) if ($key !== 'stock_value' && $summary[$key] !== null) $summary[$key] = (int)$summary[$key];
        $summary['stock_value'] = $scope->values() ? StockValue::add('0', (string)$summary['stock_value']) : null;
        $ids = $scope->selectedWarehouseIds();
        $idSql = implode(',',array_map('intval',$ids)) ?: '0';
        $transit = $scope->transit()->selectRaw('COALESCE(SUM(quantity),0) AS total')
            ->selectRaw("COALESCE(SUM(CASE WHEN to_warehouse_id IN ({$idSql}) THEN quantity ELSE 0 END),0) AS incoming")
            ->selectRaw("COALESCE(SUM(CASE WHEN from_warehouse_id IN ({$idSql}) THEN quantity ELSE 0 END),0) AS outgoing")->first();
        $summary['transit'] = (int)$transit->total;
        $summary['incoming'] = (int)$transit->incoming;
        $summary['outgoing'] = (int)$transit->outgoing;
        $summary['network'] = $scope->global() && $scope->filters['warehouse_id'] === null ? $summary['physical']+$summary['transit'] : null;

        $warehouseTotals = InventoryMetrics::totals($scope->rows(),['warehouse_id'])->when($scope->values(),fn($q)=>$q->selectRaw(StockValue::sumSql('price','quantity').' AS stock_value'),fn($q)=>$q->selectRaw('NULL AS stock_value'))->get()->keyBy('warehouse_id');
        $warehouseItems = $scope->warehouses->whereIn('warehouse_id',$ids)->map(function ($warehouse) use ($warehouseTotals) {
            $row=$warehouseTotals->get($warehouse->getKey());
            return ['id'=>$warehouse->getKey(),'name'=>$warehouse->warehouse_name,'hint'=>'Raktár szerinti bontás','metrics'=>[
                'physical'=>$row ? (int)$row->physical : 0,'available'=>$row ? ($row->available === null ? null : (int)$row->available) : 0,
                'direct'=>$row ? ($row->direct === null ? null : (int)$row->direct) : 0,'stock_value'=>$row ? (string)$row->stock_value : '0.00']];
        })->values()->all();
        $direct = InventoryMetrics::totals($scope->rows(),['category_id'])->when($scope->values(),fn($q)=>$q->selectRaw(StockValue::sumSql('price','quantity').' AS stock_value'),fn($q)=>$q->selectRaw('NULL AS stock_value'))->get()->keyBy('category_id');
        $categories = $scope->categories->map(function ($category) use ($direct) {
            $category=clone $category; $row=$direct->get($category->getKey()); $metrics=CategoryStatistics::emptyMetrics();
            if ($row) foreach (array_keys($metrics) as $key) if (property_exists($row,$key)) $metrics[$key]=$row->$key === null ? null : ($key === 'stock_value' ? (string)$row->$key : (int)$row->$key);
            $category->setAttribute('direct_metrics',$metrics); return $category;
        });
        [$rolled,$invalid] = (new CategoryStatistics)->rollUp($categories,$categories->mapWithKeys(fn ($c)=>[$c->getKey()=>$c->direct_metrics])->all());
        foreach ($categories as $id=>$category) { $category->setAttribute('metrics',$rolled[$id]); $category->setAttribute('path',$category->category_name); }
        $slices = CategoryAnalytics::slices($categories,$scope->filters['category_id']);
        // Uncategorised products are a real disjoint group, not silently discarded.
        if ($scope->categoryIds === null && $direct->has('')) {
            $row=$direct->get(''); $slices[]=['id'=>null,'name'=>'Kategória nélkül','hint'=>'Kategóriához nem rendelt termékek','metrics'=>['physical'=>(int)$row->physical,'available'=>$row->available === null ? null : (int)$row->available,'direct'=>$row->direct === null ? null : (int)$row->direct,'stock_value'=>(string)$row->stock_value]];
        }
        if ($scope->network()) $warehouseItems = [['id'=>null,'name'=>'Teljes raktárhálózat – összesített nézet','hint'=>'Nem raktári részletező','metrics'=>array_intersect_key($summary,self::METRICS)]];
        $sort = function ($items) use ($metric,$scope) {
            usort($items,function ($a,$b) use ($metric) {
                $left=$a['metrics'][$metric]; $right=$b['metrics'][$metric];
                return ($left === null) <=> ($right === null) ?: ($left === null ? 0 : BigDecimal::of($right)->compareTo($left)) ?: strcmp($a['name'],$b['name']) ?: ($a['id'] ?? 0)<=>($b['id'] ?? 0);
            });
            return StockStatisticsCharts::bars($items,array_keys($scope->values()?self::METRICS:array_diff_key(self::METRICS,['stock_value'=>true])));
        };
        return ['summary'=>$summary,'composition'=>StockStatisticsCharts::composition($summary), 'categoryBars'=>$sort($slices),
            'warehouseBars'=>$sort($warehouseItems),'hierarchyIssue'=>array_intersect_key($invalid,array_fill_keys($scope->categoryIds ?? $categories->keys()->all(),true)) !== []];
    }
}
