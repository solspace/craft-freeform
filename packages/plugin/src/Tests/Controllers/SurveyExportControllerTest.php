<?php

namespace Solspace\Freeform\Tests\Controllers;

use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\Types\Surveys\SurveyPdfRenderer;
use Solspace\Freeform\Http\Controllers\Surveys\ExportController;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

#[CoversClass(ExportController::class)]
class SurveyExportControllerTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith(['pdf'])]
    #[TestWith(['images'])]
    public function testPermissionIsRequiredBeforeProcessingImages(string $export): void
    {
        $controller = new ExportController();
        $request = Request::create('/', 'POST');

        $this->expectException(AccessDeniedHttpException::class);

        PermissionHelper::asAuthenticatedUser(static fn () => match ($export) {
            'pdf' => $controller->pdf($request, new SurveyPdfRenderer()),
            'images' => $controller->images($request),
        }, []);
    }

    public function testArchiveContainsTheOriginalJpeg(): void
    {
        $image = imagecreatetruecolor(1, 1);
        ob_start();
        imagejpeg($image);
        $bytes = ob_get_clean();
        $request = Request::create('/', 'POST', ['imageData' => ['data:image/jpeg;base64,'.base64_encode($bytes)]]);

        $response = (new ExportController())->images($request);

        self::assertSame('application/zip', $response->headers->get('Content-Type'));
        $file = tmpfile();
        self::assertIsResource($file);

        try {
            fwrite($file, $response->getContent());
            $archive = new \ZipArchive();
            self::assertTrue($archive->open(stream_get_meta_data($file)['uri']));

            try {
                self::assertSame($bytes, $archive->getFromName('1_field.jpg'));
            } finally {
                $archive->close();
            }
        } finally {
            fclose($file);
        }
    }

    public function testArchiveRejectsInvalidImages(): void
    {
        $this->expectException(BadRequestHttpException::class);

        (new ExportController())->images(Request::create('/', 'POST', ['imageData' => ['data:image/jpeg;base64,'.base64_encode('plain text')]]));
    }
}
