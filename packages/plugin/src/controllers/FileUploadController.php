<?php

namespace Solspace\Freeform\controllers;

use craft\db\Query;
use craft\elements\Asset;
use craft\web\UploadedFile;
use Solspace\Freeform\Bundles\Form\Context\Request\EditSubmissionContext;
use Solspace\Freeform\Bundles\Form\Context\Session\SessionContext;
use Solspace\Freeform\Bundles\Form\Security\FormSecret;
use Solspace\Freeform\Fields\Implementations\Pro\FileDragAndDropField;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\FileUploads\ClassicUploadQuota;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\UnfinalizedFileRecord;
use yii\web\BadRequestHttpException;
use yii\web\HttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class FileUploadController extends BaseController
{
    public $enableCsrfValidation = false;
    protected array|bool|int $allowAnonymous = true;

    public function actionGet(): Response
    {
        $this->requirePostRequest();

        $request = \Craft::$app->request;
        $handle = $request->post('handle');

        $form = $this->getVerifiedForm();
        $field = $this->getUploadField($form, $handle);

        if (!$field instanceof FileDragAndDropField) {
            return $this->createErrorResponse(['Invalid field type']);
        }

        $payload = [];
        foreach ($field->getAssets()->all() as $asset) {
            $payload[] = [
                'id' => $asset->uid,
                'name' => $asset->getFilename(),
                'extension' => $asset->getExtension(),
                'size' => $asset->getFormattedSize(1),
                'url' => $asset->getUrl(['width' => 150, 'height' => 150]),
            ];
        }

        return $this->asJson($payload);
    }

    public function actionPost(): Response
    {
        $this->requirePostRequest();
        $request = \Craft::$app->request;
        $handle = $request->post('handle');

        $form = $this->getVerifiedForm();
        $field = $this->getUploadField($form, $handle);

        $token = FormSecret::get($form);

        if (!$field instanceof FileDragAndDropField) {
            return $this->createErrorResponse(['Invalid file upload field used']);
        }

        if (!$token) {
            return $this->createErrorResponse(['Invalid form used']);
        }

        // A repeater's upload allowance spans every row, so lock the entire form token.
        $app = \Craft::$app;
        $lock = 'freeform-classic-file-token-'.hash('sha256', $token);
        $mutex = $app->getMutex();
        if (!$mutex->acquire($lock, 5)) {
            return $this->createErrorResponse(['Another file upload is in progress. Please try again.'], 429);
        }

        try {
            return $app->getDb()->useMaster(fn () => $this->storeUpload($form, $field, $token, $handle));
        } finally {
            $mutex->release($lock);
        }
    }

    public function actionDelete(): Response
    {
        $this->requirePostRequest();

        $form = $this->getVerifiedForm();
        $token = FormSecret::get($form);
        $handle = \Craft::$app->request->post('handle');
        $uid = \Craft::$app->request->post('id');

        if (!\is_string($handle) || !$this->getUploadField($form, $handle) instanceof FileDragAndDropField) {
            return $this->createErrorResponse(['Invalid file upload field used']);
        }

        $asset = Asset::find()->uid($uid)->one();
        if (!$asset) {
            return $this->createErrorResponse(['File doesn\'t exist.']);
        }

        $uploadedFileExists = false;
        $editToken = EditSubmissionContext::getToken($form);
        if ($editToken) {
            $submission = Freeform::getInstance()
                ->submissions
                ->getSubmissionByToken($editToken)
            ;

            if ($submission && (int) $submission->formId === $form->getId()) {
                try {
                    $owner = $this->getUploadField($form, $handle)?->getParentField();
                    if ($owner instanceof RepeaterField) {
                        $repeater = clone $owner;
                        $repeater->setValue($submission->getFormFieldValue($owner));
                        if ($repeater->removeSavedUpload($handle, $asset->id)) {
                            $submission->setFormFieldValues([$owner->getHandle() => $repeater->getValue()], false);
                            $uploadedFileExists = \Craft::$app->elements->saveElement($submission);
                        }
                    }
                    $field = $owner instanceof RepeaterField ? null : $submission->{$handle};
                    if ($field instanceof FileDragAndDropField) {
                        $uploadedAssets = $field->getValue();
                        $uploadedFileExists = \in_array($asset->id, $uploadedAssets, false);

                        if ($uploadedFileExists && $uploadedAssets) {
                            $index = array_search($asset->id, $uploadedAssets, false);
                            unset($uploadedAssets[$index]);
                            $submission->setFormFieldValues([$handle => array_values($uploadedAssets)], false);
                            \Craft::$app->elements->saveElement($submission);
                        }
                    }
                } catch (\Exception $e) {
                }
            }
        }

        if (!$uploadedFileExists && \is_string($token) && '' !== $token) {
            $uploadedFileExists = (bool) (new Query())
                ->select('id')
                ->from(UnfinalizedFileRecord::TABLE)->where([
                    'assetId' => $asset->id,
                    'formToken' => $token,
                    'fieldHandle' => $handle,
                ])
                ->count()
            ;
        }

        if ($uploadedFileExists) {
            if (\Craft::$app->elements->deleteElement($asset)) {
                \Craft::$app->db
                    ->createCommand()
                    ->delete(UnfinalizedFileRecord::TABLE, ['assetId' => $asset->id])
                    ->execute()
                ;
            }

            return $this->asJson(['success' => true]);
        }

        return $this->createErrorResponse(['File doesn\'t exist.']);
    }

    private function storeUpload(Form $form, FileDragAndDropField $field, string $token, string $handle): Response
    {
        $parent = $field->getParentField();
        if ($parent instanceof RepeaterField) {
            $field->validate($form);
            $pattern = addcslashes($parent->getHandle().'[rows][', '%_'.\chr(92))
                .'%'.addcslashes(']['.$field->getUid().']', '%_'.\chr(92));
            $total = (int) (new Query())
                ->from(UnfinalizedFileRecord::TABLE)
                ->where(['formToken' => $token])
                ->andWhere(['like', 'fieldHandle', $pattern, false])
                ->noCache()
                ->count()
            ;
            if ($total >= $parent->getMaximum() * $field->getFileCount()) {
                return $this->createErrorResponse(['Too many files uploaded']);
            }
        }

        $totalUploaded = (int) (new Query())
            ->select('id')
            ->from(UnfinalizedFileRecord::TABLE)
            ->where([
                'fieldHandle' => $handle,
                'formToken' => $token,
            ])
            ->noCache()
            ->count()
        ;

        if ($totalUploaded >= $field->getFileCount()) {
            return $this->createErrorResponse(['Too many files uploaded']);
        }

        if (!$field->isValid()) {
            return $this->createErrorResponse($field->getErrors());
        }

        $upload = UploadedFile::getInstanceByName($field->getHandle(), ensureTempFileExists: false);
        if ($upload && !$upload->getHasError() && ($limited = $this->checkUploadQuota((int) $upload->size))) {
            return $limited;
        }

        $asset = $this->getFilesService()->uploadDragAndDropFile($field, $form);
        if (!$asset) {
            return $this->createErrorResponse($field->getErrors());
        }

        return $this->asJson([
            'id' => $asset->uid,
            'name' => $asset->getFilename(),
            'extension' => $asset->getExtension(),
            'size' => $asset->getFormattedSize(1),
            'preview' => $this->getFilesService()->getOptimizedPhotoPreview($asset, $field),
        ]);
    }

    private function checkUploadQuota(int $bytes): ?Response
    {
        $app = \Craft::$app;
        $userId = $app->getUser()->getId();
        $requester = $userId ? 'user-'.$userId : 'ip-'.$app->getRequest()->getUserIP();
        $settings = $this->getSettingsService()->getSettingsModel();
        $fileLimit = max(1, (int) $settings->classicUploadMaxFiles ?: Settings::DEFAULT_CLASSIC_UPLOAD_MAX_FILES);
        $sizeLimitMiB = min(1048576, max(1, (int) $settings->classicUploadMaxMiB ?: Settings::DEFAULT_CLASSIC_UPLOAD_MAX_MIB));
        $byteLimit = $sizeLimitMiB * 1048576;

        if ($bytes > $byteLimit) {
            return $this->createErrorResponse([Freeform::t('This file exceeds the upload size limit.')], 413);
        }

        try {
            $retryAfter = (new ClassicUploadQuota($app->getCache(), $app->getMutex()))->reserve($requester, $bytes, $fileLimit, $byteLimit);
        } catch (HttpException $exception) {
            return $this->createErrorResponse([Freeform::t('File uploads are temporarily unavailable.')], $exception->statusCode);
        }

        if (!$retryAfter) {
            return null;
        }

        $response = $this->createErrorResponse([Freeform::t('Upload limit reached. Please try again later.')], 429);
        $response->getHeaders()->set('Retry-After', (string) $retryAfter);

        return $response;
    }

    private function getUploadField(Form $form, mixed $handle): ?FileDragAndDropField
    {
        if (!\is_string($handle)) {
            return null;
        }

        $field = $form->get($handle);
        if (!$field) {
            $parent = $form->get(explode('[', $handle, 2)[0]);
            if ($parent instanceof RepeaterField) {
                $field = $parent->getItemUploadField($handle);
            }
        }

        return $field instanceof FileDragAndDropField ? $field : null;
    }

    private function getVerifiedForm(): Form
    {
        $request = \Craft::$app->request;

        $formId = SessionContext::getPostedFormId();
        $form = null === $formId ? null : $this->getFormsService()->getFormById($formId);
        if (!$form) {
            throw new NotFoundHttpException(
                null === $formId
                    ? \Craft::t('freeform', 'Form not found')
                    : \Craft::t('freeform', 'Form with ID {id} not found', ['id' => $formId])
            );
        }

        $handle = $request->post('handle');
        $repeaterLookup = \is_string($handle) && str_contains($handle, '[rows][');
        $form->handleRequest($request, lookupCall: $repeaterLookup);
        if ($form->isFormPosted()) {
            return $form;
        }

        throw new BadRequestHttpException('Invalid form used');
    }

    private function createErrorResponse(array $messages = [], int $statusCode = 400): Response
    {
        $response = $this->asJson([
            'type' => 'field-error',
            'messages' => $messages,
        ]);

        $response->setStatusCode($statusCode);

        return $response;
    }
}
