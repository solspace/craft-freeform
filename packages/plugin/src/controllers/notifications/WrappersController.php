<?php

namespace Solspace\Freeform\controllers\notifications;

use craft\web\Request;
use Solspace\Freeform\controllers\BaseController;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Resources\Bundles\NotificationEditorBundle;
use Solspace\Freeform\Resources\Bundles\NotificationIndexBundle;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class WrappersController extends BaseController
{
    public function actionIndex(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS);

        $this->view->registerAssetBundle(NotificationIndexBundle::class);

        return $this->renderTemplate('freeform/notifications/wrappers', [
            'list' => NotificationWrapperRecord::find()->all(),
        ]);
    }

    public function actionCreate(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $record = new NotificationWrapperRecord();
        $record->content = <<<'EOT'
            <html lang="en">
                <head></head>
                <body>
                    {{ emailBody }}
                </body>
            </html>
            EOT;

        return $this->renderEditForm($record, Freeform::t('New Wrapper'));
    }

    public function actionEdit(int $id): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS);

        $record = NotificationWrapperRecord::findOne(['id' => $id]);
        if (!$record) {
            throw new NotFoundHttpException('Notification wrapper not found');
        }

        return $this->renderEditForm($record, $record->name);
    }

    public function actionDelete(): Response
    {
        $this->requirePostRequest();

        PermissionHelper::requirePermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $request = \Craft::$app->request;
        $id = $request->post('id');

        $record = NotificationWrapperRecord::findOne(['id' => $id]);
        $record?->delete();

        return $this->asJson(['success' => true]);
    }

    public function actionDuplicate(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $this->requirePostRequest();

        $id = $this->request->post('id');
        $record = NotificationWrapperRecord::findOne(['id' => $id]);
        if (!$record) {
            return $this->asJson(['success' => false, 'errors' => ['Wrapper doesn\'t exist']]);
        }

        $clone = new NotificationWrapperRecord();

        $clone->setAttributes($record->getAttributes(), false);
        $clone->id = null;
        $clone->dateCreated = null;
        $clone->dateUpdated = null;
        $clone->uid = null;
        $clone->setAttribute(AdvancedTwig::ATTRIBUTE, false);

        while (true) {
            $handle = $clone->handle;
            if (preg_match('/-(\d+)$/', $handle, $matches)) {
                $number = (int) $matches[1];
                $handle = preg_replace('/-\d+$/', '-'.($number + 1), $handle);
            } else {
                $handle .= '-1';
            }

            $clone->handle = $handle;

            if (!NotificationWrapperRecord::findOne(['handle' => $handle])) {
                break;
            }
        }

        $clone->save();

        return $this->asJson(['success' => true]);
    }

    public function actionSave(): Response
    {
        $this->requirePostRequest();
        PermissionHelper::requirePermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $request = \Craft::$app->request;
        $post = $request->post();

        [$record, $saved] = \Craft::$app->getDb()->transaction(fn (): array => $this->savePostedWrapper($request, $post));

        if ($saved) {
            // Return JSON response if the request is an AJAX request
            if ($request->isAjax) {
                return $this->asJson(['success' => true]);
            }

            \Craft::$app->session->setSuccess(Freeform::t('Notification Template Wrapper saved.'));

            return $this->redirectToPostedUrl($record);
        }

        // Return JSON response if the request is an AJAX request
        if ($request->isAjax) {
            return $this->asJson(['success' => false]);
        }

        \Craft::$app->session->setError(Freeform::t('Notification Template Wrapper not saved.'));

        // Send the event back to the template
        \Craft::$app->urlManager->setRouteParams(['wrapper' => $record]);

        return $this->renderEditForm($record, $record->name);
    }

    private function savePostedWrapper(Request $request, array $post): array
    {
        $id = $post['id'] ?? null;
        $record = $id
            ? NotificationWrapperRecord::findBySql(
                'SELECT * FROM '.NotificationWrapperRecord::TABLE.' WHERE [[id]] = :id FOR UPDATE',
                [':id' => $id],
            )->one()
            : new NotificationWrapperRecord();
        if (!$record) {
            throw new NotFoundHttpException(Freeform::t('Notification wrapper not found.'));
        }

        $advancedTwig = AdvancedTwig::requestedChange($request, $post);
        if ((bool) $record->getAttribute(AdvancedTwig::ATTRIBUTE) && \array_key_exists('content', $post)) {
            try {
                $post['content'] = BasicTwig::prepare($record->content, $post['content'], AdvancedTwig::canEditSource(), templateContext: 'sandbox');
            } catch (\DomainException|\TypeError $exception) {
                if (!AdvancedTwig::canEditSource() && BasicTwig::requiresAdvancedTemplateEditing($record->content)) {
                    unset($post['content']);
                }
                $record->addError('content', Freeform::t($exception instanceof \TypeError ? AdvancedTwig::EDIT_DENIED : $exception->getMessage()));
            }
        }
        $record->setAttributes($post);
        if (null !== $advancedTwig) {
            $record->setAttribute(AdvancedTwig::ATTRIBUTE, $advancedTwig);
        }
        if (!$record->getAttribute(AdvancedTwig::ATTRIBUTE) && null !== $record->content) {
            $errors = \is_string($record->content)
                ? BasicTwig::getSandboxErrors($record->content)
                : [Freeform::t('Enter the wrapper HTML as text.')];
            $record->addErrors(['content' => $errors]);
        }

        return [$record, !$record->hasErrors() && Freeform::getInstance()->notificationWrappers->save($record)];
    }

    private function renderEditForm(NotificationWrapperRecord $record, string $title): Response
    {
        $this->view->registerAssetBundle(NotificationEditorBundle::class);

        return $this->renderTemplate('freeform/notifications/wrappers/edit', [
            'wrapper' => $record,
            'title' => $title,
            'canChangeAdvancedTwig' => AdvancedTwig::canChange($this->request),
            'canEditAdvancedTwig' => AdvancedTwig::canEditSource(),
            'advancedTwigSourceReadOnly' => (bool) $record->getAttribute(AdvancedTwig::ATTRIBUTE) && !AdvancedTwig::canEditSource() && BasicTwig::requiresAdvancedTemplateEditing($record->getOldAttribute('content')),
            'twigSource' => BasicTwig::editorSource($record->content),
        ]);
    }
}
