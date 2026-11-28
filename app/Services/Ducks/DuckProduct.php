<?php

namespace App\Services\Ducks;

use App\Models\BotBuiltin;
use App\Models\ExternalIntegration;
use App\Models\Recipe;
use App\Models\RecipeInstance;
use App\Models\User;
use App\Services\TwitchScopeService;
use Illuminate\Support\Facades\Cookie;

/**
 * What installing and uninstalling Duck'n Quack does beyond the recipe's own
 * overlay. Called by ProductController right after the RecipeInstaller.
 *
 * Duck'n Quack is NOT in ExternalServiceRegistry, deliberately, like Chat
 * Plinko: it has no webhook, no events and no provisioned controls, and a
 * registered service is held to all of those by the sweep tests. Its settings
 * still live on an `ExternalIntegration` row (service `ducks`): test mode, the
 * enabled switch `!ol duck disable` flips, the spawn options. This class makes
 * and removes that row, and the duck commands (BotBuiltin::INSTALL_ONLY), and
 * remembers the install in a cookie so a login made while logged out still
 * asks for the VIP scope (TwitchScopeService::PRODUCT_SCOPES).
 */
final class DuckProduct
{
    public const string SLUG = 'duckn-quack';

    public static function installedFor(User $user): bool
    {
        return RecipeInstance::where('user_id', $user->id)
            ->whereIn('recipe_id', Recipe::where('slug', self::SLUG)->select('id'))
            ->exists();
    }

    /**
     * @return list<string> duck commands skipped because the streamer already
     *                      uses the name for a command of their own
     */
    public static function installed(User $user): array
    {
        $integration = ExternalIntegration::firstOrCreate(
            ['user_id' => $user->id, 'service' => DuckPondGate::SERVICE],
            ['enabled' => true, 'settings' => []],
        );
        if (! $integration->enabled) {
            $integration->update(['enabled' => true]);
        }

        self::rememberInCookie(true);

        return BotBuiltin::installFor($user, DuckPondGate::SERVICE);
    }

    public static function uninstalled(User $user): void
    {
        BotBuiltin::uninstallFor($user, DuckPondGate::SERVICE);
        app(DuckService::class)->removeCommandWords($user);
        app(DuckService::class)->clearPond($user);
        ExternalIntegration::where('user_id', $user->id)->where('service', DuckPondGate::SERVICE)->delete();
        self::rememberInCookie(false);
    }

    /** Add or take `ducks` from the product-scopes cookie, keeping any other product in it. */
    private static function rememberInCookie(bool $installed): void
    {
        $products = array_values(array_diff(
            TwitchScopeService::productsFromCookie(request()->cookie(TwitchScopeService::PRODUCT_SCOPE_COOKIE)),
            [DuckPondGate::SERVICE],
        ));
        if ($installed) {
            $products[] = DuckPondGate::SERVICE;
        }

        Cookie::queue($products === []
            ? Cookie::forget(TwitchScopeService::PRODUCT_SCOPE_COOKIE)
            : Cookie::forever(TwitchScopeService::PRODUCT_SCOPE_COOKIE, implode(',', $products)));
    }
}
