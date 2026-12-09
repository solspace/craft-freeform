<?php

namespace Solspace\Freeform\Http\Controllers\Surveys;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Form\Types\Surveys\SurveyPdfRenderer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

use function CraftCms\Cms\craftAuth;

final class ExportController
{
    public function pdf(Request $request, SurveyPdfRenderer $renderer): Response
    {
        $dataUrl = $request->input('image');
        $prefix = 'data:image/png;base64,';
        if (!\is_string($dataUrl) || !str_starts_with($dataUrl, $prefix)) {
            throw new BadRequestHttpException('Expected a PNG image.');
        }

        $bytes = base64_decode(substr($dataUrl, \strlen($prefix)), true);
        if (false === $bytes || !str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            throw new BadRequestHttpException('Expected a PNG image.');
        }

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

    public function images(Request $request): BinaryFileResponse
    {
        $images = $request->input('imageData', []);

        $tmp = tempnam(sys_get_temp_dir(), 'survey_zip_');
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::CREATE);

        $count = 0;
        foreach ($images as $image) {
            $name = (++$count).'_field.jpg';

            [$_, $encoded] = explode(',', (string) $image);
            $decoded = base64_decode($encoded);

            $zip->addFromString($name, $decoded);
        }

        $zip->close();

        return response()->download($tmp, 'download.zip', [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }
}
