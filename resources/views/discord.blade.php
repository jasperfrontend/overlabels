{{--
  The one place the Discord invite is clicked from. Every "Discord" link on the
  site points here instead of at the invite itself, so a stray click in the app
  menu or a footer opens this page, not the Discord app and its join flow.
  Standalone Blade like /about: it inherits nothing from app.blade.php, so the
  head is written out here.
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

    @php
        $metaTitle = 'The Overlabels Discord';
        $metaDescription = 'Questions, ideas and help with Overlabels. Join the community Discord and talk to the developer directly.';
    @endphp
    <title>{{ $metaTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}" />
    <link rel="canonical" href="{{ url('/discord') }}" />

    <meta property="og:type" content="website" />
    <meta property="og:url" content="{{ url('/discord') }}" />
    <meta property="og:site_name" content="Overlabels" />
    <meta property="og:title" content="{{ $metaTitle }}" />
    <meta property="og:description" content="{{ $metaDescription }}" />
    <meta property="og:image" content="{{ url('/ogimage.jpg') }}" />

    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:title" content="{{ $metaTitle }}" />
    <meta name="twitter:description" content="{{ $metaDescription }}" />
    <meta name="twitter:image" content="{{ url('/ogimage.jpg') }}" />

    @vite(['resources/js/welcome/app.ts'])
</head>
<body class="font-sans antialiased">
    <div class="min-h-screen bg-sidebar-accent text-foreground">
        @include('welcome.navbar')

        @php
            $link = 'cursor-pointer text-sky-500 hover:underline';
            $code = 'font-mono text-[0.9em]';
        @endphp

        <article class="py-16 sm:py-20">
            <div class="container mx-auto px-4 sm:px-6 lg:px-8">
                <div class="mx-auto max-w-2xl text-lg leading-relaxed text-foreground [&_p]:mb-5">
                    <h1 class="mb-8 text-3xl leading-[1.1] font-bold tracking-tight sm:text-4xl">The Overlabels Discord</h1>

                    <p>
                        Got a question, an idea for a product, or something that doesn't work the way you expected? The
                        Discord is where to ask. You can talk to the Overlabels developer there directly.
                    </p>
                    <p>
                        I'm <code class="{{ $code }}">jasperdiscovers</code> (lowercase) on Discord. Anyone else saying they
                        work for Overlabels does not, <a href="/about#no-team" class="{{ $link }}">here's why</a>.
                    </p>

                    <p class="mt-10">
                        <a href="{{ config('services.discord.invite') }}" target="_blank" rel="noopener noreferrer"
                           class="btn btn-primary inline-flex w-full items-center gap-2 px-8 text-base cursor-pointer sm:w-auto">
                            {{-- Same icon as the footer's Discord link. --}}
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24"><!-- Icon from Google Material Icons by Material Design Authors - https://github.com/material-icons/material-icons/blob/master/LICENSE --><path fill="currentColor" d="M19.27 5.33C17.94 4.71 16.5 4.26 15 4a.1.1 0 0 0-.07.03c-.18.33-.39.76-.53 1.09a16.1 16.1 0 0 0-4.8 0c-.14-.34-.35-.76-.54-1.09c-.01-.02-.04-.03-.07-.03c-1.5.26-2.93.71-4.27 1.33c-.01 0-.02.01-.03.02c-2.72 4.07-3.47 8.03-3.1 11.95c0 .02.01.04.03.05c1.8 1.32 3.53 2.12 5.24 2.65c.03.01.06 0 .07-.02c.4-.55.76-1.13 1.07-1.74c.02-.04 0-.08-.04-.09c-.57-.22-1.11-.48-1.64-.78c-.04-.02-.04-.08-.01-.11c.11-.08.22-.17.33-.25c.02-.02.05-.02.07-.01c3.44 1.57 7.15 1.57 10.55 0c.02-.01.05-.01.07.01c.11.09.22.17.33.26c.04.03.04.09-.01.11c-.52.31-1.07.56-1.64.78c-.04.01-.05.06-.04.09c.32.61.68 1.19 1.07 1.74c.03.01.06.02.09.01c1.72-.53 3.45-1.33 5.25-2.65c.02-.01.03-.03.03-.05c.44-4.53-.73-8.46-3.1-11.95c-.01-.01-.02-.02-.04-.02M8.52 14.91c-1.03 0-1.89-.95-1.89-2.12s.84-2.12 1.89-2.12c1.06 0 1.9.96 1.89 2.12c0 1.17-.84 2.12-1.89 2.12m6.97 0c-1.03 0-1.89-.95-1.89-2.12s.84-2.12 1.89-2.12c1.06 0 1.9.96 1.89 2.12c0 1.17-.83 2.12-1.89 2.12"/></svg>
                            Join the Overlabels Discord
                        </a>
                    </p>
                    <p class="text-base text-muted-foreground">
                        This opens a Discord invite, in the Discord app if you have it installed.
                    </p>
                </div>
            </div>
        </article>

        @include('welcome.footer')
    </div>
</body>
</html>
