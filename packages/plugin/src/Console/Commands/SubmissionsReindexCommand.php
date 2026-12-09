<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Console\Command;
use Solspace\Freeform\Commands\SubmissionsController;
use Solspace\Freeform\Elements\Submission;

/**
 * Craft 6 controller for Yii {@see SubmissionsController::actionReindex()}.
 */
class SubmissionsReindexCommand extends Command
{
    use CraftCommand;

    protected $signature = 'freeform:submissions:reindex
        {--limit=200 : Batch size}
        {--site-id= : Site ID(s) to reindex}
        {--dry-run : Preview without saving}
    ';

    protected $description = 'Re-indexes Freeform submissions.';

    protected $aliases = ['freeform/submissions/reindex'];

    public function handle(): int
    {
        $limit = (int) ($this->option('limit') ?: 200);
        $siteId = $this->option('site-id');
        $dryRun = (bool) $this->option('dry-run');

        if ($siteId) {
            $siteIds = \is_array($siteId)
                ? array_map('intval', $siteId)
                : (str_contains((string) $siteId, ',')
                    ? array_map('intval', explode(',', (string) $siteId))
                    : (int) $siteId);
        } else {
            $siteIds = Sites::getAllSiteIds()->all();
        }

        $query = Submission::find()
            ->trashed(null)
            ->siteId($siteIds)
        ;

        $total = $query->count();

        $this->info("Reindexing {$total} Freeform submissions...");

        if ($dryRun) {
            $this->warn('Dry run enabled. No submissions will be saved.');
            $this->newLine();
        } else {
            foreach ($query->batch($limit) as $submissions) {
                foreach ($submissions as $submission) {
                    Elements::saveElement($submission, false, false, true);
                }
            }
        }

        $this->info('Done.');

        return self::SUCCESS;
    }
}
