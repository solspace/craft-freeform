<?php

namespace Solspace\Freeform\Library\Migrations;

use CraftCms\Cms\Database\Table;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Support\Facades\DB;

final class CraftFieldSettingsUpgrade
{
    public static function normalize(MigrationStarted $event): void
    {
        if ('up' !== $event->method || '2026_09_27_065350_migrate_stored_condition_types' !== $event->name) {
            return;
        }

        // Craft's condition migration skips NULL settings, but fails when it decodes an empty string.
        DB::connection($event->migration->getConnection())
            ->table(Table::FIELDS)
            ->whereRaw('LENGTH(settings) = 0')
            ->update(['settings' => null])
        ;
    }
}
