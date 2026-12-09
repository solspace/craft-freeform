<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Support\Facades\Plugins;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\controllers\api\SettingsController;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\SettingsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Native Craft 6 CP endpoints — settings saves.
 *
 * `POST freeform/api/native/settings/{general|spam|reliability}` mirror Yii
 * {@see SettingsController} actions of the same name:
 * same body parameters and defaults, same `PERMISSION_SETTINGS_ACCESS` gate, same `{"success": true}` reply.
 *
 * persisting still goes through `Freeform::setSettings()` and Craft's
 * `Craft app->plugins->savePluginSettings()` (project config), as in Yii.
 */
final class SettingsSaveController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly SettingsService $settings,
    ) {}

    public function general(Request $request): JsonResponse
    {
        self::requireSettingsAccess();

        $defaults = $this->settings->getSettingsModel()->defaults->jsonSerialize();

        return $this->save(self::generalSettings($defaults, self::bodyOf($request)));
    }

    public function spam(Request $request): JsonResponse
    {
        self::requireSettingsAccess();

        return $this->save(self::spamSettings(self::bodyOf($request)));
    }

    public function reliability(Request $request): JsonResponse
    {
        self::requireSettingsAccess();

        return $this->save(self::reliabilitySettings(self::bodyOf($request)));
    }

    /**
     * @param array $defaults `Settings::$defaults->jsonSerialize()`
     * @param array $body     request body parameters
     */
    public static function generalSettings(array $defaults, array $body): array
    {
        $defaults['settings']['processing']['ajax']['value'] = $body['ajaxByDefault'] ?? true;
        $defaults['settings']['general']['formattingTemplate']['value'] = $body['defaultFormattingTemplate'] ?? 'freeform-light';

        return [
            'defaults' => $defaults,
            'pluginName' => $body['name'] ?? null,
            'defaultView' => $body['defaultView'] ?? 'forms',
            'autoScrollToErrors' => $body['autoScroll'] ?? true,
            'scriptInsertLocation' => $body['jsInsertLocation'] ?? Settings::SCRIPT_INSERT_LOCATION_FOOTER,
        ];
    }

    public static function spamSettings(array $body): array
    {
        return [
            'spamFolderEnabled' => $body['spamFolder'] ?? true,
            'spamProtectionBehavior' => $body['spamBehavior'] ?? null,
        ];
    }

    public static function reliabilitySettings(array $body): array
    {
        return [
            'errorNotificationRecipients' => $body['errorRecipients'] ?? null,
            'digestRecipients' => $body['digestRecipients'] ?? null,
            'digestFrequency' => (int) ($body['digestFrequency'] ?? null),
            'clientDigestRecipients' => $body['clientDigestRecipients'] ?? null,
            'clientDigestFrequency' => (int) ($body['clientDigestFrequency'] ?? null),
            'digestOnlyOnProduction' => $body['digestProductionOnly'] ?? false,
        ];
    }

    /**
     * Body parameters only (JSON or form-encoded), like Yii `getBodyParam()`: query-string values are ignored.
     */
    public static function bodyOf(Request $request): array
    {
        return $request->post();
    }

    private function save(array $settings): JsonResponse
    {
        $plugin = Freeform::getInstance();
        $plugin->setSettings($settings);

        // Replace with the Craft 6 plugin-settings API.
        Plugins::savePluginSettings($plugin, $settings);

        return $this->jsonPayload(['success' => true]);
    }

    private static function requireSettingsAccess(): void
    {
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS)) {
            throw new AccessDeniedHttpException('User is not permitted to perform this action');
        }
    }
}
