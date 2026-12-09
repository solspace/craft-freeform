<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m250807_114200_UpdateFieldMappingKeysInFormsIntegrationsTable extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        // Get all rows from the integrations table
        $rows = DB::table('freeform_forms_integrations')
            ->select(['id', 'metadata'])
            ->get()->map(static fn (object $row): array => (array) $row)->all()
        ;

        foreach ($rows as $row) {
            $metadata = json_decode($row['metadata'], true, flags: \JSON_THROW_ON_ERROR);
            if (!$metadata || empty($metadata['fieldMapping'])) {
                continue;
            }

            $newFieldMapping = [];
            foreach ($metadata['fieldMapping'] as $fieldId => $mapping) {
                // Only convert numeric keys (old structure)
                if (is_numeric($fieldId)) {
                    // Get the field handle from craft_fields
                    $handle = DB::table('fields')
                        ->where(['id' => (int) $fieldId])
                        ->value('handle')
                    ;

                    if ($handle) {
                        $newFieldMapping[$handle] = $mapping;
                    } else {
                        // Optionally: handle missing fields/log a warning
                        $newFieldMapping[$fieldId] = $mapping;
                    }
                } else {
                    // Already a handle, keep as is
                    $newFieldMapping[$fieldId] = $mapping;
                }
            }

            $metadata['fieldMapping'] = $newFieldMapping;

            // Save updated metadata back to the database
            $this->update(
                '{{%freeform_forms_integrations}}',
                ['metadata' => json_encode($metadata, \JSON_THROW_ON_ERROR)],
                ['id' => $row['id']]
            );
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m250807_114200_UpdateFieldMappingKeysInFormsIntegrationsTable cannot be reverted.\n";

        return false;
    }
}
