<?php

namespace Solspace\Freeform\Bundles\Fields\Implementations\RepeaterField;

use craft\web\View;
use Solspace\Freeform\controllers\api\FormsController;
use Solspace\Freeform\Events\Forms\CollectScriptsEvent;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Fields\Implementations\Pro\ConfirmationField;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use yii\base\Event;

class RepeaterFieldBundle extends FeatureBundle
{
    private const STYLE = 'css/front-end/fields/repeater.css';

    public function __construct()
    {
        $registerTemplateRoot = static function ($event) {
            $event->roots['freeform-repeater'] = __DIR__.'/Templates';
        };
        Event::on(View::class, View::EVENT_REGISTER_SITE_TEMPLATE_ROOTS, $registerTemplateRoot);
        Event::on(View::class, View::EVENT_REGISTER_CP_TEMPLATE_ROOTS, $registerTemplateRoot);

        Event::on(Form::class, Form::EVENT_COLLECT_SCRIPTS, static fn (CollectScriptsEvent $event) => $event->addStylesheet('field.repeater', self::STYLE));
        Event::on(Form::class, Form::EVENT_RENDER_BEFORE_CLOSING_TAG, static function (RenderTagEvent $event): void {
            if ($event->isGenerateTag() && $event->getForm()->getLayout()->getFields(RepeaterField::class)->count()) {
                $event->addStylesheet(self::STYLE);
            }
        });

        Event::on(FormsController::class, FormsController::EVENT_UPDATE_FORM, [$this, 'validateLayout']);
    }

    public function validateLayout(PersistFormEvent $event): void
    {
        $payload = $event->getPayload();
        $repeaters = [];
        $children = [];
        $errors = [];

        foreach ($payload->layout->fields ?? [] as $field) {
            if (RepeaterField::class !== ($field->typeClass ?? null)) {
                continue;
            }

            $properties = $field->properties ?? new \stdClass();
            if (!empty($properties->layout)) {
                $repeaters[$properties->layout] = $field->uid;
            }

            $minimum = filter_var($properties->minItems ?? 0, \FILTER_VALIDATE_INT);
            $maximum = filter_var($properties->maxItems ?? 10, \FILTER_VALIDATE_INT);
            $initial = filter_var($properties->initialItems ?? 1, \FILTER_VALIDATE_INT);
            if (false === $minimum || $minimum < 0) {
                $errors[$field->uid]['minItems'][] = Freeform::t('Enter a minimum of zero or more.');
            }
            if (false === $maximum || $maximum < max(1, (int) $minimum) || $maximum > RepeaterField::MAX_ITEMS) {
                $errors[$field->uid]['maxItems'][] = Freeform::t('Enter a maximum at least as large as the minimum, up to {count}.', ['count' => RepeaterField::MAX_ITEMS]);
            }
            if (false === $initial || $initial < $minimum || $initial > $maximum) {
                $errors[$field->uid]['initialItems'][] = Freeform::t('Enter an initial count between the minimum and maximum.');
            }
        }

        $layouts = [];
        foreach ($payload->layout->rows ?? [] as $row) {
            $layouts[$row->uid] = $row->layoutUid;
        }

        $fieldsByUid = array_column((array) ($payload->layout->fields ?? []), null, 'uid');
        foreach ($payload->layout->fields ?? [] as $field) {
            $layout = $layouts[$field->rowUid ?? ''] ?? '';
            if (!isset($repeaters[$layout])) {
                continue;
            }

            $children[$field->uid] = true;
            if (!RepeaterField::supports($field->typeClass ?? '')) {
                $errors[$field->uid]['label'][] = Freeform::t('This field type cannot be placed inside a Repeater.');
            }
            if (!empty($field->properties->encrypted)) {
                $errors[$field->uid]['encrypted'][] = Freeform::t('Encrypted fields cannot be placed inside a Repeater.');
            }
            if (ConfirmationField::class === ($field->typeClass ?? null)) {
                $target = $fieldsByUid[$field->properties->targetField ?? ''] ?? null;
                $targetLayout = $layouts[$target->rowUid ?? ''] ?? '';
                if (!$target || $target->uid === $field->uid || (isset($repeaters[$targetLayout]) && $targetLayout !== $layout)) {
                    $errors[$field->uid]['targetField'][] = Freeform::t('Choose a target field in this Repeater or outside a Repeater.');
                }
            }
        }

        foreach ($payload->rules ?? [] as $kind => $rules) {
            if ('submitForm' === $kind && $rules) {
                $rules = [$rules];
            }

            foreach ((array) $rules as $rule) {
                if (isset($children[$rule->field ?? ''])) {
                    $errors[$rule->field]['label'][] = Freeform::t('Conditional rules cannot target a field inside a Repeater.');
                }
                foreach ($rule->conditions ?? [] as $condition) {
                    if (isset($children[$condition->field ?? ''])) {
                        $errors[$condition->field]['label'][] = Freeform::t('Conditional rules cannot reference a field inside a Repeater.');
                    }
                }
            }
        }

        if ($errors) {
            $event->addErrorsToResponse('fields', $errors)->setStatus(400);
        }
    }
}
