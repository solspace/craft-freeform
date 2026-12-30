<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use Solspace\Freeform\Records\FormRecord;

class m261225_020000_PreserveExistingReturnUrlTwig extends Migration
{
    public function safeUp(): bool
    {
        $table = FormRecord::TABLE;
        if (!$this->db->columnExists($table, 'allowAdvancedReturnUrlTwig')) {
            $this->addColumn($table, 'allowAdvancedReturnUrlTwig', $this->boolean()->notNull()->defaultValue(false));
        }

        $forms = FormRecord::find()
            ->select(['id', 'metadata'])
            ->where(['allowAdvancedReturnUrlTwig' => false])
            ->each(db: $this->db)
        ;

        foreach ($forms as $form) {
            if ('' !== $form->getStoredReturnUrl()) {
                $this->db->createCommand()->update(
                    $table,
                    ['allowAdvancedReturnUrlTwig' => true],
                    ['id' => $form->id],
                )->execute();
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
