<?php

namespace Solspace\Freeform\migrations;

use CraftCms\Cms\Support\Facades\Plugins;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

/**
 * m250708_191043_StoreLicenseKeyAtFormMonitor migration.
 */
class m250708_191043_StoreLicenseKeyAtFormMonitor extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $plugin = Plugins::getPlugin('freeform');
        if (!$plugin) {
            return true;
        }

        $licenseKey = Plugins::getPluginLicenseKey('freeform');

        $table = '{{%freeform_integrations}}';
        $class = 'Solspace\Freeform\Integrations\Single\FormMonitor\FormMonitor';

        $row = DB::table(SoftSchema::softName($table))
            ->select(['id', 'metadata'])
            ->where(['class' => $class, 'enabled' => true])
            ->first()
        ;

        if ($row) {
            $metadata = json_decode($row->metadata, true);
            if (empty($metadata['storedLicenseKey'])) {
                $metadata['storedLicenseKey'] = $licenseKey;
                $this->update(
                    $table,
                    ['metadata' => json_encode($metadata)],
                    ['id' => $row->id]
                );
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        return true;
    }
}
