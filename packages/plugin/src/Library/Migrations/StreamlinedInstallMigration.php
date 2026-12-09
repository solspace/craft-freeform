<?php

namespace Solspace\Freeform\Library\Migrations;

use CraftCms\Cms\Database\Migration;
use Illuminate\Support\Facades\Log;

abstract class StreamlinedInstallMigration extends Migration
{
    use HasSchemaHelpers;

    public function up(): bool
    {
        if (false === $this->safeUp()) {
            throw new \RuntimeException('Freeform install migration did not complete.');
        }

        return true;
    }

    public function down(): bool
    {
        return $this->safeDown();
    }

    final public function safeUp(): bool
    {
        if (!$this->beforeInstall()) {
            return false;
        }

        foreach ($this->defineTableData() as $table) {
            if ($this->db->tableExists($table->getDatabaseName())) {
                continue;
            }

            $table->addField('dateCreated', $this->dateTime()->notNull());
            $table->addField('dateUpdated', $this->dateTime()->notNull());
            $table->addField('uid', $this->uid());

            $this->createTable($table->getDatabaseName(), $table->getFieldArray(), $table->getOptions());

            foreach ($table->getIndexes() as $index) {
                $this->createIndex(
                    $table->getName().'_'.$index->getName(),
                    $table->getDatabaseName(),
                    $index->getColumns(),
                    $index->isUnique()
                );
            }
        }

        foreach ($this->defineTableData() as $table) {
            foreach ($table->getForeignKeys() as $foreignKey) {
                try {
                    $this->addForeignKey(
                        $foreignKey->getName(),
                        $table->getDatabaseName(),
                        $foreignKey->getColumn(),
                        $foreignKey->getDatabaseReferenceTableName(),
                        $foreignKey->getReferenceColumn(),
                        $foreignKey->getOnDelete(),
                        $foreignKey->getOnUpdate()
                    );
                } catch (\Throwable $e) {
                    Log::warning("Failed to add FK {$foreignKey->getName()}: ".$e->getMessage(), ['category' => __METHOD__]);
                }
            }
        }

        return $this->afterInstall();
    }

    final public function safeDown(): bool
    {
        // PostgreSQL: recover from failed transaction before proceeding
        if (
            'pgsql' === $this->db->getDriverName()
            && null !== $this->db->getTransaction()
        ) {
            try {
                if (method_exists($this->db, 'rollBackIfActive')) {
                    $this->db->rollBackIfActive();
                }
                Log::warning('Rolled back aborted PostgreSQL transaction before uninstall.', ['category' => __METHOD__]);
            } catch (\Throwable $e) {
                Log::warning('Could not roll back aborted PostgreSQL transaction: '.$e->getMessage(), ['category' => __METHOD__]);
            }
        }

        if (!$this->beforeUninstall()) {
            return false;
        }

        if ($this instanceof KeepTablesAfterUninstallInterface) {
            return true;
        }

        $tables = $this->defineTableData();

        // Drop foreign keys
        foreach ($tables as $table) {
            $tableName = $table->getDatabaseName();

            if (!$this->db->tableExists($tableName)) {
                continue;
            }

            foreach ($table->getForeignKeys() as $foreignKey) {
                try {
                    $this->dropForeignKey($foreignKey->getName(), $tableName);
                } catch (\Throwable $e) {
                    Log::warning("Failed to drop FK {$foreignKey->getName()} on {$tableName}: ".$e->getMessage(), ['category' => __METHOD__]);
                }
            }
        }

        // Drop tables
        $tables = array_reverse($tables);
        foreach ($tables as $table) {
            $tableName = $table->getDatabaseName();

            if (!$this->db->tableExists($tableName)) {
                continue;
            }

            try {
                $this->dropTable($tableName);
            } catch (\Throwable $e) {
                Log::warning("Failed to drop table {$tableName}: ".$e->getMessage(), ['category' => __METHOD__]);
            }
        }

        return $this->afterUninstall();
    }

    /**
     * @return Table[]
     */
    abstract protected function defineTableData(): array;

    protected function beforeInstall(): bool
    {
        return true;
    }

    protected function afterInstall(): bool
    {
        return true;
    }

    protected function beforeUninstall(): bool
    {
        return true;
    }

    protected function afterUninstall(): bool
    {
        return true;
    }
}
