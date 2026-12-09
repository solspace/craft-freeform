<?php

namespace Solspace\Freeform\Library\Resources\Formatting;

/**
 * Craft 6 asset definition replacing former Yii FormattingTemplates\\FlexboxBundle.
 */
final class FlexboxLegacyAsset extends AbstractFormattingLegacyAsset
{
    public static function templateDirectory(): string
    {
        return 'flexbox';
    }
}
