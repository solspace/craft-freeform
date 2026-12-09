<?php

namespace Solspace\Freeform\Http\Controllers\Surveys;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

use function CraftCms\Cms\craftAuth;

/**
 * Craft 6 controller for Yii {@see \Solspace\Freeform\Bundles\Form\Types\Surveys\Controllers\ExportController}.
 *
 * CP: `POST freeform/export/surveys/pdf|images`.
 */
final class ExportController
{
    public function pdf(Request $request): Response
    {
        $image = $request->input('image');

        [$_, $encoded] = explode(',', (string) $image);
        $decoded = base64_decode($encoded);

        $tmp = tempnam(sys_get_temp_dir(), 'survey_').'.png';
        file_put_contents($tmp, $decoded);

        $src = imagecreatefrompng($tmp);
        $srcWidth = imagesx($src);
        $srcHeight = imagesy($src);

        $pdf = new \TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT);
        $pdf->setAuthor(craftAuth()->user()->fullName);
        $pdf->setTitle('Export of data');
        $pdf->setJPEGQuality(80);

        $margins = $pdf->getMargins();
        $pageWidthMm = $pdf->getPageWidth() - $margins['left'] - $margins['right'];
        $pageHeightMm = $pdf->getPageHeight() - $margins['top'] - $margins['bottom'];

        $pxToMm = $pageWidthMm / $srcWidth;
        $sliceHeightPx = (int) round($pageHeightMm / $pxToMm);

        $offset = 0;

        while ($offset < $srcHeight) {
            $currentSliceHeight = min($sliceHeightPx, $srcHeight - $offset);

            $slice = imagecreatetruecolor($srcWidth, $currentSliceHeight);

            imagealphablending($slice, false);
            imagesavealpha($slice, true);

            $transparent = imagecolorallocatealpha($slice, 0, 0, 0, 127);
            imagefilledrectangle($slice, 0, 0, $srcWidth, $currentSliceHeight, $transparent);

            imagecopy(
                $slice,
                $src,
                0,
                0,
                0,
                $offset,
                $srcWidth,
                $currentSliceHeight
            );

            $slicePath = tempnam(sys_get_temp_dir(), 'slice_').'.png';
            imagepng($slice, $slicePath);
            imagedestroy($slice);

            $pdf->AddPage();
            $pdf->Image(
                $slicePath,
                $margins['left'],
                $margins['top'],
                $pageWidthMm,
                0
            );

            $offset += $currentSliceHeight;
        }

        $pdf->lastPage();

        $filename = 'survey-'.date('Y-m-d-His').'.pdf';
        $content = $pdf->Output($filename, 'S');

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
