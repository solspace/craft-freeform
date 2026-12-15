<?php

namespace Solspace\Freeform\Bundles\Backup\Controllers;

use craft\helpers\App;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Backup\BackupImportPermissions;
use Solspace\Freeform\Bundles\Backup\Export\ExporterInterface;
use Solspace\Freeform\Bundles\Backup\Export\ExpressFormsExporter;
use Solspace\Freeform\Bundles\Backup\Export\FileExportReader;
use Solspace\Freeform\Bundles\Backup\Export\FormieV3Exporter;
use Solspace\Freeform\Bundles\Backup\Import\FreeformImporter;
use Solspace\Freeform\Bundles\Backup\Import\ImportFileStorage;
use Solspace\Freeform\controllers\BaseCpApiController;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Exceptions\Api\ApiException;
use Solspace\Freeform\Library\Exceptions\Api\ErrorCollection;
use Solspace\Freeform\Library\Helpers\CryptoHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\ServerSentEvents\SSE;
use yii\web\Response;

class ImportController extends BaseCpApiController
{
    private const EXPORTERS = [ExpressFormsExporter::class, FormieV3Exporter::class, FileExportReader::class];
    private const QUERY_PARAM_SERVER_TOKEN = 'server-token';

    public function actionExpressForms(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);

        $exporter = \Craft::$container->get(ExpressFormsExporter::class);
        $data = $exporter->collectDataPreview();

        return $this->asSerializedJson($data, context: ['preserve_empty_objects' => false]);
    }

    public function actionFormie3(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);

        try {
            $propertyProvider = \Craft::$container->get(PropertyProvider::class);
            $exporter = new FormieV3Exporter($propertyProvider);
            $data = $exporter->collectDataPreview();

            return $this->asSerializedJson($data, context: ['preserve_empty_objects' => false]);
        } catch (\Throwable $e) {
            throw $e;
        }
    }

    public function actionPrepareImport(): Response
    {
        $request = $this->request;

        $this->requirePostRequest();
        $this->requireAcceptsJson();

        $exporter = $this->getAllowedExporter($request->post('exporter'));
        $options = $request->post('options', []);

        $errors = new ErrorCollection();
        if (!$exporter) {
            $errors->add('exporter', 'class', ['An available backup exporter is required']);
        }
        if (!\is_array($options)) {
            $errors->add('exporter', 'options', ['Invalid import options']);
        }
        $missingFile = FileExportReader::class === $exporter && !\is_string($options['fileToken'] ?? null);
        if ($missingFile) {
            $errors->add('exporter', 'fileToken', ['An uploaded backup is required']);
        }
        if (!$exporter || !\is_array($options) || $missingFile) {
            throw new ApiException(400, $errors);
        }

        $this->requireExporterPermission($exporter);
        if (FileExportReader::class === $exporter) {
            $options['fileToken'] = $this->currentUserId().'-'.$options['fileToken'];
        }

        $token = CryptoHelper::getUniqueToken(14);

        \Craft::$app->cache->set(
            'freeform-import-'.$this->currentUserId().'-'.$token,
            [
                'exporter' => $exporter,
                'options' => $options,
            ],
            30
        );

        return $this->asSerializedJson([
            'token' => $token,
        ], 201);
    }

    public function actionPrepareFile(): Response
    {
        $this->requirePostRequest();
        $this->requireExporterPermission(FileExportReader::class);

        $file = $_FILES['file'] ?? null;
        if (!$file) {
            $errors = new ErrorCollection();
            $errors->add('import', 'file', ['File is required']);

            throw new ApiException(400, $errors);
        }

        $token = CryptoHelper::getUniqueToken(14);
        $password = $this->request->post('password');

        $storage = \Craft::$container->get(ImportFileStorage::class);
        $exporter = \Craft::$container->get(FileExportReader::class);
        $userFileToken = $this->currentUserId().'-'.$token;
        $exporter->setOptions(['fileToken' => $userFileToken]);

        try {
            if (\UPLOAD_ERR_OK !== ($file['error'] ?? \UPLOAD_ERR_OK)) {
                throw new \RuntimeException('Failed to upload import file.');
            }

            $storage->store($userFileToken, $file['tmp_name'], $password);
            $preview = $exporter->collectDataPreview();
        } catch (\Throwable $e) {
            $storage->delete($userFileToken);
            $errors = new ErrorCollection();
            $errors->add('import', 'file', [$e->getMessage()]);

            throw new ApiException(403 === $e->getCode() ? 403 : 400, $errors);
        } finally {
            $exporter->release();
        }

        return $this->asSerializedJson(
            [
                'token' => $token,
                'options' => $preview,
            ],
            201,
            ['preserve_empty_objects' => false]
        );
    }

    public function actionImport(): void
    {
        App::maxPowerCaptain();
        $serverToken = $this->request->get(self::QUERY_PARAM_SERVER_TOKEN);

        $sse = new SSE();
        $config = \Craft::$app->cache->get('freeform-import-'.$this->currentUserId().'-'.$serverToken);

        if (!$config) {
            $sse->message('err', 'Invalid or Expired token');
            $sse->message('exit', 'Invalid token');

            return;
        }

        ['exporter' => $exporterClass, 'options' => $options] = $config;
        $this->requireExporterPermission($exporterClass);

        $exporter = null;

        try {
            /** @var ExporterInterface $exporter */
            $exporter = \Craft::$container->get($exporterClass);
            $exporter->setOptions($options);
            $dataset = $exporter->collect();
            BackupImportPermissions::requireImportAccess($dataset);

            $sse->message('info', 'Starting import');

            $importer = \Craft::$container->get(FreeformImporter::class);
            $importer->import($dataset, $sse);
        } catch (\Throwable $e) {
            $sse->message('err', $e->getMessage());
            $sse->message('exit', 'done');

            return;
        } finally {
            $exporter?->destruct();
            \Craft::$app->cache->delete('freeform-import-'.$this->currentUserId().'-'.$serverToken);
        }

        $sse->message('info', 'Done');
        $sse->message('exit', 'done');

        exit;
    }

    private function getAllowedExporter(mixed $exporter): ?string
    {
        if (!\is_string($exporter)) {
            return null;
        }

        $exporter = ltrim($exporter, '\\');

        return \in_array($exporter, self::EXPORTERS, true) ? $exporter : null;
    }

    private function requireExporterPermission(string $exporter): void
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);
        if (FileExportReader::class === $exporter) {
            PermissionHelper::requirePermission(Freeform::PERMISSION_EXPORT_DATA_UTILITY_ACCESS);

            return;
        }

        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_CREATE);
    }

    private function currentUserId(): int
    {
        return (int) \Craft::$app->getUser()->getId();
    }

    private function getImporter(): FreeformImporter
    {
        return \Craft::$container->get(FreeformImporter::class);
    }
}
