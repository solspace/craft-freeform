<?php

namespace Solspace\Freeform\Http\Controllers\Integrations;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Integrations\Other\Google\GoogleSheets\BaseGoogleSheetsIntegration;
use Solspace\Freeform\Integrations\Other\Google\GoogleSheets\Utilities\SheetsHelper;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Library\Integrations\Types\Other\GoogleSheetsIntegrationInterface;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Craft 6 controller for Yii {@see \Solspace\Freeform\Integrations\Other\Google\GoogleSheets\Controllers\GoogleSheetsController}.
 *
 * CP: `GET freeform/api/google-sheets/sheets` and `GET freeform/api/google-sheets/column-fields`.
 */
final class GoogleSheetsController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FormIntegrationsProvider $integrationProvider,
        private readonly FormsService $formsService,
        private readonly IntegrationClientProvider $clientProvider,
    ) {}

    public function sheets(Request $request): Response
    {
        $collection = new OptionCollection();

        [$integration, $client, $googleSheetsId] = $this->getResources($request);
        if (!$googleSheetsId) {
            return $this->serializedJson($collection);
        }

        $sheetNames = $integration->getSheetNames($googleSheetsId, $client);
        foreach ($sheetNames as $name) {
            $collection->add($name, $name);
        }

        return $this->serializedJson($collection);
    }

    public function columnFields(Request $request): Response
    {
        [$integration, $client, $googleSheetsId] = $this->getResources($request);
        if (!$googleSheetsId) {
            return $this->serializedJson([]);
        }

        $sheetName = $request->query('sheet');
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

        return $this->serializedJson($payload);
    }

    /**
     * @return array{0: BaseGoogleSheetsIntegration, 1: mixed, 2: mixed}
     */
    private function getResources(Request $request): array
    {
        $googleSheetsId = $request->query('googleSheetsId');
        $formId = $request->query('formId');
        $integrationId = $request->query('integrationId');

        $form = $this->formsService->getFormById($formId);

        /** @var null|BaseGoogleSheetsIntegration $integration */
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
