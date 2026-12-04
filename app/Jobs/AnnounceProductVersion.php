<?php

namespace App\Jobs;

use App\Models\Recipe;
use App\Notifications\NotificationKinds;
use App\Services\Recipes\ProductAudience;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * A new product version just reached the catalogue (Part N, N6): tell the
 * streamers who have the product installed and actually use it, with a
 * product-update notification (product-versioning.md section 7). "Uses it"
 * means a real load since the previous version's changelog date.
 *
 * Dispatched once per version, by RecipeCatalog when the version's row is
 * created. One try: a retry after a partial run would notify twice.
 */
class AnnounceProductVersion implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $recipeId) {}

    public function handle(): void
    {
        $recipe = Recipe::find($this->recipeId);

        if ($recipe === null || $recipe->version < 2) {
            return;
        }

        $summary = collect($recipe->changelog ?? [])
            ->first(fn ($entry) => is_array($entry) && (int) ($entry['version'] ?? 0) === $recipe->version)['summary'] ?? null;

        (new SendNotifications(self::audience($recipe), [
            'kind' => NotificationKinds::PRODUCT_UPDATE,
            'title' => $recipe->name.' just got updated',
            'body' => $summary ?? 'Version '.$recipe->version.' is out.',
            'link' => route('products.show', $recipe->slug, false),
            'tone' => null,
            'details' => ['product' => $recipe->name, 'version' => $recipe->version],
        ]))->handle();
    }

    /**
     * @return list<int>
     */
    public static function audience(Recipe $recipe): array
    {
        return ProductAudience::activeUserIds($recipe->slug, self::activeSince($recipe));
    }

    /**
     * The previous version's date: the newest changelog entry older than this
     * version. A version without one counts the whole access log, which only
     * reaches back 90 days anyway.
     */
    public static function activeSince(Recipe $recipe): Carbon
    {
        $previous = collect($recipe->changelog ?? [])
            ->filter(fn ($entry) => is_array($entry) && (int) ($entry['version'] ?? 0) < $recipe->version && isset($entry['date']))
            ->sortByDesc(fn (array $entry) => (int) $entry['version'])
            ->first();

        return $previous !== null
            ? Carbon::parse($previous['date'])->startOfDay()
            : now()->subDays(90);
    }
}
