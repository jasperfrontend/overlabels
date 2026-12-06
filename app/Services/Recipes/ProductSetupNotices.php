<?php

namespace App\Services\Recipes;

use App\Jobs\SendNotifications;
use App\Models\BotChatOutbox;
use App\Models\OverlayAccessLog;
use App\Models\OverlayAccessToken;
use App\Models\OverlayTemplate;
use App\Models\ProductInstall;
use App\Models\RecipeInstance;
use App\Models\User;
use App\Notifications\NotificationKinds;
use App\Services\Alerts\AlertsOverlay;
use App\Services\BotModeratedChannels;
use App\Support\ProductDesigner;
use App\Support\ProductSetup;
use App\Support\WiringCatalog;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tells a streamer how their product install is going, after they have left
 * the page: one reminder a day after the install when a step is still open,
 * and one "fully set up" when the last step lands. For a bot product the
 * reward is also a line in their chat, sent only once Twitch says the bot is
 * a moderator, so the line is the proof it works (Jasper, 2026-12-06).
 *
 * "Done" is what the product page says, never a second opinion: every wire of
 * the product's checklist (ProductSetup::steps) satisfied or not applying, and
 * the OBS move done the way productMoves.ts decides it.
 *
 * Run every few minutes by `products:setup-notices`. Each install is reminded
 * at most once and rewarded at most once; the stamps live on product_installs.
 */
final class ProductSetupNotices
{
    public const int REMIND_AFTER_HOURS = 24;

    public const string CHAT_LINE = 'You have successfully installed %1$s and the bot can react in chat! Enjoy %1$s! Should you ever have questions, please use our Discord: overlabels.com/discord';

    public function __construct(
        private readonly BotModeratedChannels $moderated,
        private readonly RecipeCatalog $catalog,
    ) {}

    /** Check every live install that has not finished yet. */
    public function run(): void
    {
        ProductInstall::query()
            ->whereNotNull('recipe_instance_id')
            ->whereNull('uninstalled_at')
            ->whereNull('completed_at')
            ->orderBy('id')
            ->each(fn (ProductInstall $install) => $this->check($install));
    }

    public function check(ProductInstall $install): void
    {
        $instance = RecipeInstance::with(['recipe', 'user'])->find($install->recipe_instance_id);
        $user = $instance?->user;
        if ($instance === null || $instance->recipe === null || $user === null) {
            return;
        }

        // A product taken out of the catalogue has no page to send anyone to:
        // products.manage 404s on it. Same test as ProductController's
        // listedManifest(), after the same rename redirect. Nothing is
        // stamped, so a product that comes back picks up where it left off.
        $slug = $this->catalog->canonicalSlugFor($instance->recipe->slug) ?? $instance->recipe->slug;
        if (! ($this->catalog->find($slug)['listed'] ?? false)) {
            return;
        }

        $name = $instance->recipe->name;
        $requiresBot = (bool) ($instance->resolvedManifest()['requires_bot'] ?? false);
        $open = collect(ProductSetup::steps($instance))->where('state', WiringCatalog::MISSING)->values();
        $missing = $open->first();
        $obsDone = $this->obsDone($instance, $user);

        if ($missing === null && $obsDone) {
            // Twitch not answering reads as "not applicable" on the checklist,
            // which is right for a checklist and wrong for a reward that says
            // the bot works. Ask again on the next run.
            $modded = $requiresBot ? $this->moderated->moderates((string) $user->twitch_id) : null;
            if ($requiresBot && $modded === null) {
                return;
            }

            $install->update(['completed_at' => now()]);

            if (! $install->predates_setup_notices) {
                $this->reward($user, $instance, $name, $requiresBot && $user->bot_enabled && $modded === true);
            }

            return;
        }

        if ($install->predates_setup_notices) {
            $install->update(['predates_setup_notices' => false]);
        }

        if ($install->reminded_at === null && $install->installed_at->lte(now()->subHours(self::REMIND_AFTER_HOURS))) {
            $install->update(['reminded_at' => now()]);
            $this->remind($user, $instance, $name, $missing, $open->count() + ($obsDone ? 0 : 1));
        }
    }

    /**
     * The first sentence says "something", not the product: a long product
     * name reads badly there, and the next sentence names it anyway (Jasper,
     * 2026-12-06). Only the first open step is spelled out, because the later
     * ones often wait on it.
     *
     * @param  array<string, mixed>|null  $missing  the first open wire, or null when only OBS is left
     */
    public static function reminderBody(string $name, ?array $missing, int $count): string
    {
        $next = $missing !== null
            ? (ProductSetup::STEPS[$missing['key']]['todo'] ?? strtolower($missing['label']))
            : 'add it to OBS as a browser source';

        $steps = $count === 1
            ? "There's 1 step missing before you can show {$name} on your stream: {$next}."
            : "There are {$count} steps missing before you can show {$name} on your stream. The first one: {$next}.";

        return "Hey, we noticed you haven't finished installing something. {$steps} Click here to make that work for you!";
    }

    /**
     * @param  array<string, mixed>|null  $missing  the first open wire, or null when only OBS is left
     */
    private function remind(User $user, RecipeInstance $instance, string $name, ?array $missing, int $count): void
    {
        (new SendNotifications([$user->id], [
            'kind' => NotificationKinds::UNFINISHED_SETUP,
            'title' => $name.' is not finished yet',
            'body' => self::reminderBody($name, $missing, $count),
            'link' => route('products.manage', $instance->recipe->slug, false),
            'tone' => null,
            'details' => ['product' => $name],
        ]))->handle();
    }

    private function reward(User $user, RecipeInstance $instance, string $name, bool $chat): void
    {
        (new SendNotifications([$user->id], [
            'kind' => NotificationKinds::SUCCESS,
            'title' => $name.' is fully set up',
            'body' => $chat
                ? 'Everything is in place, and the bot can reply in your chat. Enjoy '.$name.'!'
                : 'Everything is in place. Enjoy '.$name.'!',
            'link' => route('products.manage', $instance->recipe->slug, false),
            'tone' => null,
            'details' => [],
        ]))->handle();

        if ($chat) {
            BotChatOutbox::create([
                'user_id' => $user->id,
                'message' => sprintf(self::CHAT_LINE, $name),
            ]);
        }
    }

    /**
     * The OBS move as productMoves.ts decides it: every overlay of the product
     * served by a real link, or, for an alert-only product, the overlay its
     * alerts show in. A product with neither has no OBS move.
     */
    private function obsDone(RecipeInstance $instance, User $user): bool
    {
        $overlays = OverlayTemplate::whereIn('id', array_values($instance->primitive_map['overlays'] ?? []))->get(['id', 'slug', 'type']);
        $stages = $overlays->where('type', '!=', 'alert')->pluck('slug');

        if ($stages->isNotEmpty()) {
            $loaded = OverlayAccessLog::whereIn('token_id', self::realLinks($user->id))
                ->whereIn('template_slug', $stages->all())
                ->distinct()
                ->pluck('template_slug');

            return $stages->diff($loaded)->isEmpty();
        }

        if ($overlays->isEmpty()) {
            return true;
        }

        if (app(AlertsOverlay::class)->pageState($user)['live']) {
            return true;
        }

        return OverlayAccessLog::whereIn('token_id', self::realLinks($user->id))
            ->where('accessed_at', '>=', now()->subDays(30))
            ->whereIn('template_slug', OverlayTemplate::where('owner_id', $user->id)->where('type', 'static')->select('slug'))
            ->exists();
    }

    /**
     * The ids of an account's real overlay links: every token except the
     * designer's preview, whose frame renders through the real render path
     * and would otherwise count as the overlay loading from the streamer's
     * link. The product page reads loads through this same subquery.
     */
    public static function realLinks(int $userId): Builder
    {
        return OverlayAccessToken::where('user_id', $userId)
            ->where(fn ($query) => $query->whereNull('metadata->purpose')->orWhere('metadata->purpose', '!=', ProductDesigner::TOKEN_PURPOSE))
            ->select('id');
    }
}
