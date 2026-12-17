<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ?? 'NOVA HORIZON · Anonymous Concert Experience' }}</title>
    <meta name="description" content="Experience The Night Beyond Music. Reserve your completely anonymous concert admission pass in seconds. Zero accounts, zero tracking.">

    <!-- Preload Google Fonts: Space Grotesk & Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Space+Grotesk:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>⚡</text></svg>">

    <!-- Styles & Scripts via Vite -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#030303] text-gray-100 antialiased relative min-h-screen selection:bg-purple-600/40 selection:text-white">

    <!-- Lightweight Static Ambient Background -->
    <div class="fixed inset-0 pointer-events-none overflow-hidden z-0"
         style="background: radial-gradient(circle at 15% 15%, rgba(124, 58, 237, 0.14), transparent 45%), radial-gradient(circle at 85% 45%, rgba(6, 182, 212, 0.12), transparent 45%), radial-gradient(circle at 40% 90%, rgba(236, 72, 153, 0.10), transparent 45%);">
        <div class="absolute inset-0 bg-cyber-grid opacity-30"></div>
    </div>

    <!-- Navigation Bar -->
    <x-navbar />

    <!-- Main Content Slot -->
    <main class="relative z-10">
        {{ $slot }}
    </main>

    <!-- Global Footer -->
    <x-footer />

</body>
</html>
