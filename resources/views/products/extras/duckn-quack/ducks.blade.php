{{-- Every Duck'n Quack duck, drawn by the game's own sprite code (resources/js/ducks/duckSprites.ts via welcome/duckGallery.ts), so this page can never show a duck the pond does not. The frame is products._gallery. --}}
@extends('products._gallery', [
    'metaTitle' => "All 27 ducks of Duck'n Quack, or design your own",
    'metaDescription' => "Every duck that can swim into a Duck'n Quack pond, from the Mallard to the Mandarin, each on a 32 by 20 pixel grid. Or design your own duck: it swims in whenever you type !duck.",
    'heading' => 'All 27 ducks. Or make your own.',
    'ctaUrl' => route('ducks.designer'),
    'ctaLabel' => 'Design your own duck',
    'ctaNote' => 'Start from any duck below, change every colour, and it is yours.',
    'galleryAttr' => 'data-duck-gallery',
    'streamerWhere' => 'in your chat',
])

@section('lede')
    Every chatter who types <code class="pp-code">!duck</code> gets one of these, picked at random. Unless they designed
    their own: then that duck swims in, in every channel that plays Duck'n Quack.
@endsection

@section('toolbar')
    @include('products._toggle', ['label' => 'Size', 'attr' => 'data-duck-size', 'options' => [1 => '1x', 2 => '2x', 4 => '4x', 6 => '6x'], 'pressed' => 4])
    @include('products._toggle', ['label' => 'Facing', 'attr' => 'data-duck-face', 'options' => ['left' => 'Left', 'right' => 'Right'], 'pressed' => 'right'])
    @include('products._toggle', ['label' => 'Bobbing', 'attr' => 'data-duck-bob', 'options' => ['on' => 'On', 'off' => 'Off'], 'pressed' => 'on'])
@endsection

@section('grid')
    <ul data-duck-grid class="pg-grid dg-grid dg-bob" aria-label="The 27 ducks"></ul>
@endsection

@section('closing')
    <h2 class="mb-2 text-2xl font-bold tracking-tight text-balance sm:text-3xl">None of these quite you?</h2>
    <p class="mb-5 max-w-2xl text-foreground">
        Design your own duck. Pick every colour, the crest, the bill and the tail, save it, and the next time you type
        <code class="pp-code">!duck</code> in a channel that plays Duck'n Quack, your duck swims in.
    </p>
    <a href="{{ route('ducks.designer') }}" class="btn btn-primary w-full cursor-pointer sm:w-auto sm:inline-flex">Design your own duck
        @include('products._arrow')
    </a>
@endsection
