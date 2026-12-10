<div class="flex min-w-0 flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm">
    <p data-business-scope class="min-w-0 break-words font-medium text-gray-700">{{ $scopeLabel }}</p>
    @if(($readAccess?->network() ?? false) && !request()->routeIs('partners.*'))
        <nav aria-label="Olvasási hatókör" class="flex flex-wrap gap-2 text-xs">
            @if($readAccess->hasLocal())<a href="{{ request()->fullUrlWithQuery(['scope'=>'local','warehouse_id'=>null,'mode'=>null,'page'=>null]) }}" @if($scopeMode==='local') aria-current="page" @endif class="rounded-md px-2 py-2 font-medium text-indigo-700 hover:bg-indigo-50">Saját jogosult raktárak</a>@endif
            <a href="{{ request()->fullUrlWithQuery(['scope'=>'network','warehouse_id'=>null,'mode'=>null,'page'=>null]) }}" @if($scopeMode==='network') aria-current="page" @endif class="rounded-md px-2 py-2 font-medium text-indigo-700 hover:bg-indigo-50">Teljes raktárhálózat – összesített nézet</a>
        </nav>
    @endif
</div>
