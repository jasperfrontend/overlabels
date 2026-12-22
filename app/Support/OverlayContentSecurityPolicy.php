<?php

namespace App\Support;

use Illuminate\Support\Facades\Vite;

/**
 * What the hosted overlay page is allowed to run as script.
 *
 * Overlays are display only: the page runs our own build and nothing an overlay
 * brings along. Inline handlers and javascript: links are refused by the
 * browser, in every overlay, whenever it was saved.
 *
 * Only script is restricted. Styles, fonts, images and connections stay open,
 * because overlays legitimately load those from anywhere.
 */
class OverlayContentSecurityPolicy
{
    public static function forNonce(string $nonce): string
    {
        $scripts = [
            // Our own build, which is narrower than 'self'.
            asset('build').'/',
            // The page's one inline script, which reads the token.
            "'nonce-{$nonce}'",
            // The Lottie player's renderer is WebAssembly.
            "'wasm-unsafe-eval'",
            // Cloudflare Web Analytics, which Cloudflare adds at the edge.
            'https://static.cloudflareinsights.com',
        ];

        if (Vite::isRunningHot()) {
            $scripts[] = rtrim((string) file_get_contents(Vite::hotFile()));
        }

        return implode('; ', [
            'script-src '.implode(' ', $scripts),
            // The Lottie player can start its worker from a blob.
            "worker-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'none'",
        ]);
    }
}
