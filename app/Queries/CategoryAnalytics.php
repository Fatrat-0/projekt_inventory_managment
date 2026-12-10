<?php

namespace App\Queries;

use App\Support\{CategoryTree, StockStatisticsCharts};
use Illuminate\Support\Collection;

/** Analytical scope intentionally excludes the detail table's search, status and ordering. */
class CategoryAnalytics
{
    public static function data(Collection $categories, ?int $categoryId, ?int $warehouseId): array
    {
        $tree = new CategoryTree($categories);
        $ids = $categoryId === null ? $categories->keys()->all() : $tree->branchIds($categoryId);
        $scope = $categories->only($ids)->keyBy('category_id');
        $summary = CategoryStatistics::emptyMetrics();
        foreach ($scope as $category) $summary = CategoryStatistics::combine($summary, $category->direct_metrics);
        $selected = $categoryId === null ? null : $categories->get($categoryId);
        $slices = self::slices($categories, $categoryId);
        $breadcrumbs = []; $visited = []; $node = $selected;
        while ($node && !isset($visited[$node->getKey()])) {
            $visited[$node->getKey()] = true;
            array_unshift($breadcrumbs, ['id' => $node->getKey(), 'name' => $node->category_name]);
            $node = $categories->get($node->parent_id);
        }
        $warehouses = StockDistribution::warehouses($ids, $warehouseId)->map(fn ($row) => ['id' => $row->warehouse_id, 'name' => $row->warehouse_name,
            'hint' => 'Kiválasztott kategóriaág · raktár #'.$row->warehouse_id, 'metrics' => ['physical' => (int) $row->physical, 'available' => $row->available === null ? null : (int) $row->available, 'stock_value' => (string) $row->stock_value]])->all();
        return ['summary' => $summary, 'selected' => $selected, 'breadcrumbs' => $breadcrumbs,
            'scopeIds' => $ids, 'composition' => StockStatisticsCharts::composition($summary),
            'categoryBars' => StockStatisticsCharts::bars($slices, (\App\Support\BusinessReadAccess::current()?->values() ?? true)?['physical','available','stock_value']:['physical','available']), 'warehouseBars' => StockStatisticsCharts::bars($warehouses, (\App\Support\BusinessReadAccess::current()?->values() ?? true)?['physical','available','stock_value']:['physical','available']),
            'hierarchyIssue' => $scope->contains('hierarchy_issue', true),
            'low' => $scope->where('stock_status', 'low')->sort(fn ($a, $b) => $b->shortage <=> $a->shortage ?: $a->getKey() <=> $b->getKey())->values(),
            'minimumRows' => $scope->values()];
    }

    /** Disjoint immediate branches, shared by category and scoped stock analyses. */
    public static function slices(Collection $categories, ?int $categoryId): array
    {
        $ids = $categoryId === null ? $categories->keys()->all() : (new CategoryTree($categories))->branchIds($categoryId);
        $scope = $categories->only($ids)->keyBy('category_id');
        $selected = $categoryId === null ? null : $categories->get($categoryId);
        $slices = [];
        if ($selected) $slices[] = ['id' => null, 'name' => 'Közvetlen termékek', 'hint' => 'Közvetlenül a kiválasztott kategóriába sorolva', 'metrics' => $selected->direct_metrics];
        foreach ($scope as $id => $category) {
            $id = $category->getKey();
            if ($categoryId === null ? $category->parent_id !== null && $scope->has($category->parent_id) : (int) $category->parent_id !== $categoryId) continue;
            $slices[] = ['id' => $id, 'name' => $category->category_name, 'hint' => $category->path.' · #'.$id, 'metrics' => $category->metrics];
        }
        return $slices;
    }
}
