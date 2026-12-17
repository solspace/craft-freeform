<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use Illuminate\Http\Response;
use Solspace\Freeform\Events\Integrations\AuthorizeIntegrationEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\SoftPopUpResponses;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 controller for Yii `controllers/integrations/IntegrationsController::actionAuthorize`.
 *
 * CP URL: `GET freeform/integrations/{id}/authorize` (OAuth popup start).
 * Auth: Craft CP middleware (`auth` + `can:accessCp`) — same as Yii `requireLogin`.
 */
final class IntegrationsAuthorizeController
{
    use SoftPopUpResponses;

    public function __construct(
        private readonly IntegrationsService $integrations,
    ) {}

    public function authorize(int $id): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE);

        $model = $this->integrations->getById($id);
        if (!$model) {
            throw new NotFoundHttpException('Integration not found');
        }

        try {
            $integration = $model->getIntegrationObject();
            $event = app(FreeformDispatcher::class)->dispatch(new AuthorizeIntegrationEvent($model, $integration));
            if ($event->hasErrors()) {
                return $this->renderPopUpError($event->getErrors());
            }

            $this->integrations->setConnectionEstablished($integration);
        } catch (\Throwable $e) {
            Freeform::getInstance()->logger->getLogger('oauth', 'integrations')->error(
                'Integration authorization could not start',
                ['integrationId' => $id, 'exceptionClass' => $e::class]
            );

            return $this->renderPopUpError(
                $e instanceof IntegrationException
                    ? $e->getMessage()
                    : Freeform::t('Authorization could not be completed. Check the integration settings and the Freeform integration log, then try again.')
            );
        }

        return $this->closePopUpWindowResponse();
    }
}
