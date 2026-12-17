<?php

namespace Solspace\Freeform\Http\Controllers\Surveys;

use Illuminate\Http\JsonResponse;
use Solspace\Freeform\Bundles\Form\Types\Surveys\Providers\ChartDataProvider;
use Solspace\Freeform\Bundles\Form\Types\Surveys\Survey;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Craft 6 controller for Yii {@see \Solspace\Freeform\Bundles\Form\Types\Surveys\Controllers\SurveysController}.
 */
final class SurveysController
{
    use RespondsWithSerializedJson;

    public function chartData(string $handle): JsonResponse
    {
        $form = $this->getForm($handle);

        return $this->jsonPayload(app(ChartDataProvider::class)->get($form));
    }

    public function results(string $handle): JsonResponse
    {
        return $this->jsonPayload($this->getForm($handle)->getSurveyResults());
    }

    private function getForm(string $handle): Survey
    {
        $form = Freeform::getInstance()->forms->getFormByHandle($handle);
        if (!$form instanceof Survey) {
            throw new NotFoundHttpException('Form does not exist');
        }

        $allowedIds = array_map('intval', Freeform::getInstance()->forms->getAllowedReadFormIds());
        if (!\in_array((int) $form->getId(), $allowedIds, true)) {
            abort(403, 'User is not permitted to read results for this survey.');
        }

        return $form;
    }
}
