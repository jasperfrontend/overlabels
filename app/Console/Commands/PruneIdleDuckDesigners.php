<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\UserDeletionService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hard-deletes duck_designer accounts (viewers who only design a duck) that
 * have done nothing for DAYS days: no login and no design saved. A login
 * touches `updated_at` (DuckDesignerAuthController); a saved design is a new
 * duck_designs row. Their designs go with them (cascade), so their duck stops
 * swimming. Banned viewers are kept, or deleting the row would delete the ban,
 * and so is anyone who owns a minted duck, however long they stay away.
 *
 * Scheduled daily in routes/console.php. IdleAccountSweep leaves these
 * accounts alone: it would delete every viewer after 48 hours.
 */
class PruneIdleDuckDesigners extends Command
{
    public const DAYS = 90;

    private const LIMIT = 200;

    protected $signature = 'ducks:prune-designers {--dry-run : List the accounts that would be deleted, delete nothing}';

    protected $description = 'Hard-delete Duck Designer viewer accounts idle for 90 days';

    /** @return Builder<User> */
    public static function idle(): Builder
    {
        $cutoff = now()->subDays(self::DAYS);

        return User::query()
            ->where('role', User::ROLE_DUCK_DESIGNER)
            ->where('updated_at', '<=', $cutoff)
            ->whereDoesntHave('bans')
            ->whereDoesntHave('duckDesigns', fn (Builder $q) => $q->where('created_at', '>', $cutoff))
            // A minted duck was paid for: its owner is never pruned (Jasper, 2026-12-05).
            ->whereDoesntHave('duckDesigns', fn (Builder $q) => $q->whereNotNull('number'));
    }

    public function handle(UserDeletionService $deletion): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $candidates = self::idle()->orderBy('updated_at')->limit(self::LIMIT)->get();

        if ($dryRun) {
            foreach ($candidates as $user) {
                $this->line(sprintf('#%d %s (last active %s)', $user->id, $user->name, $user->updated_at?->toDateString()));
            }
            $this->line(sprintf('idle duck designers: %d (dry run, nothing deleted)', $candidates->count()));

            return self::SUCCESS;
        }

        $deleted = 0;
        $failed = 0;
        foreach ($candidates as $user) {
            try {
                $deletion->eraseAccount($user);
                $deleted++;
            } catch (Throwable $e) {
                $failed++;
                Log::warning('Idle duck designer erasure failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }

        $this->line(sprintf('idle duck designers deleted: %d | failed: %d', $deleted, $failed));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
