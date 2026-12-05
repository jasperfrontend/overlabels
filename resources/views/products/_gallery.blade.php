{{--
    The frame of a product's gallery page (an extra page under
    products/extras/<slug>/, see App\Support\ProductExtras): the product as a
    kicker, a heading, a lede, a call to action, a row of toggles above a grid
    of tiles, a closing card and a line for streamers. A page fills the
    sections and the variables below; the toggles are products._toggle.

    Variables: $metaTitle, $metaDescription, $heading, $ctaUrl, $ctaLabel,
    $ctaNote, $galleryAttr (the data attribute the page's script looks for),
    optional $streamerWhere ("on your stream" unless the page says otherwise).
    Sections: lede, toolbar, grid, closing.
--}}
@include('products._head', ['page' => [
    'meta_title' => $metaTitle,
    'meta_description' => $metaDescription,
]])
<body class="font-sans antialiased">
    <div class="min-h-screen bg-sidebar-accent text-foreground">
        @include('welcome.navbar')

        <section class="bg-card py-16 sm:py-24">
            <div class="container mx-auto px-4 sm:px-6 lg:px-8">
                <div class="mx-auto max-w-5xl">
                    <p class="pp-kicker"><a href="{{ $productUrl }}" class="cursor-pointer hover:underline">{{ $product['name'] }}</a></p>
                    <h1 class="mb-5 text-4xl leading-[1.05] font-extrabold tracking-tight text-balance sm:text-5xl">{{ $heading }}</h1>
                    <p class="mb-6 max-w-2xl text-lg leading-relaxed text-foreground">@yield('lede')</p>
                    <div class="mb-12 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:gap-5">
                        <a href="{{ $ctaUrl }}" class="btn btn-primary w-full cursor-pointer sm:w-auto">{{ $ctaLabel }}
                            @include('products._arrow')
                        </a>
                        <span class="text-sm text-muted-foreground">{{ $ctaNote }}</span>
                    </div>

                    <div {{ $galleryAttr }}>
                        <div class="mb-8 flex flex-wrap items-center gap-x-8 gap-y-4">
                            @yield('toolbar')
                        </div>

                        @yield('grid')
                    </div>

                    <div class="mt-14 border border-sidebar-border bg-background p-6 sm:p-8">
                        @yield('closing')
                    </div>

                    <p class="mt-8 text-sm text-muted-foreground">
                        A streamer? <a href="{{ $productUrl }}" class="btn btn-plain inline-flex px-0 text-sm">Put {{ $product['name'] }} {{ $streamerWhere ?? 'on your stream' }}</a>. It is free.
                    </p>
                </div>
            </div>
        </section>

        @include('welcome.footer')
    </div>
</body>
</html>
