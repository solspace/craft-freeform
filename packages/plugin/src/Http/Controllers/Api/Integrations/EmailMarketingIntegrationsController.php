<?php

namespace Solspace\Freeform\Http\Controllers\Api\Integrations;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Integrations\Types\EmailMarketing\EmailMarketingIntegrationInterface;
use Solspace\Freeform\Services\Integrations\EmailMarketingService;

/**
 * Native Craft 6 CP endpoints — email marketing lists + list fields.
 * Legacy Yii: `GET freeform/api/integrations/email-marketing/lists?id=…&refresh=…` and
 * `GET freeform/api/integrations/email-marketing/fields/{category}?id=…&mailingListId=…&refresh=…`.
 *
 * Same lookup / payload as Yii `api/integrations/EmailMarketingController`; no permission gate beyond CP
 * access (parity). Unknown integration → 404; unknown / missing mailing list → `[]`.
 *
 * Dependencies: `EmailMarketingService` (ActiveRecord list/field cache + authorized Guzzle clients).
 */
final class EmailMarketingIntegrationsController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly BuilderIntegrationLookup $integrations,
        private readonly EmailMarketingService $emailMarketing,
    ) {}

    public function lists(Request $request): Response
    {
        $integration = $this->integrations->find($request, EmailMarketingIntegrationInterface::class);

        $lists = $this->emailMarketing->getLists($integration, CrmIntegrationsController::parseRefresh($request->query('refresh')));

        $options = new OptionCollection();
        foreach ($lists as $list) {
            $options->add($list->getId(), $list->getName());
        }

        return $this->serializedJson($options);
    }

    public function fields(Request $request, string $category): Response
    {
        $integration = $this->integrations->find($request, EmailMarketingIntegrationInterface::class);

        $list = $this->emailMarketing->getListObjectById(CrmIntegrationsController::parseId($request->query('mailingListId')), $integration->getId());
        if (!$list) {
            return $this->serializedJson([]);
        }

        $fields = $this->emailMarketing->getFields(
            $list,
            $integration,
            $category,
            CrmIntegrationsController::parseRefresh($request->query('refresh')),
        );

        return $this->serializedJson(CrmIntegrationsController::fieldsPayload($fields), context: []);
    }
}
