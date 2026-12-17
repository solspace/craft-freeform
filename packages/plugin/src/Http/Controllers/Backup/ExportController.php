<?php

namespace Solspace\Freeform\Http\Controllers\Backup;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Bundles\Backup\BackupExportPermissions;
use Solspace\Freeform\Bundles\Backup\Export\ExportStreamRunner;
use Solspace\Freeform\Bundles\Backup\Export\FreeformFormsExporter;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\CryptoHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\ServerSentEvents\SseStreamResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotAcceptableHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 Freeform export (data utility) endpoints.
 *
 * Craft 6 implementation mirroring Yii `Bundles\Backup\Controllers\ExportController`:
 *
 *  `GET freeform/api/native/export/forms/data` → {@see self::preview()}
 *  `POST freeform/api/native/export/forms/init` → {@see self::init()}
 *  `GET freeform/api/native/export/download` → {@see self::download()}
 *  `GET freeform/api/native/export` → {@see self::stream()}
 */
final class ExportController
{
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    private const QUERY_PARAM_SERVER_TOKEN = 'server-token';
    private const TOKEN_TTL = 30;

    public function __construct(
        private readonly FreeformFormsExporter $exporter,
    ) {}

    public function preview(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_DATA_EXPORT);

        return $this->serializedJson(
            $this->exporter->collectDataPreview(),
            context: ['preserve_empty_objects' => false],
        );
    }

    public function init(Request $request): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_DATA_EXPORT);

        if (!self::acceptsJson($request)) {
            throw new NotAcceptableHttpException('Request must accept JSON responses.');
        }

        $token = CryptoHelper::getUniqueToken(14);

        $options = $this->body($request);
        BackupExportPermissions::requireExportAccess($options);
        Cache::put(self::exportKey($token), $options, self::TOKEN_TTL);

        return $this->serializedJson(['token' => $token], 201);
    }

    public function download(Request $request): BinaryFileResponse
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_DATA_EXPORT);

        $serverToken = (string) $request->query(self::QUERY_PARAM_SERVER_TOKEN);
        $file = '' !== $serverToken ? Cache::get(self::exportFileKey($serverToken)) : null;

        if (!$file) {
            throw new NotFoundHttpException('Invalid token');
        }

        if (!file_exists($file)) {
            throw new NotFoundHttpException('File does not exist');
        }

        return response()
            ->download($file, 'export.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend(true)
        ;
    }

    public function stream(Request $request): StreamedResponse
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_DATA_EXPORT);

        $serverToken = (string) $request->query(self::QUERY_PARAM_SERVER_TOKEN);
        $post = '' !== $serverToken
            ? Cache::get(ExportStreamRunner::exportKey($serverToken))
            : null;

        return SseStreamResponse::create(static function ($sse) use ($post): void {
            if (!$post) {
                foreach (SseStreamResponse::invalidTokenEvents('Invalid token', 'error', legacyJson: true) as [$event, $message]) {
                    $sse->message($event, $message);
                }

                return;
            }

            BackupExportPermissions::requireExportAccess($post);
            app(ExportStreamRunner::class)->run($post, $sse);
        });
    }

    public static function exportKey(string $token): string
    {
        return ExportStreamRunner::exportKey($token);
    }

    public static function exportFileKey(string $token): string
    {
        return ExportStreamRunner::exportFileKey($token);
    }

    /**
     * Yii `requireAcceptsJson()` parity: JSON must be explicitly acceptable.
     */
    public static function acceptsJson(Request $request): bool
    {
        return $request->wantsJson() || $request->expectsJson();
    }
}
