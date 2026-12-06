<?php

declare(strict_types=1);

use Dompdf\Dompdf;
use Solspace\Freeform\Bundles\Form\Types\Surveys\Controllers\ExportController;

const PAGE_WIDTH = 595.276;
const PAGE_HEIGHT = 841.890;
const SIDE_MARGIN = 28.35;
const TOP_MARGIN = 28.35;
const BOTTOM_MARGIN = 56.70;
const PRINTABLE_HEIGHT = PAGE_HEIGHT - TOP_MARGIN - BOTTOM_MARGIN;

if (\PHP_SAPI !== 'cli') {
    exit(1);
}

$autoload = getenv('FREEFORM_PDF_AUTOLOAD') ?: dirname(__DIR__, 6).'/vendor/autoload.php';
require $autoload;
require_once __DIR__.'/../../../Bundles/Form/Types/Surveys/Controllers/ExportController.php';

if (($argv[1] ?? null) === '--current') {
    $image = 'data:image/png;base64,'.base64_encode(file_get_contents($argv[2]));
    if (!class_exists('Craft', false)) {
        class Craft
        {
            public static object $app;
        }
    }
    Craft::$app = new class($image) {
        public object $request;

        public function __construct(string $image)
        {
            $this->request = new class($image) {
                public function __construct(private string $image) {}

                public function post(string $key): string
                {
                    if ($key !== 'image') {
                        throw new RuntimeException('Unexpected request parameter.');
                    }

                    return $this->image;
                }
            };
        }

        public function getUser(): object
        {
            return new class {
                public function getIdentity(): object
                {
                    return (object) ['fullName' => 'Survey PDF QA'];
                }
            };
        }
    };

    (new ReflectionClass(ExportController::class))->newInstanceWithoutConstructor()->actionPdf();
}

if (($argv[1] ?? null) === '--candidate') {
    $tmp = $argv[2] ?? '';
    if (!is_dir($tmp) || !is_writable($tmp) || !is_readable($tmp.'/live.png') || !mkdir($tmp.'/candidate')) {
        throw new RuntimeException('Pass a writable directory with live.png and no existing candidate directory.');
    }

    candidate($tmp.'/live.png', $tmp.'/candidate/live.pdf', $tmp.'/candidate', $argv[3] ?? '');
    exit;
}

$tmp = $argv[1] ?? '';
if (!is_dir($tmp) || !is_writable($tmp)) {
    throw new RuntimeException('Pass an existing writable directory.');
}

$tmp = realpath($tmp);
foreach (['current', 'candidate'] as $outputDirectory) {
    if (!mkdir($tmp.'/'.$outputDirectory)) {
        throw new RuntimeException('Use a fresh output directory for the comparison.');
    }
}
$words = dirname((new ReflectionClass(Dompdf::class))->getFileName(), 2).'/lib/fonts/DejaVuSans.ttf';

function survey(string $path, int $width, int $height, bool $translucent, int $sliceHeight, string $font): void
{
    $image = imagecreatetruecolor($width, $height);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    $bg = imagecolorallocatealpha($image, 255, 255, 255, $translucent ? 127 : 0);
    $ink = imagecolorallocate($image, 36, 40, 48);
    $muted = imagecolorallocate($image, 85, 94, 106);
    $chart = imagecolorallocatealpha($image, 48, 106, 185, $translucent ? 30 : 0);
    $accent = imagecolorallocatealpha($image, 226, 83, 74, $translucent ? 13 : 0);
    $grid = imagecolorallocate($image, 209, 217, 226);
    imagefill($image, 0, 0, $bg);
    $scale = $width / 1200;
    $rowHeight = (int) round(184 * $scale);
    for ($row = 0; $row * $rowHeight < $height; ++$row) {
        $y = $row * $rowHeight;
        imageline($image, 0, $y, $width - 1, $y, $grid);
        imagettftext($image, 22 * $scale, 0, (int) (34 * $scale), $y + (int) (46 * $scale), $ink, $font, sprintf('%02d. Survey question - response distribution', $row + 1));
        for ($bar = 0; $bar < 3; ++$bar) {
            $line = $y + (int) ((73 + 30 * $bar) * $scale);
            imagettftext($image, 12 * $scale, 0, (int) (38 * $scale), $line + (int) (12 * $scale), $muted, $font, 'Response '.($bar + 1));
            $start = (int) (180 * $scale);
            $end = (int) ((280 + (($row * 137 + $bar * 229) % 700)) * $scale);
            imagefilledrectangle($image, $start, $line, $end, $line + (int) (15 * $scale), 0 === $bar ? $accent : $chart);
            imagettftext($image, 11 * $scale, 0, $end + (int) (12 * $scale), $line + (int) (12 * $scale), $ink, $font, '42.5%');
        }
    }
    for ($y = $sliceHeight; $y < $height; $y += $sliceHeight) {
        imageline($image, 0, $y - 1, $width - 1, $y - 1, $accent);
        imageline($image, 0, $y, $width - 1, $y, $chart);
    }
    imageline($image, 0, $height - 1, $width - 1, $height - 1, $ink);
    imagepng($image, $path);
}

function candidate(string $source, string $output, string $tmp, string $author = 'Survey PDF QA'): void
{
    $image = imagecreatefrompng($source);
    $width = imagesx($image);
    $height = imagesy($image);

    $pdf = new Dompdf();
    $pdf->setPaper([0, 0, PAGE_WIDTH, PAGE_HEIGHT]);
    $pdf->loadHtml('<html><head><title>Export of data</title></head><body></body></html>');
    $pdf->render();
    $canvas = $pdf->getCanvas();
    if ('' !== $author) {
        $canvas->add_info('Author', $author);
    }
    $pointsPerPixel = (PAGE_WIDTH - 2 * SIDE_MARGIN) / $width;
    $sliceHeight = (int) round(PRINTABLE_HEIGHT / $pointsPerPixel);

    for ($offset = 0, $page = 0; $offset < $height; $offset += $sliceHeight, ++$page) {
        $rows = min($sliceHeight, $height - $offset);
        $slice = imagecrop($image, ['x' => 0, 'y' => $offset, 'width' => $width, 'height' => $rows]);
        $slicePath = $tmp.'/dompdf-slice-'.$page.'.png';
        imagesavealpha($slice, true);
        imagepng($slice, $slicePath);
        if ($page > 0) {
            $canvas->new_page();
        }
        $canvas->line(SIDE_MARGIN, TOP_MARGIN, PAGE_WIDTH - SIDE_MARGIN, TOP_MARGIN, [0, 0, 0], 0.85);
        // A slice rounded up to a whole pixel can exceed TCPDF's printable height.
        $scale = min($pointsPerPixel, PRINTABLE_HEIGHT / $rows);
        $canvas->image($slicePath, SIDE_MARGIN, TOP_MARGIN, $width * $scale, $rows * $scale);
        $canvas->line(SIDE_MARGIN, PAGE_HEIGHT, PAGE_WIDTH - SIDE_MARGIN, PAGE_HEIGHT, [0, 0, 0], 0.85);
    }
    file_put_contents($output, $pdf->output());
}

foreach ([
    ['standard', 1200, 5, 437, false],
    ['high-density', 2160, 6, 869, true],
    ['one-pixel-tail', 1000, 3, 1, false],
    ['rounded-up-slice', 1001, 1, 170, false],
] as [$label, $width, $fullPages, $tailRows, $alpha]) {
    $pointsPerPixel = (PAGE_WIDTH - 2 * SIDE_MARGIN) / $width;
    $sliceHeight = (int) round(PRINTABLE_HEIGHT / $pointsPerPixel);
    $height = $sliceHeight * $fullPages + $tailRows;
    $nativeTmp = $tmp.'/tcpdf-'.$label;
    $prototypeTmp = $tmp.'/dompdf-'.$label;
    mkdir($nativeTmp);
    mkdir($prototypeTmp);
    $source = $tmp.'/'.$label.'.png';
    survey($source, $width, $height, $alpha, $sliceHeight, $words);
    $runner = proc_open([PHP_BINARY, '-d', 'sys_temp_dir='.$nativeTmp, __FILE__, '--current', $source], [0 => ['file', '/dev/null', 'r'], 1 => ['file', $tmp.'/current/'.$label.'.pdf', 'w'], 2 => STDERR], $pipes);
    if (!is_resource($runner) || 0 !== proc_close($runner)) {
        throw new RuntimeException('TCPDF export failed.');
    }
    candidate($source, $tmp.'/candidate/'.$label.'.pdf', $prototypeTmp);
    printf("%s %dx%d %d rows/page\n", $label, $width, $height, $sliceHeight);
}
