<?php

namespace Solspace\Freeform\Http\Controllers\Api\Fields;

use Solspace\Freeform\Bundles\Transformers\Builder\Form\FieldTransformer;
use Solspace\Freeform\Fields\Implementations\Pro\GroupField;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Services\Form\TranslationsService;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Native Craft 6 CP endpoint — every form the user may see with its (translated) fields, used by the
 * builder's "copy field from another form" picker.
 *
 * `GET freeform/api/native/fields/forms` mirrors Yii {@see FormsController::get()}: forms restricted to
 * `FormsService::getAllowedFormIds()`, group fields removed, field labels run through the translations
 * service. No extra gate (the allowed-id filter is the permission check, as legacy).
 *
 * Dependencies: form layouts.
 */
final class FieldsFormsController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FormsService $forms,
        private readonly FieldTransformer $fieldTransformer,
        private readonly TranslationsService $translationsService,
    ) {}

    public function __invoke(): Response
    {
        $allowedIds = array_map('intval', $this->forms->getAllowedFormIds());
        $forms = array_values(array_filter(
            $this->forms->getAllForms(),
            static fn ($form) => \in_array($form->getId(), $allowedIds, true),
        ));

        $results = [];
        foreach ($forms as $form) {
            $fields = $form->getLayout()->getFields()->getIterator()->getArrayCopy();
            $fields = array_filter($fields, static fn ($field) => !$field instanceof GroupField);

            $transformedFields = [];
            foreach ($fields as $field) {
                $transformed = $this->fieldTransformer->transform($field);
                $transformed->label = $this->translationsService->getTranslation(
                    $form,
                    TranslationsService::TYPE_FIELDS,
                    $field->getUid(),
                    'label',
                    $field->getLabel(),
                );
                $transformedFields[] = $transformed;
            }

            $results[] = (object) [
                'uid' => $form->getUid(),
                'name' => $form->getName(),
                'fields' => $transformedFields,
            ];
        }

        return $this->serializedJson($results);
    }
}
