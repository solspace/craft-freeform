<?php

namespace Solspace\Freeform\Http\Controllers\Integrations;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Integrations\Other\Supabase\Supabase;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Integrations\CrmService;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Craft 6 controller for Yii {@see \Solspace\Freeform\Integrations\Other\Supabase\Controllers\SupabaseController}.
 *
 * CP: `GET freeform/api/supabase/tables` and `GET freeform/api/supabase/fields`.
 */
final class SupabaseController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly IntegrationClientProvider $clientProvider,
        private readonly FormsService $forms,
        private readonly IntegrationsService $integrations,
        private readonly CrmService $crm,
    ) {}

    public function tables(Request $request): Response
    {
        $integration = $this->getIntegration($request);
        $client = $this->clientProvider->getAuthorizedClient($integration);
        $options = new OptionCollection();
        foreach ($integration->fetchTables($client) as $table) {
            $options->add($table, $table);
        }

        return $this->serializedJson($options);
    }

    public function fields(Request $request): Response
    {
        $integration = $this->getIntegration($request);
        $table = $request->query('table');
        if (!\is_string($table) || '' === $table) {
            return $this->serializedJson([]);
        }

        $fields = $this->crm->getFields(
            $integration,
            $integration->getFieldCategory($table),
            filter_var($request->query('refresh', false), \FILTER_VALIDATE_BOOLEAN),
        );

        $payload = [];
        foreach ($fields as $field) {
            $payload[] = [
                'id' => $field->getHandle(),
                'label' => $field->getLabel(),
                'type' => $field->getType(),
                'required' => $field->isRequired(),
                'options' => $field->getOptions(),
            ];
        }

        return $this->serializedJson($payload);
    }

    private function getIntegration(Request $request): Supabase
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);
        $formId = filter_var($request->query('formId'), \FILTER_VALIDATE_INT);
        if ($formId && $formId > 0) {
            if (!PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE)
                && !PermissionHelper::checkPermission(PermissionHelper::prepareNestedPermission(Freeform::PERMISSION_FORMS_MANAGE, $formId))
            ) {
                throw new AccessDeniedHttpException('User is not permitted to manage this form.');
            }
            if (!$this->forms->getFormById($formId)) {
                throw new NotFoundHttpException('Form not found.');
            }
        } else {
            // New forms do not yet have a persisted numeric ID.
            PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_CREATE);
        }

        $id = filter_var($request->query('integrationId'), \FILTER_VALIDATE_INT);
        $integration = $id && $id > 0
            ? $this->integrations->getIntegrationObjectById($id)
            : null;
        if (!$integration instanceof Supabase) {
            throw new NotFoundHttpException('Supabase integration not found.');
        }

        return $integration;
    }
}
