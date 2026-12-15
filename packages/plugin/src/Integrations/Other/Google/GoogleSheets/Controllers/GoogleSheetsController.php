<?php

namespace Solspace\Freeform\Integrations\Other\Google\GoogleSheets\Controllers;

use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\controllers\BaseCpApiController;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\Other\Google\GoogleSheets\BaseGoogleSheetsIntegration;
use Solspace\Freeform\Integrations\Other\Google\GoogleSheets\Utilities\SheetsHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Library\Integrations\Types\Other\GoogleSheetsIntegrationInterface;
use Solspace\Freeform\Services\FormsService;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class GoogleSheetsController extends BaseCpApiController
{
    public function __construct(
        $id,
        $module,
        $config,
        private FormIntegrationsProvider $integrationProvider,
        private FormsService $formsService,
        private IntegrationClientProvider $clientProvider,
    ) {
        parent::__construct($id, $module, $config);
    }

    public function actionColumnFields(): Response
    {
        [$integration, $client, $googleSheetsId] = $this->getResources();
        if (!$googleSheetsId) {
            return $this->asSerializedJson([]);
        }

        $sheetName = \Craft::$app->getRequest()->get('sheet');
        $columnCount = $integration->getSheetColumnsCount($googleSheetsId, $sheetName, $client);

        $payload = [];
        for ($i = 0; $i < $columnCount; ++$i) {
            $columnLetter = SheetsHelper::getColumnLetter($i);

            $payload[] = [
                'id' => $i,
                'label' => $columnLetter,
                'required' => false,
                'type' => FieldObject::TYPE_STRING,
            ];
        }

        return $this->asSerializedJson($payload);
    }

    public function actionSheets(): Response
    {
        $collection = new OptionCollection();

        [$integration, $client, $googleSheetsId] = $this->getResources();
        if (!$googleSheetsId) {
            return $this->asSerializedJson($collection);
        }

        $sheetNames = $integration->getSheetNames($googleSheetsId, $client);
        foreach ($sheetNames as $name) {
            $collection->add($name, $name);
        }

        return $this->asSerializedJson($collection);
    }

    private function getResources(): array
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $request = \Craft::$app->getRequest();
        $googleSheetsId = $request->get('googleSheetsId');

        $formId = (int) $request->get('formId');
        PermissionHelper::requireFormManagePermission($formId);
        $integrationId = $request->get('integrationId');

        $form = $this->formsService->getFormById($formId);
        if (!$form) {
            throw new NotFoundHttpException('Form not found');
        }

        /** @var BaseGoogleSheetsIntegration $integration */
        $integration = $this->integrationProvider->getFirstForForm(
            $form,
            GoogleSheetsIntegrationInterface::class,
            filter: static fn (IntegrationInterface $integration) => $integration->getId() === (int) $integrationId,
        );

        if (!$integration) {
            throw new NotFoundHttpException('Integration not found');
        }

        $client = $this->clientProvider->getAuthorizedClient($integration);

        return [$integration, $client, $googleSheetsId];
    }
}
