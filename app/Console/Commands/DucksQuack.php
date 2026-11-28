<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Ducks\DuckService;
use Illuminate\Console\Command;

/**
 * Make a duck quack from the command line. Development scaffolding, like
 * ducks:join and ducks:pop; delete with them once `!quack` and Test mode
 * cover local testing.
 */
class DucksQuack extends Command
{
    protected $signature = 'ducks:quack {streamer : the streamer\'s Twitch login} {login : the quacking chatter}';

    protected $description = 'Make a duck in a streamer\'s Duck\'n Quack pond quack (development scaffolding)';

    public function handle(DuckService $ducks): int
    {
        $streamer = User::where('twitch_data->login', strtolower($this->argument('streamer')))->first();
        if (! $streamer) {
            $this->error('No such streamer.');

            return self::FAILURE;
        }

        $this->line($ducks->quack($streamer, $this->argument('login')) ? 'Quack.' : 'Nothing happened (no quacks left, cooldown, or the duck is out).');

        return self::SUCCESS;
    }
}
