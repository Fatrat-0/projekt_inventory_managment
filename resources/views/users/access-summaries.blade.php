<section aria-label="Fiók- és hozzáférésösszesítők" class="grid min-w-0 gap-4 xl:grid-cols-[3fr_4fr]">
@foreach(['Fiókok állapota'=>['total'=>['Összes fiók',[]],'active'=>['Aktív fiókok',['state'=>'active']],'inactive'=>['Inaktív fiókok',['state'=>'inactive']]],'Adminisztráció és raktári hozzárendelések'=>['active_admins'=>['Aktív adminisztrátorok',['state'=>'active','role'=>'admin']],'usable_admins'=>['Használható adminfiókok',['state'=>'usable_admin']],'assigned_staff'=>['Aktív munkatárs tárolt tagsággal',['state'=>'assigned']],'unassigned_staff'=>['Aktív munkatárs tagság nélkül',['state'=>'unassigned']]]] as $groupTitle=>$metrics)
    <div class="min-w-0 rounded-lg border border-gray-200 bg-white p-3"><h2 class="text-xs font-semibold text-gray-600">{{ $groupTitle }}</h2><dl class="mt-2 grid min-w-0 gap-2 {{ $loop->first?'sm:grid-cols-3':'sm:grid-cols-2' }}">
    @foreach($metrics as $key=>[$label,$params])
        <div class="min-w-0 rounded-md bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-600">{{ $label }} <x-context-help concept="access_accounts" /></dt><dd><a href="{{ route('users.index',$params) }}" data-access-summary="{{ $key }}" class="inline-flex min-h-11 items-center gap-2 rounded text-xl font-semibold tabular-nums hover:underline focus-visible:ring-2 focus-visible:ring-indigo-600 {{ ($key==='unassigned_staff' && $overview['summary'][$key]>0) || ($key==='usable_admins' && $overview['summary'][$key]<2)?'text-amber-900':'text-gray-900' }}" aria-label="{{ $label }}: {{ $overview['summary'][$key] }}, fiókok megnyitása">{{ $overview['summary'][$key] }}<x-icon name="chevron-right" class="h-3 w-3 text-gray-500" /></a></dd></div>
    @endforeach
    </dl></div>
@endforeach
</section>
