<?php

namespace Solspace\Freeform\Http\Controllers\Api\Forms;

use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Transformers\Builder\Form\BuilderDataProvider;
use Solspace\Freeform\Http\Controllers\Concerns\RequiresFormAccess;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoint — everything the builder needs to boot, in one request.
 * `GET freeform/api/native/forms/{id}/builder`.
 *
 * Mirrors Yii `api/FormsController::actionBuilder()`: `FORMS_ACCESS` (global or nested per-form), 404 for a
 * missing form, payload from the unchanged {@see BuilderDataProvider} (`form`, `rules`, `notificationRules`,
 * `notifications`, `integrations`) serialized with the default context, `Cache-Control: no-store, private`.
 *
 * `BuilderDataProvider` and its collaborators are resolved by Laravel autowiring. Dependencies: the
 * providers it composes (ActiveRecord, `Craft app`).
 */
final class FormBuilderController
{
    use RequiresFormAccess;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FormsService $forms,
        private readonly BuilderDataProvider $builderData,
    ) {}

    public function __invoke(int $id): Response
    {
        $this->requireFormAccess($id);

        $form = $this->forms->getFormById($id);
        if (!$form) {
            throw new NotFoundHttpException("Form with ID {$id} not found");
        }

        return $this->serializedJson($this->builderData->getData($form));
    }
}
