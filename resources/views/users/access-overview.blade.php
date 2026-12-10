<x-user-layout :context="$filters['context']">
<div class="app-page min-w-0 space-y-4 py-4" data-access-overview x-data @pageshow.window="if($event.persisted) window.location.reload()">
    <x-page-toolbar title="Hozzáférések" /><x-operation-feedback />
    <p class="text-sm text-gray-600">Tekintsd át, mely munkatársak férnek hozzá az egyes raktárakhoz, és kezeld a hozzárendeléseiket.</p>
    <section aria-label="Raktári hozzáférésösszesítők" class="grid min-w-0 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach(['total'=>['Nyilvántartott raktárak',null],'with_active'=>['Raktárak aktív helyi taggal','with_active'],'without_active'=>['Raktárak aktív helyi tag nélkül','no_active']] as $key=>[$label,$condition])
        <a data-warehouse-summary="{{ $key }}" href="{{ route('users.access-overview',array_replace($filters,['condition'=>$condition,'search'=>null,'capability'=>null,'page'=>null])) }}#access-warehouse-list" class="min-w-0 rounded-lg border border-gray-200 bg-white p-4 hover:border-indigo-400 focus-visible:ring-2 focus-visible:ring-indigo-600"><span class="block text-xs text-gray-600">{{ $label }}</span><strong class="mt-2 block text-2xl tabular-nums {{ $key==='without_active' && $overview['warehouseSummary'][$key]>0?'text-amber-800':'text-gray-900' }}">{{ $overview['warehouseSummary'][$key] }}</strong></a>
        @endforeach
        <a data-warehouse-summary="unassigned_staff" href="{{ route('users.index',['state'=>'unassigned']) }}" class="min-w-0 rounded-lg border border-gray-200 bg-white p-4 hover:border-indigo-400 focus-visible:ring-2 focus-visible:ring-indigo-600"><span class="block text-xs text-gray-600">Aktív, tagság nélküli munkatársak</span><strong class="mt-2 block text-2xl tabular-nums {{ $overview['summary']['unassigned_staff']>0?'text-amber-800':'text-gray-900' }}">{{ $overview['summary']['unassigned_staff'] }}</strong></a>
    </section>
    @include('users.access-warnings')
    @include('users.access-details')
    <details data-access-statistics class="min-w-0 rounded-lg border border-gray-200 bg-white p-4" @if($filters['statistics']) open @endif><summary class="cursor-pointer py-1 font-semibold">Hozzáférési statisztikák</summary><div class="mt-4 space-y-4">
        @include('users.access-summaries')
    <section aria-label="Hozzáférési diagramok" class="space-y-3">
    <form method="GET" class="flex min-w-0 flex-wrap items-end justify-end gap-3"><input type="hidden" name="statistics" value="1">@foreach(\Illuminate\Support\Arr::except($filters,['accounts','statistics']) as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach @if(request()->filled('page'))<input type="hidden" name="page" value="{{ request()->integer('page') }}">@endif<div><label for="access-chart-accounts" class="text-xs">Diagramok fiókköre</label><select id="access-chart-accounts" name="accounts" onchange="this.form.requestSubmit()" class="mt-1 min-h-11 w-full rounded-md border-gray-300 text-sm">@foreach(['active'=>'Aktív fiókok','inactive'=>'Inaktív fiókok','all'=>'Összes fiók'] as $key=>$label)<option value="{{ $key }}" @selected($filters['accounts']===$key)>{{ $label }}</option>@endforeach</select></div><noscript><button class="min-h-11 rounded-md border px-3">Diagramok frissítése</button></noscript><p class="pb-3 text-xs text-gray-500">Csak a két diagramot szűri; a rendszerösszesítőket és raktári listát nem.</p></form>
    <div class="grid min-w-0 gap-4 lg:grid-cols-2">
        @include('users.access-ring',['ringKey'=>'roles','title'=>'Globális szerepkörök','description'=>'A kiválasztott diagramkör összes fiókja. Az aktív státusz és az első jelszóbeállítás befejezése külön fogalom.','ringColors'=>collect($overview['roles'])->keys()->map(fn($role)=>\App\Support\RoleReference::COLORS[$role])->all(),'parts'=>collect($overview['roles'])->mapWithKeys(fn($n,$role)=>[\App\Models\User::ROLES[$role]=>$n])->all()])
        @include('users.access-ring',['ringKey'=>'memberships','title'=>'Helyi tagságok megoszlása','description'=>'Csak nem adminisztrátor munkatársak a kiválasztott diagramkörben. Tárolt hozzárendelések, nem használható műveleti képességek.','parts'=>$overview['membershipDistribution']])
    </div>
    </section>
    <p class="text-xs text-gray-600">A kimutatás minden nyilvántartott raktárat tartalmaz.</p>
    </div></details>
</div>
</x-user-layout>
