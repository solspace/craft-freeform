<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationTypesProvider;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;

/**
 * Native Craft 6 CP endpoint — notification types.
 * Legacy Yii: `GET freeform/api/notifications/types`.
 */
final class NotificationTypesController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly NotificationTypesProvider $notificationTypesProvider,
    ) {}

    public function __invoke(): Response
    {
        return $this->serializedJson($this->notificationTypesProvider->getTypes());
    }
}
