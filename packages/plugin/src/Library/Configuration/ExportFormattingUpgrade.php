<?php

namespace Solspace\Freeform\Library\Configuration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Records\Pro\ExportProfileRecord;
use Solspace\Freeform\Records\Pro\ExportSettingRecord;

/**
 * Illuminate Schema/DB.
 */
class ExportFormattingUpgrade
{
    /**
     * @param null|object $db unused leftover for call-site BC
     */
    public static function seed(?object $db, array $legacySettings): void
    {
        unset($db);

        $formatting = json_encode(ExportFormatting::fromLegacySettings($legacySettings), \JSON_THROW_ON_ERROR);
        $profiles = self::softTable(ExportProfileRecord::TABLE);
        $settings = self::softTable(ExportSettingRecord::TABLE);

        if (Schema::hasTable($profiles)) {
            DB::table($profiles)->whereNull('formatting')->update(['formatting' => $formatting]);
        }
        if (!Schema::hasTable($settings)) {
            return;
        }

        $columns = Schema::getColumnListing($settings);
        DB::table($settings)->whereNull('formatting')->update(['formatting' => $formatting]);

        // Include existing users who have never opened Quick Export. Their first
        // v6 export must retain the old site-wide choices as well.
        while (true) {
            $batch = DB::table('users')
                ->whereNotIn('id', DB::table($settings)->select('userId'))
                ->orderBy('id')
                ->limit(200)
                ->pluck('id')
                ->all()
            ;
            if (!$batch) {
                break;
            }
            foreach ($batch as $userId) {
                $values = ['userId' => $userId, 'setting' => '{}', 'formatting' => $formatting];
                foreach (['dateCreated', 'dateUpdated'] as $column) {
                    if (\in_array($column, $columns, true)) {
                        $values[$column] = gmdate('Y-m-d H:i:s');
                    }
                }
                if (\in_array('uid', $columns, true)) {
                    $values['uid'] = StringHelper::UUID();
                }
                DB::table($settings)->insert($values);
            }
        }
    }

    private static function softTable(string $yiiTable): string
    {
        return str_replace(['{{%', '}}'], '', $yiiTable);
    }
}
