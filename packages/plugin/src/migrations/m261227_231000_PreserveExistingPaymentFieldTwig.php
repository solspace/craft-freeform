<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldTwig;
use Solspace\Freeform\Records\Form\FormFieldRecord;

class m261227_231000_PreserveExistingPaymentFieldTwig extends Migration
{
    public function safeUp(): bool
    {
        $table = FormFieldRecord::TABLE;
        $column = PaymentFieldTwig::SETTING;
        if (!$this->db->columnExists($table, $column)) {
            $this->addColumn($table, $column, $this->boolean());
        }

        $types = array_filter(FormFieldRecord::find()->select('type')->distinct()->column($this->db), [PaymentFieldTwig::class, 'supports']);
        $this->update($table, [$column => true], ['type' => array_values($types), $column => null], [], false);
        $this->update($table, [$column => false], [$column => null], [], false);
        $this->alterColumn($table, $column, $this->boolean()->notNull()->defaultValue(false));

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
