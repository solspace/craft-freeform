<?php

namespace Solspace\Freeform\Library\Activity;

use Solspace\Freeform\Library\Migrations\Table;

class ActivityTable
{
    public const TABLE = '{{%freeform_activity}}';

    /**
     * Duck-typed migration column builders.
     *
     * @param object{primaryKey(): mixed, string(int): mixed, int(): mixed, text(): mixed, dateTime(): mixed} $migration
     */
    public static function definition(object $migration): Table
    {
        return (new Table('freeform_activity'))
            ->addField('id', $migration->primaryKey())
            ->addField('event', $migration->string(32)->notNull())
            ->addField('category', $migration->string(20)->notNull())
            ->addField('level', $migration->string(10)->notNull())
            ->addField('formId', $migration->integer())
            ->addField('submissionId', $migration->integer())
            ->addField('metadata', $migration->text())
            ->addField('resolvedAt', $migration->dateTime())
            ->addIndex(['dateCreated', 'id'])
            ->addIndex(['category', 'id'])
            ->addIndex(['level', 'id'])
            ->addIndex(['resolvedAt', 'level', 'dateCreated'])
            ->addIndex(['event', 'id'])
            ->addIndex(['formId', 'id'])
            ->addIndex(['submissionId', 'id'])
        ;
    }
}
