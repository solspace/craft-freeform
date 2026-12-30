<?php

namespace Solspace\Freeform\Bundles\Integrations\Providers;

use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Message;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Library\DataObjects\Integrations\Integration;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Models\IntegrationModel;

class IntegrationDTOProvider
{
    public function __construct(
        private PropertyProvider $propertyProvider,
    ) {}

    public function convertOne(IntegrationModel $model): ?Integration
    {
        return $this->createDtoFromModel($model);
    }

    /**
     * @param IntegrationInterface[] $integrations
     *
     * @return Integration[]
     */
    public function convert(array $integrations): array
    {
        return array_values(
            array_filter(
                array_map(
                    fn ($model) => $this->createDTOFromModel($model),
                    $integrations
                )
            )
        );
    }

    private function createDTOFromModel(IntegrationInterface $integration): ?Integration
    {
        $type = $integration->getTypeDefinition();

        $icon = $type->getIconSvg();

        $dto = new Integration();
        $dto->id = $integration->getId();
        $dto->uid = $integration->getUid();
        $dto->instanceUid = $integration->getInstanceUid();
        $dto->name = $integration->getName();
        $dto->handle = $integration->getHandle();
        $dto->enabled = (bool) $integration->isEnabled();
        $dto->type = $type->type;
        $dto->navigationGroup = $type->navigationGroup;
        $dto->shortName = $type->shortName;
        $dto->icon = $icon;
        $dto->properties = $this->propertyProvider->getEditableProperties($integration);
        $dto->properties->removeFlagged(
            IntegrationInterface::FLAG_INTERNAL,
            IntegrationInterface::FLAG_GLOBAL_PROPERTY,
        );

        $lockUrl = $integration instanceof PostForwarding && $integration->allowsAdvancedDestinations() && !PermissionHelper::isAdmin();
        foreach ($dto->properties as $property) {
            if ($property->hasFlag(IntegrationInterface::FLAG_AS_HIDDEN_IN_INSTANCE)) {
                $property->type = 'hidden';
            }
            if ($lockUrl && 'url' === $property->handle) {
                $property->flags = array_values(array_filter($property->flags, static fn (Flag $flag): bool => IntegrationInterface::FLAG_ENV_SUGGEST !== $flag->name));
                $property->flags[] = new Flag('readonly');
                $property->flags[] = new Flag('read-only-badge');
            }
            if ($lockUrl && PostForwarding::ADVANCED_DESTINATIONS === $property->handle) {
                $property->messages[] = new Message(
                    Freeform::t('The URL is read only while advanced forwarding destinations are enabled. Ask an admin to make changes.'),
                    Message::NOTICE,
                );
            }
        }

        return $dto;
    }
}
