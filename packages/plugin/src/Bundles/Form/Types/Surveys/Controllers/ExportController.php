<?php

namespace Solspace\Freeform\Bundles\Form\Types\Surveys\Controllers;

use craft\web\Controller;
use Solspace\Freeform\Bundles\Form\Types\Surveys\SurveyPdfRenderer;
use yii\web\BadRequestHttpException;
use yii\web\Response;

class ExportController extends Controller
{
    public function actionPdf(): Response
    {
        $dataUrl = \Craft::$app->getRequest()->getBodyParam('image');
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

        $author = \Craft::$app->getUser()->getIdentity()?->fullName ?? '';
        $pdf = (new SurveyPdfRenderer())->render($image, $author);

        return $this->response->sendContentAsFile($pdf, 'survey-'.date('Y-m-d-His').'.pdf', [
            'mimeType' => 'application/pdf',
        ]);
    }

    public function actionImages(): void
    {
        $images = \Craft::$app->request->post('imageData');

        $zip = new \ZipArchive();

        $tmp = tempnam('.', '');
        $zip->open($tmp, \ZipArchive::CREATE);

        $count = 0;
        foreach ($images as $image) {
            $name = (++$count).'_field.jpg';

            [$_, $encoded] = explode(',', $image);
            $decoded = base64_decode($encoded);

            $zip->addFromString($name, $decoded);
        }

        $zip->close();

        // send the file to the browser as a download
        header('Content-disposition: attachment; filename=download.zip');
        header('Content-type: application/zip');
        readfile($tmp);
    }
}
