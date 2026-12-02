<?php

namespace Solspace\Freeform\migrations;

use CraftCms\Cms\ProjectConfig\ProjectConfig;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Library\Templates\SampleTemplateUpgrade;
use Solspace\Freeform\Records\FormRecord;

class m261116_180000_SimplifySampleFormattingTemplates extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $projectConfig = app(ProjectConfig::class);
        $path = 'plugins.freeform.settings';
        $stored = $projectConfig->get($path) ?? [];
        $directory = $stored['formTemplateDirectory'] ?? null;
        $incomingSchema = $projectConfig->get('plugins.freeform.schemaVersion', true);
        if (!$projectConfig->readOnly && (null === $incomingSchema || version_compare($incomingSchema, '6.0.2', '<'))) {
            $settings = SampleTemplateUpgrade::settings($stored);
            if ($settings !== $stored) {
                $projectConfig->set($path, $settings, 'Migrate retired and renamed sample formatting templates.');
            }
        }

        foreach (DB::table(SoftSchema::softName(FormRecord::TABLE))->select(['id', 'metadata'])->orderBy('id')->cursor() as $row) {
            $metadataRaw = $row->metadata ?? null;
            $metadata = \is_array($metadataRaw) ? $metadataRaw : json_decode($metadataRaw ?: '{}', true, flags: \JSON_THROW_ON_ERROR);
            if (!\is_array($metadata)) {
                continue;
            }
            $updated = SampleTemplateUpgrade::metadata($metadata, $directory);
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
