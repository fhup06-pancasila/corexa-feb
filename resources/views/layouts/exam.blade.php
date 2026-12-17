<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'CorExa') }}</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-sans antialiased">
{{-- Layout khusus ujian: tanpa menu navigasi dan tombol Logout agar sesi ujian tidak terputus tanpa sengaja. --}}
<div class="min-h-screen bg-gray-100 dark:bg-gray-900">
    <div class="bg-white dark:bg-gray-800 border-b border-gray-100 dark:border-gray-700">
        <div class="max-w-12xl mx-auto px-4 sm:px-6 lg:px-8 h-14 flex items-center justify-between">
            <span class="font-semibold text-gray-800 dark:text-gray-200">{{ config('app.name', 'CorExa') }}</span>
            <span class="text-sm text-gray-600 dark:text-gray-400">
                {{ auth()->user()?->name }} @if(auth()->user()?->identifier) &middot; {{ auth()->user()->identifier }} @endif
            </span>
        </div>
    </div>

    <!-- Page Heading -->
    @if (isset($header))
        <header class="bg-white dark:bg-gray-800 shadow">
            <div class="max-w-12xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                {{ $header }}
            </div>
        </header>
    @endif

    <!-- Page Content -->
    <main class="py-8">
        <div class="max-w-12xl mx-auto sm:px-6 lg:px-8">
            {{ $slot }}
        </div>
    </main>
</div>
</body>
</html>
