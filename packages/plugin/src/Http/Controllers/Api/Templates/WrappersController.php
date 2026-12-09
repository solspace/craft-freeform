<?php

namespace Solspace\Freeform\Http\Controllers\Api\Templates;

use Illuminate\Http\Response;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Services\Notifications\NotificationWrappersService;

/**
 * Native Craft 6 CP endpoint — notification wrappers list.
 * Legacy Yii: `GET freeform/api/templates/wrappers` (CP access only; parity kept).
 *
 * Records are serialized through the Symfony serializer, as the legacy `asSerializedJson()` did.
 * Still ActiveRecord ({@see NotificationWrapperRecord}) →.
 */
final class WrappersController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly NotificationWrappersService $wrappers,
    ) {}

    public function __invoke(): Response
    {
        return $this->serializedJson($this->wrappers->getAll());
    }
}
