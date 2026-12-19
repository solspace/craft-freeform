<?php

namespace Solspace\Freeform\migrations;

use CraftCms\Cms\Database\Migration;
use CraftCms\Cms\Database\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Jobs\PurgeActivityJob;

class m261219_140000_RestorePurgeActivityJobDescription extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable(Table::JOBPROGRESS)) {
            DB::table(Table::JOBPROGRESS)
                ->where('description', PurgeActivityJob::class)
                ->update(['description' => PurgeActivityJob::DESCRIPTION])
            ;
        }
    }
}
