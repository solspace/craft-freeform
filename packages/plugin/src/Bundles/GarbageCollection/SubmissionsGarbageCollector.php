<?php

namespace Solspace\Freeform\Bundles\GarbageCollection;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Config\GeneralConfig;
use CraftCms\Cms\GarbageCollection\Events\RunningGarbageCollection;
use CraftCms\Cms\GarbageCollection\GarbageCollection;
use CraftCms\Cms\Support\Query;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Records\FormRecord;

class SubmissionsGarbageCollector extends FeatureBundle
{
    private GeneralConfig $_generalConfig;

    public function __construct()
    {
        $this->_generalConfig = Cms::config();

        Event::listen(RunningGarbageCollection::class, [$this, 'collectGarbage']);
    }

    public function collectGarbage(): void
    {
        $submissionTable = Submission::TABLE;
        $this->_stdout("    > deleting trashed rows in the `{$submissionTable}` table ... ");

        $query = DB::table('elements')
            ->where('type', Submission::class)
            ->whereNotNull('dateDeleted')
        ;

        if (Schema::hasColumn(FormRecord::TABLE_STD, 'dateTrashed')) {
            $query->whereNotExists(
                DB::table(Submission::TABLE_STD.' as submission')
                    ->join(FormRecord::TABLE_STD.' as form', 'form.id', '=', 'submission.formId')
                    ->whereColumn('submission.id', 'elements.id')
                    ->whereNotNull('form.dateTrashed')
            );
        }

        if (!app(GarbageCollection::class)->deleteAllTrashed) {
            // Laravel now()/subSeconds.
            $pastTime = now('UTC')->subSeconds((int) $this->_generalConfig->softDeleteDuration);
            $query->where('dateDeleted', '<', Query::prepareDateForDb($pastTime));
        }

        $query->delete();

        $this->_stdout("done\n");
    }

    private function _stdout(string $string, ...$format): void
    {
        if (app()->runningInConsole()) {
            fwrite(\STDOUT, $string);
        }
    }
}
