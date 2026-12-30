<?php

namespace Solspace\Freeform\Http\Controllers\Files;

use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Fields\Validation\Helpers\FileUploadValidationHelper;
use Solspace\Freeform\Bundles\Form\Context\Request\EditSubmissionContext;
use Solspace\Freeform\Bundles\Form\Context\Session\SessionContext;
use Solspace\Freeform\Bundles\Form\Security\FormSecret;
use Solspace\Freeform\Fields\Implementations\Pro\FileDragAndDropField;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\FileUploads\ClassicUploadQuota;
use Solspace\Freeform\Services\FilesService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\SubmissionsService;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function CraftCms\Cms\craftAuth;

/**
 * Native Craft 6 front-end drag & drop file upload endpoints.
 *
 * compatibility for the Yii `freeform/files`, `freeform/files/upload`, `freeform/files/delete`
 * routes (`controllers/FileUploadController`):
 *
 *  `POST freeform/api/native/files` → {@see self::get()}
 *  `POST freeform/api/native/files/upload` → {@see self::upload()}
 *  `POST freeform/api/native/files/delete` → {@see self::delete()}
 *
 * Anonymous, like the legacy controller: the posted (hashed) form id plus the per-form secret
 * from {@see FormSecret} authorise the request. CSRF is not enforced (legacy parity —
 * `enableCsrfValidation = false`).
 *
 * Request for `Form::handleRequest()`; files still via `$_FILES` / upload APIs.
 *
 * Headless file uploads live on {@see \Solspace\Freeform\Http\Controllers\Headless\FileUploadController}.
 */
final class FileUploadController
{
    public function __construct(
        private readonly FormsService $forms,
        private readonly FilesService $files,
        private readonly SubmissionsService $submissions,
        private readonly ClassicUploadQuota $quota = new ClassicUploadQuota(),
    ) {}

    public function get(Request $request): JsonResponse
    {
        $handle = $request->post('handle');

        $form = $this->getVerifiedForm($request);
        $field = $this->getUploadField($form, $handle);

        if (!$field instanceof FileDragAndDropField) {
            return self::errorResponse(['Invalid field type']);
        }

        $payload = [];
        foreach ($field->getAssets()->all() as $asset) {
            $payload[] = [
                'id' => $asset->uid,
                'name' => $asset->getFilename(),
                'extension' => $asset->getExtension(),
                'size' => $asset->getFormattedSize(1),
                'url' => FilesService::getThumbnailUrl($asset),
            ];
        }

        return self::json($payload);
    }

    public function upload(Request $request): JsonResponse
    {
        $handle = $request->post('handle');

        $form = $this->getVerifiedForm($request);
        $field = $this->getUploadField($form, $handle);

        if (!$field instanceof FileDragAndDropField) {
            return self::errorResponse(['Invalid file upload field used']);
        }

        $token = FormSecret::get($form);
        if (!$token) {
            return self::errorResponse(['Invalid form used']);
        }

        // The count for a repeater spans every row.
        $lock = Cache::lock('freeform-classic-file-token-'.hash('sha256', $token), 120);

        try {
            return $lock->block(5, fn () => $this->storeUpload($request, $form, $field, $token, $handle));
        } catch (LockTimeoutException) {
            return self::errorResponse(['Another file upload is in progress. Please try again.'], 429)
                ->header('Retry-After', '5')
            ;
        }
    }

    public function delete(Request $request): JsonResponse
    {
        $form = $this->getVerifiedForm($request);
        $token = FormSecret::get($form);
        $handle = $request->post('handle');
        $uid = $request->post('id');

        $uploadField = $this->getUploadField($form, $handle);
        if (!$uploadField) {
            return self::errorResponse(['Invalid file upload field used']);
        }

        $asset = \is_string($uid) && '' !== $uid ? Asset::find()->uid($uid)->one() : null;
        if (!$asset) {
            return self::errorResponse(['File doesn\'t exist.']);
        }

        $uploadedFileExists = false;
        $editToken = EditSubmissionContext::getToken($form);
        if ($editToken) {
            $submission = $this->submissions->getSubmissionByToken($editToken);

            if ($submission && (int) $submission->formId === $form->getId()) {
                try {
                    $parent = $uploadField->getParentField();
                    if ($parent instanceof RepeaterField) {
                        $storedRepeater = clone $parent;
                        $storedRepeater->setValue($submission->getFormFieldValue($parent));
                        if ($storedRepeater->removeSavedUpload($handle, (int) $asset->id)) {
                            $submission->setFormFieldValues([$parent->getHandle() => $storedRepeater->getValue()], false);
                            $uploadedFileExists = Elements::saveElement($submission);
                        }
                    } else {
                        $uploadedAssets = (array) $submission->getFormFieldValue($uploadField);
                        $remaining = self::withoutAssetId($uploadedAssets, (int) $asset->id);
                        if (\count($uploadedAssets) !== \count($remaining)) {
                            $submission->setFormFieldValues([$handle => $remaining], false);
                            $uploadedFileExists = Elements::saveElement($submission);
                        }
                    }
                } catch (\Exception) {
                    // A failed detach must not allow a finalized file to be deleted.
                }
            }
        }

        if (!$uploadedFileExists && $token) {
            $uploadedFileExists = DB::table('freeform_unfinalized_files')
                ->where('assetId', $asset->id)
                ->where('fieldHandle', $handle)
                ->where('formToken', $token)
                ->exists()
            ;
        }

        if ($uploadedFileExists) {
            if (Elements::deleteElement($asset)) {
                DB::table('freeform_unfinalized_files')
                    ->where('assetId', $asset->id)
                    ->delete()
                ;
            }

            return self::json(['success' => true]);
        }

        return self::errorResponse(['File doesn\'t exist.']);
    }

    /**
     * Legacy parity: the per-field cap is inclusive of already-uploaded unfinalized files.
     */
    public static function hasReachedFileLimit(int $totalUploaded, int $fileCount): bool
    {
        return $totalUploaded >= $fileCount;
    }

    /**
     * @param array<int|string, mixed> $assetIds
     *
     * @return list<mixed>
     */
    public static function withoutAssetId(array $assetIds, int $assetId): array
    {
        return array_values(array_filter(
            $assetIds,
            static fn (mixed $id): bool => (int) $id !== $assetId,
        ));
    }

    /**
     * @param array<int|string, mixed> $messages
     *
     * @return array{type: string, messages: list<mixed>}
     */
    public static function errorPayload(array $messages): array
    {
        return [
            'type' => 'field-error',
            'messages' => array_values($messages),
        ];
    }

    private function storeUpload(Request $request, Form $form, FileDragAndDropField $field, string $token, string $handle): JsonResponse
    {
        $parent = $field->getParentField();
        if ($parent instanceof RepeaterField) {
            $field->validate($form);
            $pattern = addcslashes($parent->getHandle().'[rows][', '%_'.\chr(92))
                .'%'.addcslashes(']['.$field->getUid().']', '%_'.\chr(92));
            $count = (int) DB::table('freeform_unfinalized_files')
                ->useWritePdo()
                ->where('formToken', $token)
                ->where('fieldHandle', 'like', $pattern)
                ->count()
            ;
            if (self::hasReachedFileLimit($count, $parent->getMaximum() * $field->getFileCount())) {
                return self::errorResponse(['Too many files uploaded']);
            }
        }

        $totalUploaded = (int) DB::table('freeform_unfinalized_files')
            ->useWritePdo()
            ->where('fieldHandle', $handle)
            ->where('formToken', $token)
            ->count()
        ;

        if (self::hasReachedFileLimit($totalUploaded, (int) $field->getFileCount())) {
            return self::errorResponse(['Too many files uploaded']);
        }

        if (!$field->isValid()) {
            return self::errorResponse($field->getErrors());
        }

        $file = FileUploadValidationHelper::getPostedFiles($field->getHandle());
        if (\UPLOAD_ERR_OK === ($file['error'] ?? null)) {
            $settings = Freeform::getInstance()->settings->getSettingsModel();
            $byteLimit = max(1, min(1_048_576, $settings->classicUploadMaxMiB)) * 1_048_576;
            $bytes = max(0, (int) ($file['size'] ?? 0));
            if ($bytes > $byteLimit) {
                return self::errorResponse([Freeform::t('This file exceeds the upload size limit.')], 413);
            }

            $userId = craftAuth()->id();
            $requester = $userId ? 'user-'.$userId : 'ip-'.$request->ip();
            $retryAfter = $this->quota->reserve($requester, $bytes, max(1, $settings->classicUploadMaxFiles), $byteLimit);
            if (null !== $retryAfter) {
                return self::errorResponse([Freeform::t('Upload limit reached. Please try again later.')], 429)
                    ->header('Retry-After', (string) $retryAfter)
                ;
            }
        }

        $asset = $this->files->uploadDragAndDropFile($field, $form);
        if (!$asset) {
            return self::errorResponse($field->getErrors());
        }

        return self::json([
            'id' => $asset->uid,
            'name' => $asset->getFilename(),
            'extension' => $asset->getExtension(),
            'size' => $asset->getFormattedSize(1),
            'preview' => $this->files->getOptimizedPhotoPreview($asset, $field),
        ]);
    }

    private function getUploadField(Form $form, mixed $handle): ?FileDragAndDropField
    {
        if (!\is_string($handle)) {
            return null;
        }

        $field = $form->get($handle);
        if (!$field && str_contains($handle, '[')) {
            $parent = $form->get(explode('[', $handle, 2)[0]);
            if ($parent instanceof RepeaterField) {
                $field = $parent->getItemUploadField($handle);
            }
        }

        return $field instanceof FileDragAndDropField ? $field : null;
    }

    private function getVerifiedForm(Request $request): Form
    {
        $formId = SessionContext::getPostedFormId();
        $form = $formId ? $this->forms->getFormById($formId) : null;
        if (!$form) {
            // Legacy throws a generic FreeformException (HTTP 500); a missing form is a 404 here.
            throw new NotFoundHttpException(\sprintf('Form with ID %s not found', $formId ?? 'null'));
        }

        $handle = $request->post('handle');
        $form->handleRequest($request, lookupCall: \is_string($handle) && str_contains($handle, '[rows]['));
        if ($form->isFormPosted()) {
            return $form;
        }

        throw new BadRequestHttpException('Invalid form used');
    }

    /**
     * @param array<int|string, mixed> $messages
     */
    private static function errorResponse(array $messages, int $status = 400): JsonResponse
    {
        return self::json(self::errorPayload($messages), $status);
    }

    private static function json(mixed $data, int $status = 200): JsonResponse
    {
        return response()
            ->json($data, $status)
            ->header('Cache-Control', 'no-store, private')
        ;
    }
}
