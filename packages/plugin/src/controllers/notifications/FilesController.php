<?php

namespace Solspace\Freeform\controllers\notifications;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Resources\Bundles\NotificationIndexBundle;
use Solspace\Freeform\Services\Notifications\NotificationFilesService;
use yii\web\ForbiddenHttpException;
use yii\web\HttpException;
use yii\web\Response;

class FilesController extends AbstractNotificationsController
{
    public function actionIndex(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS);
        $settings = $this->getSettingsService()->getSettingsModel();
        if (!AdvancedTwig::canEditSource($settings)) {
            throw new ForbiddenHttpException(Freeform::t('You don’t have permission to access file-based email templates.'));
        }

        $this->view->registerAssetBundle(NotificationIndexBundle::class);

        return $this->renderTemplate(
            'freeform/notifications/files',
            [
                'notifications' => $this->getService()->getAll(true),
                'settings' => $settings,
                'isFiles' => true,
                'type' => $this->getType(),
            ]
        );
    }

    public function actionCreate(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);
        if (!$this->isEditable()) {
            throw new ForbiddenHttpException(Freeform::t('Creating file based notification templates is prohibited'));
        }

        $settingsModel = Freeform::getInstance()->settings->getSettingsModel();

        $date = (new \DateTime())->format('Ymd-His');
        $name = "new-template-{$date}";

        $record = $this->getService()->create($name);
        $record->name = "New Template on {$date}";
        $record->handle = $name;
        $record->fromEmail = $settingsModel->defaultFromEmail ?: '{{ general.systemEmail }}';
        $record->fromName = $settingsModel->defaultFromName ?: '{{ general.systemName }}';

        $title = Freeform::t('Create a new email notification template');

        return $this->renderEditForm($record, $title);
    }

    public function actionEdit(string $id): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);
        if (!$this->isEditable()) {
            throw new ForbiddenHttpException(Freeform::t('Editing file based notifications is prohibited'));
        }

        $record = $this->getService()->getById($id, false);

        if (!$record) {
            throw new HttpException(
                404,
                Freeform::t('Notification with ID {id} not found', ['id' => $id])
            );
        }

        return $this->renderEditForm($record, $record->name);
    }

    public function actionDuplicate(): Response
    {
        $this->requirePostRequest();
        PermissionHelper::requirePermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);
        if (!$this->isEditable()) {
            throw new ForbiddenHttpException(Freeform::t('Duplicating file based notifications is prohibited'));
        }

        $id = $this->request->post('id');
        $notification = $this->getService()->getById($id);

        if (!$notification) {
            return $this->asJson(['success' => false, 'errors' => ['Notification doesn\'t exist']]);
        }

        return $this->asJson(['success' => $this->getService()->duplicate($notification)]);
    }

    public function actionSave(): ?Response
    {
        $this->requirePostRequest();
        if (!$this->isEditable()) {
            throw new ForbiddenHttpException(Freeform::t('Editing file based notifications is prohibited'));
        }

        return parent::actionSave();
    }

    public function actionDelete(): Response
    {
        if (!$this->isEditable()) {
            throw new ForbiddenHttpException(Freeform::t('Deleting file based notifications is prohibited'));
        }

        return parent::actionDelete();
    }

    protected function getNewOrExistingNotification(mixed $id): NotificationTemplateRecord
    {
        $record = $this->getService()->getById($id);
        if (!$record) {
            $record = NotificationTemplateRecord::create();
        }

        return $record;
    }

    protected function getType(): string
    {
        return 'files';
    }

    protected function getService(): NotificationFilesService
    {
        return \Craft::$container->get(NotificationFilesService::class);
    }

    private function isEditable(): bool
    {
        $settings = $this->getSettingsService()->getSettingsModel();

        return $settings->allowFileTemplateEdit && AdvancedTwig::canEditSource($settings);
    }
}
