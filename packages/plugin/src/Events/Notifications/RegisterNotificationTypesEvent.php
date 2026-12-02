<?php

namespace Solspace\Freeform\Events\Notifications;

use Solspace\Freeform\Attributes\Notification\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\AttributeHelper;
use Solspace\Freeform\Notifications\NotificationInterface;

/**
 * Freeform-owned registration event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class RegisterNotificationTypesEvent
{
    /** @var Type[] */
    private array $types = [];

    public function __construct(private PropertyProvider $propertyProvider) {}

    /**
     * @return Type[]
     */
    public function getTypes(): array
    {
        return $this->types;
    }

    public function addType(string $class): void
    {
        $reflection = new \ReflectionClass($class);
        if (!$reflection->implementsInterface(NotificationInterface::class)) {
            return;
        }

        $typeAttributes = $reflection->getAttributes(Type::class);
        $type = reset($typeAttributes);

        $type = $type ? $type->newInstance() : null;
        if (!$type) {
            return;
        }

        $type->className = $class;
        $type->icon = $type->icon ? file_get_contents($type->icon) : null;
        $type->setProperties($this->propertyProvider->getEditableProperties($class));

        $edition = AttributeHelper::findAttribute($reflection, Edition::class);
        if ($edition) {
            $type->edition = $edition->name;
        }

        $this->types[] = $type;
    }
}
