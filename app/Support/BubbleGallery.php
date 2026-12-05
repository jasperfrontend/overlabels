<?php

namespace App\Support;

/**
 * The "All bubbles" page of Chat Emote Bubbles
 * (products/extras/chat-emote-bubbles/bubbles.blade.php), built from the
 * overlay's own document so the page can never show a look the overlay does
 * not draw, or miss one it does.
 *
 * From the document it takes: the names and hints of the looks and shapes
 * (the `look` and `shape` controls' choices), every shape's drawing (the
 * paths in the html), the overlay's own rules for drawing a bubble (the
 * `.skin`, `.sway`, `.look-*`, `.ol-shape-*` and `.shape-*` rules of the css)
 * and its custom properties with each control at its default. Each shape
 * tile carries its own copy of the mask, because the overlay's one mask only
 * ever holds the shape the streamer picked.
 */
final class BubbleGallery
{
    private const DOCUMENT = 'recipes/chat-emote-bubbles/bubbles.md';

    /** The overlay rules a gallery tile needs: drawing a bubble, never moving one across a screen. */
    private const KEPT_PREFIXES = ['.skin', '.sway', '.look-', '.ol-shape-', '.shape-'];

    /**
     * @return array{css: string, tiles: list<array{key: string, kind: string, label: string, hint: string, defs: ?string}>}
     */
    public static function build(): array
    {
        $doc = OverlayMarkdown::parse((string) file_get_contents(resource_path(self::DOCUMENT)));
        $controls = collect($doc['controls'])->keyBy('key');

        $paths = [];
        preg_match_all('/<path id="ol-shape-([a-z]+)" transform="([^"]+)" d="([^"]+)"\/>/', $doc['html'], $matches, PREG_SET_ORDER);
        foreach ($matches as [, $key, $transform, $d]) {
            $paths[$key] = [$transform, $d];
        }

        $tiles = [];
        foreach ($controls['look']['config']['choices'] as $choice) {
            // "shape" is the door to the shapes below; "plain" draws nothing around the emote.
            if (in_array($choice['value'], ['shape', 'plain'], true)) {
                continue;
            }
            $tiles[] = ['key' => $choice['value'], 'kind' => 'look', 'label' => $choice['label'], 'hint' => $choice['hint'], 'defs' => null];
        }
        foreach ($controls['shape']['config']['choices'] as $choice) {
            $key = $choice['value'];
            if (! isset($paths[$key])) {
                continue;
            }
            $tiles[] = ['key' => $key, 'kind' => 'shape', 'label' => $choice['label'], 'hint' => $choice['hint'], 'defs' => self::defs($key, ...$paths[$key])];
        }

        return ['css' => self::css($doc['css'], $controls->map(fn (array $c) => (string) $c['value'])->all(), array_keys($paths)), 'tiles' => $tiles];
    }

    /** One shape's drawing, clip and mask, built the way the overlay builds its one mask. */
    private static function defs(string $key, string $transform, string $d): string
    {
        $id = 'eb-shape-'.$key;

        return '<svg class="ol-shape-defs" aria-hidden="true"><defs>'
            .'<path id="'.$id.'" transform="'.$transform.'" d="'.$d.'"/>'
            .'<clipPath id="eb-clip-'.$key.'"><use href="#'.$id.'"/></clipPath>'
            .'<mask id="eb-mask-'.$key.'"><g class="ol-shape-fit">'
            .'<use class="ol-shape-fill" href="#'.$id.'"/>'
            .'<use class="ol-shape-ring" href="#'.$id.'" clip-path="url(#eb-clip-'.$key.')"/>'
            .'</g></mask></defs></svg>';
    }

    /**
     * The overlay's custom properties on the grid, with every control at its
     * default, then the overlay rules that draw a bubble, then one mask per
     * shape tile.
     *
     * @param  array<string, string>  $defaults
     * @param  list<string>  $shapes
     */
    private static function css(string $source, array $defaults, array $shapes): string
    {
        $source = (string) preg_replace('#/\*.*?\*/#s', '', $source);
        $out = [];

        foreach (self::rules($source) as [$prelude, $body]) {
            if ($prelude === '.ol-bubbles') {
                preg_match_all('/^\s*(--[a-z0-9-]+:[^;]+;)/m', $body, $vars);
                $filled = (string) preg_replace_callback('/\[\[\[c:([a-z0-9_]+)]]]/', fn (array $m) => $defaults[$m[1]] ?? '', implode("\n  ", $vars[1]));
                array_unshift($out, ".eb-grid {\n  {$filled}\n}");

                continue;
            }
            if ($prelude === '@keyframes ol-sway' || self::kept($prelude)) {
                if (! str_contains($body, '[[[')) {
                    $out[] = "{$prelude} {{$body}}";
                }
            }
        }

        foreach ($shapes as $key) {
            $out[] = ".eb-stage.shape-{$key} .skin::before { -webkit-mask: url(#eb-mask-{$key}); mask: url(#eb-mask-{$key}); }";
        }

        return implode("\n", $out);
    }

    /** Every selector of the rule draws a bubble; none places one on the screen. */
    private static function kept(string $prelude): bool
    {
        foreach (explode(',', $prelude) as $selector) {
            $selector = trim($selector);
            if (str_contains($selector, '.dir-') || ! array_filter(self::KEPT_PREFIXES, fn (string $p) => str_starts_with($selector, $p))) {
                return false;
            }
        }

        return true;
    }

    /**
     * The top-level rules of a stylesheet, as [prelude, body] pairs. A nested
     * block (@keyframes, @media) stays whole inside its parent's body.
     *
     * @return list<array{0: string, 1: string}>
     */
    private static function rules(string $css): array
    {
        $rules = [];
        $depth = 0;
        $start = 0;
        $open = 0;
        $length = strlen($css);
        for ($i = 0; $i < $length; $i++) {
            if ($css[$i] === '{') {
                if ($depth === 0) {
                    $open = $i;
                }
                $depth++;
            } elseif ($css[$i] === '}') {
                $depth--;
                if ($depth === 0) {
                    $rules[] = [trim(substr($css, $start, $open - $start)), substr($css, $open + 1, $i - $open - 1)];
                    $start = $i + 1;
                }
            }
        }

        return $rules;
    }
}
