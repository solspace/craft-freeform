<?php

namespace Solspace\Freeform\controllers;

use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use yii\helpers\Json;
use yii\web\MethodNotAllowedHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class RepeaterController extends BaseController
{
    protected array|bool|int $allowAnonymous = ['sample-values'];

    public function actionSampleValues(string $sampleToken): Response
    {
        if (!$this->request->getIsGet()) {
            throw new MethodNotAllowedHttpException();
        }

        $encrypted = base64_decode($sampleToken, true);
        $reference = false === $encrypted ? false : \Craft::$app->getSecurity()->decryptByKey(
            $encrypted,
            info: RepeaterField::SAMPLE_TOKEN_PURPOSE,
        );
        if (false === $reference) {
            throw new NotFoundHttpException();
        }
        $reference = Json::decode($reference);

        $form = $this->getFormsService()->getFormById($reference['formId'], $reference['site']);
        $repeater = $form?->getLayout()->getField($reference['fieldUid']);
        if (!$repeater instanceof RepeaterField || $form->getDateArchived()) {
            throw new NotFoundHttpException();
        }

        $response = $this->asJson(['values' => (object) $repeater->generateFakerValues()]);
        $response->getHeaders()->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
