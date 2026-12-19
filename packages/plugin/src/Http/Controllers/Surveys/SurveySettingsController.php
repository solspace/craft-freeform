<?php

namespace Solspace\Freeform\Http\Controllers\Surveys;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Flash;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Fields\Types\FieldTypesProvider;
use Solspace\Freeform\Bundles\Form\Types\Surveys\Models\SurveySettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\SettingsLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;

/**
 * Craft 6 controller for Yii {@see \Solspace\Freeform\Bundles\Form\Types\Surveys\Controllers\SurveySettingsController}.
 *
 * CP: `GET|POST freeform/settings/surveys`.
 */
final class SurveySettingsController
{
    use AuthorizesFreeformRequests;
    use RendersCpTemplates;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FieldTypesProvider $fieldTypesProvider,
    ) {}

    public function index(Request $request): CpScreenResponse|JsonResponse|Response
    {
        $freeformSettings = Freeform::getInstance()->getSettings();
        $settings = SurveySettings::fromSettings($freeformSettings->surveys ?? []);

        if ('application/json' === $request->header('Accept')) {
            return $this->jsonPayload($settings);
        }

        $fieldTypes = [];
        foreach ($settings->chartTypes as $fieldType => $chartType) {
            $fieldTypes[$fieldType] = $this->fieldTypesProvider->getFieldType($fieldType);
        }

        $fieldTypes = array_filter($fieldTypes);

        SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, SettingsLegacyAsset::class);

        return $this->renderCpScreen(
            'freeform-surveys/settings',
            [
                'settings' => $settings,
                'fieldTypes' => $fieldTypes,
                'options' => [
                    SurveySettings::CHART_HORIZONTAL => SurveySettings::CHART_HORIZONTAL,
                    SurveySettings::CHART_VERTICAL => SurveySettings::CHART_VERTICAL,
                    SurveySettings::CHART_PIE => SurveySettings::CHART_PIE,
                    SurveySettings::CHART_DONUT => SurveySettings::CHART_DONUT,
                    SurveySettings::CHART_HIDDEN => SurveySettings::CHART_HIDDEN,
                    SurveySettings::CHART_TEXT => SurveySettings::CHART_TEXT,
                ],
                'readOnly' => !Freeform::getInstance()->settings->isAllowAdminEdit(),
            ],
        );
    }

    public function save(Request $request): RedirectResponse
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        $chartTypes = $request->input('chartTypes');
        $highlightHighest = $request->input('highlightHighest', true);

        $data = [
            'surveys' => [
                'chartTypes' => $chartTypes,
                'highlightHighest' => (bool) $highlightHighest,
            ],
        ];

        $plugin = Freeform::getInstance();
        if (Plugins::savePluginSettings($plugin, $data)) {
            Flash::success(Freeform::t('Freeform settings saved.'));

            return $this->redirectAfterSave($request->input('redirect'), 'freeform/settings/surveys');
        }

        $errors = $plugin->getSettings()->getErrors();
        Flash::error(implode("\n", StringHelper::flattenArrayValues($errors)));

        return $this->redirectAfterSave($request->input('redirect'), 'freeform/settings/surveys');
    }
}
