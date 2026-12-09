<?php

namespace Solspace\Freeform\Commands\Fix;

use CraftCms\Cms\Database\Migrations\BaseContentRefactorMigration;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Elements\Submission;

/**
 * {@see BaseContentRefactorMigration} + Illuminate query.
 */
class TitleFixMigration extends BaseContentRefactorMigration
{
    protected bool $preserveOldData = true;

    public function run(): void
    {
        $this->updateElements(
            DB::table(str_replace(['{{%', '}}'], '', Submission::TABLE))->select('id'),
            null,
        );
    }
}
