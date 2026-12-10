@props(['context'=>''])
<x-app-layout><x-slot:pageActions><x-module-navigation label="Felhasználómodul nézetei">
    <x-topbar-action :href="\App\Support\ListingReturnContext::url('users.index',$context)" label="Felhasználólista" short-label="Felhasználólista" icon="list" :current="!request()->routeIs('users.access-overview','users.roles')" />
    @if(auth()->user()?->isUsableAdministrator())<x-topbar-action :href="route('users.access-overview',array_filter(['context'=>$context]))" label="Hozzáférések" short-label="Hozzáférések" icon="users" :current="request()->routeIs('users.access-overview')" />@endif
    @if(auth()->user()?->isUsableAdministrator())<x-topbar-action :href="route('users.roles',array_filter(['context'=>$context]))" label="Szerepkörök" short-label="Szerepkörök" icon="shield" :current="request()->routeIs('users.roles')" />@endif
</x-module-navigation></x-slot:pageActions>{{ $slot }}</x-app-layout>
