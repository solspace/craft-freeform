<?php

namespace Solspace\Freeform\Library\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\migrations\Install;

/**
 * Inspects Freeform database tables, columns, and indexes via Illuminate Schema/DB.
 */
class DatabaseIntegrity
{
    public function getDefinitions(): array
    {
        $definitions = (new Install())->getTableDefinitions();
        $pattern = '/^'.preg_quote(SoftSchema::tablePrefix(), '/').'freeform_submissions_.*_\d+$/D';
        foreach (Schema::getTableListing(null, false) as $name) {
            if (preg_match($pattern, $name)) {
                $definitions[] = ['table' => '{{%'.SoftSchema::softName($name).'}}', 'columns' => ['id'], 'indexes' => [['columns' => ['id'], 'unique' => true, 'primary' => true]]];
            }
        }

        return $definitions;
    }

    /**
     * Schema metadata plus the small forms configuration table; never submission rows.
     */
    public function inspect(): array
    {
        $issues = [];
        foreach ($this->getDefinitions() as $definition) {
            $issues = array_merge($issues, $this->inspectTable($definition));
        }

        if (Schema::hasTable('freeform_forms')) {
            $formTables = [];
            $pattern = '/^'.preg_quote(SoftSchema::tablePrefix(), '/').'freeform_submissions_.*_(\d+)$/D';
            foreach (Schema::getTableListing(null, false) as $name) {
                if (preg_match($pattern, $name, $matches)) {
                    $formTables[(int) $matches[1]] = true;
                }
            }
            foreach (DB::table('freeform_forms')->pluck('id') as $formId) {
                if (!isset($formTables[(int) $formId])) {
                    $issues[] = ['relationship' => 'Form #'.$formId, 'relationshipTemplate' => 'Form #{id}', 'relationshipParams' => ['id' => $formId], 'message' => 'The per-form submission table is missing. Ask your developer to investigate before resaving the form; recreating a table does not recover lost data.'];
                }
            }
        }

        return $issues;
    }

    public function inspectTable(array $definition): array
    {
        $name = SoftSchema::rawName($definition['table']);
        $soft = SoftSchema::softName($definition['table']);
        if (!Schema::hasTable($soft)) {
            return [['relationship' => $name, 'message' => 'A required table is missing. Complete pending Freeform migrations or ask your developer to investigate.']];
        }

        $issues = [];
        $columns = SoftSchema::columnNames($soft);
        $missing = array_diff($definition['columns'], $columns);
        if ($missing) {
            $issues[] = ['relationship' => $name, 'message' => 'Required columns are missing: '.implode(', ', $missing).'.', 'messageTemplate' => 'Required columns are missing: {columns}.', 'messageParams' => ['columns' => implode(', ', $missing)]];
        }

        foreach ($definition['indexes'] as $index) {
            if (array_diff($index['columns'], $columns)) {
                continue;
            }
            if (!$this->hasIndex($definition['table'], $index)) {
                $type = $index['primary'] ? 'primary key' : ($index['unique'] ? 'unique constraint' : 'index');
                $messageTemplate = $index['primary']
                    ? 'An expected primary key is missing. Ask your developer to review the schema.'
                    : ($index['unique'] ? 'An expected unique constraint is missing. Ask your developer to review the schema.' : 'An expected index is missing. Ask your developer to review the schema.');
                $issues[] = ['relationship' => $name.' ('.implode(', ', $index['columns']).')', 'message' => 'An expected '.$type.' is missing. Ask your developer to review the schema.', 'messageTemplate' => $messageTemplate];
            }
        }

        return $issues;
    }

    public function hasIndex(string $table, array $expected): bool
    {
        foreach (SoftSchema::indexes($table) as $actual) {
            if ($expected['primary'] && !$actual['primary']) {
                continue;
            }
            if ($expected['unique']) {
                if ($actual['unique'] && \count($actual['columns']) === \count($expected['columns']) && !array_diff($actual['columns'], $expected['columns'])) {
                    return true;
                }
            } elseif (\array_slice($actual['columns'], 0, \count($expected['columns'])) === $expected['columns']) {
                // A wider index with the same leading columns covers this lookup.
                return true;
            } elseif (
                !$expected['primary']
                && SoftSchema::rawName($table) === SoftSchema::rawName('{{%freeform_notification_log}}')
                && ['type', 'identifier', 'name', 'digestDate'] === $expected['columns']
                && ['type', 'identifier', 'name', 'dateCreated'] === $actual['columns']
            ) {
                // Older fresh installs used dateCreated while upgrade migrations
                // used digestDate. Preserve that shipped index variant as well.
                return true;
            }
        }

        return false;
    }
}
