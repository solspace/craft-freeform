<?php

namespace Solspace\Freeform\Http\Controllers\Surveys;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Form\Types\Surveys\Models\SurveySettings;
use Solspace\Freeform\Bundles\Form\Types\Surveys\Records\SurveyPreferencesRecord;
use Solspace\Freeform\Bundles\Form\Types\Surveys\Survey;
use Solspace\Freeform\Bundles\Form\Types\Surveys\SurveysBundle;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function CraftCms\Cms\craftAuth;

/**
 * Craft 6 controller for Yii {@see \Solspace\Freeform\Bundles\Form\Types\Surveys\Controllers\SurveyPreferencesController}.
 */
final class SurveyPreferencesController
{
    use RespondsWithSerializedJson;

    public function show(string $id): Response
    {
        $form = $this->getForm($id);

        $settings = SurveySettings::fromSettings(Freeform::getInstance()->getSettings()->surveys ?? []);
        $userPreferences = SurveyPreferencesRecord::findAll(['userId' => craftAuth()->id()]);

        $canModifyForm = PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE.':'.$form->getId())
            || PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE);

        $canViewSubmissions
            = PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_ACCESS)
            && (
                PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE)
                || PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE.':'.$form->getId())
                || PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_READ)
                || PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_READ.':'.$form->getId())
            );

        $canManageReports = PermissionHelper::checkPermission(SurveysBundle::PERMISSION_REPORTS_MANAGE);

        return $this->serializedJson([
            'highlightHighest' => $settings->highlightHighest,
            'chartDefaults' => $settings->chartTypes,
            'permissions' => [
                'form' => $canModifyForm,
                'submissions' => $canViewSubmissions,
                'reports' => $canManageReports,
            ],
            'fieldSettings' => array_map(
                static function (SurveyPreferencesRecord $preference) {
                    return [
                        'id' => $preference->fieldId,
                        'chartType' => $preference->chartType,
                    ];
                },
                $userPreferences
            ),
        ]);
    }

    public function update(Request $request): Response
    {
        PermissionHelper::requirePermission(SurveysBundle::PERMISSION_REPORTS_MANAGE);

        $fieldId = $request->input('fieldId');
        $chartType = $request->input('chartType', 'Horizontal');

        $userId = craftAuth()->id();

        $record = SurveyPreferencesRecord::findOne([
            'userId' => $userId,
            'fieldId' => $fieldId,
        ]);

        if (!$record) {
            $record = new SurveyPreferencesRecord();
            $record->userId = $userId;
            $record->fieldId = $fieldId;
        }

        $record->chartType = $chartType;
        $record->save();

        return $this->emptyJson();
    }

    private function getForm(string $handle): Survey
    {
        $form = Freeform::getInstance()->forms->getFormByHandle($handle);
        if (!$form instanceof Survey) {
            throw new NotFoundHttpException('Form does not exist');
        }

        return $form;
    }
}
