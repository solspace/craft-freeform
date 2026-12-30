<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Bundles\Migrations\Notifications\NotificationsMigrator;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\SettingsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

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

    public function dbToFile(Request $request, SettingsService $settings): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);
        if (!$settings->getSettingsModel()->allowFileTemplateEdit || !PermissionHelper::isAdmin()) {
            throw new AccessDeniedHttpException(Freeform::t('Creating file based notification templates is prohibited'));
        }

        $removeDbNotifications = (bool) $request->post('removeDbNotifications');
        $validated = $request->validate([
            'templateIds' => ['sometimes', 'required', 'array', 'min:1'],
            'templateIds.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        return $this->jsonPayload(['success' => $this->migrator->migrate($removeDbNotifications, $validated['templateIds'] ?? null)]);
    }
}
