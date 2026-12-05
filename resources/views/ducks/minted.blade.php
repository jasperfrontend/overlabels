@php
    $title = 'Duck #' . number_format($card['number']);
    $by = $card['designedBy'] !== '' ? $card['designedBy'] : 'a viewer';
    $minted = $card['mintedAt'] ? \Illuminate\Support\Carbon::parse($card['mintedAt'])->format('j F Y') : null;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    {{-- A viewer's card carries their Twitch name: shared by link, never listed by search engines. --}}
    <meta name="robots" content="noindex">
    <link rel="icon" href="/favicon.png" sizes="any">
    <title>{{ $title }}, designed by {{ $by }} - Overlabels</title>
    <meta name="description" content="{{ $title }}, a minted Duck'n Quack duck designed by {{ $by }}.">
    <meta property="og:title" content="{{ $title }}, designed by {{ $by }}">
    <meta property="og:description" content="A minted Duck'n Quack duck. Design your own at overlabels.com.">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:alt" content="{{ $title }}, a pixel-art duck with its sheen, designed by {{ $by }}">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=unbounded:700|silkscreen:400|inter-tight:400,600&display=swap" rel="stylesheet">
    <style>
        :root { color-scheme: dark; --bg: #0e0c14; --fg: #ece8f5; --muted: #9a92b0; --accent: #46e0f0; --line: #2a2538; }
        * { box-sizing: border-box; }
        html, body { margin: 0; background: var(--bg); color: var(--fg); }
        body {
            font: 15px/1.5 'Inter Tight', system-ui, -apple-system, 'Segoe UI', sans-serif;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px max(16px, env(safe-area-inset-left, 0px)) 40px;
        }
        main { width: min(560px, 100%); display: grid; gap: 14px; justify-items: center; text-align: center; }
        #duck-card {
            display: block;
            width: 100%;
            aspect-ratio: 1 / 1.1;
            touch-action: none;
            cursor: grab;
            user-select: none;
            -webkit-user-select: none;
        }
        #duck-card.dragging { cursor: grabbing; }
        .flat { width: min(380px, 78vw); height: auto; border-radius: 20px; margin-block: 24px; }
        h1 { font: 700 clamp(26px, 6vw, 36px)/1.1 'Unbounded', 'Arial Black', system-ui, sans-serif; margin: 0; }
        p { margin: 0; color: var(--muted); }
        a.design {
            display: inline-block; margin-top: 6px; padding: 9px 16px; border: 1px solid var(--accent);
            color: var(--fg); text-decoration: none; font-weight: 600; border-radius: 8px;
        }
        a.design:hover, a.design:focus-visible { background: var(--accent); color: var(--bg); outline: none; }
        .hint { font-size: 13px; }
    </style>
    @vite('resources/js/ducks/card/mintedCard.ts')
</head>
<body>
    <main>
        <canvas id="duck-card" role="img" aria-label="{{ $title }}, designed by {{ $by }}"></canvas>
        <p class="hint">Drag the card to turn it.</p>
        <h1>{{ $title }}</h1>
        <p>Designed by {{ $by }}@if ($minted), minted {{ $minted }}@endif</p>
        <a class="design" href="{{ $designerUrl }}">Design your own duck</a>
    </main>
    <script type="application/json" id="duck-card-data">@json($card)</script>
</body>
</html>
