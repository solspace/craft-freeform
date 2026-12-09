<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m241126_113656_UpdateTableLayoutProperties extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $rows = DB::table('freeform_forms_fields')
            ->where(['type' => 'Solspace\Freeform\Fields\Implementations\Pro\TableField'])
            ->pluck('metadata', 'id')->all()
        ;

        foreach ($rows as $id => $metadata) {
            $json = json_decode($metadata, true);
            if (empty($json)) {
                continue;
            }

            $tableLayout = $json['tableLayout'] ?? [];
            foreach ($tableLayout as $index => $row) {
                if (\array_key_exists('options', $json)) {
                    continue;
                }

                $type = $row['type'] ?? '';
                $value = $row['value'] ?? '';

                if ('select' === $type) {
                    $tableLayout[$index]['options'] = explode(';', $value);
                    $tableLayout[$index]['value'] = $tableLayout[$index]['options'][0] ?? '';
                } else {
                    $tableLayout[$index]['options'] = [];
                }

                if ('checkbox' === $type) {
                    $tableLayout[$index]['value'] = (bool) $value;
                }

                $tableLayout[$index]['placeholder'] = '';

                if ('checkbox' === $type) {
                    $tableLayout[$index]['checked'] = (bool) $value;
                } else {
                    $tableLayout[$index]['checked'] = false;
                }

                $json['tableLayout'] = $tableLayout;
            }

            $this->update(
                '{{%freeform_forms_fields}}',
                ['metadata' => json_encode($json)],
                ['id' => $id],
            );
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
