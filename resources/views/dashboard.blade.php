<x-app-layout>
    <div class="app-page space-y-4 py-4" x-data="dashboardView({{ \Illuminate\Support\Js::from(['chartType' => $chartType, 'days' => $days]) }})" @pageshow.window="if ($event.persisted) window.location.reload()">
        @php $canManage = in_array(auth()->user()->role, ['admin', 'manager'], true); @endphp
        <header data-page-toolbar class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-xl font-bold text-gray-900">Vezérlőpult</h1>
                <p class="mt-1 text-xs text-gray-500">{{ number_format($totalProducts, 0, ',', ' ') }} termék · @if($readAccess?->hasLocal() || $scopeMode==='network'){{ number_format($totalWarehouses, 0, ',', ' ') }} raktár @else nincs raktári olvasási jogosultság @endif · Frissítve: <time datetime="{{ $asOf->toIso8601String() }}">{{ \App\Support\BusinessTime::format($asOf) }}</time></p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a data-dashboard-customize href="{{ route('dashboard.customize', ['days' => $days, 'chart' => $chartType, 'scope'=>$scopeMode] + $listPageParams) }}" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Testreszabás</a>
                <a href="{{ route('dashboard', ['days' => $days, 'chart' => $chartType, 'scope'=>$scopeMode] + $listPageParams) }}" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Frissítés</a>
                @if(($readAccess?->admin() ?? true) || $readAccess?->warehouseIds('operate'))<a href="{{ route('movements.create') }}" class="rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Új készletmozgás</a>@endif
            </div>
        </header>
        @include('components.read-scope-switch', ['scopeLabel'=>$readScopeLabel,'scopeMode'=>$scopeMode])
        {{-- Az elrendezés mentése sikeres marad egy ettől független szűrési hiba mellett is. --}}
        <x-operation-feedback :success-independent="true" />
        @if(!$dashboardLayout['visible'])
            <section data-dashboard-empty class="rounded-lg border border-dashed border-gray-300 bg-white p-8 text-center">
                <h2 class="font-semibold text-gray-900">Jelenleg minden blokk el van rejtve</h2>
                <p class="mt-2 text-sm text-gray-600">Válaszd ki, mely információkat szeretnéd látni a vezérlőpulton.</p>
                <a data-dashboard-customize href="{{ route('dashboard.customize', ['days' => $days, 'chart' => $chartType, 'scope'=>$scopeMode]) }}" class="mt-4 inline-flex rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Blokkok kiválasztása</a>
            </section>
        @else
            <div class="grid items-start gap-6 lg:grid-cols-2">
                @foreach($dashboardLayout['order'] as $panelId)
                    @if(in_array($panelId, $dashboardLayout['visible'], true))
                        <div data-dashboard-panel="{{ $panelId }}" class="min-w-0 {{ $dashboardPanels[$panelId]['wide'] ? 'lg:col-span-2' : '' }}">
                            @if(in_array($panelId,$unavailablePanels ?? [],true))
                                <section class="rounded-lg border border-gray-200 bg-white p-4"><h2 class="font-semibold">{{ $dashboardPanels[$panelId]['label'] }}</h2><p class="mt-2 text-sm text-gray-600">A blokk adatai ebben az olvasási körben nem elérhetők. Az elrendezési beállításod megmaradt.</p></section>
                            @else
                                @include($dashboardPanels[$panelId]['view'])
                            @endif
                        </div>
                    @endif
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>
