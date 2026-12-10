<div data-access-members-total="{{ $members->total() }}">
    <ul class="max-h-80 space-y-3 overflow-y-auto overscroll-contain text-sm">
    @forelse($members as $user)
        <li data-access-member="{{ $user->id }}" class="min-w-0 border-b border-gray-100 pb-3 last:border-0">
            <div class="flex min-w-0 flex-wrap items-center justify-between gap-2"><a href="{{ route('users.show',$user) }}" class="min-w-0 break-words font-semibold text-indigo-700 hover:underline">{{ $user->name }}</a>@include('users.status')</div>
            <p class="mt-1 text-xs text-gray-600">{{ \App\Models\User::ROLES[$user->role] }} · {{ \App\Models\WarehouseMembership::roleLabels($user->warehouseMemberships->first()->roleCodes()) ?: 'Helyi szerepkör nincs megadva' }}</p>
            @if(!$user->isActive())<p class="mt-1 text-xs text-gray-500">Tárolt tagság, nem használható hozzáférés.</p>@elseif($user->password_change_required)<p class="mt-1 text-xs text-amber-900">Saját jelszó beállítására vár.</p>@elseif(!$user->warehouseMemberships->first()->roleCodes())<p class="mt-1 text-xs text-amber-900">A használathoz helyi szerepkört kell választani.</p>@endif
            <a href="{{ route('users.edit',['user'=>$user,'assign_warehouse'=>$warehouse->getKey()]) }}#raktari-tagsagok" class="mt-1 inline-flex min-h-9 items-center text-xs text-indigo-700 underline">Hozzárendelés módosítása</a>
        </li>
    @empty
        <li role="status" class="text-gray-600">Nincs helyi munkatárs hozzárendelve. A globális adminisztrátor továbbra is kezelheti a raktárat.</li>
    @endforelse
    </ul>
    @if($members->hasPages())<nav aria-label="Munkatársak lapozása" class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm">@if($members->previousPageUrl())<a data-access-members-page href="{{ $members->previousPageUrl() }}" class="inline-flex min-h-11 items-center text-indigo-700 underline">Előző munkatársak</a>@endif<span>{{ $members->firstItem() }}–{{ $members->lastItem() }} / {{ $members->total() }} munkatárs</span>@if($members->nextPageUrl())<a data-access-members-page href="{{ $members->nextPageUrl() }}" class="inline-flex min-h-11 items-center text-indigo-700 underline">További munkatársak</a>@endif</nav>@endif
</div>
