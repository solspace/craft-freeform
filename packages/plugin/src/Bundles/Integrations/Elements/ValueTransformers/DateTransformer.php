<?php

namespace Solspace\Freeform\Bundles\Integrations\Elements\ValueTransformers;

use CraftCms\Cms\Field\Date;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\ProcessValueEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class DateTransformer extends FeatureBundle
{
    private const DATE_FIELDS = [
        'postDate',
        'expiryDate',
        'dateCreated',
        'dateUpdated',
    ];

    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ProcessValueEvent::class, [$this, 'transformValue'])
        ;
    }

    public function transformValue(ProcessValueEvent $event): void
    {
        $isBuiltInDate = \in_array($event->getHandle(), self::DATE_FIELDS, true);
        $isDateInstance = $event->getCraftField() instanceof Date;

        if (!$isBuiltInDate && !$isDateInstance) {
            return;
        }

        try {
            $value = new \DateTime($event->getValue());
        } catch (\Exception $e) {
            $value = null;
        }

        $event->setValue($value);
    }
}
