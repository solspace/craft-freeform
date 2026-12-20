<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Flash;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Cp\NotificationEditPageContext;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\NotificationEditorLegacyAsset;
use Solspace\Freeform\Library\Resources\NotificationIndexLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Services\Notifications\NotificationDatabaseService;
use Solspace\Freeform\Services\Notifications\NotificationFilesService;
use Solspace\Freeform\Services\Notifications\NotificationsServiceInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP HTML pages: email notification templates.
 *
 * Port of the Yii `notifications\{Files,Database,Wrappers}Controller` *page* actions and
 * `AbstractNotificationsController::actionRedirectToNav()`. Renders the unchanged
 * `freeform/notifications/…` Twig templates:
 *
 *  `GET …/notifications` → {@see self::redirectToNav()} (wrappers / database / files, per settings)
 *  `GET …/notifications/database` → {@see self::databaseIndex()} (`NOTIFICATIONS_ACCESS`)
 *  `GET …/notifications/database/new` → {@see self::databaseCreate()} (`NOTIFICATIONS_MANAGE`)
 *  `GET …/notifications/database/{id}` → {@see self::databaseEdit()} (`NOTIFICATIONS_MANAGE`; 404 unknown id)
 *  `GET …/notifications/files` → {@see self::filesIndex()} (`NOTIFICATIONS_ACCESS`)
 *  `GET …/notifications/files/new` → {@see self::filesCreate()} (403 unless file templates are editable)
 *  `GET …/notifications/files/{id}` → {@see self::filesEdit()} (403 unless editable; 404 unknown file)
 *  `GET …/notifications/wrappers` → {@see self::wrappersIndex()} (`NOTIFICATIONS_ACCESS`)
 *  `GET …/notifications/wrappers/new` → {@see self::wrappersCreate()} (`NOTIFICATIONS_MANAGE`)
 *  `GET …/notifications/wrappers/{id}` → {@see self::wrappersEdit()} (`NOTIFICATIONS_MANAGE`; 404 unknown id)
 *
 * *Diffs from Yii:* the wrappers pages now have the same `NOTIFICATIONS_ACCESS` / `MANAGE` gates as the
 * database / files pages (Yii had none on the wrappers index / create / edit pages; the wrappers save + delete
 * already required `MANAGE`).
 *
 * Mutations: `save` / `delete` / `duplicate` for files, database, wrappers.
 * Sender dialogue / send → {@see NotificationsSenderController} (submission index tools).
 *
 * index / editor / Craft6 layout assets via {@see SoftAssetRegistrar}.
 */
final class NotificationsPageController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RendersCpTemplates;
    use RespondsWithSerializedJson;

    public const TYPE_DATABASE = 'database';
    public const TYPE_FILES = 'files';

    /**
     * Where `freeform/notifications` lands: wrappers when templates are form-based, otherwise the configured
     * storage type (database / files).
     */
    public static function navigationTarget(string $method, string $storageType): string
    {
        if (Settings::EMAIL_TEMPLATE_METHOD_FORM === $method) {
            return 'freeform/notifications/wrappers';
        }

        return Settings::EMAIL_TEMPLATE_STORAGE_TYPE_DATABASE === $storageType
            ? 'freeform/notifications/database'
            : 'freeform/notifications/files';
    }

    public function redirectToNav(): RedirectResponse
    {
        $settings = Freeform::getInstance()->settings->getSettingsModel();

        return $this->redirectToCp(self::navigationTarget(
            (string) $settings->emailTemplateMethod,
            (string) $settings->emailTemplateStorageType,
        ));
    }

    public function databaseIndex(): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS);
        $this->registerIndexAssets();

        $notifications = NotificationTemplateRecord::find()
            ->indexBy('id')
            ->where(['formId' => null])
            ->all()
        ;

        return $this->renderCpScreen('freeform/notifications/database', [
            'notifications' => $notifications,
            'settings' => Freeform::getInstance()->settings->getSettingsModel(),
            'isFiles' => false,
            'type' => self::TYPE_DATABASE,
        ]);
    }

    public function databaseCreate(): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $date = (new \DateTime())->format('Ymd-His');

        $record = NotificationTemplateRecord::create();
        $record->name = "New Template on {$date}";
        $record->handle = "new-template-{$date}";
        $this->applyDefaultSender($record);

        return $this->editForm($record, Freeform::t('Create a new email notification template'), self::TYPE_DATABASE);
    }

    public function databaseEdit(string $id): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $record = $this->databaseService()->getById($id);
        if (!$record) {
            throw new NotFoundHttpException(Freeform::t('Notification with ID {id} not found', ['id' => $id]));
        }

        return $this->editForm($record, $record->name, self::TYPE_DATABASE);
    }

    public function filesIndex(): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS);
        $this->registerIndexAssets();

        return $this->renderCpScreen('freeform/notifications/files', [
            'notifications' => $this->filesService()->getAll(true),
            'settings' => Freeform::getInstance()->settings->getSettingsModel(),
            'isFiles' => true,
            'type' => self::TYPE_FILES,
        ]);
    }

    public function filesCreate(): CpScreenResponse|RedirectResponse|Response
    {
        if (!$this->filesAreEditable()) {
            throw new AccessDeniedHttpException(Freeform::t('Creating file based notification templates is prohibited'));
        }

        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        if (!Freeform::getInstance()->settings->getSettingsModel()->getAbsoluteEmailTemplateDirectory()) {
            Flash::error(Freeform::t('Choose an email template directory in Template Manager first.'));

            return $this->redirectToCp('freeform/notifications/files');
        }

        $date = (new \DateTime())->format('Ymd-His');
        $handle = "new-template-{$date}";

        $record = $this->filesService()->create($handle);
        $record->name = "New Template on {$date}";
        $record->handle = $handle;
        $this->applyDefaultSender($record);

        return $this->editForm($record, Freeform::t('Create a new email notification template'), self::TYPE_FILES);
    }

    public function filesEdit(string $id): CpScreenResponse|Response
    {
        if (!$this->filesAreEditable()) {
            throw new AccessDeniedHttpException(Freeform::t('Editing file based notifications is prohibited'));
        }

        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $record = $this->filesService()->getById($id, false);
        if (!$record) {
            throw new NotFoundHttpException(Freeform::t('Notification with ID {id} not found', ['id' => $id]));
        }

        return $this->editForm($record, $record->name, self::TYPE_FILES);
    }

    public function wrappersIndex(): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS);
        $this->registerIndexAssets();

        return $this->renderCpScreen('freeform/notifications/wrappers', [
            'list' => NotificationWrapperRecord::find()->all(),
        ]);
    }

    public function wrappersCreate(): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $record = new NotificationWrapperRecord();
        $record->content = <<<'EOT'
            <html lang="en">
                <head></head>
                <body>
                    {{ emailBody }}
                </body>
            </html>
            EOT;

        return $this->wrapperForm($record, Freeform::t('New Wrapper'));
    }

    public function wrappersEdit(int $id): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $record = NotificationWrapperRecord::findOne(['id' => $id]);
        if (!$record) {
            throw new NotFoundHttpException('Notification wrapper not found');
        }

        return $this->wrapperForm($record, $record->name);
    }

    public function databaseSave(Request $request): CpScreenResponse|JsonResponse|RedirectResponse|Response
    {
        return $this->saveTemplate($request, $this->databaseService(), self::TYPE_DATABASE);
    }

    public function filesSave(Request $request): CpScreenResponse|JsonResponse|RedirectResponse|Response
    {
        if (!$this->filesAreEditable()) {
            throw new AccessDeniedHttpException(Freeform::t('Editing file based notifications is prohibited'));
        }

        return $this->saveTemplate($request, $this->filesService(), self::TYPE_FILES);
    }

    public function databaseDelete(Request $request): JsonResponse
    {
        return $this->deleteTemplate($request, $this->databaseService());
    }

    public function filesDelete(Request $request): JsonResponse
    {
        if (!$this->filesAreEditable()) {
            throw new AccessDeniedHttpException(Freeform::t('Deleting file based notifications is prohibited'));
        }

        return $this->deleteTemplate($request, $this->filesService());
    }

    public function databaseDuplicate(Request $request): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $id = $this->body($request)['id'] ?? null;
        $notification = $this->databaseService()->getById($id);
        if (!$notification) {
            return $this->jsonPayload(['success' => false, 'errors' => ['Notification doesn\'t exist']]);
        }

        $record = NotificationTemplateRecord::create();
        $record->setAttributes($notification->getAttributes(), false);
        $record->id = null;
        $record->dateCreated = null;
        $record->dateUpdated = null;
        $record->uid = null;

        while (true) {
            $handle = $record->handle;
            if (preg_match('/-(\d+)$/', $handle, $matches)) {
                $handle = preg_replace('/-\d+$/', '-'.(((int) $matches[1]) + 1), $handle);
            } else {
                $handle .= '-1';
            }
            $record->handle = $handle;
            if (!NotificationTemplateRecord::findOne(['handle' => $handle])) {
                break;
            }
        }

        $record->save();

        return $this->jsonPayload(['success' => true]);
    }

    public function filesDuplicate(Request $request): JsonResponse
    {
        if (!$this->filesAreEditable()) {
            throw new AccessDeniedHttpException(Freeform::t('Duplicating file based notifications is prohibited'));
        }

        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $id = $this->body($request)['id'] ?? null;
        $notification = $this->filesService()->getById($id);
        if (!$notification) {
            return $this->jsonPayload(['success' => false, 'errors' => ['Notification doesn\'t exist']]);
        }

        return $this->jsonPayload(['success' => $this->filesService()->duplicate($notification)]);
    }

    public function wrappersSave(Request $request): CpScreenResponse|JsonResponse|RedirectResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $post = $this->body($request);
        $id = $post['id'] ?? null;
        $record = NotificationWrapperRecord::findOne(['id' => $id]) ?? new NotificationWrapperRecord();
        $record->setAttributes($post);

        if (Freeform::getInstance()->notificationWrappers->save($record)) {
            if ($request->ajax()) {
                return $this->jsonPayload(['success' => true]);
            }

            Flash::success(Freeform::t('Notification Template Wrapper saved.'));

            return $this->redirectAfterSave($post['redirect'] ?? null, 'freeform/notifications/wrappers', [
                'id' => $record->id,
            ]);
        }

        if ($request->ajax()) {
            return $this->jsonPayload(['success' => false]);
        }

        Flash::error(Freeform::t('Notification Template Wrapper not saved.'));

        return $this->wrapperForm($record, $record->name ?: Freeform::t('New Wrapper'));
    }

    public function wrappersDelete(Request $request): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $id = $this->body($request)['id'] ?? null;
        NotificationWrapperRecord::findOne(['id' => $id])?->delete();

        return $this->jsonPayload(['success' => true]);
    }

    public function wrappersDuplicate(Request $request): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $id = $this->body($request)['id'] ?? null;
        $record = NotificationWrapperRecord::findOne(['id' => $id]);
        if (!$record) {
            return $this->jsonPayload(['success' => false, 'errors' => ['Wrapper doesn\'t exist']]);
        }

        $clone = new NotificationWrapperRecord();
        $clone->setAttributes($record->getAttributes(), false);
        $clone->id = null;
        $clone->dateCreated = null;
        $clone->dateUpdated = null;
        $clone->uid = null;

        while (true) {
            $handle = $clone->handle;
            if (preg_match('/-(\d+)$/', $handle, $matches)) {
                $handle = preg_replace('/-\d+$/', '-'.(((int) $matches[1]) + 1), $handle);
            } else {
                $handle .= '-1';
            }
            $clone->handle = $handle;
            if (!NotificationWrapperRecord::findOne(['handle' => $handle])) {
                break;
            }
        }

        $clone->save();

        return $this->jsonPayload(['success' => true]);
    }

    private function saveTemplate(
        Request $request,
        NotificationsServiceInterface $service,
        string $type,
    ): CpScreenResponse|JsonResponse|RedirectResponse|Response {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $post = $this->body($request);
        $notificationId = $post['notificationId'] ?? null;
        $notification = $service->getById($notificationId) ?? NotificationTemplateRecord::create();

        $notification->wrapperId = ($post['wrapperId'] ?? null) ?: null;
        $notification->pdfTemplateIds = $post['pdfTemplateIds'] ?? null;
        $notification->name = $post['name'] ?? null;
        $notification->handle = $post['handle'] ?? null;
        $notification->description = $post['description'] ?? null;
        $notification->fromEmail = $post['fromEmail'] ?? null;
        $notification->fromName = $post['fromName'] ?? null;
        $notification->cc = $post['cc'] ?? null;
        $notification->bcc = $post['bcc'] ?? null;
        $notification->subject = $post['subject'] ?? null;
        $notification->replyToName = $post['replyToName'] ?? null;
        $notification->replyToEmail = $post['replyToEmail'] ?? null;
        $notification->bodyHtml = $post['bodyHtml'] ?? null;
        $notification->bodyText = $post['bodyText'] ?? null;
        $notification->autoText = (bool) ($post['autoText'] ?? false);
        $notification->includeAttachments = (bool) ($post['includeAttachments'] ?? false);
        $notification->presetAssets = $post['presetAssets'] ?? null;

        if ($service->save($notification)) {
            if ($request->ajax()) {
                return $this->jsonPayload(['success' => true]);
            }

            Flash::success(Freeform::t('Notification saved.'));
            session()->flash(Freeform::t('Notification saved.'), true);

            return $this->redirectAfterSave($post['redirect'] ?? null, 'freeform/notifications/'.$type, [
                'id' => $notification->id ?? $notification->filepath,
                'filepath' => $notification->filepath,
            ]);
        }

        if ($request->ajax()) {
            return $this->jsonPayload(['success' => false]);
        }

        Flash::error(Freeform::t('Notification not saved.'));

        return $this->editForm(
            $notification,
            $notification->name ?: Freeform::t('Create a new email notification template'),
            $type,
        );
    }

    private function deleteTemplate(Request $request, NotificationsServiceInterface $service): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $id = $this->body($request)['id'] ?? null;

        return $this->jsonPayload(['success' => $service->delete($id)]);
    }

    private function editForm(NotificationTemplateRecord $record, string $title, string $type): CpScreenResponse|Response
    {
        return $this->renderCpScreen(
            'freeform/notifications/edit',
            NotificationEditPageContext::variables($record, $title, $type),
            static fn () => SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, NotificationEditorLegacyAsset::class),
        );
    }

    private function wrapperForm(NotificationWrapperRecord $record, string $title): CpScreenResponse|Response
    {
        return $this->renderCpScreen('freeform/notifications/wrappers/edit', [
            'wrapper' => $record,
            'title' => $title,
        ], static fn () => SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, NotificationEditorLegacyAsset::class));
    }

    private function registerIndexAssets(): void
    {
        SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, NotificationIndexLegacyAsset::class);
        // CP loads all locale translations via window.Craft.translations.
    }

    private function applyDefaultSender(NotificationTemplateRecord $record): void
    {
        $settings = Freeform::getInstance()->settings->getSettingsModel();

        $record->fromEmail = $settings->defaultFromEmail ?: '{{ general.systemEmail }}';
        $record->fromName = $settings->defaultFromName ?: '{{ general.systemName }}';
    }

    private function filesAreEditable(): bool
    {
        return (bool) Freeform::getInstance()->settings->getSettingsModel()->allowFileTemplateEdit;
    }

    private function databaseService(): NotificationDatabaseService
    {
        return app(NotificationDatabaseService::class);
    }

    private function filesService(): NotificationFilesService
    {
        return app(NotificationFilesService::class);
    }
}
