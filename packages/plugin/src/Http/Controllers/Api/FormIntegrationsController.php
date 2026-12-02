<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationDTOProvider;
use Solspace\Freeform\Http\Controllers\Concerns\RequiresFormAccess;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Native Craft 6 CP endpoint — integrations attached to a form.
 *
 * `GET freeform/api/native/forms/{formId}/integrations` mirrors Yii
 * {@see IntegrationsController::actionGet()}
 * (all integrations incl. disabled, DTO-converted, default serializer context).
 * The Yii `integrations/<id>` get-one route points at an action that does not exist.
 */
final class FormIntegrationsController
{
    use RequiresFormAccess;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FormsService $forms,
        private readonly FormIntegrationsProvider $formIntegrationsProvider,
        private readonly IntegrationDTOProvider $integrationDTOProvider,
    ) {}

    public function __invoke(int $formId): Response
    {
        $this->requireFormAccess($formId);

        $form = $this->forms->getFormById($formId);

        $integrations = $this->formIntegrationsProvider->getForForm($form, enabled: null);
        $dtos = $this->integrationDTOProvider->convert($integrations);

        // Legacy serialized without `preserve_empty_objects`.
        return $this->serializedJson($dtos, null, []);
    }
}
