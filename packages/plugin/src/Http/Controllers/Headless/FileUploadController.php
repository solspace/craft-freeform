<?php

namespace Solspace\Freeform\Http\Controllers\Headless;

use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Form\Security\FormSecret;
use Solspace\Freeform\Fields\Implementations\Pro\FileDragAndDropField;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\CryptoHelper;
use Solspace\Freeform\Services\FilesService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\Headless\HeadlessResponseHelper;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Headless drag & drop file uploads — port of Yii `api\headless\FileUploadController`.
 *
 *  `POST|OPTIONS freeform/api/native/forms/{handle}/files/{fieldHandle}` → {@see self::upload()}
 *  `POST|OPTIONS freeform/api/native/forms/{handle}/files/{fieldHandle}/delete` → {@see self::delete()}
 *
 * Authorised by the headless submit access of the form, the CSRF token (when Craft CSRF protection is on) and the
 * `X-Freeform-Upload-Token` header / `uploadToken` param that ties uploads to a pending submission.
 *
 * Dependencies: (as the native front-end `Files\FileUploadController`): `FilesService::uploadDragAndDropFile()`
 * (`$_FILES` + `yii\web\UploadedFile`), `craft\elements\Asset`, Craft elements delete, CSRF
 * through the Craft request.
 */
final class FileUploadController extends HeadlessController
{
    public function __construct(
        HeadlessAccessService $access,
        HeadlessResponseHelper $responses,
        FormsService $forms,
        FreeformDispatcher $dispatcher,
        private readonly FilesService $files,
    ) {
        parent::__construct($access, $responses, $forms, $dispatcher);
    }

    /**
     * Header wins over the body param; blank values are ignored and a fresh token is minted.
     *
     * @param null|\Closure(): string $generate
     */
    public static function resolveUploadToken(mixed $header, mixed $bodyParam, ?\Closure $generate = null): string
    {
        foreach ([$header, $bodyParam] as $candidate) {
            if (\is_string($candidate) && '' !== trim($candidate)) {
                return trim($candidate);
            }
        }

        return $generate ? $generate() : CryptoHelper::getUniqueToken(20);
    }

    /**
     * `X-CSRF-Token` header first, then the CSRF body param.
     */
    public static function resolveSubmittedCsrf(mixed $header, mixed $bodyParam): mixed
    {
        return \is_string($header) && '' !== $header ? $header : $bodyParam;
    }

    public function upload(Request $request, string $handle, string $fieldHandle): Response
    {
        return $this->handle($request, $handle, null, function () use ($request, $handle, $fieldHandle) {
            $this->access->requireEnabled();

            $form = $this->requireForm($handle);
            $this->access->requireSubmitAccess($form);
            $this->validateCsrf($request);

            $field = $form->get($fieldHandle);
            if (!$field instanceof FileDragAndDropField) {
                return $this->json(['success' => false, 'message' => 'Invalid file upload field.']);
            }

            $uploadToken = $this->resolveToken($request);
            $form->getProperties()->set(FormSecret::KEY, $uploadToken);

            if (!$field->getAssetSourceId()) {
                return $this->json(['success' => false, 'message' => 'File upload field has no asset source configured.']);
            }

            $totalUploaded = (int) DB::table('freeform_unfinalized_files')
                ->where('fieldHandle', $fieldHandle)
                ->where('formToken', $uploadToken)
                ->count()
            ;

            if ($totalUploaded >= $field->getFileCount()) {
                return $this->json(['success' => false, 'message' => 'Too many files uploaded.']);
            }

            if (!$field->isValid()) {
                return $this->json([
                    'success' => false,
                    'message' => 'File validation failed.',
                    'errors' => $field->getErrors(),
                ]);
            }

            $asset = $this->files->uploadDragAndDropFile($field, $form);
            if (!$asset) {
                return $this->json([
                    'success' => false,
                    'message' => 'Upload failed.',
                    'errors' => $field->getErrors(),
                ]);
            }

            return $this->json([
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
            ], noStore: true);
        });
    }

    public function delete(Request $request, string $handle, string $fieldHandle): Response
    {
        return $this->handle($request, $handle, null, function () use ($request, $handle, $fieldHandle) {
            $this->access->requireEnabled();

            $form = $this->requireForm($handle);
            $this->access->requireSubmitAccess($form);
            $this->validateCsrf($request);

            $field = $form->get($fieldHandle);
            if (!$field instanceof FileDragAndDropField) {
                return $this->json(['success' => false, 'message' => 'Invalid file upload field.']);
            }

            $uploadToken = $this->resolveToken($request);

            $uid = (string) $request->input('id', '');
            if ('' === $uid) {
                throw new BadRequestHttpException('Missing file id.');
            }

            $asset = Asset::find()->uid($uid)->one();
            if (!$asset) {
                return $this->json(['success' => false, 'message' => 'File does not exist.'], 404);
            }

            $uploadedFileExists = DB::table('freeform_unfinalized_files')
                ->where('assetId', $asset->id)
                ->where('formToken', $uploadToken)
                ->where('fieldHandle', $fieldHandle)
                ->exists()
            ;

            if (!$uploadedFileExists) {
                return $this->json(['success' => false, 'message' => 'File does not exist.'], 404);
            }

            if (Elements::deleteElement($asset)) {
                DB::table('freeform_unfinalized_files')
                    ->where('assetId', $asset->id)
                    ->delete()
                ;
            }

            return $this->json(['success' => true], noStore: true);
        });
    }

    private function resolveToken(Request $request): string
    {
        return self::resolveUploadToken(
            $request->headers->get('X-Freeform-Upload-Token'),
            $request->input('uploadToken'),
        );
    }

    private function validateCsrf(Request $request): void
    {
        $tokenName = (string) config('session.csrf_token_name', '_token');
        $submitted = self::resolveSubmittedCsrf(
            $request->headers->get('X-CSRF-Token'),
            $request->input($tokenName),
        );
        $expected = csrf_token();

        if (!\is_string($submitted) || '' === $submitted || !hash_equals($expected, $submitted)) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
    }
}
