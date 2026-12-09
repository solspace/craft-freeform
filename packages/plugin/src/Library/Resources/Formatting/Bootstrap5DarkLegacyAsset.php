<?php

namespace Solspace\Freeform\Library\Resources\Formatting;

/**
 * Craft 6 asset definition replacing former Yii FormattingTemplates\\Bootstrap5DarkBundle.
 */
final class Bootstrap5DarkLegacyAsset extends AbstractFormattingLegacyAsset
{
    public static function templateDirectory(): string
    {
        return 'bootstrap-5-dark';
    }
}
