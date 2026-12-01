<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ \App\Support\PdfPresentation::title($options, 'Raktári leltárív') }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #333; }
        h1 { text-align: center; color: #1a202c; border-bottom: 2px solid #cbd5e0; padding-bottom: 8px; margin-bottom: 5px; }
        .subtitle { text-align: center; color: #718096; font-size: 12px; margin-bottom: 10px; font-weight: bold; }
        .date { text-align: right; margin-bottom: 15px; font-style: italic; color: #4a5568; }
        .filter-box { background-color: #f7fafc; border: 1px dashed #cbd5e0; padding: 8px; margin-bottom: 15px; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th { background-color: #edf2f7; font-weight: bold; text-align: left; padding: 6px; border: 1px solid #cbd5e0; }
        td { padding: 6px; border: 1px solid #cbd5e0; vertical-align: top; }
        .text-right { text-align: right; }
        .stock-breakdown { margin-top: 3px; font-size: 9px; font-weight: normal; color: #596579; }
        .text-center { text-align: center; }
        .total-row { font-weight: bold; background-color: #edf2f7; }
        .count-box { border-bottom: 1px dotted #718096; display: inline-block; width: 70px; height: 14px; }
        .signatures { margin-top: 50px; width: 100%; }
        .signatures td { border: none; text-align: center; padding-top: 40px; }
    </style>
    @include('pdf.shared-style')
</head>
<body>
    @include('pdf.shared-header', ['documentTitle'=>'Raktári leltárív'])
    <p class="scope"><strong>Leltár köre:</strong> {{ ($partial ?? !empty($filterInfo)) ? 'Szűrt terméklista (részleges leltár).' : 'Teljes terméklista.' }} A felsorolt termékek minden raktárból összesített fizikai készlete szerepel; a raktárszűrés a termékek körét szűkíti.</p>

    @if($options['blind_mode'])
        <div class="subtitle">VAKLELTÁR MÓD (Rendszerbeli mennyiségek elrejtve az ellenőrzéshez)</div>
    @endif

    @if($options['show_filters'])
        <div class="filter-box">
            @if(!empty($filterInfo))
                <strong>Alkalmazott szűrők (Részleges leltár):</strong> {{ implode(' | ', $filterInfo) }}
            @else
                <strong>Lekérdezés típusa:</strong> Teljes raktárkészlet (szűrés nélkül)
            @endif
        </div>
    @endif

    @php
        // Kiszámoljuk, hány alap oszlop van az "Összesen" sor colspan-jához
        $baseCols = 1; // A Termék megnevezése mindig látszik
        if($options['show_sku']) $baseCols++;
        if($options['show_category']) $baseCols++;
        if($options['show_warehouses']) $baseCols++;
    @endphp

    <table>
        <thead>
            <tr>
                @if($options['show_sku']) <th>Cikkszám</th> @endif
                <th>Termék megnevezése</th>
                @if($options['show_category']) <th>Kategória</th> @endif
                @if($options['show_warehouses']) <th>Raktári eloszlás</th> @endif
                @if(!$options['blind_mode'])
                    <th class="text-right">Rendszer szerint</th>
                @endif
                @if($options['show_count_col'] || $options['blind_mode'])
                    <th class="text-center" style="width: 110px;">Számolt (Tényleges)</th>
                @endif
                @if($options['show_prices'] && !$options['blind_mode'])
                    <th class="text-right">Egységár</th>
                    <th class="text-right">Összérték</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @php 
                $grandTotalQty = 0;
                $grandTotalQuarantined = 0;
                $grandTotalValue = 0;
            @endphp
            
            @foreach($products as $product)
                @php
                    $totalStock = $product->total_stock;
                    $totalQuarantined = $product->total_quarantined;
                    $totalValue = $product->physical_stock_value;
                    $grandTotalQty += $totalStock;
                    $grandTotalQuarantined += $totalQuarantined;
                    $grandTotalValue = \App\Support\StockValue::add($grandTotalValue, $totalValue);
                @endphp
                
                <tr>
                    @if($options['show_sku']) <td>{{ $product->sku }}</td> @endif
                    <td><strong>{{ $product->product_name }}</strong></td>
                    @if($options['show_category']) <td>{{ optional($product->category)->category_name ?? '-' }}</td> @endif
                    
                    @if($options['show_warehouses'])
                        <td>
                            @forelse($product->stocks as $stock)
                                {{ $stock->warehouse->warehouse_name }}: 
                                {{ $options['blind_mode'] ? '___ db' : $stock->quantity . ' db' }}<br>
                                @if(!$options['blind_mode'] && $stock->quarantined_quantity > 0)<div class="stock-breakdown">Kiadható: {{ \App\Support\StockQuantity::format($stock->pickable_quantity) }} · Elkülönítve: {{ $stock->quarantined_quantity }} db</div>@endif
                            @empty
                                <em>Nincs készleten</em>
                            @endforelse
                        </td>
                    @endif

                    @if(!$options['blind_mode'])
                        <td class="text-right"><strong>{{ $totalStock }} db</strong>@if($totalQuarantined > 0 || $product->total_available === null || $product->total_available != $totalStock)<div class="stock-breakdown">Kiadható: {{ \App\Support\StockQuantity::format($product->total_available) }}<br>Elkülönítve: {{ $totalQuarantined }} db</div>@endif</td>
                    @endif

                    @if($options['show_count_col'] || $options['blind_mode'])
                        <td class="text-center"><span class="count-box"></span> db</td>
                    @endif
                    
                    @if($options['show_prices'] && !$options['blind_mode'])
                        <td class="text-right">{{ \App\Support\StockValue::format($product->price) }} Ft</td>
                        <td class="text-right"><strong>{{ \App\Support\StockValue::format($totalValue) }} Ft</strong></td>
                    @endif
                </tr>
            @endforeach

            @if(!$options['blind_mode'])
                <tr class="total-row">
                    <td colspan="{{ $baseCols }}" class="text-right">Mindösszesen:</td>
                    <td class="text-right">{{ $grandTotalQty }} db @if($grandTotalQuarantined > 0)<div class="stock-breakdown">Kiadható: {{ \App\Support\StockQuantity::format($products->contains(fn ($item) => $item->total_available === null) ? null : $products->sum('total_available')) }}<br>Elkülönítve: {{ $grandTotalQuarantined }} db</div>@endif</td>
                    @if($options['show_count_col']) <td></td> @endif
                    @if($options['show_prices'])
                        <td></td>
                        <td class="text-right">{{ \App\Support\StockValue::format($grandTotalValue) }} Ft</td>
                    @endif
                </tr>
            @endif
        </tbody>
    </table>

    @if(!$options['blind_mode'])<p class="stock-breakdown">A rendszer szerinti mennyiség fizikai készlet, az elkülönített árut is tartalmazza.</p>@endif
    @if($options['show_prices'] && !$options['blind_mode'])<p class="muted">A készletérték a termékek jelenlegi egységárain alapuló nyilvántartási érték, nem történeti bekerülési érték.</p>@endif

    @if($options['show_signatures'])
        <table class="signatures">
            <tr>
                <td>___________________________<br>Leltározást végezte</td>
                <td>___________________________<br>Raktárvezető jóváhagyása</td>
            </tr>
        </table>
    @endif

</body>
</html>
