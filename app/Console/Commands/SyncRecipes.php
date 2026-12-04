<?php

namespace App\Console\Commands;

use App\Services\Recipes\RecipeCatalog;
use Illuminate\Console\Command;

/**
 * Syncs every product manifest on disk into the catalogue, overlay documents
 * included, so a new product version is known the moment it is deployed and
 * not only when its first streamer installs it. Run by the container
 * entrypoint on the web role after the migrations. Idempotent: a second run
 * with nothing changed writes nothing.
 */
class SyncRecipes extends Command
{
    protected $signature = 'recipes:sync';

    protected $description = 'Sync every product manifest and its overlay documents into the catalogue';

    public function handle(RecipeCatalog $catalog): int
    {
        $report = $catalog->syncAll();

        foreach ($report as $slug => $row) {
            if ($row['new'] || $row['documents'] > 0) {
                $this->line(sprintf(
                    '%s v%d: %s%d document(s) written',
                    $slug,
                    $row['version'],
                    $row['new'] ? 'NEW VERSION, ' : '',
                    $row['documents'],
                ));
            }
        }

        $this->line(sprintf('recipes synced: %d', count($report)));

        return self::SUCCESS;
    }
}
