<?php

namespace Solspace\Freeform\controllers\api\integrations;

use Solspace\Freeform\controllers\BaseCpApiController;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Integrations\Types\CRM\CRMIntegrationInterface;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class CrmController extends BaseCpApiController
{
    public function actionFields(string $category): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $id = $this->request->get('id');
        if (!$id) {
            throw new NotFoundHttpException('Integration not found');
        }

        $integration = Freeform::getInstance()->integrations->getIntegrationObjectById($id);
        if (!$integration instanceof CRMIntegrationInterface) {
            throw new NotFoundHttpException('Integration not found');
        }

        $refresh = $this->request->get('refresh', false);
        $fields = $this->getCrmService()->getFields($integration, $category, $refresh);

        $payload = [];
        foreach ($fields as $field) {
            $payload[] = [
                'id' => $field->getHandle(),
                'label' => $field->getLabel(),
                'required' => $field->isRequired(),
                'type' => $field->getType(),
                'options' => $field->getOptions(),
            ];
        }

        $serialized = $this->getSerializer()->serialize($payload, 'json');

        $this->response->format = Response::FORMAT_JSON;
        $this->response->content = $serialized;

        return $this->response;
    }
}
