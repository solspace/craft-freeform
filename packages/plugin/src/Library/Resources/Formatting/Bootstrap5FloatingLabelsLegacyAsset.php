<?php

namespace Solspace\Freeform\Library\Resources\Formatting;

/**
 * Craft 6 asset definition replacing former Yii FormattingTemplates\\Bootstrap5FloatingLabelsBundle.
 */
final class Bootstrap5FloatingLabelsLegacyAsset extends AbstractFormattingLegacyAsset
{
    public static function templateDirectory(): string
    {
        return 'bootstrap-5-floating-labels';
    }
}
