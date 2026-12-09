<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m240814_120443_RefactorGridAndFlexboxFormattingTemplatePaths extends Craft6SchemaMigration
{
    private const REPLACE_PATTERN = [
        'grid.twig' => 'grid/index.twig',
        'flexbox.twig' => 'flexbox/index.twig',
    ];

    public function safeUp(): bool
    {
        $results = DB::table('freeform_forms')
            ->pluck('metadata', 'id')->all()
        ;

        foreach ($results as $formId => $metadata) {
            foreach (self::REPLACE_PATTERN as $old => $new) {
                $match = '"formattingTemplate":"'.$old.'"';
                $replacement = '"formattingTemplate":"'.$new.'"';
                if (!str_contains($metadata, $match)) {
                    continue;
                }

                $metadata = str_replace($match, $replacement, $metadata);

                $this
                    ->db
                    ->createCommand()
                    ->update(
                        '{{%freeform_forms}}',
                        ['metadata' => $metadata],
                        ['id' => $formId]
                    )
                    ->execute()
                ;
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        $results = DB::table('freeform_forms')
            ->pluck('metadata', 'id')->all()
        ;

        foreach ($results as $formId => $metadata) {
            foreach (self::REPLACE_PATTERN as $old => $new) {
                $match = '"formattingTemplate":"'.$new.'"';
                $replacement = '"formattingTemplate":"'.$old.'"';
                if (!str_contains($metadata, $match)) {
                    continue;
                }

                $metadata = str_replace($match, $replacement, $metadata);

                $this
                    ->db
                    ->createCommand()
                    ->update(
                        '{{%freeform_forms}}',
                        ['metadata' => $metadata],
                        ['id' => $formId]
                    )
                    ->execute()
                ;
            }
        }

        return true;
    }
}
