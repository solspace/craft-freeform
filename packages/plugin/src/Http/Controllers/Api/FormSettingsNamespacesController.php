<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Attributes\Form\SettingsProvider;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;

/**
 * Native Craft 6 CP endpoint — form builder settings namespaces.
 * Legacy Yii: `GET freeform/api/forms/settings`.
 */
final class FormSettingsNamespacesController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly SettingsProvider $settingsProvider,
    ) {}

    public function __invoke(): Response
    {
        return $this->serializedJson($this->settingsProvider->getSettingNamespaces());
    }
}
