<?php

namespace Solspace\Freeform\Bundles\Form\Types\Surveys\Controllers;

use Solspace\Freeform\Bundles\Form\Types\Surveys\Providers\ChartDataProvider;
use Solspace\Freeform\Bundles\Form\Types\Surveys\Survey;
use Solspace\Freeform\controllers\BaseCpApiController;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class SurveysController extends BaseCpApiController
{
    public function actionChartData(string $handle): Response
    {
        $chartDataProvider = \Craft::$container->get(ChartDataProvider::class);
        $form = $this->getForm($handle);

        return $this->asJson($chartDataProvider->get($form));
    }

    public function actionResults(string $handle): Response
    {
        $form = $this->getForm($handle);

        return $this->asJson($form->getSurveyResults());
    }

    private function getForm(string $handle): Survey
    {
        $forms = $this->getFormsService();
        $form = $forms->getFormByHandle($handle);
        if (!$form instanceof Survey) {
            throw new NotFoundHttpException('Form does not exist');
        }

        $allowedIds = array_map('intval', $forms->getAllowedReadFormIds());
        if (!\in_array($form->getId(), $allowedIds, true)) {
            throw new ForbiddenHttpException('User is not permitted to read results for this survey.');
        }

        return $form;
    }
}
