<?php

namespace Solspace\Freeform\Http\Controllers\Surveys;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Form\Types\Surveys\SurveyPdfRenderer;
use Solspace\Freeform\Bundles\Form\Types\Surveys\SurveysBundle;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

use function CraftCms\Cms\craftAuth;

final class ExportController
{
    private const MAX_ENCODED_BYTES = 16 * 1024 * 1024;
    private const MAX_IMAGE_PIXELS = 32_000_000;
    private const MAX_ZIP_IMAGES = 250;

    public function pdf(Request $request, SurveyPdfRenderer $renderer): Response
    {
        PermissionHelper::requirePermission(SurveysBundle::PERMISSION_SURVEYS_ACCESS);

        $bytes = $this->decodeImage($request->input('image'), 'image/png', \IMAGETYPE_PNG);
        $image = @imagecreatefromstring($bytes);
        if (false === $image) {
            throw new BadRequestHttpException('Could not read the survey image.');
        }

        $content = $renderer->render($image, craftAuth()->user()?->fullName ?? '');
        $filename = 'survey-'.date('Y-m-d-His').'.pdf';

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function images(Request $request): Response
    {
        PermissionHelper::requirePermission(SurveysBundle::PERMISSION_SURVEYS_ACCESS);

        $images = $request->input('imageData');
        if (!\is_array($images) || !$images || \count($images) > self::MAX_ZIP_IMAGES) {
            throw new BadRequestHttpException('Invalid number of survey images.');
        }

        $path = tempnam(sys_get_temp_dir(), 'survey_zip_');
        if (false === $path) {
            throw new HttpException(500, 'Could not create the survey archive.');
        }

        try {
            $zip = new \ZipArchive();
            if (true !== $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE)) {
                throw new HttpException(500, 'Could not create the survey archive.');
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
                        throw new HttpException(500, 'Could not add a survey image to the archive.');
                    }
                }
            } finally {
                $closed = $zip->close();
            }

            if (!$closed || false === ($archive = file_get_contents($path))) {
                throw new HttpException(500, 'Could not read the survey archive.');
            }

            return response($archive, 200, [
                'Content-Type' => 'application/zip',
                'Content-Disposition' => 'attachment; filename="download.zip"',
            ]);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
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
}
