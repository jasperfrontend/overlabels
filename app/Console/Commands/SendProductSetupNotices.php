<?php

namespace App\Console\Commands;

use App\Services\Recipes\ProductSetupNotices;
use Illuminate\Console\Command;

/**
 * Checks every unfinished product install: a reminder a day after the install
 * when a step is still open, a "fully set up" when the last step lands. See
 * ProductSetupNotices. Scheduled every five minutes in routes/console.php, so
 * the reward arrives while the streamer can still connect it to what they did.
 */
class SendProductSetupNotices extends Command
{
    protected $signature = 'products:setup-notices';

    protected $description = 'Remind unfinished product installs once, and congratulate finished ones once';

    public function handle(ProductSetupNotices $notices): int
    {
        $notices->run();

        return self::SUCCESS;
    }
}
