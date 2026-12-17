<?php

namespace Solspace\Freeform\Http\Controllers\Backup;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Bundles\Backup\Export\ExpressFormsExporter;
use Solspace\Freeform\Bundles\Backup\Export\FileExportReader;
use Solspace\Freeform\Bundles\Backup\Export\FormieV3Exporter;
use Solspace\Freeform\Bundles\Backup\Import\ImportFileStorage;
use Solspace\Freeform\Bundles\Backup\Import\ImportStreamRunner;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Exceptions\Api\ApiException;
use Solspace\Freeform\Library\Exceptions\Api\ErrorCollection;
use Solspace\Freeform\Library\Helpers\CryptoHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\ServerSentEvents\SseStreamResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotAcceptableHttpException;

/**
 * Native Craft 6 Freeform import endpoints.
 *
 * Mirrors the JSON parts of Yii `Bundles\Backup\Controllers\ImportController`:
 *
 *  `GET freeform/api/native/import/express-forms/data` → {@see self::expressForms()} (Yii `freeform/import/express-forms/data`)
 *  `GET freeform/api/native/import/formie/v3/data` → {@see self::formie3()} (Yii `freeform/import/formie/v3/data`)
 *  `POST freeform/api/native/import/prepare` → {@see self::prepareImport()} (Yii `freeform/api/import/prepare`)
 *  `POST freeform/api/native/import/file` → {@see self::prepareFile()} (Yii `freeform/api/import/file`)
 *
 * **Not ported:** the SSE stream `freeform/api/import` (`actionImport`, long running, `exit`s the process).
 * Tokens are stored in the Yii cache (`Craft app->cache`, key `freeform-import-{token}` and
 * {@see ImportFileStorage}) so the Yii stream can consume tokens issued here.
 *
 * New permission gate: Yii only required CP access; these require
 * {@see Freeform::PERMISSION_DATA_IMPORT} (the "Import/Export Data Utility" permission).
 * Decide whether to keep it.
 */
final class ImportController
{
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    private const QUERY_PARAM_SERVER_TOKEN = 'server-token';
    private const TOKEN_TTL = 30;

    public function expressForms(): Response
    {
        self::requireAccess();

        return $this->serializedJson(
            app(ExpressFormsExporter::class)->collectDataPreview(),
            context: ['preserve_empty_objects' => false],
        );
    }

    public function formie3(): Response
    {
        self::requireAccess();

        return $this->serializedJson(
            app(FormieV3Exporter::class)->collectDataPreview(),
            context: ['preserve_empty_objects' => false],
        );
    }

    public function prepareImport(Request $request): Response
    {
        self::requireAccess();

        if (!ExportController::acceptsJson($request)) {
            throw new NotAcceptableHttpException('Request must accept JSON responses.');
        }

        $config = ImportStreamRunner::normalizeConfig($this->body($request));

        if (!$config) {
            return $this->errorResponse(400, 'exporter', 'class', ['Exporter is required']);
        }

        $token = CryptoHelper::getUniqueToken(14);

        if (FileExportReader::class === $config['exporter']) {
            $fileToken = $config['options']['fileToken'] ?? null;
            if (!\is_string($fileToken) || !preg_match('/^[a-zA-Z0-9]{14}$/D', $fileToken)) {
                return $this->errorResponse(400, 'import', 'file', ['File token is invalid']);
            }
            $config['options']['fileToken'] = self::importKey($fileToken);
        }

        Cache::put(
            self::importKey($token),
            $config,
            self::TOKEN_TTL,
        );

        return $this->serializedJson(['token' => $token], 201);
    }

    public function prepareFile(Request $request): Response
    {
        self::requireAccess();

        $file = $request->file('file');
        if (!$file) {
            return $this->errorResponse(400, 'import', 'file', ['File is required']);
        }

        $token = CryptoHelper::getUniqueToken(14);
        $password = $request->input('password');
        $userFileToken = self::importKey($token);

        $storage = app(ImportFileStorage::class);
        $reader = app(FileExportReader::class);
        $reader->setOptions(['fileToken' => $userFileToken]);

        try {
            if (!$file->isValid()) {
                throw new \RuntimeException('Failed to upload import file.');
            }

            $storage->store($userFileToken, $file->getPathname(), $password);
            $preview = $reader->collectDataPreview();
        } catch (\Throwable $e) {
            $storage->delete($userFileToken);

            return $this->errorResponse(403 === $e->getCode() ? 403 : 400, 'import', 'file', [$e->getMessage()]);
        } finally {
            $reader->release();
        }

        return $this->serializedJson(
            ['token' => $token, 'options' => $preview],
            201,
            ['preserve_empty_objects' => false],
        );
    }

    public function stream(Request $request): StreamedResponse
    {
        self::requireAccess();

        $serverToken = (string) $request->query(self::QUERY_PARAM_SERVER_TOKEN);

        return SseStreamResponse::create(static function ($sse) use ($serverToken): void {
            app(ImportStreamRunner::class)->run($serverToken, $sse);
        });
    }

    public static function importKey(string $token): string
    {
        return ImportStreamRunner::importKey($token);
    }

    /**
     * Same `{errors: …}` payload the Yii BaseApiController builds from an {@see ApiException}.
     */
    public static function errorPayload(int $status, string $category, string $field, array $messages): array
    {
        $errors = new ErrorCollection();
        $errors->add($category, $field, $messages);

        return ['errors' => (new ApiException($status, $errors))->getErrors()->asArray()];
    }

    private static function requireAccess(): void
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_DATA_IMPORT);
    }

    private function errorResponse(int $status, string $category, string $field, array $messages): Response
    {
        return response(
            json_encode(self::errorPayload($status, $category, $field, $messages)),
            $status,
            ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store, private'],
        );
    }
}
