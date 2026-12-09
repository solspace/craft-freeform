<?php

namespace Solspace\Freeform\Bundles\Integrations\Elements\ValueTransformers;

use CraftCms\Cms\Field\Lightswitch;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\ProcessValueEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class BooleanValueTransformer extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ProcessValueEvent::class, [$this, 'transformValue'])
        ;
    }

    public function transformValue(ProcessValueEvent $event): void
    {
        $value = $event->getValue();

        $craftField = $event->getCraftField();
        if ($craftField instanceof Lightswitch || 'enabled' === $event->getHandle()) {
            if (\in_array(strtolower($value), ['false', 'n', 'no'], true)) {
                $value = false;
            } else {
                $value = (bool) $value;
            }
        }

        $event->setValue($value);
    }
}
