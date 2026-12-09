<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

/**
 * m240813_161214_UpdateStatusColors migration.
 */
class m240813_161214_UpdateStatusColors extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $results = DB::table('freeform_statuses')
            ->pluck('color', 'id')->all()
        ;

        foreach ($results as $id => $color) {
            if ('light' === $color || 'grey' === $color || 'turquoise' === $color) {
                $this->update(
                    '{{%freeform_statuses}}',
                    ['color' => 'gray'],
                    ['id' => $id],
                    [],
                    false
                );
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m240813_161214_UpdateStatusColors cannot be reverted.\n";

        return false;
    }
}
