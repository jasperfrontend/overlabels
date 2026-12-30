<?php

namespace App\Support;

use App\Services\Recipes\RecipeCatalog;

/**
 * The product cards in the dashboard's welcome dialog. Which products they
 * are is config/welcome.php; this only turns that into cards, and puts a
 * stand-in where a product is missing.
 */
final class WelcomePicker
{
    public function __construct(private readonly RecipeCatalog $catalog) {}

    /**
     * @return list<array{slug: string, name: string, hero: string, line: string}>
     */
    public function cards(): array
    {
        $slots = [...config('welcome.products'), config('welcome.seasonal')];

        $cards = [];
        foreach ([...$slots, ...config('welcome.stand_ins')] as $pick) {
            if (count($cards) === count($slots)) {
                break;
            }

            if ($pick !== null && ! isset($cards[$pick['slug']]) && $card = $this->card($pick)) {
                $cards[$pick['slug']] = $card;
            }
        }

        return array_values($cards);
    }

    /**
     * @param  array{slug: string, line: string}  $pick
     * @return array{slug: string, name: string, hero: string, line: string}|null
     */
    private function card(array $pick): ?array
    {
        $manifest = $this->catalog->find($pick['slug']);

        if (! ($manifest['listed'] ?? false) || ! isset($manifest['hero'])) {
            return null;
        }

        return [
            'slug' => $manifest['slug'],
            'name' => $manifest['name'],
            'hero' => $manifest['hero'],
            'line' => $pick['line'],
        ];
    }
}
