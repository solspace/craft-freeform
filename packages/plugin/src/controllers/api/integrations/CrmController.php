<?php

namespace Solspace\Freeform\controllers\api\integrations;

use Solspace\Freeform\Library\Integrations\Types\CRM\CRMIntegrationInterface;
use yii\web\Response;

class CrmController extends BaseBuilderIntegrationController
{
    public function actionFields(string $category): Response
    {
        $integration = $this->getBuilderIntegration((int) $this->request->get('id'), CRMIntegrationInterface::class);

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
