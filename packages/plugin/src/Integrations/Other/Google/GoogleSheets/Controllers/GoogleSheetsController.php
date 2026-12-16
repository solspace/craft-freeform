<?php

namespace Solspace\Freeform\Integrations\Other\Google\GoogleSheets\Controllers;

use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\controllers\api\integrations\BaseBuilderIntegrationController;
use Solspace\Freeform\Integrations\Other\Google\GoogleSheets\BaseGoogleSheetsIntegration;
use Solspace\Freeform\Integrations\Other\Google\GoogleSheets\Utilities\SheetsHelper;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;
use Solspace\Freeform\Library\Integrations\Types\Other\GoogleSheetsIntegrationInterface;
use yii\web\Response;

class GoogleSheetsController extends BaseBuilderIntegrationController
{
    public function __construct(
        $id,
        $module,
        $config,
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
        /** @var BaseGoogleSheetsIntegration $integration */
        $integration = $this->getBuilderIntegration(
            (int) $this->request->get('integrationId'),
            GoogleSheetsIntegrationInterface::class,
        );

        $client = $this->clientProvider->getAuthorizedClient($integration);

        return [$integration, $client, $this->request->get('googleSheetsId')];
    }
}
