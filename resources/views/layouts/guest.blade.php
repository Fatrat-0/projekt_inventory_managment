@php($passwordSetup = (bool) $attributes->get('password-setup', false))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <x-favicon />
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="display-timezone" content="{{ config('time.display_timezone') }}">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('account_security.mail_brand', 'Készletkezelő') }}</title>

        <!-- Fonts -->

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="{{ $passwordSetup ? 'min-h-screen flex flex-col items-center pt-6 pb-8 sm:pt-10 bg-gray-100' : 'min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0 bg-gray-100' }}">
            <div data-auth-logo>
                <a href="/">
                    <x-application-logo class="w-20 h-20 fill-current text-gray-500" />
                </a>
            </div>

            <div data-auth-card class="w-full {{ $attributes->get('security-codes', false) ? 'sm:max-w-2xl' : ($passwordSetup ? 'sm:max-w-lg' : 'sm:max-w-md overflow-hidden') }} mt-6 px-6 py-4 bg-white shadow-md sm:rounded-lg">
                {{ $slot }}
            </div>
        </div>
    </body>
</html>
