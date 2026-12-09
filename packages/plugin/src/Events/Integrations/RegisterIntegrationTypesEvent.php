<?php

namespace Solspace\Freeform\Events\Integrations;

use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;

/**
 * Plain (non-Yii) event. Dispatch through FreeformDispatcher.
 */
class RegisterIntegrationTypesEvent
{
    /** @var Type[] */
    private array $types = [];
    private IntegrationTypeProvider $typeProvider;

    public function __construct(?IntegrationTypeProvider $typeProvider = null)
    {
        $this->typeProvider = $typeProvider ?? app(IntegrationTypeProvider::class);
    }

    /**
     * @return Type[]
     */
    public function getTypes(): array
    {
        return $this->types;
    }

    public function addType(string $class): self
    {
        if (isset($this->types[$class])) {
            return $this;
        }

        $type = $this->typeProvider->getTypeDefinition($class);
        if (!$type) {
            return $this;
        }

        $this->types[$class] = $type;

        return $this;
    }
}
