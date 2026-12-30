<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use craft\db\Query;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveRedirectTwig;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Records\Form\FormPageRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\FormTranslationRecord;
use Solspace\Freeform\Services\Form\TranslationsService;

class m261226_150000_PreserveExistingSaveRedirectTwig extends Migration
{
    public function safeUp(): bool
    {
        $table = FormRecord::tableName();
        $setting = SaveRedirectTwig::SETTING;
        if (!$this->db->columnExists($table, $setting)) {
            $this->addColumn($table, $setting, $this->boolean());
        }

        $advanced = [];
        $pageUids = [];
        foreach ((new Query())->select(['formId', 'uid', 'metadata'])->from(FormPageRecord::TABLE)->each(100, $this->db) as $page) {
            $formId = $page['formId'];
            $pageUids[$formId][$page['uid']] = true;
            $metadata = JsonHelper::decode($page['metadata'], true);
            if (SaveRedirectTwig::requiresAdvancedTwig((string) ($metadata['buttons']['saveRedirectUrl'] ?? ''))) {
                $advanced[$formId] = true;
            }
        }

        foreach ((new Query())->select(['formId', 'translations'])->from(FormTranslationRecord::tableName())->each(100, $this->db) as $translation) {
            $formId = $translation['formId'];
            if (isset($advanced[$formId])) {
                continue;
            }
            $pages = JsonHelper::decode($translation['translations'], true)[TranslationsService::TYPE_PAGES] ?? [];
            foreach ($pages as $uid => $page) {
                if (isset($pageUids[$formId][$uid]) && SaveRedirectTwig::requiresAdvancedTwig((string) ($page['saveRedirectUrl'] ?? ''))) {
                    $advanced[$formId] = true;

                    break;
                }
            }
        }

        foreach (array_chunk(array_keys($advanced), 500) as $ids) {
            $this->update($table, [$setting => true], ['id' => $ids, $setting => null], [], false);
        }
        $this->update($table, [$setting => false], [$setting => null], [], false);
        $this->alterColumn($table, $setting, $this->boolean()->notNull()->defaultValue(false));

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
