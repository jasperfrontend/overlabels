<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Accounts that exist but do not use Overlabels, in two groups:
 *
 *  - dormant: older than QUIET_DAYS, no overlay link of theirs used in
 *    QUIET_DAYS, and nothing running that works without an overlay (the bot,
 *    a Living Title, a GPS feed that still reports).
 *  - never_loaded: installed a product over SETUP_HOURS ago and no overlay
 *    link was ever used. They stopped before OBS.
 *
 * An account that fits both is dormant. Read-only: nothing here deletes
 * anything. The 48-hour cleanup is IdleAccountSweep, and sign-ups that leave
 * without installing are SignupJourneys.
 *
 * Installed products, copied overlays and active tokens do not count as use:
 * they only show that something was made once. "Used" is last_used_at on the
 * token rather than the access log, because the log is pruned at 90 days and
 * the token remembers longer. The designer's preview token is left out, as in
 * the stream loads count (AdminTemplateController::streamLoads()).
 */
class DormantUsers
{
    public const int QUIET_DAYS = 90;

    public const int SETUP_HOURS = 24;

    public const string DORMANT = 'dormant';

    public const string NEVER_LOADED = 'never_loaded';

    /** SQL: when an overlay link of this user was last used, null for never. */
    public static function lastLoadSql(): string
    {
        $designer = ProductDesigner::TOKEN_PURPOSE;

        return "(SELECT MAX(t.last_used_at) FROM overlay_access_tokens t
            WHERE t.user_id = users.id AND (t.metadata->>'purpose') IS DISTINCT FROM '{$designer}')";
    }

    /** SQL: when this user last went live, null for never seen live. */
    public static function lastStreamSql(): string
    {
        return '(SELECT MAX(s.started_at) FROM stream_sessions s WHERE s.user_id = users.id)';
    }

    /** SQL: how many products this user has installed. */
    public static function productsSql(): string
    {
        return '(SELECT COUNT(*) FROM recipe_instances r WHERE r.user_id = users.id)';
    }

    /** SQL: how many overlays and alerts this user owns. */
    public static function templatesSql(): string
    {
        return '(SELECT COUNT(*) FROM overlay_templates o WHERE o.owner_id = users.id)';
    }

    /** SQL: which group the user is in, null for neither. */
    public static function statusSql(): string
    {
        // Written into the SQL because an admin table column's field takes no
        // bindings. Both values come from the clock, never from the request.
        $quietSince = now()->subDays(self::QUIET_DAYS)->format('Y-m-d H:i:s');
        $setupSince = now()->subHours(self::SETUP_HOURS)->format('Y-m-d H:i:s');
        $lastLoad = self::lastLoadSql();

        return "(CASE
            WHEN users.created_at < '{$quietSince}'
                AND COALESCE({$lastLoad} < '{$quietSince}', true)
                AND NOT COALESCE(users.bot_enabled, false)
                AND NOT COALESCE((users.preferences->'living_title'->>'enabled')::boolean, false)
                AND NOT EXISTS (SELECT 1 FROM external_integrations e
                    WHERE e.user_id = users.id AND e.service = 'gps' AND e.last_received_at >= '{$quietSince}')
                THEN '".self::DORMANT."'
            WHEN {$lastLoad} IS NULL
                AND EXISTS (SELECT 1 FROM recipe_instances r
                    WHERE r.user_id = users.id AND r.created_at < '{$setupSince}')
                THEN '".self::NEVER_LOADED."'
        END)";
    }

    /**
     * Everyone in either group. Admins, system accounts, duck designers (who
     * have no overlays by design) and banned accounts are never listed.
     *
     * @return Builder<User>
     */
    public static function query(): Builder
    {
        return User::query()
            ->select('users.*')
            ->selectRaw(self::statusSql().' AS dormant_status')
            ->selectRaw(self::lastLoadSql().' AS last_load_at')
            ->selectRaw(self::lastStreamSql().' AS last_stream_at')
            ->selectRaw(self::productsSql().' AS products_count')
            ->selectRaw(self::templatesSql().' AS templates_count')
            ->where('users.is_system_user', false)
            ->where(fn (Builder $q) => $q->whereNull('users.role')->orWhereNotIn('users.role', ['admin', User::ROLE_DUCK_DESIGNER]))
            ->whereDoesntHave('bans', fn ($q) => $q->notExpired())
            ->whereRaw(self::statusSql().' IS NOT NULL');
    }
}
