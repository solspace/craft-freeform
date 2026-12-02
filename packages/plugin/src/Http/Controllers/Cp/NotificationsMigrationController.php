<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Bundles\Migrations\Notifications\NotificationsMigrator;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;

/**
 * Native Craft 6 CP: migrate database notification templates to files.
 *
 * Port of Yii `migrations\NotificationsController::actionDbToFile`.
 * Called from settings JS via `Craft.getCpUrl('freeform/migrate/notifications/db-to-file')`.
 */
final class NotificationsMigrationController
{
    use AuthorizesFreeformRequests;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly NotificationsMigrator $migrator,
    ) {}

    public function dbToFile(Request $request): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        $removeDbNotifications = (bool) $request->input('removeDbNotifications');
        $this->migrator->migrate($removeDbNotifications);

        return $this->jsonPayload(['success' => true]);
    }
}
