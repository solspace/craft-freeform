<?php

namespace Solspace\Freeform\Http\Controllers\Files;

use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Form\Context\Request\EditSubmissionContext;
use Solspace\Freeform\Bundles\Form\Context\Session\SessionContext;
use Solspace\Freeform\Bundles\Form\Security\FormSecret;
use Solspace\Freeform\Fields\Implementations\Pro\FileDragAndDropField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Services\FilesService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\SubmissionsService;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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
    ) {}

    public function get(Request $request): JsonResponse
    {
        $handle = (string) $request->input('handle');

        $form = $this->getVerifiedForm();
        $field = $form->get($handle);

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
                'url' => $asset->getUrl(['width' => 150, 'height' => 150]),
            ];
        }

        return self::json($payload);
    }

    public function upload(Request $request): JsonResponse
    {
        $handle = (string) $request->input('handle');

        $form = $this->getVerifiedForm();
        $field = $form->get($handle);

        if (!$field instanceof FileDragAndDropField) {
            return self::errorResponse(['Invalid file upload field used']);
        }

        $token = FormSecret::get($form);

        $totalUploaded = (int) DB::table('freeform_unfinalized_files')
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

    public function delete(Request $request): JsonResponse
    {
        $form = $this->getVerifiedForm();
        $token = FormSecret::get($form);
        $handle = (string) $request->input('handle');
        $uid = $request->input('id');

        $asset = \is_string($uid) && '' !== $uid ? Asset::find()->uid($uid)->one() : null;
        if (!$asset) {
            return self::errorResponse(['File doesn\'t exist.']);
        }

        $uploadedFileExists = false;
        $editToken = EditSubmissionContext::getToken($form);
        if ($editToken) {
            $submission = $this->submissions->getSubmissionByToken($editToken);

            if ($submission) {
                try {
                    $field = $submission->{$handle};
                    if ($field instanceof FileDragAndDropField) {
                        $uploadedAssets = $field->getValue();
                        $uploadedFileExists = \in_array($asset->id, $uploadedAssets, false);

                        if ($uploadedFileExists && $uploadedAssets) {
                            $remaining = self::withoutAssetId($uploadedAssets, (int) $asset->id);
                            $submission->setFormFieldValues([$handle => $remaining], false);
                            Elements::saveElement($submission);
                        }
                    }
                } catch (\Exception) {
                    // Legacy parity: edit-submission detach failures are swallowed.
                }
            }
        }

        if (!$uploadedFileExists) {
            $uploadedFileExists = DB::table('freeform_unfinalized_files')
                ->where('assetId', $asset->id)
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

    private function getVerifiedForm(): Form
    {
        $formId = SessionContext::getPostedFormId();
        $form = $formId ? $this->forms->getFormById($formId) : null;
        if (!$form) {
            // Legacy throws a generic FreeformException (HTTP 500); a missing form is a 404 here.
            throw new NotFoundHttpException(\sprintf('Form with ID %s not found', $formId ?? 'null'));
        }

        $form->handleRequest(request());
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
