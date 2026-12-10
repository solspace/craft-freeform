<?php

namespace Solspace\Freeform\Form\Managers;

use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Interfaces\NoStorageInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Managers\ContentManager\TableInfo;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\Form\FormLayoutRecord;
use Solspace\Freeform\Records\Form\FormRowRecord;
use Solspace\Freeform\Records\FormRecord;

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

    public static function hasImplicitSchemaCommits(Connection $connection): bool
    {
        return \in_array($connection->getDriverName(), ['mysql', 'mariadb'], true);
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

        $tableName = Submission::getContentTableName($this->form);
        $plain = self::plainTableName($tableName);

        $foreignKey = 'ff_submission_content_'.substr(hash('sha256', DB::getTablePrefix().$plain), 0, 24);

        Schema::create($plain, static function (Blueprint $table) use ($foreignKey): void {
            $table->integer('id')->primary();
            $table->foreign('id', $foreignKey)
                ->references('id')
                ->on('freeform_submissions')
                ->cascadeOnDelete()
            ;
        });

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

        Schema::rename(self::plainTableName($oldTableName), self::plainTableName($newTableName));

        $this->table->updateTableName($newTableName);
    }

    private function renameFieldColumns(): void
    {
        $table = $this->table;
        $plain = self::plainTableName($table->getTableName());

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

            Schema::table($plain, static function (Blueprint $blueprint) use ($oldColumn, $newColumn): void {
                $blueprint->renameColumn($oldColumn, $newColumn);
            });

            $this->table->renameFieldColumn($fieldId, $newColumn);
        }
    }

    private function deleteUnusedFieldColumns(): void
    {
        $table = $this->table;
        $plain = self::plainTableName($table->getTableName());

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

            Schema::table($plain, static function (Blueprint $blueprint) use ($columnName): void {
                $blueprint->dropColumn($columnName);
            });

            $this->table->removeColumn($columnFieldId);
        }
    }

    private function createNewFieldColumns(): void
    {
        $table = $this->table;
        $plain = self::plainTableName($table->getTableName());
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

            $needsLargeColumn = DB::isMysql() && is_a($field->type, RepeaterField::class, true);
            Schema::table($plain, static function (Blueprint $blueprint) use ($columnName, $needsLargeColumn): void {
                if ($needsLargeColumn) {
                    $blueprint->mediumText($columnName)->nullable();
                } else {
                    $blueprint->text($columnName)->nullable();
                }
            });

            $this->table->addColumn($columnName);
        }
    }

    private function getTableSchema(): void
    {
        $this->table = null;

        $tableName = Submission::getContentTableName($this->form);
        $plain = self::plainTableName($tableName);
        if (Schema::hasTable($plain)) {
            $this->table = new TableInfo($tableName, Schema::getColumnListing($plain));

            return;
        }

        $formId = $this->form->getId();
        $pattern = '/^'.preg_quote(SoftSchema::tablePrefix(), '/').'freeform_submissions_.*_'.$formId.'$/D';
        $matchingTables = array_values(preg_grep($pattern, SoftSchema::tableNames()));
        if (\count($matchingTables) > 1) {
            throw new RuntimeException("Multiple submission tables match Freeform form #{$formId}.");
        }

        if ($matchingTables) {
            $plain = SoftSchema::softName($matchingTables[0]);
            $this->table = new TableInfo('{{%'.$plain.'}}', Schema::getColumnListing($plain));
        }
    }

    private function isNoStorage(FormFieldRecord $record): bool
    {
        return null !== $record->id && \in_array((int) $record->id, $this->noStorageFields, true);
    }

    /**
     * Yii `{{%table}}` / prefixed name → unprefixed Laravel Schema table name.
     */
    private static function plainTableName(string $table): string
    {
        if (str_starts_with($table, '{{%') && str_ends_with($table, '}}')) {
            return substr($table, 3, -2);
        }

        $prefix = (string) DB::getTablePrefix();
        if ('' !== $prefix && str_starts_with($table, $prefix)) {
            return substr($table, \strlen($prefix));
        }

        return $table;
    }
}
