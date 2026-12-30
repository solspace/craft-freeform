<?php

namespace Solspace\Freeform\controllers\notifications;

use craft\web\Request;
use Solspace\Freeform\Controllers\BaseController;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\TwigDiagnostics;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Records\PdfTemplateRecord;
use Solspace\Freeform\Resources\Bundles\NotificationEditorBundle;
use Solspace\Freeform\Services\Notifications\NotificationsServiceInterface;
use yii\web\NotFoundHttpException;
use yii\web\Response;

abstract class AbstractNotificationsController extends BaseController
{
    private const TWIG_CONTEXTS = [
        'fromEmail' => 'fromEmail',
        'fromName' => 'fromName',
        'replyToEmail' => 'replyToEmail',
        'replyToName' => TwigDiagnostics::NOTIFICATION,
        'cc' => TwigDiagnostics::NOTIFICATION,
        'bcc' => TwigDiagnostics::NOTIFICATION,
        'subject' => TwigDiagnostics::NOTIFICATION,
        'bodyHtml' => TwigDiagnostics::NOTIFICATION,
        'bodyText' => TwigDiagnostics::NOTIFICATION,
        'presetAssets' => null,
    ];

    private const MULTILINE_TWIG_FIELDS = ['bodyHtml', 'bodyText'];

    abstract public function actionIndex(): Response;

    public function actionSave(): ?Response
    {
        $this->requirePostRequest();
        PermissionHelper::requirePermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $request = \Craft::$app->request;
        $post = $request->post();

        $save = fn (): array => $this->savePostedNotification($request, $post);
        [$notification, $saved] = 'database' === $this->getType()
            ? \Craft::$app->getDb()->transaction($save)
            : $save();

        if ($saved) {
            // Return JSON response if the request is an AJAX request
            if ($request->isAjax) {
                return $this->asJson(['success' => true]);
            }

            \Craft::$app->session->setSuccess(Freeform::t('Notification saved.'));
            \Craft::$app->session->setFlash(Freeform::t('Notification saved.'), true);

            return $this->redirectToPostedUrl($notification);
        }

        // Return JSON response if the request is an AJAX request
        if ($request->isAjax) {
            return $this->asJson(['success' => false]);
        }

        \Craft::$app->session->setError(Freeform::t('Notification not saved.'));

        // Send the event back to the template
        \Craft::$app->urlManager->setRouteParams(
            [
                'notification' => $notification,
                'errors' => $notification->getErrors(),
            ]
        );

        return null;
    }

    public function actionDelete(): Response
    {
        $this->requirePostRequest();
        PermissionHelper::requirePermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $id = \Craft::$app->request->post('id');

        return $this->asJson(['success' => $this->getService()->delete($id)]);
    }

    public function actionRedirectToNav(): Response
    {
        $settings = $this->getSettingsService()->getSettingsModel();
        if (Settings::EMAIL_TEMPLATE_METHOD_FORM === $settings->emailTemplateMethod) {
            return $this->redirect('freeform/notifications/wrappers');
        }

        $hasDatabaseTemplates = Settings::EMAIL_TEMPLATE_STORAGE_TYPE_FILES !== $settings->emailTemplateStorageType;
        $hasFileTemplates = Settings::EMAIL_TEMPLATE_STORAGE_TYPE_DATABASE !== $settings->emailTemplateStorageType;

        return match (true) {
            $hasFileTemplates && AdvancedTwig::canEditSource($settings) => $this->redirect('freeform/notifications/files'),
            $hasDatabaseTemplates => $this->redirect('freeform/notifications/database'),
            default => $this->redirect('freeform/notifications/wrappers'),
        };
    }

    abstract protected function getType(): string;

    abstract protected function getNewOrExistingNotification(mixed $id): NotificationTemplateRecord;

    abstract protected function getService(): NotificationsServiceInterface;

    protected function renderEditForm(
        NotificationTemplateRecord $record,
        string $title
    ): Response {
        PermissionHelper::requirePermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $this->view->registerAssetBundle(NotificationEditorBundle::class);

        $showPresetAssets = true;

        $presetAssets = $record->getPresetAssets();

        // Show Preset Assets field by default, but when we are using a file-based template, we do extra checks
        if ($record->isFileBasedTemplate()) {
            // Check if the Preset Assets value is using Twig tags or using an array of numeric values?
            if (\is_array($presetAssets)) {
                if (\count($presetAssets) > 0) {
                    // If numeric values, show the Preset Assets field
                    $showPresetAssets = (\count(array_filter($presetAssets, 'is_numeric')) > 0);
                } else {
                    // Empty array, so let's show the field
                    $showPresetAssets = true;
                }
            } else {
                // Empty or the Preset Assets value is using Twig tags, so hide the field (set a hidden field to hold the value)d
                $showPresetAssets = false;
            }
        }

        $pdfTemplates = PdfTemplateRecord::find()
            ->select('name')
            ->orderBy('sortOrder')
            ->indexBy('id')
            ->column()
        ;

        $wrappers = ['' => Freeform::t('None')];
        $wrapperRecords = Freeform::getInstance()->notificationWrappers->getAll();
        foreach ($wrapperRecords as $wrapperRecord) {
            $wrappers[$wrapperRecord->id] = $wrapperRecord->name;
        }

        $canEditAdvanced = AdvancedTwig::canEditSource();
        $advancedTwigReadOnly = array_fill_keys(array_keys(self::TWIG_CONTEXTS), false);
        if ('database' === $this->getType() && $record->getAttribute(AdvancedTwig::ATTRIBUTE) && !$canEditAdvanced) {
            foreach (self::TWIG_CONTEXTS as $field => $context) {
                $saved = $record->getOldAttribute($field);
                $advancedTwigReadOnly[$field] = \is_string($saved) && (
                    null === $context ? BasicTwig::isProtected($saved) : BasicTwig::requiresAdvancedTemplateEditing($saved, $context)
                );
            }
        }

        $variables = [
            'notification' => $record,
            'title' => $title,
            'type' => $this->getType(),
            'showPresetAssets' => $showPresetAssets,
            'pdfTemplateOptions' => $pdfTemplates,
            'wrappers' => $wrappers,
            'canChangeAdvancedTwig' => AdvancedTwig::canChange($this->request),
            'canEditAdvancedTwig' => $canEditAdvanced,
            'advancedTwigReadOnly' => $advancedTwigReadOnly,
            'twigSource' => BasicTwig::editorValues($record->getAttributes(array_keys(self::TWIG_CONTEXTS))),
        ];

        return $this->renderTemplate('freeform/notifications/edit', $variables);
    }

    private function savePostedNotification(Request $request, array $post): array
    {
        $notificationId = $post['notificationId'] ?? null;
        $notification = $this->getService()->getById($notificationId) ?? NotificationTemplateRecord::create();
        $database = 'database' === $this->getType();
        if ($database && $notification->id) {
            $notification = NotificationTemplateRecord::findBySql(
                'SELECT * FROM '.NotificationTemplateRecord::TABLE.' WHERE [[id]] = :id FOR UPDATE',
                [':id' => $notification->id],
            )->one() ?? throw new NotFoundHttpException(Freeform::t('Notification not found.'));
        }
        $advanced = $database && null === $notification->formId && (bool) $notification->getAttribute(AdvancedTwig::ATTRIBUTE);

        if ($database && null === $notification->formId) {
            $advancedTwig = AdvancedTwig::requestedChange($request, $post);
            if (null !== $advancedTwig) {
                $notification->setAttribute(AdvancedTwig::ATTRIBUTE, $advancedTwig);
            }
        }

        $notification->wrapperId = $request->post('wrapperId') ?: null;
        $notification->pdfTemplateIds = $request->post('pdfTemplateIds');
        $notification->name = $request->post('name');
        $notification->handle = $request->post('handle');
        $notification->description = $request->post('description');
        $notification->fromEmail = $request->post('fromEmail');
        $notification->fromName = $request->post('fromName');
        $notification->cc = $request->post('cc');
        $notification->bcc = $request->post('bcc');
        $notification->subject = $request->post('subject');
        $notification->replyToName = $request->post('replyToName');
        $notification->replyToEmail = $request->post('replyToEmail');
        $notification->bodyHtml = $request->post('bodyHtml');
        $notification->bodyText = $request->post('bodyText');
        $notification->autoText = (bool) $request->post('autoText');
        $notification->includeAttachments = (bool) $request->post('includeAttachments');
        $notification->presetAssets = $request->post('presetAssets');

        if ($advanced) {
            $canEditAdvanced = AdvancedTwig::canEditSource();
            foreach (self::TWIG_CONTEXTS as $attribute => $context) {
                $old = $notification->getOldAttribute($attribute);
                $value = $notification->getAttribute($attribute);

                try {
                    if ('presetAssets' === $attribute && !\is_string($value)) {
                        if (!$canEditAdvanced && \is_string($old) && BasicTwig::isProtected($old)) {
                            throw new \DomainException(AdvancedTwig::EDIT_DENIED);
                        }
                    } else {
                        $notification->setAttribute($attribute, BasicTwig::prepare($old, $value, $canEditAdvanced, templateContext: $context));
                    }
                } catch (\DomainException|\TypeError $exception) {
                    $locked = !$canEditAdvanced && \is_string($old) && (null === $context
                        ? BasicTwig::isProtected($old)
                        : BasicTwig::requiresAdvancedTemplateEditing($old, $context));
                    if ($locked) {
                        $notification->setAttribute($attribute, $old);
                    }

                    $errors = !$canEditAdvanced && !$locked && \is_string($value)
                        ? BasicTwig::getSandboxErrors(
                            $value,
                            $context ?? TwigDiagnostics::NOTIFICATION,
                            includeLineNumbers: \in_array($attribute, self::MULTILINE_TWIG_FIELDS, true),
                        )
                        : [];
                    $notification->addErrors([$attribute => $errors ?: [
                        Freeform::t($exception instanceof \TypeError ? AdvancedTwig::EDIT_DENIED : $exception->getMessage()),
                    ]]);
                }
            }
        }

        if ($database && (null !== $notification->formId || !$notification->getAttribute(AdvancedTwig::ATTRIBUTE))) {
            $this->validateRestrictedTwig($notification);
        }

        return [$notification, !$notification->hasErrors() && $this->getService()->save($notification)];
    }

    private function validateRestrictedTwig(NotificationTemplateRecord $notification): void
    {
        foreach (self::TWIG_CONTEXTS as $attribute => $context) {
            $source = $notification->getAttribute($attribute);
            if (null === $source || ('presetAssets' === $attribute && \is_array($source))) {
                continue;
            }
            if ('bodyHtml' === $attribute && \is_string($source) && $notification->isAttributeChanged($attribute)) {
                $source = str_replace('&nbsp;', ' ', $source);
            }

            $errors = \is_string($source)
                ? BasicTwig::getSandboxErrors(
                    $source,
                    $context ?? TwigDiagnostics::NOTIFICATION,
                    includeLineNumbers: \in_array($attribute, self::MULTILINE_TWIG_FIELDS, true),
                )
                : [Freeform::t('Enter the notification field as text.')];
            $notification->addErrors([$attribute => $errors]);
        }
    }
}
