<?php

namespace Solspace\Freeform\Library\Migrations;

use CraftCms\Cms\Database\Migration;

/**
 * Native Craft CMS 6 schema migration base class.
 */
abstract class Craft6SchemaMigration extends Migration
{
    use HasSchemaHelpers;

    public function up(bool $throwExceptions = false): bool
    {
        unset($throwExceptions);

        // MySQL implicitly commits DDL. Laravel's migrator already applies a
        // transaction when the database supports transactional schema changes.
        if (false === $this->safeUp()) {
            throw new \RuntimeException('Freeform schema migration did not complete.');
        }

        $this->afterUp();

        return true;
    }

    public function down(bool $throwExceptions = false): bool
    {
        unset($throwExceptions);

        if (false === $this->safeDown()) {
            return false;
        }

        $this->afterDown();

        return true;
    }
}
