<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="color-scheme" content="light dark">
        <meta name="theme-color" content="#f3f4f6" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#111827" media="(prefers-color-scheme: dark)">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div class="min-h-screen bg-gray-100 dark:bg-gray-900">
            @include('layouts.navigation')

            <!-- Page Heading -->
            @isset($header)
                <header class="bg-white dark:bg-gray-800 shadow">
                    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            @if (session('undo') || session('redo'))
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-4">
                    <div class="flex items-center justify-between gap-3 rounded-md bg-gray-800 dark:bg-gray-200 px-4 py-2 text-sm text-white dark:text-gray-800">
                        <span class="truncate">{{ (session('undo') ?? session('redo'))['summary'] }}</span>
                        <div class="flex items-center gap-3 shrink-0">
                            @if (session('undo'))
                                <form method="POST" action="{{ route('stories.undo', session('undo')['story_id']) }}">
                                    @csrf
                                    <button type="submit" class="font-semibold underline">Undo</button>
                                </form>
                            @endif
                            @if (session('redo'))
                                <form method="POST" action="{{ route('stories.redo', session('redo')['story_id']) }}">
                                    @csrf
                                    <button type="submit" class="font-semibold underline">Redo</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            @endif

            <!-- Page Content -->
            <main>
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
