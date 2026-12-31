<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldTwig;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentTwigFieldInterface;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\FileUploads\UploadLocationTwig;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Records\Form\FormFieldRecord;

class m261231_170000_PreserveExistingFieldTwigApprovals extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $table = SoftSchema::softName(FormFieldRecord::TABLE);
        $settings = [UploadLocationTwig::SETTING, PaymentFieldTwig::SETTING];
        $v5Columns = array_values(array_filter($settings, fn (string $setting): bool => $this->db->columnExists(FormFieldRecord::TABLE, $setting)));

        foreach (DB::table($table)->select(['id', 'type', 'metadata', ...$v5Columns])->lazyById() as $record) {
            $setting = match (true) {
                is_a($record->type, PaymentTwigFieldInterface::class, true) => PaymentFieldTwig::SETTING,
                is_a($record->type, FileUploadField::class, true), is_a($record->type, TableField::class, true) => UploadLocationTwig::SETTING,
                default => null,
            };
            if (!$setting) {
                continue;
            }
            $metadata = JsonHelper::decode($record->metadata);
            if (!$metadata instanceof \stdClass || property_exists($metadata, $setting)) {
                continue;
            }
            $metadata->{$setting} = \in_array($setting, $v5Columns, true) ? (bool) $record->{$setting} : true;
            DB::table($table)->where('id', $record->id)->where('metadata', $record->metadata)
                ->update(['metadata' => json_encode($metadata, \JSON_THROW_ON_ERROR)])
            ;
        }

        return true;
    }
}
