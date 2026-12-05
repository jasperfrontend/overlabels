{{-- Every look and shape of Chat Emote Bubbles, drawn by the overlay's own markup and styles (App\Support\BubbleGallery reads them from the recipe document), so this page can never show a bubble the overlay does not. The frame is products._gallery; the toggles are welcome/bubbleGallery.ts. --}}
@php($gallery = \App\Support\BubbleGallery::build())
@php($shapes = collect($gallery['tiles'])->where('kind', 'shape')->count())
@extends('products._gallery', [
    'metaTitle' => "All the bubbles of Chat Emote Bubbles: {$shapes} shapes and three looks",
    'metaDescription' => "Every bubble your chat's emotes can float across your stream in: a soap bubble, a snowflake, a heart, and {$shapes} shapes from a ghost to a crown, each in any two colors.",
    'heading' => 'Every bubble your emotes can float in.',
    'ctaUrl' => $productUrl,
    'ctaLabel' => 'Get Chat Emote Bubbles',
    'ctaNote' => 'Free. Nothing to connect and no bot to add.',
    'galleryAttr' => 'data-bubble-gallery',
])

@section('lede')
    A soap bubble, a snowflake, a heart, or one of {{ $shapes }} shapes. Every emote your chat types floats across your
    stream in the one you pick, in any two colors, with a border and a fill you set yourself.
@endsection

@section('toolbar')
    @include('products._toggle', ['label' => 'Size', 'attr' => 'data-bubble-size', 'options' => [64 => 'Small', 96 => 'Medium', 144 => 'Large'], 'pressed' => 96])
    @include('products._toggle', ['label' => 'Color', 'attr' => 'data-bubble-color', 'options' => ['white' => 'White', 'ice' => 'Ice', 'pink' => 'Pink', 'gradient' => 'Two colors'], 'pressed' => 'white'])
    @include('products._toggle', ['label' => 'Wobble', 'attr' => 'data-bubble-wobble', 'options' => ['on' => 'On', 'off' => 'Off'], 'pressed' => 'on'])
@endsection

@section('grid')
    <style>{!! $gallery['css'] !!}</style>
    <ul data-bubble-grid class="pg-grid eb-grid" aria-label="Every look and shape">
        @foreach ($gallery['tiles'] as $i => $tile)
            <li class="pg-tile">
                <div class="eb-stage {{ $tile['kind'] === 'look' ? 'look-'.$tile['key'] : 'look-shape shape-'.$tile['key'] }}" style="--seed: {{ ($i * 37) % 100 }}">
                    {!! $tile['defs'] !!}
                    <div class="eb-bubble"><div class="sway"><div class="skin"><img src="/products/chat-emote-bubbles/sample-emote.svg" alt="" width="64" height="64"></div></div></div>
                </div>
                <p class="pg-name">{{ $tile['label'] }}</p>
                <p class="pg-hint">{{ $tile['hint'] }}</p>
            </li>
        @endforeach
    </ul>
@endsection

@section('closing')
    <h2 class="mb-2 text-2xl font-bold tracking-tight text-balance sm:text-3xl">Pick one, then make it yours.</h2>
    <p class="mb-5 max-w-2xl text-foreground">
        Install Chat Emote Bubbles and its designer shows your real overlay as you change it: the look, the shape, both
        colors and the angle between them, the border, the fill, the speed and where the bubbles appear.
    </p>
    <a href="{{ $productUrl }}" class="btn btn-primary w-full cursor-pointer sm:w-auto sm:inline-flex">Get Chat Emote Bubbles
        @include('products._arrow')
    </a>
@endsection
