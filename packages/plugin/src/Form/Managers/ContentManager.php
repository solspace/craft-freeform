<?php

namespace Solspace\Freeform\Form\Managers;

use craft\db\Connection;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Interfaces\NoStorageInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Managers\ContentManager\TableInfo;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\Form\FormLayoutRecord;
use Solspace\Freeform\Records\Form\FormRowRecord;
use Solspace\Freeform\Records\FormRecord;
use yii\db\Schema;

class ContentManager
{
    private ?TableInfo $table = null;

    private array $noStorageFields = [];
    private array $repeaterRows = [];

    /**
     * @param FormFieldRecord[] $fields
     */
    public function __construct(private Form $form, private array $fields)
    {
        $repeaterLayouts = [];
        foreach ($this->fields as $field) {
            if (is_a($field->type, RepeaterField::class, true)) {
                $layout = JsonHelper::decode($field->metadata, true)['layout'] ?? null;
                if ($layout) {
                    $repeaterLayouts[] = $layout;
                }
            }
            if (null === $field->id) {
                continue;
            }

            $reflection = new \ReflectionClass($field->type);
            if ($reflection->implementsInterface(NoStorageInterface::class)) {
                $this->noStorageFields[] = (int) $field->id;
            }
        }

        if ($repeaterLayouts) {
            $layoutIds = FormLayoutRecord::find()->select('id')->where(['formId' => $form->getId(), 'uid' => $repeaterLayouts])->column();
            $rowIds = FormRowRecord::find()->select('id')->where(['formId' => $form->getId(), 'layoutId' => $layoutIds])->column();
            $this->repeaterRows = array_fill_keys($rowIds, true);
        }

        $this->getTableSchema();
    }

    public function performDatabaseColumnAlterations(): void
    {
        $this->ensureContentTableCreated();
        $this->renameContentTable();

        $this->renameFieldColumns();
        $this->deleteUnusedFieldColumns();
        $this->createNewFieldColumns();
    }

    /** Add storage for newly appended fields without changing existing columns. */
    public function addFieldColumns(): void
    {
        $this->ensureContentTableCreated();
        $this->createNewFieldColumns();
    }

    private function ensureContentTableCreated(): void
    {
        if ($this->table) {
            return;
        }

        $db = $this->getDb();
        $schema = $db->getSchema();

        $tableName = Submission::getContentTableName($this->form);

        $db->createCommand()
            ->createTable(
                $tableName,
                [
                    'id' => $schema
                        ->createColumnSchemaBuilder(Schema::TYPE_INTEGER)
                        ->notNull()
                        ->append('PRIMARY KEY'),
                ]
            )
            ->execute()
        ;

        $db->createCommand()
            ->addForeignKey(
                $db->getForeignKeyName(),
                $tableName,
                'id',
                '{{%freeform_submissions}}',
                'id',
                'CASCADE'
            )
            ->execute()
        ;

        $this->table = new TableInfo($tableName, ['id']);
    }

    private function renameContentTable(): void
    {
        $id = $this->form->getId();

        $oldTableName = $this->table->getTableName();

        $newHandle = $this->form->getSettings()->getGeneral()->handle;
        $newTableName = Submission::generateContentTableName($id, $newHandle);

        if ($oldTableName === $newTableName) {
            return;
        }

        $this->getDb()->createCommand()
            ->renameTable($oldTableName, $newTableName)
            ->execute()
        ;

        $this->table->updateTableName($newTableName);
    }

    private function renameFieldColumns(): void
    {
        $table = $this->table;

        foreach ($this->fields as $field) {
            if (null === $field->id) {
                continue;
            }

            $metadata = JsonHelper::decode($field->metadata);
            $handle = $metadata->handle ?? null;
            if (!$handle) {
                continue;
            }

            $fieldId = (int) $field->id;

            $oldColumn = $table->getFieldColumnName($fieldId);
            $newColumn = Submission::generateFieldColumnName($fieldId, $handle);

            if ($oldColumn === $newColumn || !$oldColumn || !$newColumn) {
                continue;
            }

            \Craft::$app->db->createCommand()
                ->renameColumn(
                    $table->getTableName(),
                    $oldColumn,
                    $newColumn
                )
                ->execute()
            ;

            $this->table->renameFieldColumn($fieldId, $newColumn);
        }
    }

    private function deleteUnusedFieldColumns(): void
    {
        $table = $this->table;

        $formMetadata = FormRecord::find()->select('metadata')->where(['id' => $this->form->getId()])->scalar();
        $usedFieldIds = JsonHelper::decode($formMetadata)->{FormRecord::RETAINED_FIELD_IDS} ?? [];
        foreach ($this->fields as $field) {
            if ($this->isNoStorage($field) || null === $field->id) {
                continue;
            }

            $usedFieldIds[] = (int) $field->id;
        }

        foreach ($table->getFieldColumnFieldIds() as $columnFieldId) {
            if (\in_array($columnFieldId, $usedFieldIds, true)) {
                continue;
            }

            $columnName = $table->getFieldColumnName($columnFieldId);

            \Craft::$app->db->createCommand()
                ->dropColumn($table->getTableName(), $columnName)
                ->execute()
            ;

            $this->table->removeColumn($columnFieldId);
        }
    }

    private function createNewFieldColumns(): void
    {
        $table = $this->table;
        $existingFieldIds = $table->getFieldColumnFieldIds();

        foreach ($this->fields as $field) {
            if (null === $field->id) {
                continue;
            }

            $fieldId = (int) $field->id;

            if (\in_array($fieldId, $existingFieldIds, true)) {
                continue;
            }

            if ($this->isNoStorage($field) || isset($this->repeaterRows[$field->rowId])) {
                continue;
            }

            $metadata = JsonHelper::decode($field->metadata, true);
            $handle = $metadata['handle'] ?? null;
            if (!$handle) {
                continue;
            }

            $columnName = Submission::generateFieldColumnName($fieldId, $handle);

            $db = $this->getDb();
            $columnType = $db->getIsMysql() && is_a($field->type, RepeaterField::class, true)
                ? 'mediumtext'
                : 'text';
            $db->createCommand()
                ->addColumn($table->getTableName(), $columnName, $columnType)
                ->execute()
            ;

            $this->table->addColumn($columnName);
        }
    }

    private function getTableSchema(): void
    {
        $this->table = null;

        $formId = $this->form->getId();

        $schema = \Craft::$app->db->getSchema();
        $tableNames = $schema->getTableNames();
        $prefix = \Craft::$app->db->tablePrefix;

        foreach ($tableNames as $name) {
            if (preg_match("/{$prefix}(freeform_submissions_.*_{$formId})$/", $name, $matches)) {
                $this->table = new TableInfo(
                    '{{%'.$matches[1].'}}',
                    $schema->getTableSchema($name)->columnNames
                );

                return;
            }
        }
    }

    private function isNoStorage(FormFieldRecord $record): bool
    {
        return null !== $record->id && \in_array((int) $record->id, $this->noStorageFields, true);
    }

    private function getDb(): Connection
    {
        return \Craft::$app->db;
    }
}
