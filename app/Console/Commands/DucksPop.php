<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Ducks\DuckService;
use Illuminate\Console\Command;

/**
 * Make a duck pop from the command line. Development scaffolding, like
 * ducks:join: goes through DuckService, so it is decided and broadcast exactly
 * like a real pop. Delete it once `!pop` and Test mode cover local testing.
 */
class DucksPop extends Command
{
    protected $signature = 'ducks:pop {streamer : the streamer\'s Twitch login} {login : the popping chatter} {side? : left or right; empty lets SaveFellowDucks pick} {--angle= : force the angle, 0 to 90}';

    protected $description = 'Make a duck in a streamer\'s Duck\'n Quack pond pop (development scaffolding)';

    public function handle(DuckService $ducks): int
    {
        $streamer = User::where('twitch_data->login', strtolower($this->argument('streamer')))->first();
        if (! $streamer) {
            $this->error('No such streamer.');

            return self::FAILURE;
        }

        $side = match ($this->argument('side')) {
            'left' => -1,
            'right' => 1,
            default => null,
        };
        $angle = $this->option('angle') === null ? null : (int) $this->option('angle');

        $pop = $ducks->pop($streamer, $this->argument('login'), $this->argument('login'), $side, $angle);
        if ($pop === null) {
            $this->line('Nothing happened (no pops left, or the duck is gone).');

            return self::SUCCESS;
        }

        $this->line(sprintf('angle %d, side %s, lands at x %.1f after %.2fs, %s', $pop['angle'], $pop['side'] > 0 ? 'right' : 'left', $pop['landX'], $pop['landsAt'] - $pop['poppedAt'], $pop['hitId'] ? "hits duck {$pop['hitId']}" : 'misses'));

        return self::SUCCESS;
    }
}
