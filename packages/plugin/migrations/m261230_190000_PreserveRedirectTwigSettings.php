<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveRedirectTwig;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Solspace\Freeform\Records\Form\FormPageRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\FormTranslationRecord;

class m261230_190000_PreserveRedirectTwigSettings extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $columns = [
            ReturnUrlPolicy::ADVANCED_TWIG => $this->boolean(),
            ReturnUrlPolicy::ALLOWED_ORIGINS => $this->text(),
            ReturnUrlPolicy::LEGACY_SOURCE => $this->char(64)->defaultValue(''),
            SaveRedirectTwig::SETTING => $this->boolean(),
        ];
        foreach ($columns as $name => $definition) {
            if (!$this->db->columnExists(FormRecord::TABLE, $name)) {
                $this->addColumn(FormRecord::TABLE, $name, $definition);
            }
        }

        $this->alterColumn(FormRecord::TABLE, ReturnUrlPolicy::LEGACY_SOURCE, $this->char(64));
        $forms = DB::table(FormRecord::TABLE_STD);
        foreach ((clone $forms)->whereNull(ReturnUrlPolicy::ADVANCED_TWIG)->select(['id', 'metadata'])->lazyById() as $row) {
            $source = (string) (JsonHelper::decode($row->metadata)->behavior->returnUrl ?? '');
            (clone $forms)->where('id', $row->id)->whereNull(ReturnUrlPolicy::ADVANCED_TWIG)->update([
                ReturnUrlPolicy::ADVANCED_TWIG => '' !== trim($source),
            ]);
        }

        // The empty sentinel also covers upgrades that already had the old Twig mode column.
        $unreviewed = (clone $forms)->where(ReturnUrlPolicy::LEGACY_SOURCE, '');
        foreach ((clone $unreviewed)->whereNull(ReturnUrlPolicy::ALLOWED_ORIGINS)->select(['id', 'metadata'])->lazyById() as $row) {
            $source = (string) (JsonHelper::decode($row->metadata)->behavior->returnUrl ?? '');
            (clone $unreviewed)->where('id', $row->id)->update([
                ReturnUrlPolicy::LEGACY_SOURCE => ReturnUrlPolicy::analyze($source)['dynamic'] ? hash('sha256', $source) : null,
            ]);
        }
        $unreviewed->update([ReturnUrlPolicy::LEGACY_SOURCE => null]);

        $pending = (clone $forms)->whereNull(SaveRedirectTwig::SETTING);
        if ($pending->exists()) {
            foreach (array_chunk($this->formsWithAdvancedSaveRedirects(), 500) as $ids) {
                (clone $pending)->whereIn('id', $ids)->update([SaveRedirectTwig::SETTING => true]);
            }
            $pending->update([SaveRedirectTwig::SETTING => false]);
        }
        foreach ([ReturnUrlPolicy::ADVANCED_TWIG, SaveRedirectTwig::SETTING] as $column) {
            $this->alterColumn(FormRecord::TABLE, $column, $this->boolean()->notNull()->defaultValue(false));
        }

        return true;
    }

    /** @return list<int> */
    private function formsWithAdvancedSaveRedirects(): array
    {
        $pagesByForm = $advanced = [];
        $pages = DB::table(SoftSchema::softName(FormPageRecord::TABLE))->select('id', 'formId', 'uid', 'metadata');
        foreach ($pages->lazyById() as $page) {
            $pagesByForm[$page->formId][$page->uid] = true;
            $template = JsonHelper::decode($page->metadata)->buttons->saveRedirectUrl ?? '';
            if (\is_string($template) && SaveRedirectTwig::requiresAdvancedTwig($template)) {
                $advanced[$page->formId] = true;
            }
        }

        $translations = DB::table(SoftSchema::softName(FormTranslationRecord::tableName()))->select('id', 'formId', 'translations');
        foreach ($translations->lazyById() as $row) {
            if (isset($advanced[$row->formId])) {
                continue;
            }
            foreach (JsonHelper::decode($row->translations)->pages ?? [] as $uid => $page) {
                $template = $page->saveRedirectUrl ?? '';
                if (isset($pagesByForm[$row->formId][$uid]) && \is_string($template) && SaveRedirectTwig::requiresAdvancedTwig($template)) {
                    $advanced[$row->formId] = true;

                    break;
                }
            }
        }

        return array_keys($advanced);
    }
}
