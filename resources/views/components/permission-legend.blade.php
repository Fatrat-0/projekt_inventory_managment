@props(['local' => false])
<div data-permission-legend class="flex flex-wrap gap-x-4 gap-y-2 text-xs text-gray-600" aria-label="Jogosultsági jelmagyarázat">
    @foreach(($local ? ['allowed' => 'Engedélyezett', 'denied' => 'Nem biztosítja'] : \App\Support\RoleReference::STATES) as $state => $label)
        <span class="inline-flex items-center gap-2"><span aria-hidden="true"><x-permission-mark :$state :$label /></span>{{ $label }}</span>
    @endforeach
</div>
