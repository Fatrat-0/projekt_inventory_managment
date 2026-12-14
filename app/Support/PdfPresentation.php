<?php

namespace App\Support;

/** Formatting only: all quantities, states and ratios come from existing shared readers. */
class PdfPresentation
{
    public static function title(array $options, string $type): string
    {
        $title = trim(preg_replace('/[\s\p{Z}]+/u', ' ', $options['document_title'] ?? ''));
        return $title !== '' ? $title : $type;
    }
    public static function minimum(?int $minimum): string { return $minimum === null ? 'Nincs beállítva' : StockQuantity::format($minimum); }
    public static function state($category): string { return \App\Queries\CategoryStatistics::STATUSES[$category->stock_status]; }
    public static function descendants($category): ?string
    {
        if ($category->hierarchy_issue || $category->low_descendant_count === null) return 'Leszármazottak: nem állapítható meg';
        return $category->low_descendant_count > 0 ? $category->low_descendant_count.' hiányos leszármazott' : null;
    }
    public static function parentPath(string $path): ?string
    {
        return str_contains($path, ' / ') ? mb_substr($path, 0, mb_strrpos($path, ' / ')) : null;
    }
    public static function distributionContext(array $bar): ?string
    {
        $path = preg_replace('/ · #\d+$/u', '', $bar['hint']);
        return self::parentPath($path);
    }
}
