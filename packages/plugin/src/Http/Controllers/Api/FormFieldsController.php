<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Solspace\Freeform\Http\Controllers\Concerns\RequiresFormAccess;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoint — form fields list.
 *
 * `GET freeform/api/native/forms/{formId}/fields` mirrors Yii
 * {@see FieldsController::actionGet()} (identical to the
 * layout endpoint). The Yii `fields/<id>` get-one route points at an action that does not exist,
 * so there is nothing to port for it.
 */
final class FormFieldsController
{
    use RequiresFormAccess;

    public function __construct(
        private readonly FormsService $forms,
    ) {}

    public function __invoke(int $formId): JsonResponse
    {
        $this->requireFormAccess($formId);

        $form = $this->forms->getFormById($formId);
        if (!$form) {
            throw new NotFoundHttpException("Form with ID {$formId} not found");
        }

        return response()
            ->json(FormLayoutController::toPayload($form->getLayout()->getFields()))
            ->header('Cache-Control', 'no-store, private')
        ;
    }
}
