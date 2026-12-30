<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use craft\db\Query;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\IntegrationRecord;

class m261226_043000_PreserveExistingPostForwardingDestinations extends Migration
{
    public function safeUp(): bool
    {
        $table = FormRecord::TABLE;
        $setting = FormRecord::ADVANCED_POST_FORWARDING;
        if (!$this->db->columnExists($table, $setting)) {
            $this->addColumn($table, $setting, $this->integer());
        }

        $integrations = (new Query())
            ->select(['id', 'enabled', 'metadata'])
            ->from(IntegrationRecord::TABLE)
            ->where(['class' => PostForwarding::class])
            ->orderBy(['id' => \SORT_ASC])
        ;

        foreach ($integrations->each(db: $this->db) as $integration) {
            $defaults = JsonHelper::decode($integration['metadata'], true) ?? [];
            $enabledByDefault = $integration['enabled'] && ($defaults['enabledByDefault'] ?? false);
            $forms = (new Query())
                ->select(['forms.id', 'config.metadata'])
                ->from($table.' forms')
                ->leftJoin(FormIntegrationRecord::TABLE.' config', '[[config.formId]] = [[forms.id]] AND [[config.integrationId]] = :integrationId', ['integrationId' => $integration['id']])
                ->where(['forms.dateTrashed' => null, 'forms.'.$setting => null])
            ;

            if (!$enabledByDefault) {
                $forms->andWhere(['not', ['config.id' => null]]);
            }

            foreach ($forms->each(db: $this->db) as $form) {
                $settings = JsonHelper::decode($form['metadata'], true) ?? [];
                $url = $settings['url'] ?? $defaults['url'] ?? '';
                if (!\is_string($url) || '' === trim($url)) {
                    continue;
                }

                $this->db->createCommand()->update($table, [$setting => $integration['id']], ['id' => $form['id']])->execute();
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
