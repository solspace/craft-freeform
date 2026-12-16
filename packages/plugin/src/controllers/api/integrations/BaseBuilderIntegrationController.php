<?php

namespace Solspace\Freeform\controllers\api\integrations;

use Solspace\Freeform\controllers\BaseCpApiController;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use yii\web\NotFoundHttpException;

abstract class BaseBuilderIntegrationController extends BaseCpApiController
{
    /**
     * @template T of IntegrationInterface
     *
     * @param class-string<T> $type
     *
     * @return T
     */
    protected function getBuilderIntegration(int $integrationId, string $type): IntegrationInterface
    {
        $formId = (int) $this->request->get('formId');
        if ($formId <= 0) {
            throw new NotFoundHttpException('Form not found');
        }

        PermissionHelper::requireFormManagePermission($formId);
        $form = $this->getFormsService()->getFormById($formId);
        if (!$form) {
            throw new NotFoundHttpException('Form not found');
        }

        // The builder also configures integration instances before enabling them.
        $integration = $this->getIntegrationsService()->getFirstForForm(
            $form,
            $type,
            enabled: null,
            filter: static fn (IntegrationInterface $integration) => $integration->getId() === $integrationId,
        );

        if (!$integration) {
            throw new NotFoundHttpException('Integration not found');
        }

        return $integration;
    }
}
