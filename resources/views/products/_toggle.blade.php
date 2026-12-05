{{--
    One toggle group on a product gallery page: a label and a row of buttons,
    exactly one pressed. Wired by resources/js/welcome/galleryToggles.ts, which
    finds the buttons by $attr.

    Variables: $label, $attr (a data attribute name), $options (value => text),
    $pressed (the value pressed when the page loads).
--}}
<div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ $label }}">
    <span class="mr-1 text-sm text-muted-foreground">{{ $label }}</span>
    @foreach ($options as $value => $text)
        <button type="button" {{ $attr }}="{{ $value }}" aria-pressed="{{ (string) $value === (string) $pressed ? 'true' : 'false' }}" class="btn btn-sm cursor-pointer aria-pressed:bg-sky-500/15 {{ (string) $value === (string) $pressed ? 'btn-secondary' : 'btn-cancel' }}">{{ $text }}</button>
    @endforeach
</div>
