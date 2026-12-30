<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Flash;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Cp\BuilderTemplateUsage;
use Solspace\Freeform\Library\Cp\FormTemplateIndex;
use Solspace\Freeform\Library\Cp\NotificationEditPageContext;
use Solspace\Freeform\Library\Cp\NotificationTemplateAssetUsage;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\NotificationEditorLegacyAsset;
use Solspace\Freeform\Library\Resources\NotificationIndexLegacyAsset;
use Solspace\Freeform\Library\Resources\SettingsCardsLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Library\Templates\NotificationTemplateTwig;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Notifications\NotificationDatabaseService;
use Solspace\Freeform\Services\Notifications\NotificationFilesService;
use Solspace\Freeform\Services\Notifications\NotificationsServiceInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class NotificationsPageController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RendersCpTemplates;
    use RespondsWithSerializedJson;

    public const TYPE_DATABASE = 'database';
    public const TYPE_FILES = 'files';

    public static function navigationTarget(string $method): string
    {
        return Settings::EMAIL_TEMPLATE_METHOD_FORM === $method
            ? 'freeform/notifications/form-templates'
            : 'freeform/notifications/shared';
    }

    public function redirectToNav(): RedirectResponse
    {
        $settings = Freeform::getInstance()->settings->getSettingsModel();

        return $this->redirectToCp(self::navigationTarget($settings->emailTemplateMethod));
    }

    public function redirectToShared(): RedirectResponse
    {
        return $this->redirectToCp('freeform/notifications/shared');
    }

    public function redirectToSharedEditor(string $id, string $type): RedirectResponse
    {
        return $this->redirectToCp('freeform/notifications/shared/'.$type.'/'.rawurlencode($id));
    }

    public function sharedIndex(BuilderTemplateUsage $builderUsage, FormsService $forms, NotificationTemplateAssetUsage $assetUsage): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS);

        $settings = Freeform::getInstance()->settings->getSettingsModel();
        $types = NotificationEditPageContext::sharedStorageTypes($settings);
        $editableTypes = NotificationEditPageContext::editableStorageTypes($settings);
        $formNames = $types ? $builderUsage->readableForms() : [];
        $formIds = array_keys($formNames);
        $notifications = $builderUsage->notifications($formIds);
        $saveAndContinue = $builderUsage->saveAndContinue($formIds);
        $editableForms = PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_ACCESS)
            ? array_flip($forms->getAllowedFormIds())
            : [];
        $recordsByType = [];
        foreach ($types as $type) {
            $recordsByType[$type] = self::TYPE_FILES === $type ? $this->filesService()->getAll(false) : $this->databaseService()->getAll(false);
        }
        $assetNames = $assetUsage->assignedNames(array_merge(...array_values($recordsByType)));

        $templates = [];
        $referencedFormIds = [];
        foreach ($recordsByType as $type => $records) {
            foreach ($records as $record) {
                $isFile = self::TYPE_FILES === $type;
                $id = $isFile ? $record->filepath : $record->id;
                $usage = [];
                $formsWithReferences = ($notifications[$id] ?? []) + ($saveAndContinue[$id] ?? []);
                foreach (array_intersect_key($formNames, $formsWithReferences) as $formId => $name) {
                    $referencedFormIds[$formId] = true;
                    $usage[] = [
                        'id' => $formId,
                        'name' => $name,
                        'canOpenBuilder' => isset($editableForms[$formId]),
                        'notifications' => [...($notifications[$id][$formId] ?? []), ...($saveAndContinue[$id][$formId] ?? [])],
                    ];
                }

                $templates[] = [
                    'record' => $record,
                    'type' => $type,
                    'id' => $id,
                    'usage' => $usage,
                    'assets' => NotificationTemplateAssetUsage::references($record, $assetNames),
                    'editId' => $isFile ? rawurlencode($record->filepath) : $record->id,
                    'editable' => \in_array($type, $editableTypes, true),
                ];
            }
        }

        return $this->renderCpScreen('freeform/notifications/shared', [
            'templates' => $templates,
            'formAppearance' => $builderUsage->formAppearance(array_keys($referencedFormIds), withIcons: false),
            'typeBadges' => BuilderTemplateUsage::TYPE_BADGES,
            'settings' => $settings,
            'editableTypes' => $editableTypes,
            'sharedEnabled' => [] !== $types,
        ], $this->registerIndexAssets(...));
    }

    public function formTemplatesIndex(Request $request, FormTemplateIndex $index): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS);

        $variables = $index->variables($request);
        if ('1' === $request->header('X-Freeform-Form-Template-Results')) {
            return $this->renderCpTemplate('freeform/notifications/_form-template-results', $variables);
        }

        return $this->renderCpScreen(
            'freeform/notifications/form-templates',
            $variables,
            $this->registerIndexAssets(...),
        );
    }

    public function sharedCreate(): CpScreenResponse|Response
    {
        $types = $this->requireEditableStorageTypes();
        $settings = Freeform::getInstance()->settings->getSettingsModel();
        $type = \in_array($settings->emailTemplateDefault, $types, true) ? $settings->emailTemplateDefault : $types[0];

        $record = NotificationTemplateRecord::fromTemplateContent($settings->getEmailTemplateContent());
        $record->name = '';
        $record->handle = '';
        $this->applyDefaultSender($record);

        return $this->editForm($record, Freeform::t('New Template'), $type, $types);
    }

    public function redirectToCreate(): RedirectResponse
    {
        return $this->redirectToCp('freeform/notifications/shared/new');
    }

    public function sharedSave(Request $request): CpScreenResponse|JsonResponse|RedirectResponse|Response
    {
        $types = $this->requireEditableStorageTypes();
        $post = $this->body($request);
        $type = $post['storage'] ?? (1 === \count($types) ? $types[0] : null);
        if (!\in_array($type, $types, true) || !empty($post['notificationId'])) {
            $this->accessDenied();
        }

        $service = self::TYPE_FILES === $type ? $this->filesService() : $this->databaseService();

        return $this->saveTemplate($request, $service, $type, $types);
    }

    public function databaseEdit(string $id): CpScreenResponse|Response
    {
        $this->requireSharedStorage(self::TYPE_DATABASE);

        $record = $this->databaseService()->getById($id);
        if (!$record || null !== $record->formId) {
            throw new NotFoundHttpException(Freeform::t('Notification with ID {id} not found', ['id' => $id]));
        }

        return $this->editForm($record, $record->name, self::TYPE_DATABASE);
    }

    public function filesEdit(string $id): CpScreenResponse|Response
    {
        $this->requireSharedStorage(self::TYPE_FILES);

        $record = $this->filesService()->getById($id, false);
        if (!$record) {
            throw new NotFoundHttpException(Freeform::t('Notification with ID {id} not found', ['id' => $id]));
        }

        return $this->editForm($record, $record->name, self::TYPE_FILES);
    }

    public function wrappersIndex(NotificationTemplateAssetUsage $usage): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS);
        $this->registerIndexAssets();

        $wrappers = NotificationWrapperRecord::find()->all();

        return $this->renderCpScreen('freeform/notifications/wrappers', [
            'list' => $wrappers,
            'templateUsage' => $wrappers ? $usage->assignments('wrappers') : [],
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
        $this->requireSharedStorage(self::TYPE_DATABASE);

        return $this->saveTemplate($request, $this->databaseService(), self::TYPE_DATABASE);
    }

    public function filesSave(Request $request): CpScreenResponse|JsonResponse|RedirectResponse|Response
    {
        $this->requireSharedStorage(self::TYPE_FILES);

        return $this->saveTemplate($request, $this->filesService(), self::TYPE_FILES);
    }

    public function databaseDelete(Request $request): JsonResponse
    {
        $this->requireSharedStorage(self::TYPE_DATABASE);

        return $this->deleteTemplate($request, $this->databaseService());
    }

    public function filesDelete(Request $request): JsonResponse
    {
        $this->requireSharedStorage(self::TYPE_FILES);

        return $this->deleteTemplate($request, $this->filesService());
    }

    public function databaseDuplicate(Request $request): JsonResponse
    {
        $this->requireSharedStorage(self::TYPE_DATABASE);

        $id = $this->body($request)['id'] ?? null;
        $notification = $this->databaseService()->getById($id);
        if (!$notification || null !== $notification->formId) {
            return $this->jsonPayload(['success' => false, 'errors' => ['Notification doesn\'t exist']]);
        }

        $record = NotificationTemplateRecord::create();
        $record->setAttributes($notification->getAttributes($record->safeAttributes()));
        $record->allowAdvancedTwig = false;
        $record->sortOrder = $notification->sortOrder;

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

        return $this->jsonPayload(['success' => $record->save(), 'errors' => $record->getErrors()]);
    }

    public function filesDuplicate(Request $request): JsonResponse
    {
        $this->requireSharedStorage(self::TYPE_FILES);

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
        $advancedTwig = NotificationTemplateTwig::requestedChange($post);
        [$record, $saved] = DB::transaction(static function () use ($id, $post, $advancedTwig): array {
            $record = $id ? NotificationWrapperRecord::query()->lockForUpdate()->find($id) : new NotificationWrapperRecord();
            if (!$record) {
                throw new NotFoundHttpException('Notification wrapper not found');
            }

            $record->setAttributes(array_diff_key($post, ['content' => true]));
            $saved = NotificationTemplateTwig::prepare($record, NotificationTemplateTwig::WRAPPER_FIELDS, $post, $advancedTwig)
                && Freeform::getInstance()->notificationWrappers->save($record);

            return [$record, $saved];
        });

        if ($saved) {
            if ($request->ajax()) {
                return $this->jsonPayload(['success' => true]);
            }

            Flash::success(Freeform::t('Notification Template Wrapper saved.'));

            return $this->redirectAfterSave($post['redirect'] ?? null, 'freeform/notifications/wrappers', [
                'id' => $record->id,
            ]);
        }

        if ($request->ajax()) {
            return $this->jsonPayload(['success' => false, 'errors' => $record->getErrors()]);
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
        $clone->setAttributes($record->getAttributes($clone->safeAttributes()));
        $clone->allowAdvancedTwig = false;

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

        return $this->jsonPayload(['success' => $clone->save(), 'errors' => $clone->getErrors()]);
    }

    private function saveTemplate(
        Request $request,
        NotificationsServiceInterface $service,
        string $type,
        array $createTypes = [],
    ): CpScreenResponse|JsonResponse|RedirectResponse|Response {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $post = $this->body($request);
        if (self::TYPE_DATABASE === $type) {
            [$notification, $saved] = DB::transaction(fn (): array => $this->persistTemplate($post, $service, $type));
        } else {
            [$notification, $saved] = $this->persistTemplate($post, $service, $type);
        }

        if ($saved) {
            if ($request->ajax()) {
                return $this->jsonPayload(['success' => true]);
            }

            Flash::success(Freeform::t('Notification saved.'));
            session()->flash(Freeform::t('Notification saved.'), true);

            return $this->redirectAfterSave($post['redirect'] ?? null, 'freeform/notifications/shared', [
                'storage' => $type,
                'id' => $notification->filepath ? rawurlencode($notification->filepath) : $notification->id,
                'filepath' => $notification->filepath,
            ]);
        }

        if ($request->ajax()) {
            return $this->jsonPayload(['success' => false, 'errors' => $notification->getErrors()]);
        }

        Flash::error(Freeform::t('Notification not saved.'));

        return $this->editForm(
            $notification,
            $notification->name ?: Freeform::t('Create a new email notification template'),
            $type,
            $createTypes,
        );
    }

    /** @return array{NotificationTemplateRecord, bool} */
    private function persistTemplate(array $post, NotificationsServiceInterface $service, string $type): array
    {
        $notificationId = $post['notificationId'] ?? null;
        $notification = $notificationId ? $service->getById($notificationId) : NotificationTemplateRecord::create();
        if ($notificationId && self::TYPE_DATABASE === $type && $notification) {
            $notification = NotificationTemplateRecord::query()->lockForUpdate()->find($notification->id);
        }
        if (!$notification || null !== $notification->formId) {
            throw new NotFoundHttpException(Freeform::t('Notification with ID {id} not found', ['id' => $notificationId]));
        }

        $notification->wrapperId = ($post['wrapperId'] ?? null) ?: null;
        $notification->pdfTemplateIds = $post['pdfTemplateIds'] ?? null;
        $notification->name = $post['name'] ?? null;
        $notification->handle = $post['handle'] ?? null;
        $notification->description = $post['description'] ?? null;
        $notification->autoText = (bool) ($post['autoText'] ?? false);
        $notification->includeAttachments = (bool) ($post['includeAttachments'] ?? false);

        if (self::TYPE_DATABASE === $type) {
            $advancedTwig = NotificationTemplateTwig::requestedChange($post);
            if (\is_array($post['presetAssets'] ?? null)) {
                $post['presetAssets'] = json_encode($post['presetAssets'], \JSON_THROW_ON_ERROR);
            }
            if (!NotificationTemplateTwig::prepare($notification, NotificationTemplateTwig::EMAIL_FIELDS, $post, $advancedTwig)) {
                return [$notification, false];
            }
        } else {
            foreach (NotificationTemplateTwig::EMAIL_FIELDS as $field) {
                $notification->setAttribute($field, $post[$field] ?? null);
            }
        }

        if ($service instanceof NotificationFilesService && !$notificationId) {
            $notification->validate(['name', 'subject', 'fromName', 'fromEmail', 'bodyHtml', 'bodyText']);
            $saved = $notification->errors()->isEmpty() && $service->save($notification, replaceExisting: false);
        } else {
            $saved = $service->save($notification);
        }

        return [$notification, $saved];
    }

    private function deleteTemplate(Request $request, NotificationsServiceInterface $service): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $id = $this->body($request)['id'] ?? null;

        $record = $id ? $service->getById($id) : null;

        return $this->jsonPayload(['success' => $record && null === $record->formId && $service->delete($id)]);
    }

    private function editForm(NotificationTemplateRecord $record, string $title, string $type, array $createTypes = []): CpScreenResponse|Response
    {
        return $this->renderCpScreen(
            'freeform/notifications/edit',
            NotificationEditPageContext::variables($record, $title, $type)
            + NotificationTemplateTwig::editorContext($record, NotificationTemplateTwig::EMAIL_FIELDS, self::TYPE_FILES === $type)
            + ['createTypes' => $createTypes],
            static fn () => SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, NotificationEditorLegacyAsset::class, SettingsCardsLegacyAsset::class),
        );
    }

    private function wrapperForm(NotificationWrapperRecord $record, string $title): CpScreenResponse|Response
    {
        return $this->renderCpScreen('freeform/notifications/wrappers/edit', [
            'wrapper' => $record,
            'title' => $title,
        ] + NotificationTemplateTwig::editorContext($record, NotificationTemplateTwig::WRAPPER_FIELDS), static fn () => SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, NotificationEditorLegacyAsset::class));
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

    private function requireEditableStorageTypes(): array
    {
        $types = NotificationEditPageContext::editableStorageTypes(Freeform::getInstance()->settings->getSettingsModel());
        if (!$types) {
            $this->accessDenied();
        }

        return $types;
    }

    private function requireSharedStorage(string $type): void
    {
        if (!\in_array($type, $this->requireEditableStorageTypes(), true)) {
            $this->accessDenied();
        }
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
