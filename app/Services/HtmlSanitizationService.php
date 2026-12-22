<?php

namespace App\Services;

use Dom\Element;
use Dom\HTMLDocument;

/**
 * Keeps overlay source display only: no script, no event handlers, no form
 * controls, no embedded pages, no media elements.
 *
 * Reads tags the way the HTML standard says a browser does, and works in two
 * steps, because an overlay is not quite HTML: `[[[if:x < 5]]]` and tags inside
 * tags are normal in it, and a parser that prints its tree back would rewrite
 * them.
 *
 * 1. cut() reads the tag at EVERY `<name` in the source, whatever surrounds it
 *    (a comment, a stylesheet, another tag's attribute), and removes only the
 *    forbidden pieces. Every other byte stays as typed. Repeats until there is
 *    nothing left to remove.
 * 2. PHP's HTML5 parser builds the tree and judges it by the same rules. If it
 *    still finds something, its cleaned tree is what gets stored.
 *
 * Overlay logic runs after this, in the browser, so the renderer applies the
 * same rules once more to the finished markup: resources/js/utils/overlayMarkup.ts.
 * The rules and cut() have a twin in resources/js/utils/sanitize.ts; both are
 * held to tests/fixtures/html-sanitizer.json.
 */
class HtmlSanitizationService
{
    /** Removed together with everything inside them. */
    private const ELEMENTS = ['script', 'form', 'button', 'textarea', 'select', 'object', 'iframe', 'audio', 'video'];

    /** Only the tag itself is removed. */
    private const TAGS = ['input', 'embed', 'source', 'base', 'noscript', 'frame', 'frameset', 'applet'];

    private const SMIL = ['animate', 'set', 'animatemotion', 'animatetransform'];

    private const MAX_PASSES = 25;

    /** What HTML counts as whitespace. Not \s, which has one more. */
    private const WS = '\t\n\f\r ';

    public static function sanitize(string $value): string
    {
        $value = self::cut($value);

        if (! str_contains($value, '<')) {
            return $value;
        }

        $root = self::parse($value);
        if (self::cleanTree($root) === 0) {
            return $value;
        }

        // Printed back and read again: markup that turns into something else
        // on a second reading is not worth keeping.
        $value = $root->innerHTML;

        return self::cleanTree(self::parse($value)) === 0 ? $value : '';
    }

    /**
     * Sanitize specific fields in a validated data array.
     * Only processes the html, head, css, and description fields.
     */
    public static function sanitizeTemplateFields(array $validated): array
    {
        $fieldsToSanitize = ['html', 'head', 'css', 'compiled_css', 'description'];

        foreach ($fieldsToSanitize as $field) {
            if (isset($validated[$field])) {
                // A stylesheet is never read as HTML, and printing one as HTML
                // would escape its `>`, so it only gets the first step.
                $validated[$field] = in_array($field, ['css', 'compiled_css'], true)
                    ? self::cut($validated[$field])
                    : static::sanitize($validated[$field]);
            }
            // ConvertEmptyStringsToNull turns "" into null, but the DB column
            // is NOT NULL. Coalesce back to empty string.
            if (array_key_exists($field, $validated) && $validated[$field] === null) {
                $validated[$field] = '';
            }
        }

        return $validated;
    }

    // ── The rules ───────────────────────────────────────────────────────────

    /** @param array<string, string> $attributes lowercase name => value */
    private static function forbidsElement(string $name, array $attributes): bool
    {
        if (in_array($name, self::ELEMENTS, true) || in_array($name, self::TAGS, true)) {
            return true;
        }

        if ($name === 'meta') {
            return self::plain($attributes['http-equiv'] ?? '') === 'refresh';
        }

        // An SVG animation can write a link or a handler after the fact.
        return in_array($name, self::SMIL, true)
            && preg_match('/^(?:(?:xlink:)?href$|on)/', self::plain($attributes['attributename'] ?? '')) === 1;
    }

    private static function forbidsAttribute(string $name, string $value): bool
    {
        return preg_match('/^on./s', $name) === 1
            || $name === 'srcdoc'
            || preg_match('/^(?:javascript|vbscript):/', self::plain($value)) === 1;
    }

    /** A value as a browser compares it: entities decoded, no whitespace or control characters. */
    private static function plain(string $value): string
    {
        $value = preg_replace_callback(
            '/&#(?:x([0-9a-f]+)|([0-9]+));?/i',
            function (array $m): string {
                $code = $m[1] !== '' ? hexdec($m[1]) : (float) $m[2];

                return $code <= 0x10FFFF ? (string) mb_chr((int) $code) : '';
            },
            $value,
        );
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return strtolower(preg_replace('/[\x00-\x20]+/', '', $value));
    }

    // ── Step 1: cut the source ──────────────────────────────────────────────

    private static function cut(string $value): string
    {
        for ($pass = 0; $pass < self::MAX_PASSES; $pass++) {
            $value = preg_replace('/url\s*\(\s*["\']?\s*javascript\s*:[^)]*["\']?\s*\)/i', 'url(about:blank)', $value);

            $cuts = self::findCuts($value) ?: self::findCutsBetweenTags($value);
            if ($cuts === []) {
                return $value;
            }
            $value = self::applyCuts($value, $cuts);
        }

        // Forbidden pieces wrapped in forbidden pieces, dozens deep: not an overlay.
        return '';
    }

    /**
     * The same search with every [[[...]]] taken out first, so a tag of ours
     * in the middle of a word does not hide the word.
     *
     * @return list<array{int, int, bool}>
     */
    private static function findCutsBetweenTags(string $value): array
    {
        $bare = '';
        $starts = []; // [offset in $bare, offset in $value]
        $from = 0;
        preg_match_all('/\[\[\[[^\r\n\[\]]{1,500}\]\]\]/', $value, $tags, PREG_OFFSET_CAPTURE);
        if ($tags[0] === []) {
            return [];
        }
        foreach ($tags[0] as [$tag, $offset]) {
            $starts[] = [strlen($bare), $from];
            $bare .= substr($value, $from, $offset - $from);
            $from = $offset + strlen($tag);
        }
        $starts[] = [strlen($bare), $from];
        $bare .= substr($value, $from);

        $original = function (int $offset) use ($starts): int {
            $low = 0;
            $high = count($starts) - 1;
            while ($low < $high) {
                $middle = intdiv($low + $high + 1, 2);
                $starts[$middle][0] <= $offset ? $low = $middle : $high = $middle - 1;
            }

            return $starts[$low][1] + $offset - $starts[$low][0];
        };

        return array_map(
            fn (array $cut) => [$original($cut[0]), $original($cut[1] - 1) + 1, $cut[2]],
            self::findCuts($bare),
        );
    }

    /**
     * @return list<array{int, int, bool}> start, end, and whether it is an
     *                                     attribute (the space before it goes too)
     */
    private static function findCuts(string $value): array
    {
        $ws = self::WS;
        $cuts = [];
        $closings = [];
        // Every `<name` is read to its `>`, so thousands of them without one
        // would take forever. Past this the parser decides alone.
        $budget = 200_000 + 4 * strlen($value);

        preg_match_all("/<(?=(\\/?)([a-z][^{$ws}\\/>]*))/i", $value, $tags, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        foreach ($tags as $tag) {
            $start = $tag[0][1];
            $name = strtolower($tag[2][0]);
            $offset = $tag[2][1] + strlen($name);
            $attributes = [];
            $found = [];
            $end = null;

            while (preg_match(
                "/\\G[{$ws}\\/]*+(?:(>)|(=?[^{$ws}\\/>=]++|=)(?:[{$ws}]*+=[{$ws}]*+(?:\"([^\"]*+)\"|'([^']*+)'|([^{$ws}>\"'][^{$ws}>]*+))?)?)/",
                $value, $m, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL, $offset,
            ) === 1) {
                if (--$budget < 0) {
                    return $cuts;
                }
                $offset = $m[0][1] + strlen($m[0][0]);
                if ($m[1][0] !== null) {
                    $end = $offset;
                    break;
                }
                $attribute = strtolower($m[2][0]);
                $content = $m[3][0] ?? $m[4][0] ?? $m[5][0] ?? '';
                $attributes[$attribute] ??= $content;
                // `src=x/onerror=y` is one harmless value to a browser, but nobody
                // writes it by accident.
                $smuggles = preg_match('/\/on[a-z]+=/i', $m[5][0] ?? '') === 1;
                $found[] = [$attribute, $content, $m[2][1], $offset, $smuggles];
            }

            if ($end === null) {
                continue; // never closed, so a browser drops it
            }

            if (self::forbidsElement($name, $attributes)) {
                if ($tag[1][0] === '' && in_array($name, self::ELEMENTS, true)) {
                    $end = self::closingTagEnd($value, $name, $end, $closings) ?? $end;
                }
                $cuts[] = [$start, $end, false];

                continue;
            }

            foreach ($found as [$attribute, $content, $from, $to, $smuggles]) {
                if ($smuggles || self::forbidsAttribute($attribute, $content)) {
                    $cuts[] = [$from, $to, true];
                }
            }
        }

        return $cuts;
    }

    /** @param array<string, array{int, int}|false> $closings what earlier calls found, per element */
    private static function closingTagEnd(string $value, string $name, int $from, array &$closings): ?int
    {
        $known = $closings[$name] ?? null;
        if ($known === null || ($known !== false && $known[0] < $from)) {
            $ws = self::WS;
            $known = preg_match("/<\\/{$name}(?=[{$ws}\\/>])[^>]*+>/i", $value, $m, PREG_OFFSET_CAPTURE, $from) === 1
                ? [$m[0][1], $m[0][1] + strlen($m[0][0])]
                : false;
            $closings[$name] = $known;
        }

        return $known === false ? null : $known[1];
    }

    /** @param list<array{int, int, bool}> $cuts */
    private static function applyCuts(string $value, array $cuts): string
    {
        foreach ($cuts as &$cut) {
            if ($cut[2]) {
                while ($cut[0] > 0 && strpos("\t\n\f\r /", $value[$cut[0] - 1]) !== false) {
                    $cut[0]--;
                }
            }
        }
        unset($cut);
        sort($cuts);

        $kept = '';
        $from = 0;
        foreach ($cuts as [$start, $end]) {
            if ($start > $from) {
                $kept .= substr($value, $from, $start - $from);
            }
            $from = max($from, $end);
        }

        return $kept.substr($value, $from);
    }

    // ── Step 2: let a browser-grade parser judge it ─────────────────────────

    private static function parse(string $value): Element
    {
        $root = HTMLDocument::createEmpty()->createElement('div');
        $root->innerHTML = $value;

        return $root;
    }

    /** Removes what the rules forbid and returns how much that was. */
    private static function cleanTree(Element $root): int
    {
        $removed = 0;

        foreach (iterator_to_array($root->querySelectorAll('*')) as $element) {
            $attributes = [];
            foreach (iterator_to_array($element->attributes) as $attribute) {
                $name = strtolower($attribute->name);
                $attributes[$name] = $attribute->value;
                if (self::forbidsAttribute($name, $attribute->value)) {
                    $element->removeAttributeNode($attribute);
                    $removed++;
                }
            }
            if (self::forbidsElement(strtolower($element->localName), $attributes)) {
                $element->remove();
                $removed++;
            }
        }

        return $removed;
    }
}
