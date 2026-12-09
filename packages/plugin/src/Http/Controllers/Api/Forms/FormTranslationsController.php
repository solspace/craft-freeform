<?php

namespace Solspace\Freeform\Http\Controllers\Api\Forms;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Http\Controllers\Concerns\RequiresFormAccess;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoint — stored per-site translations of a form.
 *
 * `GET freeform/api/native/forms/{formId}/translations` mirrors Yii {@see TranslationsController::actionGet()}:
 * `{<siteId>: {siteId, translations}}` (an empty list when nothing is stored), missing form → 404. The Yii
 * controller has **no URL rule** (only reachable through Yii's implicit module routing), and the builder client
 * does not call it, so nothing is rewritten to this route until a client needs it.
 *
 * *Diff:* requires `FORMS_ACCESS` (global or per-form) via {@see RequiresFormAccess}.
 */
final class FormTranslationsController
{
    use RequiresFormAccess;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FormsService $forms,
    ) {}

    public function __invoke(int $formId): Response
    {
        $this->requireFormAccess($formId);

        $form = $this->forms->getFormById($formId);
        if (!$form) {
            throw new NotFoundHttpException("Form with ID {$formId} not found");
        }

        $translations = DB::table('freeform_forms_translations')
            ->select(['siteId', 'translations'])
            ->where('formId', $form->getId())
            ->get()
            ->mapWithKeys(static fn ($row) => [(int) $row->siteId => ['siteId' => (int) $row->siteId, 'translations' => $row->translations]])
            ->all()
        ;

        return $this->jsonPayload($translations);
    }
}
