<?php

namespace Solspace\Freeform\Library\Submissions;

use CraftCms\Cms\Database\Migration;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\ForeignKey;
use Solspace\Freeform\Library\Migrations\Table;

class SubmissionReplyTable
{
    public static function definition(Migration $migration): Table
    {
        $foreignKeyName = 'fk_ff_submission_replies_'.substr(hash('sha256', SoftSchema::tablePrefix()), 0, 16);

        return (new Table('freeform_submission_replies'))
            ->addField('id', $migration->primaryKey())
            ->addField('submissionId', $migration->integer()->notNull())
            ->addField('authorName', $migration->string()->notNull())
            ->addField('recipient', $migration->string()->notNull())
            ->addField('cc', $migration->text())
            ->addField('bcc', $migration->text())
            ->addField('subject', $migration->string()->notNull())
            ->addField('body', $migration->text()->notNull())
            ->addField('status', $migration->string(20)->notNull())
            ->addField('sentByName', $migration->string())
            ->addField('sentByUserId', $migration->integer())
            ->addField('sentAt', $migration->dateTime())
            ->addField('requestKey', $migration->string(32)->notNull())
            ->addField('attempt', $migration->integer()->notNull()->defaultValue(1))
            ->addIndex(['submissionId', 'requestKey'], true)
            ->addIndex(['submissionId', 'status', 'sentAt', 'id'], name: 'last_sent_idx')
            ->addIndex(['status', 'sentAt', 'id'])
            ->addForeignKey('submissionId', 'freeform_submissions', 'id', ForeignKey::CASCADE, name: $foreignKeyName)
        ;
    }
}
