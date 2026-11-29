{{-- Every Duck'n Quack duck, drawn by the game's own sprite code (resources/js/ducks/duckSprites.ts via welcome/duckGallery.ts), so this page can never show a duck the pond does not. --}}
@include('products._head', ['page' => [
    'meta_title' => "All 27 ducks of Duck'n Quack, or design your own",
    'meta_description' => "Every duck that can swim into a Duck'n Quack pond, from the Mallard to the Mandarin, each on a 32 by 20 pixel grid. Or design your own duck: it swims in whenever you type !duck.",
]])
<body class="font-sans antialiased">
    <div class="min-h-screen bg-sidebar-accent text-foreground">
        @include('welcome.navbar')

        <section class="bg-card py-16 sm:py-24">
            <div class="container mx-auto px-4 sm:px-6 lg:px-8">
                <div class="mx-auto max-w-5xl">
                    <p class="pp-kicker"><a href="{{ $productUrl }}" class="cursor-pointer hover:underline">{{ $product['name'] }}</a></p>
                    <h1 class="mb-5 text-4xl leading-[1.05] font-extrabold tracking-tight text-balance sm:text-5xl">All 27 ducks. Or make your own.</h1>
                    <p class="mb-6 max-w-2xl text-lg leading-relaxed text-foreground">
                        Every chatter who types <code class="pp-code">!duck</code> gets one of these, picked at random. Unless they designed
                        their own: then that duck swims in, in every channel that plays Duck'n Quack.
                    </p>
                    <div class="mb-12 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:gap-5">
                        <a href="{{ route('ducks.designer') }}" class="btn btn-primary w-full cursor-pointer sm:w-auto">Design your own duck
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="ml-2 h-4 w-4" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                        </a>
                        <span class="text-sm text-muted-foreground">Start from any duck below, change every colour, and it is yours.</span>
                    </div>

                    <div data-duck-gallery>
                        <div class="mb-8 flex flex-wrap items-center gap-x-8 gap-y-4">
                            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Size">
                                <span class="mr-1 text-sm text-muted-foreground">Size</span>
                                @foreach ([1, 2, 4, 6] as $size)
                                    <button type="button" data-duck-size="{{ $size }}" aria-pressed="{{ $size === 4 ? 'true' : 'false' }}" class="btn btn-sm cursor-pointer aria-pressed:bg-sky-500/15 {{ $size === 4 ? 'btn-secondary' : 'btn-cancel' }}">{{ $size }}x</button>
                                @endforeach
                            </div>
                            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Facing">
                                <span class="mr-1 text-sm text-muted-foreground">Facing</span>
                                <button type="button" data-duck-face="left" aria-pressed="false" class="btn btn-sm btn-cancel cursor-pointer aria-pressed:bg-sky-500/15">Left</button>
                                <button type="button" data-duck-face="right" aria-pressed="true" class="btn btn-sm btn-secondary cursor-pointer aria-pressed:bg-sky-500/15">Right</button>
                            </div>
                            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Bobbing">
                                <span class="mr-1 text-sm text-muted-foreground">Bobbing</span>
                                <button type="button" data-duck-bob="on" aria-pressed="true" class="btn btn-sm btn-secondary cursor-pointer aria-pressed:bg-sky-500/15">On</button>
                                <button type="button" data-duck-bob="off" aria-pressed="false" class="btn btn-sm btn-cancel cursor-pointer aria-pressed:bg-sky-500/15">Off</button>
                            </div>
                        </div>

                        <ul data-duck-grid class="dg-grid dg-bob" aria-label="The 27 ducks"></ul>
                    </div>

                    <div class="mt-14 border border-sidebar-border bg-background p-6 sm:p-8">
                        <h2 class="mb-2 text-2xl font-bold tracking-tight text-balance sm:text-3xl">None of these quite you?</h2>
                        <p class="mb-5 max-w-2xl text-foreground">
                            Design your own duck. Pick every colour, the crest, the bill and the tail, save it, and the next time you type
                            <code class="pp-code">!duck</code> in a channel that plays Duck'n Quack, your duck swims in.
                        </p>
                        <a href="{{ route('ducks.designer') }}" class="btn btn-primary w-full cursor-pointer sm:w-auto sm:inline-flex">Design your own duck
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="ml-2 h-4 w-4" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                        </a>
                    </div>

                    <p class="mt-8 text-sm text-muted-foreground">
                        A streamer? <a href="{{ $productUrl }}" class="btn btn-plain inline-flex px-0 text-sm">Put {{ $product['name'] }} in your chat</a>. It is free.
                    </p>
                </div>
            </div>
        </section>

        @include('welcome.footer')
    </div>
</body>
</html>
