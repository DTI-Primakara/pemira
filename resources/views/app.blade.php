<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark'=> ($appearance ?? 'system') == 'dark'])>

<head>
    <script>document.documentElement.classList.add('has-js');</script>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    {{-- Inline style to set the HTML background color based on our theme in app.css --}}
    <style>
        html {
            background-color: oklch(1 0 0);
        }
    </style>

    <title inertia>PEMIRA 2026</title>

    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">

    {{-- Link previews. Without an og:image a scraper falls back to whichever
         icon it can find, which is how the Laravel mark ended up in shares. --}}
    @php($shareDescription = 'Pemilihan umum tingkat kampus yang digelar DPM Primakara University setiap tahun.')
    <meta name="description" content="{{ $shareDescription }}">
    <meta property="og:site_name" content="PEMIRA 2026">
    <meta property="og:type" content="website">
    <meta property="og:title" content="PEMIRA 2026 — Pemilihan Raya Mahasiswa Primakara">
    <meta property="og:description" content="{{ $shareDescription }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ url('/images/og-image.png') }}">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="PEMIRA 2026 — Pemilihan Raya Mahasiswa Primakara">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="PEMIRA 2026 — Pemilihan Raya Mahasiswa Primakara">
    <meta name="twitter:description" content="{{ $shareDescription }}">
    <meta name="twitter:image" content="{{ url('/images/og-image.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,100..1000;1,9..40,100..1000&family=Unbounded:wght@200..900&display=swap"
        rel="stylesheet">

    @vite(['resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
    @inertiaHead
</head>

<body class="font-sans antialiased">
    @inertia
</body>

</html>
