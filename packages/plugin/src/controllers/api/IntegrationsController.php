<?php

namespace Solspace\Freeform\controllers\api;

use GuzzleHttp\Client;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Fields\ImplementationProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Bundles\Persistence\FormTwigEditing;
use Solspace\Freeform\controllers\BaseCpApiController;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\AiModelCatalog;
use Solspace\Freeform\Integrations\AI\AiModelNotices;
use Solspace\Freeform\Integrations\AI\SolspaceAI\BaseSolspaceAIIntegration;
use Solspace\Freeform\Integrations\CRM\SugarCRM\SugarCRM;
use Solspace\Freeform\Integrations\Single\FormMonitor\FormMonitor;
use Solspace\Freeform\Integrations\Webhooks\Slack\Slack;
use Solspace\Freeform\Library\Exceptions\Api\ApiException;
use Solspace\Freeform\Library\Exceptions\Api\FlatErrorCollection;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Integrations\APIIntegration;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2ConnectorInterface;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Models\IntegrationModel;
use Solspace\Freeform\Services\Integrations\ConnectionCheckRunner;
use Solspace\Freeform\Services\Integrations\ConnectionCheckStatus;
use Solspace\Freeform\Services\Integrations\IntegrationFormImpact;
use Solspace\Freeform\Services\Integrations\IntegrationStatusService;
use Solspace\Freeform\Services\Integrations\ProviderUpdatesFeed;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class IntegrationsController extends BaseCpApiController
{
    private const NAVIGATION_ORDER = [
        'single' => 0,
        Type::GROUP_TRACKING_MONITORING => 0,
        'spam-blocking' => 10,
        'captchas' => 20,
        'email-marketing' => 30,
        'crm' => 40,
        'elements' => 50,
        'payment-gateways' => 60,
        'webhooks' => 70,
        'ai' => 80,
        'other' => 90,
    ];

    public function __construct(
        $id,
        $module,
        $config,
        private ConnectionCheckRunner $connectionCheckRunner,
        private IntegrationTypeProvider $typeProvider,
        private PropertyProvider $propertyProvider,
        private ImplementationProvider $implementationProvider,
        private AiModelCatalog $aiModelCatalog,
    ) {
        parent::__construct($id, $module, $config);
    }

    public function actionProperties(?string $id = null, ?string $type = null, ?string $integration = null): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        if ($id) {
            $model = $this->getIntegrationsService()->getIntegrationObjectById($id);

            $properties = $this->propertyProvider->getEditableProperties($model);
            $properties->removeFlagged(
                IntegrationInterface::FLAG_INSTANCE_ONLY,
                IntegrationInterface::FLAG_INTERNAL,
            );
            if (!PermissionHelper::checkPermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE)) {
                $properties->removeFlagged(IntegrationInterface::FLAG_ENCRYPTED);
            }

            if ($model instanceof Slack && !AdvancedTwig::canChange($this->request)) {
                $properties->removeFlagged(Flag::ADMIN_SENSITIVE);
            }
            foreach ($properties as $property) {
                $property->value = BasicTwig::editorValues($property->value);
            }

            return $this->asSerializedJson([
                'id' => $model->getId(),
                'uid' => $model->getUid(),
                'name' => $model->getName(),
                'handle' => $model->getHandle(),
                'enabled' => $model->isEnabled(),
                'type' => $model->getTypeDefinition(),
                'implements' => $this->implementationProvider->getImplementations($model::class),
                'properties' => $properties,
                'authorizationMode' => match (true) {
                    $model instanceof OAuth2ConnectorInterface => 'oauth',
                    $model instanceof BaseSolspaceAIIntegration, $model instanceof SugarCRM, $model instanceof FormMonitor => 'provider',
                    $model instanceof APIIntegration => 'credentials',
                    default => null,
                },
            ]);
        }

        $allTypes = $this->typeProvider->getAllTypeDefinitions();

        /** @var Type $typeDefinition */
        $typeDefinition = null;
        foreach ($allTypes as $definition) {
            if ($definition->shortName === $integration && $definition->type === $type) {
                $typeDefinition = $definition;

                break;
            }
        }

        if (!$typeDefinition) {
            throw new NotFoundHttpException('Integration type not found');
        }

        $properties = $this->propertyProvider->getEditableProperties($typeDefinition->class);
        $properties->removeFlagged(
            IntegrationInterface::FLAG_INSTANCE_ONLY,
            IntegrationInterface::FLAG_INTERNAL,
        );

        return $this->asSerializedJson([
            'id' => null,
            'name' => $typeDefinition->name,
            'handle' => StringHelper::toHandle($typeDefinition->name),
            'enabled' => true,
            'type' => $typeDefinition,
            'implements' => $this->implementationProvider->getImplementations($typeDefinition->class),
            'properties' => $properties,
        ]);
    }

    public function actionNavigation(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $types = $this->typeProvider->getAllTypeDefinitions(false);
        $integrations = $this->getIntegrationsService()->getAllIntegrations();

        $connectionStatuses = ConnectionCheckStatus::fromCraft()->getStatuses($integrations);
        $canManage = PermissionHelper::checkPermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE);
        $sections = [];

        foreach ($types as $type) {
            if (!$type->class::isInstallable()) {
                continue;
            }

            $group = $type->navigationGroup ?? $type->type;
            if (!\array_key_exists($group, $sections)) {
                $sections[$group] = [];
            }

            $data = [
                'type' => $type,
                'instances' => array_values(
                    array_map(
                        static function ($integration) use ($connectionStatuses, $canManage): array {
                            $connection = $connectionStatuses[$integration->id] ?? null;

                            return [
                                'id' => $integration->id,
                                'uid' => $integration->uid,
                                'name' => $integration->name,
                                'handle' => $integration->handle,
                                'connectionCheckStatus' => $connection['status'] ?? null,
                                'connectionEstablished' => $integration->connectionEstablished,
                                'hasConnectionError' => 'error' === ($connection['status'] ?? null),
                                'connectionErrorSummary' => $canManage ? ($connection['summary'] ?? null) : null,
                                'connectionErrorSince' => $connection['failedSince'] ?? null,
                            ];
                        },
                        array_filter(
                            $integrations,
                            static fn ($integration) => $integration->class === $type->class
                        ),
                    )
                ),
            ];

            $sections[$group][] = $data;
        }

        $categorized = [];
        foreach ($sections as $type => $items) {
            $categorized[] = [
                'title' => $this->typeProvider->getTypeTitle($type),
                'handle' => $type,
                'entries' => $items,
            ];
        }

        usort($categorized, static function ($a, $b) {
            $aOrder = self::NAVIGATION_ORDER[$a['handle']] ?? 100;
            $bOrder = self::NAVIGATION_ORDER[$b['handle']] ?? 100;

            return $aOrder <=> $bOrder;
        });

        return $this->asSerializedJson($categorized);
    }

    public function actionStatusCheck(int $id): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $integration = $this->getIntegrationsService()->getById($id);
        if (!$integration) {
            throw new NotFoundHttpException('Integration not found');
        }

        $integrationObject = $integration->getIntegrationObject();
        if (!$integrationObject instanceof APIIntegration) {
            throw new NotFoundHttpException('Integration not found');
        }

        $response = $this->connectionCheckRunner->run($integration, $integrationObject);
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE)) {
            unset($response['connectionErrorSummary'], $response['authorizationRequired']);
        }

        return $this->asJson($response);
    }

    public function actionIntegrationStatus(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');

        return $this->asSerializedJson([
            'registry' => AiModelNotices::registry(),
            'saved' => (new IntegrationStatusService())->getNotices(),
        ]);
    }

    public function actionProviderUpdates(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');
        $enabled = Freeform::getInstance()->settings->isDisplayFeed();
        $updates = null;
        if ($enabled) {
            $updates = (new ProviderUpdatesFeed(
                \Craft::$app->getCache(),
                \Craft::$app->getMutex(),
                new Client(),
            ))->getUpdates();
        }

        return $this->asJson([
            'archive' => ProviderUpdatesFeed::ARCHIVE_URL,
            'enabled' => $enabled,
            'updates' => $updates,
        ]);
    }

    public function actionAffectedForms(): Response
    {
        $this->requirePostRequest();
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $impact = new IntegrationFormImpact($this->typeProvider);
        $positiveIds = static fn ($id) => \is_int($id) && $id > 0;
        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');

        if (true === $this->request->getBodyParam('list')) {
            $ids = array_filter((array) $this->request->getBodyParam('integrationIds', []), $positiveIds);

            return $this->asJson(['forms' => $impact->listAffectedForms($ids)]);
        }

        $groups = [];
        foreach (['configured', 'attention', 'upcoming'] as $group) {
            $ids = (array) $this->request->getBodyParam($group, []);
            $groups[$group] = array_filter($ids, $positiveIds);
        }

        return $this->asJson($impact->countByGroup($groups));
    }

    public function actionModels(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE);

        $provider = $this->request->post('provider');
        $apiKey = $this->request->post('apiKey');
        if (!\in_array($provider, AiModelCatalog::PROVIDERS, true) || !\is_string($apiKey)) {
            throw new NotFoundHttpException('AI provider not found');
        }

        try {
            return $this->asSerializedJson([
                'models' => $this->aiModelCatalog->fetch($provider, $apiKey),
                'available' => true,
            ]);
        } catch (\Throwable) {
            // Never expose provider errors: Gemini and other services can include credentials
            // in their request URLs or exception messages.
            return $this->asSerializedJson(['models' => [], 'available' => false]);
        }
    }

    public function actionDelete(int $id): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE);

        $this->getIntegrationsService()->delete($id);

        return $this->asEmptyResponse(204);
    }

    protected function get(): array|object
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $integrations = $this->getIntegrationsService()->getAllIntegrations();
        $result = [];

        foreach ($integrations as $integration) {
            $result[] = [
                'id' => $integration->id,
                'uid' => $integration->uid,
                'name' => $integration->name,
                'handle' => $integration->handle,
                'enabled' => $integration->enabled,
                'type' => $integration->type,
                'shortName' => $integration->getTypeDefinition()->shortName,
            ];
        }

        return $result;
    }

    protected function post(int|string|null $id = null): array|object|null
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE);

        $class = $this->request->post('class');
        $values = $this->request->post('values', []);
        $metadata = $values['metadata'] ?? [];
        unset($values['metadata']);

        $type = $this->typeProvider->getTypeDefinition($class);
        if (!$type) {
            throw new NotFoundHttpException('Integration type not found');
        }

        if ($id) {
            $model = $this->getIntegrationsService()->getById($id);
        } else {
            $model = IntegrationModel::create($type->type);
            $model->class = $class;
        }

        $previousClass = $model->class;
        $storedMetadata = $model->metadata ?? [];
        $canEditAdvanced = AdvancedTwig::canEditSource();
        if (Slack::class === $previousClass && $model->allowAdvancedSlackTwig && \array_key_exists('message', $metadata)) {
            try {
                $metadata['message'] = BasicTwig::prepare($storedMetadata['message'] ?? null, $metadata['message'], $canEditAdvanced);
            } catch (\DomainException|\TypeError $exception) {
                $model->addError('message', Freeform::t($exception instanceof \TypeError ? AdvancedTwig::EDIT_DENIED : $exception->getMessage()));
            }
        }
        if (FormTwigScope::IntegrationMappings->anyEnabled()) {
            foreach (FormTwigEditing::prepareMappingValues($storedMetadata, $metadata, $canEditAdvanced) as $handle => $message) {
                $model->addError('metadata.'.$handle, $message);
            }
        }
        if ($model->hasErrors()) {
            throw new ApiException(400, FlatErrorCollection::fromModel($model));
        }
        $model->setAttributes($values);
        if ($previousClass !== $model->class) {
            $model->allowAdvancedSlackTwig = false;
        }

        $allowAdvancedSlackTwig = null;
        if (Slack::class === $model->class && \array_key_exists(Slack::ADVANCED_TWIG, $metadata)) {
            $posted = $metadata[Slack::ADVANCED_TWIG];
            // Other editors may submit back the existing value alongside their message edits.
            if ($posted !== $model->allowAdvancedSlackTwig) {
                $allowAdvancedSlackTwig = AdvancedTwig::requestedChange($this->request, ['advancedTwig' => $posted]);
                $model->allowAdvancedSlackTwig = $allowAdvancedSlackTwig;
            }
            unset($metadata[Slack::ADVANCED_TWIG]);
        }
        $model->metadata = array_merge($model->metadata ?? [], $metadata);

        $this->getIntegrationsService()->parsePostedModelData($model, array_keys($metadata));
        $integration = $model->getIntegrationObject();

        $edition = Freeform::getInstance()->edition;
        if (!$integration->getTypeDefinition()->editionCheck($edition)) {
            throw new ForbiddenHttpException(Freeform::t('Not available for {edition} edition', ['edition' => ucfirst($edition)]));
        }

        try {
            $integration->onBeforeSave();
        } catch (\Exception $e) {
            $model->addError('integration', $e->getMessage());
        }

        if ($this->getIntegrationsService()->save($model, $integration, true, $allowAdvancedSlackTwig)) {
            $this->response->statusCode = $id ? 200 : 201;
            if (!$id) {
                return [
                    'id' => $model->id,
                    'type' => $type->type,
                    'integration' => $type->shortName,
                ];
            }

            return null;
        }

        throw new ApiException(400, FlatErrorCollection::fromModel($model));
    }
}
