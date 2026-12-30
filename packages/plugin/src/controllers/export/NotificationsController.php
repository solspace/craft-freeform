<?php

namespace Solspace\Freeform\controllers\export;

use craft\helpers\UrlHelper;
use Solspace\Freeform\Controllers\BaseController;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;
use Solspace\Freeform\Resources\Bundles\ExportProfileBundle;
use Solspace\Freeform\Resources\Bundles\NotificationEditorBundle;
use Solspace\Freeform\Resources\Bundles\SettingsBundle;
use yii\web\BadRequestHttpException;
use yii\web\HttpException;
use yii\web\Response;

class NotificationsController extends BaseController
{
    public function actionIndex(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_ACCESS);
        $this->view->registerAssetBundle(SettingsBundle::class);

        $profiles = $this->getReadableProfiles();
        $notifications = array_filter(
            $this->getExportNotificationsService()->getAll(),
            static fn (ExportNotificationRecord $notification) => isset($profiles[$notification->profileId]),
        );

        return $this->renderTemplate(
            'freeform/export/notifications',
            ['exportNotifications' => $notifications]
        );
    }

    public function actionCreate(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE);

        $notification = new ExportNotificationRecord();

        return $this->renderEditForm($notification, Freeform::t('Create a new Export Notification'));
    }

    public function actionEdit(int $id): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE);

        $notification = $this->getReadableNotification($id);

        return $this->renderEditForm($notification, $notification->name);
    }

    public function actionSave(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE);
        $this->requirePostRequest();

        $post = $this->request->post();
        $id = $this->request->post('notificationId');
        $advancedTwig = AdvancedTwig::requestedChange($this->request, $post);
        $recipients = $post['recipients'] ?? null;
        unset($post['recipients']);

        [$record, $saved] = \Craft::$app->getDb()->transaction(function () use ($id, $post, $advancedTwig, $recipients): array {
            $record = null === $id ? new ExportNotificationRecord() : $this->getReadableNotification((int) $id, forUpdate: true);
            $record->setAttributes($post);
            if (null !== $advancedTwig) {
                $record->allowAdvancedTwig = $advancedTwig;
            }

            if ($profile = $record->getProfile()) {
                $this->getExportProfileService()->requireReadableForm($profile->formId);
            }

            if (!\is_string($recipients)) {
                throw new BadRequestHttpException(Freeform::t('Enter the email addresses to notify as text.'));
            }
            $record->recipients = json_encode(StringHelper::extractSeparatedValues($recipients));

            return [$record, $this->getExportNotificationsService()->save($record)];
        });

        if ($saved) {
            // Return JSON response if the request is an AJAX request
            if (\Craft::$app->request->isAjax) {
                return $this->asJson(['success' => true]);
            }

            \Craft::$app->session->setSuccess(Freeform::t('Export Notification saved.'));
            \Craft::$app->session->setFlash(Freeform::t('Export Notification saved.'));

            return $this->redirectToPostedUrl($record);
        }

        // Return JSON response if the request is an AJAX request
        if (\Craft::$app->request->isAjax) {
            return $this->asJson(['success' => false]);
        }

        \Craft::$app->session->setError(Freeform::t('Export Notification not saved.'));

        return $this->renderEditForm($record, $record->name);
    }

    public function actionDelete(): Response
    {
        $this->requirePostRequest();
        PermissionHelper::requirePermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE);

        $notification = $this->getReadableNotification((int) \Craft::$app->request->getRequiredBodyParam('id'));
        $this->getExportNotificationsService()->deleteById($notification->id);

        return $this->asJson(['success' => true]);
    }

    private function renderEditForm(ExportNotificationRecord $record, string $title): Response
    {
        $this->view->registerAssetBundle(ExportProfileBundle::class);
        $this->view->registerAssetBundle(NotificationEditorBundle::class);

        $service = $this->getExportProfileService();
        $profiles = $this->getReadableProfiles();
        $profileExporterTypes = [];
        $profileOptions = [];
        foreach ($profiles as $profile) {
            $profileOptions[$profile->id] = $profile->name;
            $profileExporterTypes[$profile->id] = $service->getAllowedExporterTypes($profile);
        }
        $selectedProfile = $profiles[$record->profileId] ?? (reset($profiles) ?: null);
        $fileTypeOptions = ['' => Freeform::t('Choose a file type')]
            + ($selectedProfile ? $service->getAllowedExporterTypes($selectedProfile) : []);

        $canEditAdvancedTwig = AdvancedTwig::canEditSource();
        $advancedTwigReadOnly = [];
        foreach (ExportNotificationRecord::TEMPLATE_FIELDS as $field) {
            $advancedTwigReadOnly[$field] = $record->allowAdvancedTwig && !$canEditAdvancedTwig
                && BasicTwig::requiresAdvancedTemplateEditing($record->getOldAttribute($field), 'export');
        }

        return $this->renderTemplate(
            'freeform/export/notifications/edit',
            [
                'notification' => $record,
                'profileOptions' => $profileOptions,
                'profileExporterTypes' => $profileExporterTypes,
                'fileTypeOptions' => $fileTypeOptions,
                'canChangeAdvancedTwig' => AdvancedTwig::canChange($this->request),
                'canEditAdvancedTwig' => $canEditAdvancedTwig,
                'advancedTwigReadOnly' => $advancedTwigReadOnly,
                'twigSource' => BasicTwig::editorValues($record->getAttributes(ExportNotificationRecord::TEMPLATE_FIELDS)),
                'title' => $title,
                'continueEditingUrl' => 'freeform/export/notifications/{id}',
                'crumbs' => [
                    ['label' => 'Freeform', 'url' => UrlHelper::cpUrl('freeform')],
                    [
                        'label' => Freeform::t('Export Notifications'),
                        'url' => UrlHelper::cpUrl('freeform/export/notifications'),
                    ],
                ],
            ]
        );
    }

    private function getReadableProfiles(): array
    {
        $service = $this->getExportProfileService();
        $formIds = $service->getReadableFormIds();

        return array_filter(
            $service->getAllProfiles(),
            static fn ($profile) => \in_array($profile->formId, $formIds, true),
        );
    }

    private function getReadableNotification(int $id, bool $forUpdate = false): ExportNotificationRecord
    {
        $record = $this->getExportNotificationsService()->getById($id, $forUpdate);
        if (!$record) {
            throw new HttpException(404, Freeform::t('Notification with ID {id} not found', ['id' => $id]));
        }

        $this->getExportProfileService()->requireReadableForm($record->getProfile()?->formId);

        return $record;
    }
}
