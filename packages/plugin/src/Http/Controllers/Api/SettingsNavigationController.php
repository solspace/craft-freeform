<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\SettingsService;

/**
 * Native Craft 6 CP endpoint — settings nav.
 * Legacy Yii: `freeform/api/settings/navigation`.
 */
final class SettingsNavigationController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly SettingsService $settings,
    ) {}

    public function __invoke(): JsonResponse
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        return $this->jsonPayload($this->settings->getSettingsNavigation());
    }
}
