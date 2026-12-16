<?php

namespace Solspace\Freeform\controllers\api\integrations;

use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Library\Integrations\Types\EmailMarketing\EmailMarketingIntegrationInterface;
use Solspace\Freeform\Services\Integrations\EmailMarketingService;
use yii\web\Response;

class EmailMarketingController extends BaseBuilderIntegrationController
{
    public function __construct(
        $id,
        $module,
        $config,
        private EmailMarketingService $emailMarketingService,
    ) {
        parent::__construct($id, $module, $config);
    }

    public function actionLists(): Response
    {
        $integration = $this->getBuilderIntegration((int) $this->request->get('id'), EmailMarketingIntegrationInterface::class);
        $refresh = $this->request->get('refresh', false);

        $lists = $this->emailMarketingService->getLists($integration, $refresh);

        $options = new OptionCollection();
        foreach ($lists as $list) {
            $options->add($list->getId(), $list->getName());
        }

        return $this->asSerializedJson($options);
    }

    public function actionFields(string $category): Response
    {
        $integration = $this->getBuilderIntegration((int) $this->request->get('id'), EmailMarketingIntegrationInterface::class);
        $refresh = $this->request->get('refresh', false);

        $listId = $this->request->get('mailingListId');
        $list = $this->emailMarketingService->getListObjectById((int) $listId, $integration->getId());
        if (!$list) {
            return $this->asSerializedJson([]);
        }

        $fields = $this->emailMarketingService->getFields($list, $integration, $category, $refresh);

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
