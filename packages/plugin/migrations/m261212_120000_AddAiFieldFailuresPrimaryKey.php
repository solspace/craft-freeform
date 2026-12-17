<?php

namespace Solspace\Freeform\migrations;

use CraftCms\Cms\Database\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class m261212_120000_AddAiFieldFailuresPrimaryKey extends Migration
{
    private const TABLE = 'freeform_ai_field_failures';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            throw new \RuntimeException('The Freeform AI field failures table is missing. Restore it before retrying.');
        }

        $connection = DB::connection();
        $restoreVisibility = 'mysql' === $connection->getDriverName()
            && 'OFF' === ($connection->selectOne("SHOW SESSION VARIABLES WHERE Variable_name = 'show_gipk_in_create_table_and_information_schema'", [], false)->Value ?? null);

        if ($restoreVisibility) {
            $connection->statement('SET SESSION show_gipk_in_create_table_and_information_schema = ON');
        }

        try {
            foreach (Schema::getIndexes(self::TABLE) as $index) {
                if ($index['primary']) {
                    return;
                }
            }

            if (Schema::hasColumn(self::TABLE, 'id')) {
                throw new \RuntimeException('The Freeform AI field failures table has an ID column without a primary key.');
            }

            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->increments('id');
            });
        } finally {
            if ($restoreVisibility) {
                $connection->statement('SET SESSION show_gipk_in_create_table_and_information_schema = OFF');
            }
        }
    }
}
