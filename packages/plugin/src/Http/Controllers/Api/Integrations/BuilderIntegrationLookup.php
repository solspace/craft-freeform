<?php

namespace Solspace\Freeform\Http\Controllers\Api\Integrations;

use Illuminate\Http\Request;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class BuilderIntegrationLookup
{
    public function __construct(
        private readonly FormsService $forms,
        private readonly FormIntegrationsProvider $integrations,
    ) {}

    /**
     * @template T of IntegrationInterface
     *
     * @param class-string<T> $type
     *
     * @return T
     */
    public function find(Request $request, string $type, string $idParameter = 'id'): IntegrationInterface
    {
        $formId = CrmIntegrationsController::parseId($request->query('formId'));
        $integrationId = CrmIntegrationsController::parseId($request->query($idParameter));
        if (!$formId || !$integrationId) {
            throw new NotFoundHttpException('Form or integration not found.');
        }

        PermissionHelper::requireFormManagePermission($formId);
        $form = $this->forms->getFormById($formId);
        if (!$form) {
            throw new NotFoundHttpException('Form not found.');
        }

        $integration = $this->integrations->getFirstForForm(
            $form,
            $type,
            enabled: null,
            filter: static fn (IntegrationInterface $candidate) => $candidate->getId() === $integrationId,
        );
        if (!$integration) {
            throw new NotFoundHttpException('Integration not found.');
        }

        return $integration;
    }
}
