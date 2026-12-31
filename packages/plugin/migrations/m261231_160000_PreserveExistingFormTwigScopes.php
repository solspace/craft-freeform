<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Records\FormRecord;

class m261231_160000_PreserveExistingFormTwigScopes extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $columns = ['id', 'metadata'];
        $hasV5Approvals = $this->db->columnExists(FormRecord::TABLE, FormTwigScope::METADATA);
        if ($hasV5Approvals) {
            $columns[] = FormTwigScope::METADATA;
        }
        foreach (DB::table(FormRecord::TABLE_STD)->select($columns)->lazyById() as $form) {
            $metadata = JsonHelper::decode($form->metadata);
            if (!$metadata instanceof \stdClass || property_exists($metadata, FormTwigScope::METADATA)) {
                continue;
            }

            // Existing v6 mail delivery already restricts recipient Twig.
            $metadata->{FormTwigScope::METADATA} = $hasV5Approvals
                ? (int) $form->{FormTwigScope::METADATA}
                : FormTwigScope::HtmlBlocks->value | FormTwigScope::FieldAttributes->value | FormTwigScope::IntegrationMappings->value;
            DB::table(FormRecord::TABLE_STD)->where('id', $form->id)->where('metadata', $form->metadata)
                ->update(['metadata' => json_encode($metadata, \JSON_THROW_ON_ERROR)])
            ;
        }

        return true;
    }
}
