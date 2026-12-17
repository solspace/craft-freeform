<?php

namespace Solspace\Freeform\Bundles\Backup\Import;

use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Bundles\Backup\BackupImportPermissions;
use Solspace\Freeform\Bundles\Backup\Export\ExporterInterface;
use Solspace\Freeform\Bundles\Backup\Export\ExpressFormsExporter;
use Solspace\Freeform\Bundles\Backup\Export\FileExportReader;
use Solspace\Freeform\Bundles\Backup\Export\FormieV3Exporter;
use Solspace\Freeform\Library\ServerSentEvents\SSE;

use function CraftCms\Cms\craftAuth;

/**
 * Body of the import event stream (`freeform/api/import`), shared by the native Laravel
 * `StreamedResponse` route and the legacy Yii action. It never `exit`s.
 *
 * Token store is the Yii cache: `freeform-import-{token}` => `['exporter' => class-string, 'options' => array]`
 * (written by `import/prepare`). The token is consumed (deleted) once the stream ran.
 */
class ImportStreamRunner
{
    public const TOKEN_TTL = 30;

    public function __construct(
        private readonly FreeformImporter $importer,
    ) {}

    public static function importKey(string $token): string
    {
        return 'freeform-import-'.craftAuth()->id()."-{$token}";
    }

    /**
     * Validates the cached payload: both keys must be present and the exporter a class name.
     *
     * @return null|array{exporter: class-string<ExporterInterface>, options: array<string, mixed>}
     */
    public static function normalizeConfig(mixed $config): ?array
    {
        if (!\is_array($config)) {
            return null;
        }

        $exporter = $config['exporter'] ?? null;
        // The class name originates from a client-supplied `import/prepare` payload; only exporters may be resolved.
        // The client sends fully qualified names with a leading backslash.
        $exporter = \is_string($exporter) ? ltrim($exporter, '\\') : null;
        if (!\in_array($exporter, [ExpressFormsExporter::class, FileExportReader::class, FormieV3Exporter::class], true)) {
            return null;
        }

        $options = $config['options'] ?? [];

        return ['exporter' => $exporter, 'options' => \is_array($options) ? $options : []];
    }

    public function run(string $token, SSE $sse): void
    {
        $config = self::normalizeConfig(Cache::get(self::importKey($token), false));
        if (!$config) {
            $sse->message('err', 'Invalid or Expired token');
            $sse->message('exit', 'Invalid token');

            return;
        }

        $exporter = null;

        try {
            /** @var ExporterInterface $exporter */
            $exporter = app($config['exporter']);
            $exporter->setOptions($config['options']);
            $dataset = $exporter->collect();
            BackupImportPermissions::requireImportAccess($dataset);

            $sse->message('info', 'Starting import');

            $this->importer->import($dataset, $sse);
        } catch (\Throwable $e) {
            $sse->message('err', $e->getMessage());
            $sse->message('exit', 'done');

            return;
        } finally {
            $exporter?->destruct();
            Cache::forget(self::importKey($token));
        }

        $sse->message('info', 'Done');
        $sse->message('exit', 'done');
    }
}
