{{--
  One readable column between the site navbar and footer: /about, /privacy,
  /terms and every /updates post (the /updates landing fills 'page' instead
  of 'content'). Standalone Blade, crawlable, and it inherits nothing from
  app.blade.php, so the head is written out here. A page sets $metaTitle,
  $metaDescription and $canonical, fills 'content', and may add tags to
  the head with 'head' (the About page's structured data).
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => in_array($appearance ?? 'system', ['dark', 'sepia']), 'theme-sepia' => ($appearance ?? 'system') === 'sepia'])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- Resolve theme before first paint: same script welcome.blade.php uses. --}}
    <script>
        (function () {
            let appearance = '{{ $appearance ?? 'system' }}';
            try { appearance = localStorage.getItem('appearance') || appearance; } catch (e) {}
            const root = document.documentElement;
            root.classList.remove('dark', 'theme-sepia');
            if (appearance === 'sepia') {
                root.classList.add('dark', 'theme-sepia');
            } else if (appearance === 'dark') {
                root.classList.add('dark');
            } else if (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                root.classList.add('dark');
            }
        })();
    </script>
    <style>
        html { background-color: oklch(1 0 0); }
        html.dark { background-color: oklch(0.145 0 0); }
        html.theme-sepia { background-color: hsl(30 7% 8%); }
    </style>

    <link rel="icon" href="/site-icon.png" type="image/png" sizes="192x192">
    <link rel="llms-txt" type="text/plain" href="/llms.txt" title="Overlabels authoring guide for LLMs">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=albert-sans:300,400,500,600,700" rel="stylesheet" />

    {{-- $og, $robots and $jsonLd are optional. The /updates pages pass them
         (a post is an article with its own card); /about, /privacy and /terms
         pass none and get exactly the tags they always had. --}}
    @php
        $ogData = array_merge([
            'type' => 'website',
            'title' => $metaTitle,
            'description' => $metaDescription,
            'image' => url('/ogimage.jpg'),
            'image_alt' => null,
            'image_width' => null,
            'image_height' => null,
            'image_type' => null,
            'published_time' => null,
            'modified_time' => null,
            'tags' => [],
        ], $og ?? []);
    @endphp
    <title>{{ $metaTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}" />
    <link rel="canonical" href="{{ $canonical }}" />
    @isset($robots)
        <meta name="robots" content="{{ $robots }}" />
    @endisset

    <meta property="og:type" content="{{ $ogData['type'] }}" />
    <meta property="og:url" content="{{ $canonical }}" />
    <meta property="og:site_name" content="Overlabels" />
    <meta property="og:title" content="{{ $ogData['title'] }}" />
    <meta property="og:description" content="{{ $ogData['description'] }}" />
    <meta property="og:image" content="{{ $ogData['image'] }}" />
    @foreach (['image_alt' => 'og:image:alt', 'image_width' => 'og:image:width', 'image_height' => 'og:image:height', 'image_type' => 'og:image:type'] as $key => $property)
        @if ($ogData[$key] !== null)
            <meta property="{{ $property }}" content="{{ $ogData[$key] }}" />
        @endif
    @endforeach
    @if ($ogData['type'] === 'article')
        @if (!empty($ogData['published_time']))
            <meta property="article:published_time" content="{{ $ogData['published_time'] }}" />
        @endif
        @if (!empty($ogData['modified_time']))
            <meta property="article:modified_time" content="{{ $ogData['modified_time'] }}" />
        @endif
        @foreach ($ogData['tags'] as $ogTag)
            <meta property="article:tag" content="{{ $ogTag }}" />
        @endforeach
    @endif

    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:title" content="{{ $ogData['title'] }}" />
    <meta name="twitter:description" content="{{ $ogData['description'] }}" />
    <meta name="twitter:image" content="{{ $ogData['image'] }}" />

    {{-- JSON_HEX_TAG stops an author-written title containing "</script>"
         from closing this block early; the escaped form is still valid JSON. --}}
    @isset($jsonLd)
        <script type="application/ld+json">{!! json_encode(
            array_filter($jsonLd, fn ($value) => $value !== null),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
        ) !!}</script>
    @endisset

    @yield('head')

    @vite(['resources/js/welcome/app.ts'])
</head>
<body class="font-sans antialiased">
    <div class="min-h-screen bg-sidebar-accent text-foreground">
        @include('welcome.navbar')

        @hasSection('page')
            {{-- A page that is not one reading column (the /updates landing)
                 brings its own markup between the same navbar and footer. --}}
            @yield('page')
        @else
            <article class="py-16 sm:py-20">
                <div class="container mx-auto px-4 sm:px-6 lg:px-8">
                    {{-- Every page's typography lives here, so the pages cannot drift apart. --}}
                    <div class="mx-auto max-w-2xl text-lg leading-relaxed text-foreground [&_h2]:mt-14 [&_h2]:mb-4 [&_h2]:text-2xl [&_h2]:leading-tight [&_h2]:font-bold [&_h3]:mt-8 [&_h3]:mb-3 [&_h3]:text-xl [&_h3]:leading-snug [&_h3]:font-semibold [&_p]:mb-5 [&_ul]:mb-5 [&_ul]:list-disc [&_ul]:space-y-2 [&_ul]:pl-6 [&_code]:font-mono [&_code]:text-[0.9em] [&_a]:cursor-pointer [&_a]:text-sky-500 [&_a:hover]:underline">
                        @yield('content')
                    </div>
                </div>
            </article>
        @endif

        @include('welcome.footer')
    </div>
</body>
</html>
