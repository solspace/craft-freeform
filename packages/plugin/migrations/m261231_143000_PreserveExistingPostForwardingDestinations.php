<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingUrlPolicy;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\IntegrationRecord;

class m261231_143000_PreserveExistingPostForwardingDestinations extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $scope = FormRecord::ADVANCED_POST_FORWARDING;
        $approval = FormRecord::POST_FORWARDING_APPROVAL_HASH;
        $hadApprovals = $this->db->columnExists(FormRecord::TABLE, $scope);
        if (!$hadApprovals) {
            $this->addColumn(FormRecord::TABLE, $scope, $this->integer());
        }
        if (!$this->db->columnExists(FormRecord::TABLE, $approval)) {
            $this->addColumn(FormRecord::TABLE, $approval, $this->string(64));
        }

        $integrations = DB::table(SoftSchema::softName(IntegrationRecord::TABLE))->where('class', PostForwarding::class)->lazyById();
        foreach ($integrations as $integration) {
            $default = (array) JsonHelper::decode($integration->metadata, true);
            $forms = DB::table(FormRecord::TABLE_STD.' as forms')
                ->leftJoin(SoftSchema::softName(FormIntegrationRecord::TABLE).' as assignment', static fn ($join) => $join
                    ->on('forms.id', '=', 'assignment.formId')->where('assignment.integrationId', $integration->id))
                ->whereNull('forms.'.$approval)
                ->select(['forms.id', 'assignment.metadata'])
            ;
            if ($this->db->columnExists(FormRecord::TABLE, 'dateTrashed')) {
                $forms->whereNull('forms.dateTrashed');
            }
            if ($hadApprovals) {
                $forms->where('forms.'.$scope, $integration->id);
            } elseif (!$integration->enabled || empty($default['enabledByDefault'])) {
                $forms->whereNotNull('assignment.id');
            }

            foreach ($forms->lazyById(column: 'forms.id', alias: 'id') as $form) {
                $source = PostForwardingUrlPolicy::effectiveUrl($default, $form->metadata);
                $hash = PostForwardingUrlPolicy::approvalHash((int) $form->id, (int) $integration->id, $source);
                if ($hash) {
                    DB::table(FormRecord::TABLE_STD)->where('id', $form->id)->whereNull($approval)->update([$scope => $integration->id, $approval => $hash]);
                }
            }
        }

        return true;
    }
}
