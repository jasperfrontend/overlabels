<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Ducks\DuckService;
use Illuminate\Console\Command;

/**
 * Put ducks in a streamer's Duck'n Quack pond from the command line.
 *
 * Scaffolding for building the game before chat is wired to it (milestone
 * M6 brings `!duck` through the bot). Goes through DuckService like
 * everything else, so it broadcasts and behaves exactly as a real join.
 * Delete it once `!duck` and Test mode cover local testing.
 */
class DucksJoin extends Command
{
    protected $signature = 'ducks:join {streamer : the streamer\'s Twitch login} {logins* : one or more chatter logins to add} {--pops=1 : starting pops}';

    protected $description = 'Add ducks to a streamer\'s Duck\'n Quack pond (development scaffolding)';

    public function handle(DuckService $ducks): int
    {
        $login = strtolower($this->argument('streamer'));
        $streamer = User::where('twitch_data->login', $login)->first();

        if (! $streamer) {
            $this->error("No user with Twitch login {$login}.");

            return self::FAILURE;
        }

        foreach ($this->argument('logins') as $chatter) {
            $duck = $ducks->join($streamer, $chatter, $chatter, pops: (int) $this->option('pops'));
            $this->line("{$duck->chatter_login}: species {$duck->species}, x {$duck->start_x}, speed {$duck->speed}, direction {$duck->direction}");
        }

        return self::SUCCESS;
    }
}
