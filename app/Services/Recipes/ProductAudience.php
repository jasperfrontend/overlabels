<?php

namespace App\Services\Recipes;

use App\Models\OverlayAccessLog;
use App\Models\OverlayAccessToken;
use App\Models\OverlayTemplate;
use App\Models\ProductInstall;
use App\Support\ProductDesigner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Who has a product installed AND actually uses it (product-versioning.md
 * section 7), for the product-update notification and the admin's
 * "product X" announcements.
 *
 * - Installed: a product_installs row that still has its recipe instance.
 * - Active: one of the install's overlays served by a real link since a
 *   date. An alerts-only product has no static overlay of its own, so any
 *   static overlay of the account counts, the rule ProductInstall::loaded()
 *   already uses. The Designer's preview link renders the same overlay and is
 *   not a load. The access log only reaches back 90 days.
 */
final class ProductAudience
{
    /**
     * The accounts, once each however many installs they have.
     *
     * @return list<int>
     */
    public static function activeUserIds(string $productSlug, Carbon $since): array
    {
        return ProductInstall::where('product_slug', $productSlug)
            ->whereNotNull('recipe_instance_id')
            ->get(['user_id', 'static_overlay_ids'])
            ->filter(fn (ProductInstall $install) => self::loadedSince($install, $since))
            ->pluck('user_id')
            ->unique()
            ->values()
            ->all();
    }

    private static function loadedSince(ProductInstall $install, Carbon $since): bool
    {
        $overlays = OverlayTemplate::where('owner_id', $install->user_id)->where('type', 'static');

        if ($install->static_overlay_ids !== []) {
            $overlays->whereIn('id', $install->static_overlay_ids);
        }

        return OverlayAccessLog::query()
            ->whereIn('token_id', self::realLinks($install->user_id))
            ->whereIn('template_slug', $overlays->select('slug'))
            ->where('accessed_at', '>=', $since)
            ->exists();
    }

    /**
     * The account's overlay links except the Designer's preview, the same
     * rule as ProductController::realLinks().
     */
    private static function realLinks(int $userId): Builder
    {
        return OverlayAccessToken::where('user_id', $userId)
            ->where(fn ($query) => $query->whereNull('metadata->purpose')->orWhere('metadata->purpose', '!=', ProductDesigner::TOKEN_PURPOSE))
            ->select('id');
    }
}
