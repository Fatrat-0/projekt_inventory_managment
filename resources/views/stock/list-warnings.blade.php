@if($stock->direct_issue_quantity === null)
    <p x-cloak x-show="!columnVisible('available')" class="mt-1 text-xs font-medium text-amber-800">A kiadható készlet nem számítható</p>
@endif
@if($stock->pickable_quantity !== null && $stock->pickable_quantity < $stock->min_quantity)
    <p x-cloak x-show="!columnVisible('min_quantity')" class="mt-1 text-xs font-medium text-amber-800">Minimum alatt</p>
@endif
