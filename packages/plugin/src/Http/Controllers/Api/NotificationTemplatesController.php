<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationTemplateProvider;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\SettingsService;

/**
 * Native Craft 6 CP endpoint — notification templates list.
 * Legacy Yii: `GET freeform/api/notifications/templates` (POST create/edit: {@see NotificationTemplatesSaveController},).
 */
final class NotificationTemplatesController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly SettingsService $settingsService,
        private readonly NotificationTemplateProvider $templateProvider,
    ) {}

    public function __invoke(): Response
    {
        $settings = $this->settingsService->getSettingsModel();

        if (Settings::EMAIL_TEMPLATE_METHOD_FORM === $settings->emailTemplateMethod) {
            $templates = [];
        } else {
            $templates = array_merge(
                $this->templateProvider->getDatabaseTemplates(),
                $this->templateProvider->getFileTemplates(),
            );
        }

        return $this->serializedJson([
            'default' => $settings->emailTemplateDefault,
            'templates' => $templates,
        ]);
    }
}
