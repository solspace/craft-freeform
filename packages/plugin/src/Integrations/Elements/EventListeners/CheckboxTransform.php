<?php

namespace Solspace\Freeform\Integrations\Elements\EventListeners;

use CraftCms\Cms\Field\Checkboxes;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\ProcessValueEvent;
use Solspace\Freeform\Fields\Implementations\CheckboxField;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class CheckboxTransform extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ProcessValueEvent::class, [$this, 'processCheckbox'])
        ;
    }

    public function processCheckbox(ProcessValueEvent $event): void
    {
        $craftField = $event->getCraftField();
        if (!$craftField instanceof Checkboxes) {
            return;
        }

        $freeformField = $event->getFreeformField();
        if (!$freeformField instanceof CheckboxField) {
            return;
        }

        $isChecked = $freeformField->isChecked();
        $value = $freeformField->getValue();

        $option = reset($craftField->options);
        foreach ($craftField->options as $opt) {
            if ($opt['value'] === $value) {
                $option = $opt;

                break;
            }
        }

        if ($isChecked && $option) {
            $event->setValue([$option['value']]);
        } else {
            $event->setValue([]);
        }
    }
}
