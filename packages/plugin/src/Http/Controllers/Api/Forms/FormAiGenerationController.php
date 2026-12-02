<?php

namespace Solspace\Freeform\Http\Controllers\Api\Forms;

use Illuminate\Http\Request;
use Solspace\Freeform\Events\Forms\AfterSavePersistFormEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Concerns\TranslatesYiiExceptions;
use Solspace\Freeform\Library\AI\ReferenceFile;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Services\QueuedFormGenerationService;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function CraftCms\Cms\craftAuth;

/**
 * Native Craft 6 CP endpoints — AI form generation.
 *
 *  `GET freeform/api/native/forms/ai-options` → {@see self::options()} enabled AI integrations
 *  `POST freeform/api/native/forms/generate-from-ai` → {@see self::generate()} 201 form / 202 queued state
 *  `GET freeform/api/native/forms/ai-generation-status/{requestId}` → {@see self::status()}
 *  `POST freeform/api/native/forms/ai-generation-progress/{requestId}`→ {@see self::progress()} advances the job
 *
 * Mirror Yii {@see FormsController} (`actionAiOptions`, `actionGenerateFromAi`, `actionAiGenerationStatus`,
 * `actionAiGenerationProgress`): `FORMS_CREATE` + `INTEGRATIONS_ACCESS`; `generate`/`status`/`progress` also
 * need Lite or above. Body is JSON or multipart (`prompt`, `name`, `integrationUid`, `requestId`,
 * `referenceFileCount`, `references[]` files). With a 32-hex `requestId` the request is queued (202 + state);
 * without one the form is generated synchronously (201 + transformed form, `AfterSavePersistFormEvent`
 * dispatched). Validation failures are 400; an unknown generation id is a 404. Responses are `no-store`.
 *
 * Reference uploads are validated by the unchanged {@see ReferenceFile::fromUploads()}, which still takes
 * `yii\web\UploadedFile` — Laravel/Symfony uploads are bridged with {@see self::toYiiUploadConfig()}
 *
 * Dependencies: `Freeform::getInstance()->formGeneration`, `QueuedFormGenerationService` (Craft queue,
 * `craft\elements\User`), `Craft app->getUser()`, `yii\web\UploadedFile`.
 */
final class FormAiGenerationController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RespondsWithSerializedJson;
    use TranslatesYiiExceptions;

    public const REQUEST_ID_PATTERN = '/^[a-f0-9]{32}$/D';

    public function __construct(
        private readonly IntegrationsService $integrations,
        private readonly QueuedFormGenerationService $queuedGeneration,
        private readonly FreeformDispatcher $dispatcher,
    ) {}

    public function options(): Response
    {
        $this->requireAiAccess();

        return $this->jsonPayload($this->integrations->getEnabledAiIntegrationOptions());
    }

    public function generate(Request $request): Response
    {
        $this->requireAiAccess();
        $this->requireLiteOrAbove();

        $multipart = self::isMultipart($request->headers->get('Content-Type'));
        $body = $multipart ? $request->request->all() : $this->body($request);
        $uploads = self::normalizeUploads($request->file('references'));

        if (!$body && $multipart) {
            throw new BadRequestHttpException(Freeform::t('A reference file could not be uploaded. Check the server upload limits and try again.'));
        }

        $input = self::parseInput($body);

        if ('' === $input['prompt'] && !$uploads) {
            throw new BadRequestHttpException(Freeform::t('Prompt is required.'));
        }
        if ('' === $input['integrationUid']) {
            throw new BadRequestHttpException(Freeform::t('AI integration is required.'));
        }
        if (null !== $input['requestId'] && !self::isValidRequestId($input['requestId'])) {
            throw new BadRequestHttpException('Invalid generation request identifier.');
        }

        try {
            return $this->translatingYiiExceptions(fn () => $this->doGenerate($input, $uploads));
        } catch (\InvalidArgumentException|\RuntimeException $exception) {
            if ($exception instanceof HttpExceptionInterface) {
                throw $exception;
            }

            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }
    }

    public function status(string $requestId): Response
    {
        return $this->generationState($requestId, false);
    }

    public function progress(string $requestId): Response
    {
        return $this->generationState($requestId, true);
    }

    public static function isMultipart(?string $contentType): bool
    {
        return str_starts_with(strtolower($contentType ?? ''), 'multipart/form-data');
    }

    public static function isValidRequestId(mixed $requestId): bool
    {
        return \is_string($requestId) && 1 === preg_match(self::REQUEST_ID_PATTERN, $requestId);
    }

    /**
     * Trimmed string fields (`name` stays `null` when absent / not a string); `requestId` and
     * `referenceFileCount` are passed through for the caller to validate.
     *
     * @param array<int|string, mixed> $body
     *
     * @return array{prompt: string, name: ?string, integrationUid: string, requestId: mixed, referenceFileCount: mixed}
     */
    public static function parseInput(array $body): array
    {
        $string = static fn (mixed $value): ?string => \is_string($value) ? trim($value) : null;

        return [
            'prompt' => $string($body['prompt'] ?? null) ?? '',
            'name' => $string($body['name'] ?? null),
            'integrationUid' => $string($body['integrationUid'] ?? null) ?? '',
            'requestId' => $body['requestId'] ?? null,
            'referenceFileCount' => $body['referenceFileCount'] ?? null,
        ];
    }

    /**
     * `$request->file('references')` is a single file, a list (possibly with `null` gaps for empty slots) or `null`.
     *
     * @return list<UploadedFile>
     */
    public static function normalizeUploads(mixed $files): array
    {
        if ($files instanceof UploadedFile) {
            return [$files];
        }

        if (!\is_array($files)) {
            return [];
        }

        return array_values(array_filter($files, static fn (mixed $file): bool => $file instanceof UploadedFile));
    }

    /**
     * `yii\web\UploadedFile` properties for a Symfony upload. Failed uploads carry no temp file, exactly like
     * Yii, so `ReferenceFile::fromUploads()` rejects them with its own message.
     *
     * @return array{name: string, tempName: string, type: string, size: int, error: int}
     */
    public static function toYiiUploadConfig(UploadedFile $file): array
    {
        $error = $file->getError();
        $path = $file->getPathname();
        $usable = \UPLOAD_ERR_OK === $error && is_file($path);

        return [
            'name' => $file->getClientOriginalName(),
            'tempName' => $usable ? $path : '',
            'type' => (string) $file->getClientMimeType(),
            'size' => $usable ? (int) filesize($path) : 0,
            'error' => $usable || \UPLOAD_ERR_OK !== $error ? $error : \UPLOAD_ERR_NO_FILE,
        ];
    }

    /**
     * @param array{prompt: string, name: ?string, integrationUid: string, requestId: mixed, referenceFileCount: mixed} $input
     * @param list<UploadedFile>                                                                                        $uploads
     */
    private function doGenerate(array $input, array $uploads): Response
    {
        $expectedCount = filter_var($input['referenceFileCount'] ?? \count($uploads), \FILTER_VALIDATE_INT);
        if (false === $expectedCount || $expectedCount !== \count($uploads)) {
            throw new \InvalidArgumentException(Freeform::t('A reference file could not be uploaded. Check the server upload limits and try again.'));
        }

        $files = ReferenceFile::fromUploads(array_map(
            static fn (UploadedFile $upload) => new \yii\web\UploadedFile(self::toYiiUploadConfig($upload)),
            $uploads,
        ));

        if (null !== $input['requestId']) {
            $state = $this->queuedGeneration->start(
                (int) craftAuth()->id(),
                $input['requestId'],
                $input['prompt'],
                $input['name'] ?: null,
                $input['integrationUid'],
                $files,
            );

            return $this->jsonPayload($state, 202);
        }

        $generation = Freeform::getInstance()->formGeneration;
        $form = $generation->generate($input['prompt'], $input['name'] ?: null, $input['integrationUid'], referenceFiles: $files);

        $afterEvent = new AfterSavePersistFormEvent((object) ['form' => (object) []], $form->getId());
        $afterEvent->setForm($form);
        $this->dispatcher->dispatch($afterEvent);

        return $this->jsonPayload($generation->transformForm($form), 201);
    }

    private function generationState(string $requestId, bool $advance): Response
    {
        $this->requireAiAccess();
        $this->requireLiteOrAbove();

        try {
            $userId = (int) craftAuth()->id();
            $state = $this->translatingYiiExceptions(
                fn () => $advance
                    ? $this->queuedGeneration->progress($userId, $requestId)
                    : $this->queuedGeneration->status($userId, $requestId),
            );
        } catch (\OutOfBoundsException) {
            throw new NotFoundHttpException('Generation not found.');
        }

        return $this->jsonPayload($state);
    }

    private function requireAiAccess(): void
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_FORMS_CREATE);
        $this->requireFreeformPermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);
    }
}
