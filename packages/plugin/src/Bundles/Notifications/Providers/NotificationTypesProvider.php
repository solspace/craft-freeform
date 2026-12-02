<?php

namespace Solspace\Freeform\Bundles\Notifications\Providers;

use Solspace\Freeform\Attributes\Notification\Type;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Events\Notifications\RegisterNotificationTypesEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class NotificationTypesProvider
{
    /**
     * @deprecated 6.0.0 Listen for {@see RegisterNotificationTypesEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_REGISTER_NOTIFICATION_TYPES = 'registerNotificationTypes';

    public function __construct(
        private PropertyProvider $propertyProvider,
        private ?FreeformDispatcher $dispatcher = null,
    ) {}

    /**
     * @return Type[]
     */
    public function getTypes(): array
    {
        $event = $this->dispatcher()->dispatch(
            new RegisterNotificationTypesEvent($this->propertyProvider)
        );

        return $event->getTypes();
    }

    public function getTypeDefinition(string $class): ?Type
    {
        $types = $this->getTypes();

        foreach ($types as $type) {
            if ($type->className === $class) {
                return $type;
            }
        }

        return null;
    }

    private function dispatcher(): FreeformDispatcher
    {
        return $this->dispatcher ??= app(FreeformDispatcher::class);
    }
}
