<?php

namespace Solspace\Freeform\Bundles\Form\Types\Surveys\Controllers;

use craft\helpers\FileHelper;
use Solspace\Freeform\Bundles\Form\Types\Surveys\SurveyPdfRenderer;
use Solspace\Freeform\Bundles\Form\Types\Surveys\SurveysBundle;
use Solspace\Freeform\controllers\BaseCpApiController;
use yii\web\BadRequestHttpException;
use yii\web\Response;
use yii\web\ServerErrorHttpException;

class ExportController extends BaseCpApiController
{
    private const MAX_ENCODED_BYTES = 16 * 1024 * 1024;
    private const MAX_IMAGE_PIXELS = 32_000_000;
    private const MAX_ZIP_IMAGES = 250;

    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $this->requirePermission(SurveysBundle::PERMISSION_SURVEYS_ACCESS);
        $this->requirePostRequest();

        return true;
    }

    public function actionPdf(): Response
    {
        $bytes = $this->decodeImage($this->request->getBodyParam('image'), 'image/png', \IMAGETYPE_PNG);
        $image = @imagecreatefromstring($bytes);
        if (false === $image) {
            throw new BadRequestHttpException('Could not read the survey image.');
        }

        $author = \Craft::$app->getUser()->getIdentity()?->fullName ?? '';
        $pdf = (new SurveyPdfRenderer())->render($image, $author);

        return $this->response->sendContentAsFile($pdf, 'survey-'.date('Y-m-d-His').'.pdf', [
            'mimeType' => 'application/pdf',
        ]);
    }

    public function actionImages(): Response
    {
        $images = $this->request->getBodyParam('imageData');
        if (!\is_array($images) || !$images || \count($images) > self::MAX_ZIP_IMAGES) {
            throw new BadRequestHttpException('Invalid number of survey images.');
        }

        $directory = $this->createExportDirectory();

        try {
            $path = $directory.'/images.zip';
            $zip = new \ZipArchive();
            if (true !== $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE)) {
                throw new ServerErrorHttpException('Could not create the survey archive.');
            }

            try {
                $remainingBytes = self::MAX_ENCODED_BYTES;
                $index = 0;
                foreach ($images as $image) {
                    if (!\is_string($image) || \strlen($image) > $remainingBytes) {
                        throw new BadRequestHttpException('Invalid survey image or export is too large.');
                    }

                    $remainingBytes -= \strlen($image);
                    $bytes = $this->decodeImage($image, 'image/jpeg', \IMAGETYPE_JPEG);
                    if (!$zip->addFromString((++$index).'_field.jpg', $bytes)) {
                        throw new ServerErrorHttpException('Could not add a survey image to the archive.');
                    }
                }
            } finally {
                $closed = $zip->close();
            }

            if (!$closed || false === ($archive = file_get_contents($path))) {
                throw new ServerErrorHttpException('Could not read the survey archive.');
            }

            return $this->response->sendContentAsFile($archive, 'download.zip', [
                'mimeType' => 'application/zip',
            ]);
        } finally {
            FileHelper::removeDirectory($directory);
        }
    }

    private function decodeImage(mixed $dataUrl, string $mimeType, int $imageType): string
    {
        $prefix = 'data:'.$mimeType.';base64,';
        if (!\is_string($dataUrl) || \strlen($dataUrl) > self::MAX_ENCODED_BYTES || !str_starts_with($dataUrl, $prefix)) {
            throw new BadRequestHttpException('Invalid survey image or export is too large.');
        }

        $bytes = base64_decode(substr($dataUrl, \strlen($prefix)), true);
        $size = false !== $bytes ? @getimagesizefromstring($bytes) : false;
        if (false === $size || $imageType !== $size[2] || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAX_IMAGE_PIXELS) {
            throw new BadRequestHttpException('Invalid survey image or export is too large.');
        }

        // Bound the page count before allocating a full-size GD image.
        if (\IMAGETYPE_PNG === $imageType && $size[1] > 100 * $size[0]) {
            throw new BadRequestHttpException('The survey image is too tall to export as a PDF.');
        }

        return $bytes;
    }

    private function createExportDirectory(): string
    {
        $directory = \Craft::$app->getPath()->getTempPath().'/freeform-survey-'.bin2hex(random_bytes(16));
        if (!FileHelper::createDirectory($directory, 0700)) {
            throw new ServerErrorHttpException('Could not create a temporary directory for the survey export.');
        }

        return $directory;
    }
}
