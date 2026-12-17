<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Helpers\Cp;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\ExportIndexLegacyAsset;
use Solspace\Freeform\Library\Resources\ExportProfileLegacyAsset;
use Solspace\Freeform\Library\Resources\SettingsLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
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

    public function profiles(): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_PROFILES_ACCESS);
        SoftAssetRegistrar::register(
            Craft6CpLegacyAsset::class,
            SettingsLegacyAsset::class,
            ExportIndexLegacyAsset::class,
        );

        $freeform = Freeform::getInstance();
        $site = SitesHelper::getCurrentCpSite();
        $sites = SitesHelper::getEditableSites();
        $formIds = $freeform->forms->getAllowedReadFormIds();

        $forms = array_filter(
            $freeform->forms->getAllForms(sites: $site?->handle),
            static fn (Form $form) => \in_array($form->getId(), $formIds),
        );

        $exportProfiles = array_filter(
            $freeform->exportProfiles->getAllProfiles(),
            static fn (ExportProfileModel $profile) => \in_array($profile->formId, $formIds),
        );

        $crumbs = [
            ['label' => $freeform->name, 'url' => Url::cpUrl('freeform')],
            ['label' => Freeform::t('Export'), 'url' => Url::cpUrl('freeform/export/profiles')],
            ['label' => Freeform::t('Profiles'), 'url' => Url::cpUrl('freeform/export/profiles')],
        ];

        if ($site && Sites::isMultiSite()) {
            array_unshift($crumbs, [
                'id' => 'site-crumb',
                'icon' => Cp::earthIcon(),
                'label' => \CraftCms\Cms\t($site->name, [], 'site'),
                'menu' => [
                    'label' => \CraftCms\Cms\t('Select site', [], 'site'),
                    'items' => Cp::siteMenuItems($sites, $site),
                ],
            ]);
        }

        return $this->renderCpTemplate('freeform/export/profiles', [
            'exportProfiles' => $exportProfiles,
            'exporters' => $freeform->exportProfiles->getExporterTypes(),
            'selectedSite' => $site,
            'selectableSites' => $sites,
            'forms' => $forms,
            'crumbs' => $crumbs,
            'showSiteMenu' => true,
        ]);
    }

    public function createProfile(string $formHandle): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_PROFILES_MANAGE);

        $form = Freeform::getInstance()->forms->getFormByHandle($formHandle);
        if (!$form) {
            throw new NotFoundHttpException(Freeform::t('Form with handle {handle} not found', ['handle' => $formHandle]));
        }

        return $this->profileForm(ExportProfileModel::create($form), Freeform::t('Create a new Export Profile'));
    }

    public function editProfile(int $id): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_PROFILES_MANAGE);

        $profile = Freeform::getInstance()->exportProfiles->getProfileById($id);
        if (!$profile) {
            throw new NotFoundHttpException(Freeform::t('Profile with ID {id} not found', ['id' => $id]));
        }

        return $this->profileForm($profile, $profile->name);
    }

    public function notifications(): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_ACCESS);
        SoftAssetRegistrar::register(
            Craft6CpLegacyAsset::class,
            SettingsLegacyAsset::class,
            ExportIndexLegacyAsset::class,
        );

        return $this->renderCpTemplate('freeform/export/notifications', [
            'exportNotifications' => Freeform::getInstance()->exportNotifications->getAll(),
        ]);
    }

    public function createNotification(): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE);

        return $this->notificationForm(new ExportNotificationRecord(), Freeform::t('Create a new Export Notification'));
    }

    public function editNotification(int $id): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE);

        $notification = Freeform::getInstance()->exportNotifications->getById($id);
        if (!$notification) {
            throw new NotFoundHttpException(Freeform::t('Notification with ID {id} not found', ['id' => $id]));
        }

        return $this->notificationForm($notification, $notification->name);
    }

    public function saveProfile(Request $request): JsonResponse|RedirectResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_PROFILES_MANAGE);

        $post = $this->body($request);
        $formId = $post['formId'] ?? null;
        $form = Freeform::getInstance()->forms->getFormById($formId);
        if (!$form) {
            throw new NotFoundHttpException(Freeform::t('Form with ID {id} not found', ['id' => $formId]));
        }

        $profileId = $post['profileId'] ?? null;
        $profile = Freeform::getInstance()->exportProfiles->getProfileById((int) $profileId)
            ?? ExportProfileModel::create($form);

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

        $profileId = $this->body($request)['id'] ?? null;
        Freeform::getInstance()->exportProfiles->deleteById($profileId);

        return $this->jsonPayload(['success' => true]);
    }

    public function exportProfile(Request $request): StreamedResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_PROFILES_ACCESS);

        $post = $this->body($request);
        $profileId = $post['profileId'] ?? null;
        $type = $post['type'] ?? null;

        $exportProfilesService = Freeform::getInstance()->exportProfiles;
        $profile = $exportProfilesService->getProfileById($profileId);
        if (!$profile) {
            throw new NotFoundHttpException(Freeform::t('Profile with ID {id} not found', ['id' => $profileId]));
        }

        $form = $profile->getForm();
        $allowed = Freeform::getInstance()->forms->getAllowedReadFormIds();
        if (!$form || !\in_array((int) $form->getId(), array_map('intval', $allowed), true)) {
            abort(403);
        }

        $exporter = $exportProfilesService->createProfileExporter((string) $type, $profile);

        return $exportProfilesService->export($exporter, $form);
    }

    public function saveNotification(Request $request): JsonResponse|RedirectResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE);

        $post = $this->body($request);
        $recipients = $post['recipients'] ?? '';
        $post['recipients'] = json_encode(StringHelper::extractSeparatedValues(\is_string($recipients) ? $recipients : ''));

        $id = $post['notificationId'] ?? null;
        $record = Freeform::getInstance()->exportNotifications->getById($id) ?? new ExportNotificationRecord();
        $record->setAttributes($post);

        if (Freeform::getInstance()->exportNotifications->save($record)) {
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

        $id = $this->body($request)['id'] ?? null;
        Freeform::getInstance()->exportNotifications->deleteById($id);

        return $this->jsonPayload(['success' => true]);
    }

    private function profileForm(ExportProfileModel $model, string $title): Response
    {
        SoftAssetRegistrar::register(
            Craft6CpLegacyAsset::class,
            ExportProfileLegacyAsset::class,
            ExportIndexLegacyAsset::class,
        );

        $freeform = Freeform::getInstance();
        $title .= " ({$model->getForm()->getName()})";

        return $this->renderCpTemplate('freeform/export/profiles/edit', [
            'profile' => $model,
            'title' => $title,
            'formOptionList' => $freeform->forms->getAllFormNames(),
            'statuses' => $freeform->statuses->getAllStatuses(),
            'continueEditingUrl' => 'freeform/export/profiles/{id}',
            'crumbs' => [
                ['label' => 'Freeform', 'url' => Url::cpUrl('freeform')],
                [
                    'label' => Freeform::t('Export Profiles'),
                    'url' => Url::cpUrl('freeform/export/profiles'),
                ],
            ],
        ]);
    }

    private function notificationForm(ExportNotificationRecord $record, string $title): Response
    {
        SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, ExportProfileLegacyAsset::class);

        $service = Freeform::getInstance()->exportProfiles;
        $profiles = $service->getAllProfiles();
        $profileExporterTypes = [];
        foreach ($profiles as $profile) {
            $profileExporterTypes[$profile->id] = $service->getAllowedExporterTypes($profile);
        }

        $selectedProfile = $profiles[$record->profileId] ?? (reset($profiles) ?: null);
        $fileTypeOptions = ['' => Freeform::t('Choose a file type')]
            + ($selectedProfile ? $service->getAllowedExporterTypes($selectedProfile) : []);

        return $this->renderCpTemplate('freeform/export/notifications/edit', [
            'notification' => $record,
            'profileExporterTypes' => $profileExporterTypes,
            'fileTypeOptions' => $fileTypeOptions,
            'title' => $title,
            'continueEditingUrl' => 'freeform/export/notifications/{id}',
            'crumbs' => [
                ['label' => 'Freeform', 'url' => Url::cpUrl('freeform')],
                [
                    'label' => Freeform::t('Export Notifications'),
                    'url' => Url::cpUrl('freeform/export/notifications'),
                ],
            ],
        ]);
    }
}
