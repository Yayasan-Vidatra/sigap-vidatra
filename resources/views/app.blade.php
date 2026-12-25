<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ request()->is('wbs', 'wbs/*') ? '#111B3A' : '#0B3B9E' }}">
    @if (request()->is('wbs', 'wbs/*'))
        {{-- Kanal WBS internal (revisi 20-11): tidak diindeks, dan tidak dicantumkan di robots.txt. --}}
        <meta name="robots" content="noindex,nofollow">
    @endif
    <link rel="icon" type="image/png" href="/img/logo-96.png">
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
    @inertiaHead
</head>
<body class="antialiased">
    @inertia
</body>
</html>