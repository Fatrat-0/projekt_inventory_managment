<!DOCTYPE html>
<html lang="hu">
    <head>
        <meta charset="utf-8">
        <x-favicon />
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="display-timezone" content="{{ config('time.display_timezone') }}">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @if(isset($readAccess))<meta name="read-access" content="{{ $readAccess->fingerprint() }}" data-endpoint="{{ route('business-read.status', absolute: false) }}">@endif

        <title>{{ collect($breadcrumbs)->pluck('label')->join(' · ') }} · Készletkezelő</title>

        <!-- Fonts -->

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased" data-listing-user="{{ auth()->id() }}">
        <div class="app-shell min-h-screen bg-gray-100" x-data="appShell" :data-sidebar-collapsed="desktopCollapsed" @pageshow.window="if ($event.persisted) restorePage()" @app-search-opening.window="closeAccount(false); closeTasks()" @app-topbar-menu.window="closeAccount(false)">
            <a href="#main-content" class="app-skip-link sr-only fixed left-4 top-2 z-50 rounded-md bg-indigo-700 px-4 py-3 text-sm font-semibold text-white focus:not-sr-only">Ugrás a tartalomra</a>
            @include('layouts.navigation')
            <div class="app-content min-w-0">
                @include('layouts.topbar')
                <main id="main-content" tabindex="-1" class="min-w-0 scroll-mt-20">
                    @isset($header)
                        <header class="bg-white shadow">
                            <div class="app-page space-y-2 py-3">
                                @php($parentLink = collect($breadcrumbs)->last(fn ($item) => $item['url'] !== null))
                                @if($parentLink)<a data-parent-navigation href="{{ $parentLink['url'] }}" class="inline-flex text-sm font-medium text-indigo-700 hover:underline">← {{ $parentLink['label'] }}</a>@endif
                                {{ $header }}
                            </div>
                        </header>
                    @endisset
                    {{ $slot }}
                </main>
            </div>
        </div>
        <x-session-timeout />
    </body>
</html>
