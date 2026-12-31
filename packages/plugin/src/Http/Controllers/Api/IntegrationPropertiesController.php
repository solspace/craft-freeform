<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Response;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Fields\ImplementationProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Integrations\Webhooks\Slack\Slack;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoints — integration editor properties.
 *
 *  `GET freeform/api/native/integrations/properties/{id}` → {@see self::show()} saved instance
 *  `GET freeform/api/native/integrations/properties/{type}/{integration}` → {@see self::forType()} blank instance of a type
 *
 * Mirror Yii {@see IntegrationsController::actionProperties()}
 * (`PERMISSION_INTEGRATIONS_ACCESS`; instance-only / internal properties stripped; same payload keys and
 * default serializer context).
 *
 * Behaviour difference vs Yii: an unknown numeric id is a 404 (Yii leaked the `IntegrationException` as a 500).
 */
final class IntegrationPropertiesController
{
    use AuthorizesFreeformRequests;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly IntegrationsService $integrations,
        private readonly IntegrationTypeProvider $typeProvider,
        private readonly PropertyProvider $propertyProvider,
        private readonly ImplementationProvider $implementationProvider,
    ) {}

    public function show(int $id): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        try {
            $model = $this->integrations->getIntegrationObjectById($id);
        } catch (IntegrationException) {
            throw new NotFoundHttpException('Integration not found');
        }

        $properties = $this->propertyProvider->getEditableProperties($model);
        if ($model instanceof Slack) {
            $message = $properties->get('message');
            $message->value = BasicTwig::editorSource($message->value);
        }
        $properties->removeFlagged(IntegrationInterface::FLAG_INSTANCE_ONLY, IntegrationInterface::FLAG_INTERNAL);
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE)) {
            $properties->removeFlagged(IntegrationInterface::FLAG_ENCRYPTED);
        }

        return $this->serializedJson([
            'id' => $model->getId(),
            'uid' => $model->getUid(),
            'name' => $model->getName(),
            'handle' => $model->getHandle(),
            'enabled' => $model->isEnabled(),
            'type' => $model->getTypeDefinition(),
            'implements' => $this->implementationProvider->getImplementations($model::class),
            'properties' => $properties,
        ]);
    }

    public function forType(string $type, string $integration): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $definition = self::findTypeDefinition($this->typeProvider->getAllTypeDefinitions(), $type, $integration);
        if (!$definition) {
            throw new NotFoundHttpException('Integration type not found');
        }

        $properties = $this->propertyProvider->getEditableProperties($definition->class);
        $properties->removeFlagged(IntegrationInterface::FLAG_INSTANCE_ONLY, IntegrationInterface::FLAG_INTERNAL);
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE)) {
            $properties->removeFlagged(IntegrationInterface::FLAG_ENCRYPTED);
        }

        return $this->serializedJson([
            'id' => null,
            'name' => $definition->name,
            'handle' => StringHelper::toHandle($definition->name),
            'enabled' => true,
            'type' => $definition,
            'implements' => $this->implementationProvider->getImplementations($definition->class),
            'properties' => $properties,
        ]);
    }

    /**
     * @template T of object
     *
     * @param iterable<T> $definitions objects with `type` and `shortName` (see {@see Type})
     *
     * @return null|T
     */
    public static function findTypeDefinition(iterable $definitions, string $type, string $integration): ?object
    {
        foreach ($definitions as $definition) {
            if ($definition->shortName === $integration && $definition->type === $type) {
                return $definition;
            }
        }

        return null;
    }
}
