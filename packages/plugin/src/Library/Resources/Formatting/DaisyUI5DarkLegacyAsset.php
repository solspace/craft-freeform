<?php

namespace Solspace\Freeform\Library\Resources\Formatting;

/**
 * Craft 6 asset definition replacing former Yii FormattingTemplates\\DaisyUI5DarkBundle.
 */
final class DaisyUI5DarkLegacyAsset extends AbstractFormattingLegacyAsset
{
    public static function templateDirectory(): string
    {
        return 'daisyui-5-dark';
    }
}
