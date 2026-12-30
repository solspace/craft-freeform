<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Solspace\Freeform\Records\FormRecord;

class m261228_150000_PreserveExistingReturnUrlDestinations extends Migration
{
    public function safeUp(): bool
    {
        $table = FormRecord::TABLE;
        if (!$this->db->columnExists($table, ReturnUrlPolicy::ALLOWED_ORIGINS)) {
            $this->addColumn($table, ReturnUrlPolicy::ALLOWED_ORIGINS, $this->text());
        }
        if (!$this->db->columnExists($table, ReturnUrlPolicy::LEGACY_SOURCE)) {
            $this->addColumn($table, ReturnUrlPolicy::LEGACY_SOURCE, $this->char(64));
        }

        $forms = FormRecord::find()
            ->select(['id', 'metadata'])
            ->where([ReturnUrlPolicy::ALLOWED_ORIGINS => null, ReturnUrlPolicy::LEGACY_SOURCE => null])
            ->each(db: $this->db)
        ;
        foreach ($forms as $form) {
            $source = $form->getStoredReturnUrl();
            if (ReturnUrlPolicy::analyze($source)['dynamic']) {
                $this->update($table, [ReturnUrlPolicy::LEGACY_SOURCE => hash('sha256', $source)], ['id' => $form->id], [], false);
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
