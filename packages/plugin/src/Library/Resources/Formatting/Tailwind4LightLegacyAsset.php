<?php

namespace Solspace\Freeform\Library\Resources\Formatting;

/**
 * Craft 6 asset definition replacing former Yii FormattingTemplates\\Tailwind4LightBundle.
 */
final class Tailwind4LightLegacyAsset extends AbstractFormattingLegacyAsset
{
    public static function templateDirectory(): string
    {
        return 'tailwind-4-light';
    }
}
