<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Cp\Cp;
use CraftCms\Cms\Cp\SiteSwitcher;
use CraftCms\Cms\Field\LinkTypes\Url as UrlLinkType;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\View\Enums\Position;
use CraftCms\Cms\View\HtmlStack;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\ExportIndexLegacyAsset;
use Solspace\Freeform\Library\Resources\ExportProfileLegacyAsset;
use Solspace\Freeform\Library\Resources\NotificationEditorLegacyAsset;
use Solspace\Freeform\Library\Resources\SettingsLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Library\Templates\NotificationTemplateTwig;
use Solspace\Freeform\Models\Pro\ExportProfileModel;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP HTML pages: export profiles + export notifications.
 *
 * Port of the Yii `export\ProfilesController` / `export\NotificationsController` *page* actions. Renders the
 * unchanged `freeform/export/…` Twig templates with the same permission gates:
 *
 *  `GET …/export/profiles` → {@see self::profiles()} (`EXPORT_PROFILES_ACCESS`)
 *  `GET …/export/profiles/new/{formHandle}` → {@see self::createProfile()} (`EXPORT_PROFILES_MANAGE`)
 *  `GET …/export/profiles/{id}` → {@see self::editProfile()} (`EXPORT_PROFILES_MANAGE`)
 *  `GET …/export/notifications` → {@see self::notifications()} (`EXPORT_NOTIFICATIONS_ACCESS`)
 *  `GET …/export/notifications/new` → {@see self::createNotification()} (`EXPORT_NOTIFICATIONS_MANAGE`)
 *  `GET …/export/notifications/{id}` → {@see self::editNotification()} (`EXPORT_NOTIFICATIONS_MANAGE`)
 *
 * Unknown form handle / profile / notification ids are plain Symfony 404s (Yii built `HttpException`s with the
 * message placeholders unreplaced).
 *
 * Mutations: profile/notification `save` / `delete`, profile `export`.
 * Quick-export dialogue/download → {@see QuickExportPageController}.
 *
 * settings / export-profile / export-index / Craft6 layout assets via {@see SoftAssetRegistrar}.
 */
final class ExportPagesController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RendersCpTemplates;
    use RespondsWithSerializedJson;

    public function profiles(): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_PROFILES_ACCESS);
        SoftAssetRegistrar::register(
            Craft6CpLegacyAsset::class,
            SettingsLegacyAsset::class,
            ExportIndexLegacyAsset::class,
        );

        $freeform = Freeform::getInstance();
        $site = SitesHelper::getCurrentCpSite();
        $formIds = $freeform->exportProfiles->getReadableFormIds();

        $forms = array_filter(
            $freeform->forms->getAllForms(sites: $site?->handle),
            static fn (Form $form) => \in_array($form->getId(), $formIds, true),
        );

        $exportProfiles = array_filter(
            $freeform->exportProfiles->getAllProfiles(),
            static fn (ExportProfileModel $profile) => \in_array($profile->formId, $formIds, true),
        );

        if ($site) {
            app(SiteSwitcher::class)->scopeToSite();
        }

        return $this->renderCpScreen('freeform/export/profiles', [
            'exportProfiles' => $exportProfiles,
            'exporters' => $freeform->exportProfiles->getExporterTypes(),
            'forms' => $forms,
        ]);
    }

    public function createProfile(string $formHandle): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_PROFILES_MANAGE);

        $form = Freeform::getInstance()->forms->getFormByHandle($formHandle);
        if (!$form) {
            throw new NotFoundHttpException(Freeform::t('Form with handle {handle} not found', ['handle' => $formHandle]));
        }
        Freeform::getInstance()->exportProfiles->requireReadableForm($form->getId());

        return $this->profileForm(ExportProfileModel::create($form), Freeform::t('Create a new Export Profile'));
    }

    public function editProfile(int $id): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_PROFILES_MANAGE);

        $profile = $this->requireReadableProfile($id);

        return $this->profileForm($profile, $profile->name);
    }

    public function notifications(): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_ACCESS);
        SoftAssetRegistrar::register(
            Craft6CpLegacyAsset::class,
            SettingsLegacyAsset::class,
            ExportIndexLegacyAsset::class,
        );

        $profileIds = array_fill_keys(array_keys($this->readableProfiles()), true);
        $notifications = Freeform::getInstance()->exportNotifications->getAll();

        return $this->renderCpScreen('freeform/export/notifications', [
            'exportNotifications' => array_filter(
                $notifications,
                static fn (ExportNotificationRecord $notification) => isset($profileIds[$notification->profileId]),
            ),
        ]);
    }

    public function createNotification(): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE);

        $record = new ExportNotificationRecord();
        $record->messageFormat = ExportNotificationRecord::FORMAT_MARKDOWN;

        return $this->notificationForm($record, Freeform::t('Create a new Export Notification'));
    }

    public function editNotification(int $id): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE);

        $notification = $this->requireReadableNotification($id);

        return $this->notificationForm($notification, $notification->name);
    }

    public function saveProfile(Request $request): CpScreenResponse|JsonResponse|RedirectResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_PROFILES_MANAGE);

        $post = $this->body($request);
        $formId = $post['formId'] ?? null;
        $form = Freeform::getInstance()->forms->getFormById($formId);
        if (!$form) {
            throw new NotFoundHttpException(Freeform::t('Form with ID {id} not found', ['id' => $formId]));
        }
        Freeform::getInstance()->exportProfiles->requireReadableForm($form->getId());

        $profileId = $post['profileId'] ?? null;
        $profile = null === $profileId || '' === $profileId
            ? ExportProfileModel::create($form)
            : $this->requireReadableProfile((int) $profileId);

        if (\array_key_exists('allowedExportTypes', $post) && !\is_array($post['allowedExportTypes'])) {
            $post['allowedExportTypes'] = [];
        }
        if (\array_key_exists('formatting', $post) && !\is_array($post['formatting'])) {
            throw new BadRequestHttpException(Freeform::t('Choose valid export formatting options.'));
        }

        if (\array_key_exists('limit', $post)) {
            $limit = $post['limit'];
            if (null === $limit || (\is_string($limit) && '' === trim($limit))) {
                $post['limit'] = null;
            } else {
                $validatedLimit = filter_var($limit, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                if (false === $validatedLimit) {
                    throw new BadRequestHttpException(Freeform::t('Enter a valid submission limit.'));
                }

                $post['limit'] = $validatedLimit;
            }
        }

        $filters = $post['filters'] ?? [];
        if (\is_string($filters)) {
            $filters = '' === $filters ? [] : json_decode($filters, true);
        }

        if (!\is_array($filters)) {
            throw new BadRequestHttpException(Freeform::t('Enter valid export filters.'));
        }

        unset($post['filters']);
        $profile->setAttributes($post);
        $profile->fields = $post['fieldSettings'] ?? [];
        $profile->filters = $filters;

        if (Freeform::getInstance()->exportProfiles->save($profile)) {
            if ($request->ajax()) {
                return $this->jsonPayload(['success' => true]);
            }

            Flash::success(Freeform::t('Export Profile saved.'));

            return $this->redirectAfterSave($post['redirect'] ?? null, 'freeform/export/profiles', [
                'id' => $profile->id,
            ]);
        }

        if ($request->ajax()) {
            return $this->jsonPayload(['success' => false]);
        }

        Flash::error(Freeform::t('Export Profile not saved.'));

        return $this->profileForm($profile, $profile->name ?? '');
    }

    public function deleteProfile(Request $request): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_PROFILES_MANAGE);

        $profile = $this->requireReadableProfile((int) ($this->body($request)['id'] ?? 0));
        Freeform::getInstance()->exportProfiles->deleteById($profile->id);

        return $this->jsonPayload(['success' => true]);
    }

    public function exportProfile(Request $request): StreamedResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_PROFILES_ACCESS);

        $post = $this->body($request);
        $profileId = $post['profileId'] ?? null;
        $type = $post['type'] ?? null;

        $exportProfilesService = Freeform::getInstance()->exportProfiles;
        $profile = $this->requireReadableProfile((int) $profileId, currentSite: true);
        $form = $profile->getForm();
        if (!$form) {
            throw new NotFoundHttpException(Freeform::t('Form not found.'));
        }

        $exporter = $exportProfilesService->createProfileExporter((string) $type, $profile);

        return $exportProfilesService->export($exporter, $form);
    }

    public function saveNotification(Request $request): CpScreenResponse|JsonResponse|RedirectResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE);

        $post = $this->body($request);
        $recipients = $post['recipients'] ?? '';
        $post['recipients'] = json_encode(StringHelper::extractSeparatedValues(\is_string($recipients) ? $recipients : ''));
        $post['enabled'] = (bool) ($post['enabled'] ?? false);

        $id = $post['notificationId'] ?? null;
        $advanced = NotificationTemplateTwig::requestedChange($post);
        [$record, $saved] = DB::transaction(function () use ($post, $id, $advanced): array {
            $record = null === $id || '' === $id
                ? new ExportNotificationRecord()
                : $this->requireReadableNotification((int) $id, forUpdate: true);
            $record->setAttributes(array_diff_key($post, array_flip(ExportNotificationRecord::TWIG_FIELDS)));
            if ($record->profileId) {
                $this->requireReadableProfile((int) $record->profileId);
            }
            $saved = NotificationTemplateTwig::prepare($record, ExportNotificationRecord::TWIG_FIELDS, $post, $advanced)
                && Freeform::getInstance()->exportNotifications->save($record);

            return [$record, $saved];
        });

        if ($saved) {
            if ($request->ajax()) {
                return $this->jsonPayload(['success' => true]);
            }

            Flash::success(Freeform::t('Export Notification saved.'));

            return $this->redirectAfterSave($post['redirect'] ?? null, 'freeform/export/notifications', [
                'id' => $record->id,
            ]);
        }

        if ($request->ajax()) {
            return $this->jsonPayload(['success' => false]);
        }

        Flash::error(Freeform::t('Export Notification not saved.'));

        return $this->notificationForm($record, $record->name ?: Freeform::t('Create a new Export Notification'));
    }

    public function deleteNotification(Request $request): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE);

        $notification = $this->requireReadableNotification((int) ($this->body($request)['id'] ?? 0));
        Freeform::getInstance()->exportNotifications->deleteById($notification->id);

        return $this->jsonPayload(['success' => true]);
    }

    /** @return array<int, ExportProfileModel> */
    private function readableProfiles(): array
    {
        $service = Freeform::getInstance()->exportProfiles;
        $formIds = array_fill_keys($service->getReadableFormIds(), true);

        return array_filter(
            $service->getAllProfiles(),
            static fn (ExportProfileModel $profile) => isset($formIds[$profile->formId]),
        );
    }

    private function requireReadableProfile(int $id, bool $currentSite = false): ExportProfileModel
    {
        $service = Freeform::getInstance()->exportProfiles;
        $profile = $service->getProfileById($id);
        if (!$profile) {
            throw new NotFoundHttpException(Freeform::t('Profile with ID {id} not found', ['id' => $id]));
        }

        $service->requireReadableForm($profile->formId, $currentSite);

        return $profile;
    }

    private function requireReadableNotification(int $id, bool $forUpdate = false): ExportNotificationRecord
    {
        $notification = $forUpdate
            ? ExportNotificationRecord::query()->lockForUpdate()->find($id)
            : Freeform::getInstance()->exportNotifications->getById($id);
        if (!$notification) {
            throw new NotFoundHttpException(Freeform::t('Notification with ID {id} not found', ['id' => $id]));
        }

        Freeform::getInstance()->exportProfiles->requireReadableForm($notification->getProfile()?->formId);

        return $notification;
    }

    private function profileForm(ExportProfileModel $model, string $title): CpScreenResponse|Response
    {
        SoftAssetRegistrar::register(
            Craft6CpLegacyAsset::class,
            ExportProfileLegacyAsset::class,
            ExportIndexLegacyAsset::class,
        );

        $freeform = Freeform::getInstance();
        $title .= " ({$model->getForm()->getName()})";

        return $this->renderCpScreen('freeform/export/profiles/edit', [
            'profile' => $model,
            'title' => $title,
            'formOptionList' => array_intersect_key(
                $freeform->forms->getAllFormNames(),
                array_fill_keys($freeform->exportProfiles->getReadableFormIds(), true),
            ),
            'statuses' => $freeform->statuses->getAllStatuses(),
            'continueEditingUrl' => 'freeform/export/profiles/{id}',
        ]);
    }

    private function notificationForm(ExportNotificationRecord $record, string $title): CpScreenResponse|Response
    {
        SoftAssetRegistrar::register(
            Craft6CpLegacyAsset::class,
            ExportProfileLegacyAsset::class,
            ExportIndexLegacyAsset::class,
            NotificationEditorLegacyAsset::class,
        );
        app(HtmlStack::class)->html(
            Cp::viteTags(['resources/js/modules/markdown-field/markdown-field.ts']),
            Position::Head,
        );

        $service = Freeform::getInstance()->exportProfiles;
        $profiles = $this->readableProfiles();
        $profileExporterTypes = [];
        foreach ($profiles as $profile) {
            $profileExporterTypes[$profile->id] = $service->getAllowedExporterTypes($profile);
        }

        $selectedProfile = $profiles[$record->profileId] ?? (reset($profiles) ?: null);
        $fileTypeOptions = ['' => Freeform::t('Choose a file type')]
            + ($selectedProfile ? $service->getAllowedExporterTypes($selectedProfile) : []);

        return $this->renderCpScreen('freeform/export/notifications/edit', [
            'notification' => $record,
            'profileNames' => array_map(static fn (ExportProfileModel $profile) => $profile->name, $profiles),
            'profileExporterTypes' => $profileExporterTypes,
            'fileTypeOptions' => $fileTypeOptions,
            'markdownLinkTypes' => [(new UrlLinkType())->pickerConfig()],
            'title' => $title,
            'continueEditingUrl' => 'freeform/export/notifications/{id}',
        ] + NotificationTemplateTwig::editorContext($record, ExportNotificationRecord::TWIG_FIELDS));
    }
}
