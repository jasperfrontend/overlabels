<?php

use Illuminate\Support\Facades\Vite;

// Overlays are display only: the page runs our own build and nothing else.

function overlayScriptSources(string $policy): array
{
    preg_match('/script-src ([^;]+)/', $policy, $match);

    return explode(' ', $match[1] ?? '');
}

beforeEach(function () {
    // A dev server on this machine must not change what is tested.
    Vite::useHotFile(storage_path('framework/no-such-hot-file'));
});

test('the hosted overlay page refuses inline script', function () {
    $policy = $this->get('/overlay/some-overlay')->assertOk()->headers->get('Content-Security-Policy');

    expect($policy)->toContain("object-src 'none'")->toContain("base-uri 'none'")
        ->and(overlayScriptSources((string) $policy))
        ->not->toBe([''])
        ->not->toContain("'unsafe-inline'")
        ->not->toContain("'unsafe-eval'")
        ->not->toContain("'self'")
        ->not->toContain('*');
});

test('every inline script on the page carries the nonce from the header, fresh per request', function () {
    $nonces = collect([1, 2])->map(function () {
        $response = $this->get('/overlay/some-overlay');
        preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $match);
        preg_match_all('/<script(?![^>]*\ssrc=)([^>]*)>/', $response->getContent(), $inline);

        expect($inline[1])->not->toBeEmpty()->each->toContain('nonce="'.$match[1].'"');

        return $match[1];
    });

    expect($nonces[0])->not->toBe($nonces[1]);
});

test('every script file the page loads is one the policy allows', function () {
    $response = $this->get('/overlay/some-overlay');
    $sources = overlayScriptSources((string) $response->headers->get('Content-Security-Policy'));
    preg_match_all('/<script[^>]*\ssrc="([^"]+)"/', $response->getContent(), $files);

    foreach ($files[1] as $file) {
        expect(collect($sources)->contains(fn ($source) => str_starts_with($file, $source)))->toBeTrue($file);
    }
});
