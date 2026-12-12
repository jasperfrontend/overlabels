<?php

namespace App\Services\ChatArt;

/**
 * What the server knows about formations and palettes, read from the same
 * JSON files the overlay's renderer reads (resources/js/chatArt). The server
 * picks a formation and names it in chat, and checks a color number against
 * the round's palette, but never knows a formation's geometry: that lives in
 * one TypeScript file per formation. Adding a formation is that file plus
 * one formations.json entry, and nothing here changes.
 */
final class ChatArtCatalogue
{
    private const string DIR = 'resources/js/chatArt/';

    /** @var array<string, mixed>|null */
    private static ?array $formations = null;

    /** @var array<string, mixed>|null */
    private static ?array $palettes = null;

    /**
     * Every formation, in formations.json order.
     *
     * @return list<array{id: string, name: string, rarity: string, odds?: int}>
     */
    public static function formations(): array
    {
        return self::formationFile()['formations'];
    }

    /** @return array{id: string, name: string, rarity: string, odds?: int}|null */
    public static function formation(string $id): ?array
    {
        foreach (self::formations() as $f) {
            if ($f['id'] === $id) {
                return $f;
            }
        }

        return null;
    }

    /** How long a reveal takes, in seconds: from its start to the round being over. */
    public static function revealSeconds(): float
    {
        return self::formationFile()['timeline']['end'] / 1000;
    }

    /** When the formation holds (act 4), in seconds from the reveal's start: when its name goes to chat. */
    public static function holdSeconds(): float
    {
        return self::formationFile()['timeline']['holdStart'] / 1000;
    }

    /**
     * The built-in palettes, in palettes.json order.
     *
     * @return list<array{id: string, name: string, colors: list<string>}>
     */
    public static function palettes(): array
    {
        return self::$palettes ??= json_decode((string) file_get_contents(base_path(self::DIR.'palettes.json')), true, flags: JSON_THROW_ON_ERROR)['palettes'];
    }

    /** @return array<string, mixed> */
    private static function formationFile(): array
    {
        return self::$formations ??= json_decode((string) file_get_contents(base_path(self::DIR.'formations.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
