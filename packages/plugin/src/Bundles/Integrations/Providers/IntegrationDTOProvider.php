<?php

namespace Solspace\Freeform\Bundles\Integrations\Providers;

use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Integrations\Webhooks\Slack\Slack;
use Solspace\Freeform\Library\DataObjects\Integrations\Integration;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Library\Templates\BasicTwig;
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
        if ($integration instanceof Slack) {
            $message = $dto->properties->get('message');
            $message->value = BasicTwig::editorSource($message->value);
        }
        $dto->properties->removeFlagged(
            IntegrationInterface::FLAG_INTERNAL,
            IntegrationInterface::FLAG_GLOBAL_PROPERTY,
        );

        foreach ($dto->properties as $property) {
            if ($property->hasFlag(IntegrationInterface::FLAG_AS_HIDDEN_IN_INSTANCE)) {
                $property->type = 'hidden';
            }
        }

        return $dto;
    }
}
