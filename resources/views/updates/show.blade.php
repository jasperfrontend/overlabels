{{--
  One update post, in the About page's reading column (layouts/article).
  Server-rendered so a crawler reads the whole post: it used to be an Inertia
  page whose body was rendered by marked in the browser.

  Also drawn by the admin form's Preview (AdminUpdateController::showPreview)
  with $preview true, so an unsaved post looks exactly like the real one.
--}}
@php
    $eyebrow = 'font-mono text-xs tracking-wider text-muted-foreground uppercase';
    $chip = 'inline-flex cursor-pointer items-center border border-foreground/15 px-2 py-0.5 font-mono text-xs text-foreground! no-underline! hover:border-sky-500 hover:text-sky-500!';
    $isAdmin = (bool) auth()->user()?->isAdmin();
@endphp

@extends('layouts.article')

@section('head')
    {{-- Utilities the post's own markdown uses that the app's stylesheet does
         not ship, compiled by the admin form. Scoped to the post: the sheet is
         unlayered, so unscoped it would outrank the site's own utilities (a
         post mentioning `hidden` would hide the navbar's menu). A browser
         without @scope drops the block, costing only the post's extras. --}}
    @php
        // Built here: Blade reads a literal at-scope in the template as a directive.
        $postCss = trim((string) $update->compiled_css);
        $postStyle = $postCss === '' ? '' : '<style>@scope (#updates-post) {'."\n"
            .str_ireplace('</style', '<\/style', $postCss)."\n}</style>";
    @endphp
    {!! $postStyle !!}
@endsection

@section('content')
    @if ($preview)
        <div class="mb-8 rounded-sm border border-violet-500/50 bg-violet-500/10 px-4 py-3 text-base">
            <strong>Preview - not published.</strong> Only admins can open this link, and it expires an hour after the
            last Preview click. Click Preview again in the form and reload this tab to see your changes.
        </div>
    @endif

    <div class="mb-10 flex items-center justify-between gap-4 text-sm">
        <a href="{{ route('updates.index') }}" class="text-muted-foreground! no-underline! hover:text-foreground!">&larr; All updates</a>
        @if ($isAdmin && ! $preview && $update->exists)
            <a href="{{ route('admin.updates.edit', $update->id) }}" class="text-muted-foreground! no-underline! hover:text-foreground!">Edit</a>
        @endif
    </div>

    <header class="mb-10">
        <time datetime="{{ $update->published_at->toIso8601String() }}" class="{{ $eyebrow }}">{{ $update->published_at->format('F j, Y') }}</time>
        <h1 class="mt-3 text-3xl leading-[1.15] font-bold tracking-tight sm:text-4xl">{{ $update->title }}</h1>

        @if ($tags !== [])
            <div class="mt-5 flex flex-wrap gap-1.5">
                @foreach ($tags as $tag)
                    <a href="{{ route('updates.index', ['tag' => $tag]) }}" class="{{ $chip }}">{{ $tag }}</a>
                @endforeach
            </div>
        @endif

        {{-- Uploads are cropped to 16:9, so the box is known before it loads. --}}
        @if ($update->featured_image)
            <img src="{{ $update->featured_image }}" alt="{{ $update->title }}" fetchpriority="high"
                 class="mt-8 aspect-video w-full rounded-md object-cover" />
        @endif
    </header>

    {{-- The scope root for compiled_css: author-written markdown only, the
         same two sources the admin form compiles from. --}}
    <div id="updates-post"
         class="[&_blockquote]:mb-5 [&_blockquote]:border-l-4 [&_blockquote]:border-foreground/20 [&_blockquote]:pl-5 [&_blockquote]:text-muted-foreground [&_h4]:mt-6 [&_h4]:mb-2 [&_h4]:font-semibold [&_hr]:my-12 [&_hr]:border-foreground/10 [&_img]:my-8 [&_img]:h-auto [&_img]:max-w-full [&_img]:rounded-md [&_li>p]:mb-2 [&_ol]:mb-5 [&_ol]:list-decimal [&_ol]:space-y-2 [&_ol]:pl-6 [&_pre]:my-6 [&_pre]:overflow-x-auto [&_pre]:rounded-md [&_pre]:bg-sidebar [&_pre]:p-4 [&_pre]:text-base [&_pre_code]:bg-transparent! [&_pre_code]:p-0! [&_table]:mb-5 [&_table]:w-full [&_table]:text-base [&_td]:border-b [&_td]:border-foreground/10 [&_td]:py-2 [&_td]:pr-4 [&_th]:border-b [&_th]:border-foreground/20 [&_th]:py-2 [&_th]:pr-4 [&_th]:text-left [&_:not(pre)>code]:rounded-sm [&_:not(pre)>code]:bg-sidebar [&_:not(pre)>code]:px-1.5 [&_:not(pre)>code]:py-0.5">
        @if ($excerptHtml !== '')
            <div class="mb-10 text-xl leading-relaxed text-muted-foreground [&_p]:mb-0">{!! $excerptHtml !!}</div>
        @endif

        {!! $bodyHtml !!}
    </div>

    @if (! empty($more))
        <section class="mt-20 border-t border-foreground/10 pt-4">
            <h2>Keep reading</h2>
            <div class="divide-y divide-foreground/10">
                @foreach ($more as $card)
                    <a href="{{ $card['url'] }}" class="group block py-6 text-foreground! no-underline!">
                        <time datetime="{{ $card['iso'] }}" class="{{ $eyebrow }}">{{ $card['date'] }}</time>
                        <span class="mt-2 block text-xl leading-snug font-semibold underline-offset-4 group-hover:text-sky-500 group-hover:underline">{{ $card['title'] }}</span>
                        <span class="mt-2 block text-base leading-relaxed text-muted-foreground">{{ $card['excerpt'] }}</span>
                    </a>
                @endforeach
            </div>
            <a href="{{ route('updates.index') }}" class="mt-2 inline-block text-base">All updates &rarr;</a>
        </section>
    @endif
@endsection
