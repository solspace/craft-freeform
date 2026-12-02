<?php

namespace Solspace\Freeform\Library\Resources\Formatting;

/**
 * Craft 6 asset definition replacing former Yii FormattingTemplates\\DaisyUI5LightBundle.
 */
final class DaisyUI5LightLegacyAsset extends AbstractFormattingLegacyAsset
{
    public static function templateDirectory(): string
    {
        return 'daisyui-5-light';
    }
}
