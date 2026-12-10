<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Export\Collections\FieldDescriptorCollection;
use Solspace\Freeform\Bundles\Export\Objects\FieldDescriptor;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Configuration\ExportFormatting;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Models\Eloquent\ExportSettingRepository;
use Solspace\Freeform\Records\Pro\ExportSettingRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Pro\ExportProfilesService;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

use function CraftCms\Cms\craftAuth;

/**
 * Native Craft 6 CP: quick-export dialogue + download.
 *
 * Port of Yii `export/QuickExportController`. submission index opens dialogue via
 * `GET freeform/export/export-dialogue` and posts to `POST freeform/export/quick-export`.
 */
final class QuickExportPageController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RendersCpTemplates;

    public function __construct(
        private readonly FormsService $forms,
        private readonly ExportProfilesService $exportProfiles,
    ) {}

    public function dialogue(Request $request): Response
    {
        $formId = $request->input('formId');
        $isSpam = 'true' === $request->input('isSpam');

        $allowedFormIds = $this->forms->getAllowedReadFormIds();

        $forms = $fields = [];
        foreach ($this->forms->getAllForms() as $form) {
            if (null !== $allowedFormIds && !\in_array($form->getId(), $allowedFormIds)) {
                continue;
            }

            $forms[$form->getId()] = $form;

            foreach ($form->getLayout()->getFields()->getStorableFields() as $field) {
                $fields[$field->getId()] = $field;
            }
        }

        $firstForm = reset($forms);
        $settingRecord = $this->exportSettings();

        $setting = [];
        foreach ($forms as $form) {
            $storedFieldIds = $fieldSetting = [];
            if (!$settingRecord) {
                continue;
            }

            if (!$settingRecord->setting) {
                $settingRecord->setting = [];
            }

            $settingArray = JsonHelper::decode($settingRecord->setting, true);

            if ($settingRecord && isset($settingArray[$form->getId()])) {
                foreach ($settingArray[$form->getId()] as $fieldId => $item) {
                    $label = $item['label'];
                    $isChecked = (bool) $item['checked'];

                    if (is_numeric($fieldId)) {
                        $field = $form->get($fieldId);
                        if ($field) {
                            $label = $field->getLabel();

                            $storedFieldIds[] = $fieldId;

                            $fieldSetting[$fieldId] = [
                                'label' => $label,
                                'checked' => $isChecked,
                            ];
                        }
                    } else {
                        $fieldSetting[$fieldId] = [
                            'label' => $label,
                            'checked' => $isChecked,
                        ];
                    }
                }
            }

            if (empty($fieldSetting)) {
                $fieldSetting['id'] = [
                    'label' => Freeform::t('ID'),
                    'checked' => true,
                ];
                $fieldSetting['title'] = [
                    'label' => \CraftCms\Cms\t('Title', [], 'app'),
                    'checked' => true,
                ];
                $fieldSetting['ip'] = [
                    'label' => Freeform::t('IP Address'),
                    'checked' => true,
                ];
                $fieldSetting['status'] = [
                    'label' => \CraftCms\Cms\t('Status', [], 'app'),
                    'checked' => true,
                ];
                $fieldSetting['dateCreated'] = [
                    'label' => \CraftCms\Cms\t('Date Created', [], 'app'),
                    'checked' => true,
                ];
                $fieldSetting['sourceUrl'] = [
                    'label' => Freeform::t('Source URL'),
                    'checked' => true,
                ];
            }

            if (!isset($fieldSetting['userId'])) {
                $fieldSetting['userId'] = [
                    'label' => \CraftCms\Cms\t('Author', [], 'app'),
                    'checked' => true,
                ];
            }

            foreach ($form->getLayout()->getFields()->getStorableFields() as $field) {
                if (
                    !$field->getId()
                    || \in_array($field->getId(), $storedFieldIds, true)
                ) {
                    continue;
                }

                $fieldSetting[$field->getId()] = [
                    'label' => $field->getLabel(),
                    'checked' => true,
                ];
            }

            $formSetting['form'] = $form;
            $formSetting['fields'] = $fieldSetting;

            $setting[] = $formSetting;
        }

        $selectedFormId = null;
        if ($formId && isset($forms[$formId])) {
            $selectedFormId = $formId;
        } elseif ($firstForm) {
            $selectedFormId = $firstForm->getId();
        }

        return $this->renderCpTemplate(
            'freeform/_components/modals/export_csv',
            [
                'setting' => $setting,
                'forms' => $forms,
                'fields' => $fields,
                'selectedFormId' => $selectedFormId,
                'isSpam' => $isSpam,
                'exporters' => $this->exportProfiles->getExporterTypes(),
                'formatting' => ExportFormatting::normalize($settingRecord->formatting),
            ]
        );
    }

    public function export(Request $request): Response|StreamedResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_SUBMISSIONS_ACCESS);

        $post = $this->body($request);
        if ([] === $post) {
            $post = $request->all();
        }

        $settings = $this->exportSettings();

        $formId = $post['form_id'] ?? null;
        $exportType = $post['export_type'] ?? null;
        $exportFields = $post['export_fields'] ?? null;
        $isSpam = (bool) ($post['spam'] ?? false);

        $form = $this->forms->getFormById($formId);
        if (!$form) {
            return response()->noContent();
        }

        $canManage = PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE);
        $canManageSpecific = PermissionHelper::checkPermission(
            PermissionHelper::prepareNestedPermission(
                Freeform::PERMISSION_SUBMISSIONS_MANAGE,
                $formId
            )
        );

        $canRead = PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_READ);
        $canReadSpecific = PermissionHelper::checkPermission(
            PermissionHelper::prepareNestedPermission(
                Freeform::PERMISSION_SUBMISSIONS_READ,
                $formId
            )
        );

        if (!$canRead && !$canReadSpecific && !$canManage && !$canManageSpecific) {
            throw new AccessDeniedHttpException('User is not permitted to perform this action');
        }

        $formatting = $post['formatting'] ?? ExportFormatting::normalize($settings->formatting);
        if (!ExportFormatting::isValid($formatting)) {
            throw new BadRequestHttpException(Freeform::t('Choose valid export formatting options.'));
        }
        if (($post['rememberFormatting'] ?? null) === '1') {
            $settings->formatting = $formatting;
        }

        $fieldData = $exportFields[$form->getId()];

        $settings->setting = array_replace(JsonHelper::decode($settings->setting, true) ?: [], $exportFields);
        if (!$settings->validate()) {
            throw new \RuntimeException('Unable to save export preferences.');
        }
        if (ExportSettingRepository::isAvailable()) {
            $repository = new ExportSettingRepository();
            $attributes = [
                'userId' => (int) $settings->userId,
                'setting' => \is_string($settings->setting) ? $settings->setting : json_encode($settings->setting),
                'formatting' => \is_string($settings->formatting) || null === $settings->formatting
                    ? $settings->formatting
                    : json_encode($settings->formatting),
            ];
            $row = $settings->id
                ? $repository->updateRow((int) $settings->id, $attributes)
                : $repository->createRow($attributes);
            if (null === $row) {
                throw new \RuntimeException('Unable to save export preferences.');
            }
            ExportSettingRecord::hydrateFromRow($settings, $row);
        } elseif (!$settings->save(false)) {
            throw new \RuntimeException('Unable to save export preferences.');
        }

        $collection = new FieldDescriptorCollection();

        foreach ($fieldData as $fieldId => $data) {
            $label = $data['label'];
            $isChecked = $data['checked'];

            if (is_numeric($fieldId)) {
                $field = $form->get($fieldId);
                if (!$field) {
                    continue;
                }

                $label = $field->getLabel();
            }

            $collection->add(
                new FieldDescriptor(
                    $fieldId,
                    $label,
                    $isChecked,
                )
            );
        }

        $query = Submission::find()
            ->formId($form->getId())
            ->isSpam($isSpam)
        ;

        $exporter = $this->exportProfiles->createExporter(
            $exportType,
            $form,
            $query,
            $collection,
            $this->exportProfiles->getExportSettings($formatting),
        );

        return $this->exportProfiles->export($exporter, $form);
    }

    private function exportSettings(): ExportSettingRecord
    {
        $userId = craftAuth()->id();
        $settings = ExportSettingRecord::findOne(['userId' => $userId]);

        if (!$settings) {
            $settings = ExportSettingRecord::create($userId);
        }

        return $settings;
    }
}
