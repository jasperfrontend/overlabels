{{--
  /updates: the landing page for every post. The newest post gets a full-width
  row, the rest sit in two columns with room to breathe. Standalone Blade in
  layouts/article (same navbar and footer as /about), so crawlers can read it.

  A card is one stretched link (the title's ::after covers the card), so
  middle-click and "copy link" work; the tag chips sit above it with z-10.
--}}
@php
    $eyebrow = 'font-mono text-xs tracking-wider text-muted-foreground uppercase';
    $chip = 'relative z-10 inline-flex cursor-pointer items-center border border-foreground/15 px-2 py-0.5 font-mono text-xs text-foreground hover:border-sky-500 hover:text-sky-500';
    $stretched = 'cursor-pointer after:absolute after:inset-0 after:content-[\'\']';
@endphp

@extends('layouts.article')

@section('page')
    <div class="container mx-auto px-4 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-6xl">
            <header class="flex flex-col gap-8 py-16 sm:py-20 lg:flex-row lg:items-end lg:justify-between">
                <div class="max-w-2xl">
                    <h1 class="text-4xl leading-[1.1] font-bold tracking-tight sm:text-5xl">Overlabels Updates</h1>
                    <p class="mt-4 text-lg leading-relaxed text-muted-foreground">
                        New products, features and fixes for your stream, written up as they ship.
                    </p>
                </div>

                <form method="GET" action="{{ route('updates.index') }}" role="search" class="flex w-full gap-2 lg:w-80">
                    @if ($filters['tag'] !== '')
                        <input type="hidden" name="tag" value="{{ $filters['tag'] }}" />
                    @endif
                    <label for="updates-search" class="sr-only">Search updates</label>
                    <input id="updates-search" type="search" name="search" value="{{ $filters['search'] }}"
                           placeholder="Search updates" class="input-border h-10 w-full" />
                    <button type="submit" class="btn btn-secondary h-10 cursor-pointer">Search</button>
                </form>
            </header>

            @if ($allTags !== [])
                <nav aria-label="Topics" class="-mt-6 mb-12 flex flex-wrap items-center gap-1.5 sm:-mt-10">
                    <a href="{{ route('updates.index', array_filter(['search' => $filters['search']])) }}"
                       @class(['inline-flex cursor-pointer items-center px-2 py-0.5 font-mono text-xs', 'border border-sky-500 bg-sky-500 text-white' => $filters['tag'] === '', 'border border-foreground/15 text-foreground hover:border-sky-500 hover:text-sky-500' => $filters['tag'] !== ''])>all</a>
                    @foreach ($allTags as $tag)
                        <a href="{{ route('updates.index', array_filter(['tag' => $tag, 'search' => $filters['search']])) }}"
                           @class(['inline-flex cursor-pointer items-center px-2 py-0.5 font-mono text-xs', 'border border-sky-500 bg-sky-500 text-white' => $filters['tag'] === $tag, 'border border-foreground/15 text-foreground hover:border-sky-500 hover:text-sky-500' => $filters['tag'] !== $tag])>{{ $tag }}</a>
                    @endforeach
                </nav>
            @endif

            @if ($featured)
                <article class="group relative border-t border-foreground/10 py-14 sm:py-20">
                    @if ($featured['image'])
                        <img src="{{ $featured['image'] }}" alt="" class="mb-10 aspect-video w-full rounded-md object-cover" />
                    @endif
                    <time datetime="{{ $featured['iso'] }}" class="{{ $eyebrow }}">Latest &middot; {{ $featured['date'] }}</time>
                    <h2 class="mt-4 max-w-5xl text-3xl leading-[1.1] font-bold tracking-tight sm:text-5xl">
                        <a href="{{ $featured['url'] }}" class="{{ $stretched }} underline-offset-4 group-hover:text-sky-500 group-hover:underline">{{ $featured['title'] }}</a>
                    </h2>
                    <p class="mt-6 max-w-4xl text-lg leading-relaxed text-muted-foreground sm:text-xl">{{ $featured['excerpt'] }}</p>
                    @if ($featured['tags'] !== [])
                        <div class="mt-6 flex flex-wrap gap-1.5">
                            @foreach ($featured['tags'] as $tag)
                                <a href="{{ route('updates.index', ['tag' => $tag]) }}" class="{{ $chip }}">{{ $tag }}</a>
                            @endforeach
                        </div>
                    @endif
                </article>
            @endif

            @if ($cards !== [])
                <div class="grid border-t border-foreground/10 sm:grid-cols-2">
                    @foreach ($cards as $card)
                        <article class="group relative border-b border-foreground/10 py-12 sm:odd:border-r sm:odd:pr-10 sm:even:pl-10">
                            @if ($card['image'])
                                <img src="{{ $card['image'] }}" alt="" loading="lazy" class="mb-6 aspect-video w-full rounded-md object-cover" />
                            @endif
                            <time datetime="{{ $card['iso'] }}" class="{{ $eyebrow }}">{{ $card['date'] }}</time>
                            <h2 class="mt-3 text-2xl leading-snug font-semibold tracking-tight">
                                <a href="{{ $card['url'] }}" class="{{ $stretched }} underline-offset-4 group-hover:text-sky-500 group-hover:underline">{{ $card['title'] }}</a>
                            </h2>
                            <p class="mt-4 text-base leading-relaxed text-muted-foreground">{{ $card['excerpt'] }}</p>
                            @if ($card['tags'] !== [])
                                <div class="mt-5 flex flex-wrap gap-1.5">
                                    @foreach ($card['tags'] as $tag)
                                        <a href="{{ route('updates.index', ['tag' => $tag]) }}" class="{{ $chip }}">{{ $tag }}</a>
                                    @endforeach
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
            @elseif (! $featured)
                <div class="border-t border-foreground/10 py-20 text-center text-lg text-muted-foreground">
                    @if ($filtered)
                        No updates match that.
                        <a href="{{ route('updates.index') }}" class="cursor-pointer text-sky-500 hover:underline">See all updates</a>
                    @else
                        No updates yet. Check back soon.
                    @endif
                </div>
            @endif

            @if ($paginator->hasPages())
                <nav aria-label="More updates" class="flex items-center justify-between gap-4 py-12 text-base">
                    @if ($paginator->previousPageUrl())
                        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="cursor-pointer text-sky-500 hover:underline">&larr; Newer updates</a>
                    @else
                        <span></span>
                    @endif
                    <span class="font-mono text-xs text-muted-foreground uppercase">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
                    @if ($paginator->nextPageUrl())
                        <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="cursor-pointer text-sky-500 hover:underline">Older updates &rarr;</a>
                    @else
                        <span></span>
                    @endif
                </nav>
            @endif

            <div class="pb-16"></div>
        </div>
    </div>
@endsection
