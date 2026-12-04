<?php

namespace App\Services\Ducks\Extension;

/**
 * Verifies the JWTs Twitch signs for the Overlabels extension (Part D, E2):
 * the viewer token the panel sends with every request, and the Bits
 * transaction receipt. Both are signed with the extension's shared secret,
 * the console's base64 "Key".
 *
 * HS256 only: a token naming any other algorithm (or `none`) is refused
 * before its signature is even looked at. Every configured secret is tried,
 * because after a rotation the old key stays valid for an hour.
 */
final class ExtensionJwt
{
    /**
     * The verified claims, or null for anything forged, expired or malformed.
     *
     * @return array<string, mixed>|null
     */
    public static function verify(?string $jwt): ?array
    {
        if ($jwt === null || substr_count($jwt, '.') !== 2) {
            return null;
        }

        [$header64, $payload64, $signature64] = explode('.', $jwt);
        $header = json_decode(self::base64UrlDecode($header64) ?? '', true);
        $payload = json_decode(self::base64UrlDecode($payload64) ?? '', true);
        $signature = self::base64UrlDecode($signature64);

        if (! is_array($header) || ($header['alg'] ?? null) !== 'HS256' || ! is_array($payload) || $signature === null) {
            return null;
        }

        $signed = false;
        foreach (self::secrets() as $secret) {
            if (hash_equals(hash_hmac('sha256', $header64.'.'.$payload64, $secret, true), $signature)) {
                $signed = true;
                break;
            }
        }

        if (! $signed || ! is_numeric($payload['exp'] ?? null) || (int) $payload['exp'] < time()) {
            return null;
        }

        return $payload;
    }

    /** Sign claims with the first configured secret: tests, and the backend's own tokens. */
    public static function sign(array $claims): string
    {
        $header = self::base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = self::base64UrlEncode(json_encode($claims));
        $secret = self::secrets()[0] ?? '';

        return $header.'.'.$payload.'.'.self::base64UrlEncode(hash_hmac('sha256', $header.'.'.$payload, $secret, true));
    }

    /**
     * The decoded secrets; empty when none is configured, which refuses everything.
     *
     * @return list<string>
     */
    private static function secrets(): array
    {
        $secrets = [];
        foreach (explode(',', (string) config('services.twitch_extension.secrets')) as $encoded) {
            $decoded = base64_decode(trim($encoded), true);
            if ($decoded !== false && $decoded !== '') {
                $secrets[] = $decoded;
            }
        }

        return $secrets;
    }

    private static function base64UrlDecode(string $value): ?string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);

        return $decoded === false ? null : $decoded;
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
