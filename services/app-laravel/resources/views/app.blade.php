<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    
    <!-- Leaflet CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
    @inertiaHead
</head>
<body class="antialiased">
    @env('staging')
        <style>@media (min-width: 64rem) { #staging-notice { margin-left: 16rem; } }</style>
        <aside id="staging-notice" role="note" style="background:#fff3cd;color:#422006;padding:1rem;text-align:center">
            Private staging · Synthetic demonstration only. Scores and exposure estimates are unvalidated.
            Do not use for public health decisions. Northern Nigeria is geography-only.
        </aside>
    @endenv
    @inertia
</body>
</html>