<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

/**
 * m240315_100655_UserIntegrationMultiGroupChoice migration.
 */
class m240315_100655_UserIntegrationMultiGroupChoice extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $results = DB::table('freeform_forms_integrations as fi')
            ->join('freeform_integrations as i', 'fi.integrationId', '=', 'i.id')
            ->where('i.class', 'Solspace\Freeform\Integrations\Elements\User\User')
            ->pluck('fi.metadata', 'fi.id')->all()
        ;

        foreach ($results as $id => $row) {
            $data = json_decode($row, true);

            $groupId = $data['userGroupId'] ?? null;
            $data['userGroupIds'] = $groupId ? [(string) $groupId] : [];

            unset($data['userGroupId']);

            $this->update(
                '{{%freeform_forms_integrations}}',
                ['metadata' => json_encode($data)],
                ['id' => $id]
            );
        }

        return true;
    }

    public function safeDown(): bool
    {
        $results = DB::table('freeform_forms_integrations as fi')
            ->join('freeform_integrations as i', 'fi.integrationId', '=', 'i.id')
            ->where('i.class', 'Solspace\Freeform\Integrations\Elements\User\User')
            ->pluck('fi.metadata', 'fi.id')->all()
        ;

        foreach ($results as $id => $row) {
            $data = json_decode($row, true);

            $groupId = $data['userGroupIds'][0] ?? '';
            $data['userGroupId'] = $groupId;

            unset($data['userGroupIds']);

            $this->update(
                '{{%freeform_forms_integrations}}',
                ['metadata' => json_encode($data)],
                ['id' => $id]
            );
        }

        return true;
    }
}
