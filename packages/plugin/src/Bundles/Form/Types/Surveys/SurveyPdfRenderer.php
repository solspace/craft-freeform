<?php

namespace Solspace\Freeform\Bundles\Form\Types\Surveys;

use Dompdf\Dompdf;
use Illuminate\Filesystem\Filesystem;

final class SurveyPdfRenderer
{
    private const PAGE_WIDTH = 595.276;
    private const PAGE_HEIGHT = 841.890;
    private const SIDE_MARGIN = 28.35;
    private const TOP_MARGIN = 28.35;
    private const BOTTOM_MARGIN = 56.70;
    private const PRINTABLE_HEIGHT = self::PAGE_HEIGHT - self::TOP_MARGIN - self::BOTTOM_MARGIN;

    public function render(\GdImage $image, string $author): string
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $pointsPerPixel = (self::PAGE_WIDTH - 2 * self::SIDE_MARGIN) / $width;
        $sliceHeight = (int) round(self::PRINTABLE_HEIGHT / $pointsPerPixel);

        $pdf = new Dompdf();
        $pdf->setPaper([0, 0, self::PAGE_WIDTH, self::PAGE_HEIGHT]);
        $pdf->loadHtml('<html><head><title>Export of data</title></head><body></body></html>');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        if ('' !== $author) {
            $canvas->add_info('Author', $author);
        }

        $directory = $pdf->getOptions()->getTempDir().'/freeform-survey-'.bin2hex(random_bytes(16));
        $files = new Filesystem();
        if (!$files->makeDirectory($directory, 0700)) {
            throw new \RuntimeException('Could not create a temporary directory for the survey export.');
        }

        try {
            for ($offset = 0; $offset < $height; $offset += $sliceHeight) {
                $rows = min($sliceHeight, $height - $offset);
                $slice = imagecrop($image, ['x' => 0, 'y' => $offset, 'width' => $width, 'height' => $rows]);
                if (false === $slice) {
                    throw new \RuntimeException('Could not crop the survey image.');
                }

                imagesavealpha($slice, true);
                $slicePath = $directory.'/'.$offset.'.png';
                if (!imagepng($slice, $slicePath)) {
                    throw new \RuntimeException('Could not save the survey image slice.');
                }
                unset($slice);

                if ($offset > 0) {
                    $canvas->new_page();
                }

                // Rounding the slice to a whole row can make it taller than the printable area.
                $scale = min($pointsPerPixel, self::PRINTABLE_HEIGHT / $rows);
                $right = self::PAGE_WIDTH - self::SIDE_MARGIN;
                $canvas->line(self::SIDE_MARGIN, self::TOP_MARGIN, $right, self::TOP_MARGIN, [0, 0, 0], 0.85);
                $canvas->image($slicePath, self::SIDE_MARGIN, self::TOP_MARGIN, $width * $scale, $rows * $scale);
                $canvas->line(self::SIDE_MARGIN, self::PAGE_HEIGHT, $right, self::PAGE_HEIGHT, [0, 0, 0], 0.85);
            }

            return $pdf->output();
        } finally {
            $files->deleteDirectory($directory);
        }
    }
}
