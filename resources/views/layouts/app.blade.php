<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Zona Integritas') }}</title>
        <link rel="icon" type="image/png" href="{{ asset('images/anri-logo.png') }}">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div
            x-data="{ sidebarOpen: false, sidebarCollapsed: localStorage.getItem('sidebar-collapsed') === 'true' }"
            @keydown.escape.window="sidebarOpen = false"
            class="min-h-screen bg-slate-50"
        >
            @include('layouts.navigation')

            <div
                class="min-h-screen pt-16 transition-[padding] duration-300 ease-in-out"
                :class="sidebarCollapsed ? 'md:pl-20' : 'md:pl-[260px]'"
            >
                @isset($header)
                    <header class="border-b border-slate-200 bg-white">
                        <div class="mx-auto max-w-[1600px] px-4 py-5 sm:px-6 lg:px-8">
                            {{ $header }}
                        </div>
                    </header>
                @endisset

                <main class="pb-8">
                    {{ $slot }}
                </main>
            </div>
        </div>
    </body>
</html>
