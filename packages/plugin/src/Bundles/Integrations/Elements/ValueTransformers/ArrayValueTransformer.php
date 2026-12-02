<?php

namespace Solspace\Freeform\Bundles\Integrations\Elements\ValueTransformers;

use CraftCms\Cms\Field\BaseOptionsField;
use CraftCms\Cms\Field\BaseRelationField;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\ProcessValueEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class ArrayValueTransformer extends FeatureBundle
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

        $hasOptions = $craftField instanceof BaseOptionsField;
        $hasRelations = $craftField instanceof BaseRelationField;
        if ($hasOptions || $hasRelations) {
            if (!\is_array($value)) {
                $value = [$value];
            }
        } else {
            if (\is_array($value)) {
                $value = reset($value);
            }
        }

        $event->setValue($value);
    }
}
