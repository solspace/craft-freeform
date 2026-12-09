<?php

namespace Solspace\Freeform\Bundles\Export\EventListeners;

use Solspace\Freeform\Bundles\Export\Events\PrepareExportValueEvent;
use Solspace\Freeform\Bundles\Export\Implementations\Csv\ExportCsv;
use Solspace\Freeform\Bundles\Export\Interfaces\StringValueExportInterface;
use Solspace\Freeform\Fields\Implementations\Pro\LocationField;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\StringHelper;

class ConvertValuesToString extends FeatureBundle
{
    public function __construct()
    {
        app(FreeformDispatcher::class)->listen(
            PrepareExportValueEvent::class,
            [$this, 'convertValueToString'],
        );
    }

    public static function getPriority(): int
    {
        return 500;
    }

    public function convertValueToString(PrepareExportValueEvent $event): void
    {
        if (!$event->getExporter() instanceof StringValueExportInterface) {
            return;
        }

        $field = $event->getField();
        $value = $event->getValue();

        if ($field instanceof TableField || ($field instanceof LocationField && $event->getExporter() instanceof ExportCsv)) {
            return;
        }

        if ($field instanceof RepeaterField) {
            $event->setValue($field->getValueAsString());

            return;
        }

        if ('trackingParameters' === $event->getDescriptor()->getId()) {
            $value = array_map(static fn ($value, $key) => "{$key}: {$value}", $value, array_keys($value));
        }

        if (\is_array($value) || \is_object($value)) {
            $value = StringHelper::implodeRecursively(', ', (array) $value);
        }

        $event->setValue($value);
    }
}
