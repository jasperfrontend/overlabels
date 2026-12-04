<?php

namespace App\Console\Commands;

use App\Services\Revisions\RevisionBackfill;
use Illuminate\Console\Command;

/**
 * Gives every overlay without a history its first revision. Run by the
 * container entrypoint on the web role after `recipes:sync`; idempotent, so
 * after the first deploy it finds nothing and costs one query.
 */
class BackfillRevisions extends Command
{
    protected $signature = 'revisions:backfill';

    protected $description = 'Give every overlay without a history its first revision';

    public function handle(RevisionBackfill $backfill): int
    {
        $result = $backfill->run();

        $this->line(sprintf('overlay history started: %d overlay(s), %d of them edited products', $result['overlays'], $result['edited']));

        return self::SUCCESS;
    }
}
