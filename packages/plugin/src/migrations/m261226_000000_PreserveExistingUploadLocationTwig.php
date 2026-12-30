<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Library\FileUploads\UploadLocationTwig;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\FormTranslationRecord;

class m261226_000000_PreserveExistingUploadLocationTwig extends Migration
{
    public function safeUp(): bool
    {
        $table = FormFieldRecord::TABLE;
        $preference = UploadLocationTwig::SETTING;
        if (!$this->db->columnExists($table, $preference)) {
            $this->addColumn($table, $preference, $this->boolean()->notNull()->defaultValue(false));
        }

        $types = FormFieldRecord::find()->select('type')->distinct()->column($this->db);
        $uploadTypes = array_filter($types, static fn (string $type) => is_a($type, FileUploadField::class, true));
        if ($uploadTypes) {
            $this->update($table, [$preference => true], ['type' => array_values($uploadTypes)]);
        }

        $tableTypes = array_filter($types, static fn (string $type) => is_a($type, TableField::class, true));
        if (!$tableTypes) {
            return true;
        }

        $translatedFileFields = [];
        foreach (FormTranslationRecord::find()->select(['formId', 'translations'])->each(db: $this->db) as $translation) {
            $data = JsonHelper::decode($translation->translations, true);
            foreach ($data['fields'] ?? [] as $uid => $settings) {
                if (UploadLocationTwig::getTableUploadLocations($settings['tableLayout'] ?? [])) {
                    $translatedFileFields[$translation->formId][$uid] = true;
                }
            }
        }

        $fields = FormFieldRecord::find()
            ->select(['id', 'formId', 'uid', 'metadata'])
            ->where(['type' => array_values($tableTypes)])
        ;
        foreach ($fields->each(db: $this->db) as $field) {
            $settings = JsonHelper::decode($field->metadata, true);
            if (isset($translatedFileFields[$field->formId][$field->uid]) || UploadLocationTwig::getTableUploadLocations($settings['tableLayout'] ?? [])) {
                $this->db->createCommand()->update($table, [$preference => true], ['id' => $field->id])->execute();
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
