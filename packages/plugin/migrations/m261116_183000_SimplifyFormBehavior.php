<?php

namespace Solspace\Freeform\migrations;

use CraftCms\Cms\ProjectConfig\ProjectConfig;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Configuration\FormBehaviorUpgrade;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\FormRecord;

class m261116_183000_SimplifyFormBehavior extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $config = app(ProjectConfig::class);
        $schema = $config->get('plugins.freeform.schemaVersion', true);
        if (!$config->readOnly && (null === $schema || version_compare($schema, '6.0.3', '<'))) {
            $stored = $config->get('plugins.freeform.settings');
            if (\is_array($stored)) {
                $updated = Settings::normalizeLegacySettings($stored, preserveExportFormatting: true);
                if ($updated !== $stored) {
                    $config->set('plugins.freeform.settings', $updated, 'Consolidate processing feedback and remove retired form behavior settings.');
                }
            }
        }
        foreach (DB::table(SoftSchema::softName(FormRecord::TABLE))->select(['id', 'metadata'])->orderBy('id')->cursor() as $row) {
            $metadataRaw = $row->metadata ?? null;
            $metadata = \is_array($metadataRaw) ? $metadataRaw : json_decode((string) $metadataRaw, true, flags: \JSON_THROW_ON_ERROR);
            $updated = FormBehaviorUpgrade::metadata($metadata);
            if ($metadata !== $updated) {
                $this->update(FormRecord::TABLE, ['metadata' => json_encode($updated, \JSON_THROW_ON_ERROR)], ['id' => $row->id]);
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
