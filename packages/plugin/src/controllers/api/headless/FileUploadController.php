<?php

namespace Solspace\Freeform\controllers\api\headless;

use craft\db\Query;
use craft\elements\Asset;
use craft\web\Response;
use Solspace\Freeform\Bundles\Form\Security\FormSecret;
use Solspace\Freeform\Fields\Implementations\Pro\FileDragAndDropField;
use Solspace\Freeform\Records\UnfinalizedFileRecord;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;
use yii\web\ServiceUnavailableHttpException;
use yii\web\TooManyRequestsHttpException;

class FileUploadController extends BaseHeadlessController
{
    private const UPLOAD_WINDOW_SECONDS = 600;
    private const MINIMUM_UPLOADS_PER_WINDOW = 120;

    public function actionUpload(string $handle, string $fieldHandle): Response
    {
        $this->requirePostRequest();
        $this->getHeadlessAccessService()->requireEnabled();

        $form = $this->getFormsService()->getFormByHandle($handle);
        if (!$form) {
            throw new NotFoundHttpException(\sprintf('Form "%s" not found.', $handle));
        }

        $this->getHeadlessAccessService()->requireSubmitAccess($form);
        $this->validateCsrf();

        $field = $form->get($fieldHandle);
        if (!$field instanceof FileDragAndDropField) {
            return $this->asHeadlessJson([
                'success' => false,
                'message' => 'Invalid file upload field.',
            ], 400);
        }

        $uploadToken = FormSecret::getHeadlessUploadToken($this->request, $this->request->getBodyParam('uploadToken'));
        $uploadSecret = FormSecret::getHeadlessUploadSecret($form, $uploadToken);
        if (null === $uploadSecret) {
            $uploadToken = FormSecret::issueHeadlessUploadToken($form);
            $uploadSecret = FormSecret::getHeadlessUploadSecret($form, $uploadToken);
        }
        $form->getProperties()->set(FormSecret::KEY, $uploadSecret);

        if (!$field->getAssetSourceId()) {
            return $this->asHeadlessJson([
                'success' => false,
                'message' => 'File upload field has no asset source configured.',
            ], 400);
        }

        if (!$field->isValid()) {
            return $this->asHeadlessJson([
                'success' => false,
                'message' => 'File validation failed.',
                'errors' => $field->getErrors(),
            ], 400);
        }

        $app = \Craft::$app;
        $userId = $app->getUser()->getId();
        $requester = $userId ? 'user-'.$userId : 'ip-'.$this->request->getUserIP();
        $quotaKey = 'freeform-headless-upload-'.hash('sha256', $form->getUid().'|'.$fieldHandle.'|'.$requester);
        $mutex = $app->getMutex();
        if (!$mutex->acquire($quotaKey, 5)) {
            throw new TooManyRequestsHttpException('Another file upload is in progress. Please try again.');
        }

        $tokenLock = 'freeform-headless-file-token-'.hash('sha256', $uploadSecret.'|'.$fieldHandle);
        $tokenLocked = false;

        try {
            $tokenLocked = $mutex->acquire($tokenLock, 5);
            if (!$tokenLocked) {
                throw new TooManyRequestsHttpException('Another file upload is in progress. Please try again.');
            }

            $db = $app->getDb();
            $totalUploaded = (int) $db->useMaster(
                static fn () => (new Query())
                    ->from(UnfinalizedFileRecord::TABLE)
                    ->where([
                        'fieldHandle' => $fieldHandle,
                        'formToken' => $uploadSecret,
                    ])
                    ->noCache()
                    ->count('*', $db)
            );
            if ($totalUploaded >= $field->getFileCount()) {
                return $this->asHeadlessJson([
                    'success' => false,
                    'message' => 'Too many files uploaded.',
                ], 400);
            }

            // This quota keys on the requester so rotating upload tokens cannot reset it.
            $cache = $app->getCache();
            $now = time();
            $quota = $cache->get($quotaKey);
            if (!\is_array($quota) || $quota['expires'] <= $now) {
                $quota = ['count' => 0, 'expires' => $now + self::UPLOAD_WINDOW_SECONDS];
            }

            $limit = max(self::MINIMUM_UPLOADS_PER_WINDOW, $field->getFileCount() * 20);
            if ($quota['count'] >= $limit) {
                $this->response->headers->set('Retry-After', (string) ($quota['expires'] - $now));

                throw new TooManyRequestsHttpException('Too many file uploads. Please try again later.');
            }

            ++$quota['count'];
            if (!$cache->set($quotaKey, $quota, $quota['expires'] - $now)) {
                throw new ServiceUnavailableHttpException('File uploads are temporarily unavailable.');
            }

            $asset = $this->getFilesService()->uploadDragAndDropFile($field, $form);
        } finally {
            if ($tokenLocked) {
                $mutex->release($tokenLock);
            }
            $mutex->release($quotaKey);
        }

        if (!$asset) {
            return $this->asHeadlessJson([
                'success' => false,
                'message' => 'Upload failed.',
                'errors' => $field->getErrors(),
            ], 400);
        }

        $response = $this->asHeadlessJson([
            'success' => true,
            'data' => [
                'id' => $asset->uid,
                'name' => $asset->getFilename(),
                'extension' => $asset->getExtension(),
                'size' => $asset->size,
                'url' => $asset->getUrl(['width' => 150, 'height' => 150]),
            ],
            'meta' => [
                'uploadToken' => $uploadToken,
            ],
        ]);
        $this->getResponseHelper()->applyNoStore($response);

        return $response;
    }

    public function actionDelete(string $handle, string $fieldHandle): Response
    {
        $this->requirePostRequest();
        $this->getHeadlessAccessService()->requireEnabled();

        $form = $this->getFormsService()->getFormByHandle($handle);
        if (!$form) {
            throw new NotFoundHttpException(\sprintf('Form "%s" not found.', $handle));
        }

        $this->getHeadlessAccessService()->requireSubmitAccess($form);
        $this->validateCsrf();

        $field = $form->get($fieldHandle);
        if (!$field instanceof FileDragAndDropField) {
            return $this->asHeadlessJson([
                'success' => false,
                'message' => 'Invalid file upload field.',
            ], 400);
        }

        $uploadToken = FormSecret::getHeadlessUploadToken($this->request, $this->request->getBodyParam('uploadToken'));
        $uploadSecret = FormSecret::getHeadlessUploadSecret($form, $uploadToken);
        if (null === $uploadSecret) {
            throw new BadRequestHttpException('Invalid upload token.');
        }
        $uid = (string) \Craft::$app->getRequest()->getBodyParam('id', '');
        if ('' === $uid) {
            throw new BadRequestHttpException('Missing file id.');
        }

        $asset = Asset::find()->uid($uid)->one();
        if (!$asset) {
            return $this->asHeadlessJson([
                'success' => false,
                'message' => 'File does not exist.',
            ], 404);
        }

        $uploadedFileExists = (bool) (new Query())
            ->select('id')
            ->from(UnfinalizedFileRecord::TABLE)
            ->where([
                'assetId' => $asset->id,
                'formToken' => $uploadSecret,
                'fieldHandle' => $fieldHandle,
            ])
            ->count()
        ;

        if (!$uploadedFileExists) {
            return $this->asHeadlessJson([
                'success' => false,
                'message' => 'File does not exist.',
            ], 404);
        }

        if (\Craft::$app->elements->deleteElement($asset)) {
            \Craft::$app->db
                ->createCommand()
                ->delete(UnfinalizedFileRecord::TABLE, ['assetId' => $asset->id])
                ->execute()
            ;
        }

        $response = $this->asHeadlessJson(['success' => true]);
        $this->getResponseHelper()->applyNoStore($response);

        return $response;
    }

    private function validateCsrf(): void
    {
        $request = \Craft::$app->getRequest();
        if (!$request->enableCsrfValidation) {
            return;
        }

        $submitted = $request->getHeaders()->get('X-CSRF-Token')
            ?: $request->getBodyParam($request->csrfParam);

        if (!$submitted || !$request->validateCsrfToken($submitted)) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
    }
}
