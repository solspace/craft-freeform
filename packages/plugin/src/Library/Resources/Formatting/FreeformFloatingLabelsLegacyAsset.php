<?php

namespace Solspace\Freeform\Library\Resources\Formatting;

/**
 * Craft 6 asset definition replacing former Yii FormattingTemplates\\FreeformFloatingLabelsBundle.
 */
final class FreeformFloatingLabelsLegacyAsset extends AbstractFormattingLegacyAsset
{
    public static function templateDirectory(): string
    {
        return 'freeform-floating-labels';
    }
}
