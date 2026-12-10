@if($assignmentWarehouse && $user->role!=='admin')
    <a data-assign-user="{{ $user->id }}" href="{{ route('users.edit',['user'=>$user,'context'=>$context?:null,'assign_warehouse'=>$assignmentWarehouse->getKey()]) }}#raktari-tagsagok" class="mt-1 inline-flex min-h-11 items-center gap-1 rounded text-sm font-medium text-indigo-700 underline focus-visible:ring-2 focus-visible:ring-indigo-600">{{ $user->warehouseMemberships->contains('warehouse_id',$assignmentWarehouse->getKey())?'Hozzárendelés módosítása':'Hozzárendelés ehhez a raktárhoz' }}</a>
@endif
