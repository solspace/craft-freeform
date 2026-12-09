<?php

namespace Solspace\Freeform\Library\Helpers;

use CraftCms\Cms\Component\Contracts\Statusable;
use CraftCms\Cms\Cp\FormFields;
use CraftCms\Cms\Cp\Html\ElementHtml;
use CraftCms\Cms\Cp\Html\MenuHtml;
use CraftCms\Cms\Cp\Html\StatusHtml;
use CraftCms\Cms\Cp\Icons;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Site\Data\Site;
use Illuminate\Support\Collection;

/**
 * CraftCms CP HTML helpers used by Freeform (replaces craft\helpers\Cp wrappers).
 */
class Cp
{
    public const CHIP_SIZE_SMALL = ElementHtml::CHIP_SIZE_SMALL;

    public static function iconSvg(?string $icon, ?string $fallbackLabel = null, ?string $altText = null): ?string
    {
        return Icons::svg($icon, $fallbackLabel, $altText);
    }

    public static function earthIcon(): string
    {
        return Icons::earth();
    }

    public static function componentStatusLabelHtml(Statusable $component): ?string
    {
        return app(StatusHtml::class)->componentStatusLabelHtml($component);
    }

    public static function elementHtml(
        ElementInterface $element,
        string $context = 'index',
        string $size = self::CHIP_SIZE_SMALL,
        ?string $inputName = null,
        bool $showStatus = true,
        bool $showThumb = true,
        bool $showLabel = true,
        bool $showDraftName = true,
        bool $single = false,
        bool $autoReload = true,
    ): string {
        $resolvedInputName = null;
        if (null !== $inputName) {
            $resolvedInputName = $inputName.($single ? '' : '[]');
        }

        return app(ElementHtml::class)->elementChipHtml($element, [
            'autoReload' => $autoReload,
            'context' => $context,
            'inputName' => $resolvedInputName,
            'showDraftName' => $showDraftName,
            'showLabel' => $showLabel,
            'showStatus' => $showStatus,
            'showThumb' => $showThumb,
            'size' => $size,
        ]);
    }

    public static function fieldHtml(callable|string|\Stringable $input, array $config = []): string
    {
        return FormFields::fieldHtml($input, $config);
    }

    public static function checkboxSelectFieldHtml(array $config): string
    {
        return FormFields::checkboxSelectFieldHtml($config);
    }

    public static function selectHtml(array $config): string
    {
        return FormFields::selectHtml($config);
    }

    public static function siteMenuItems(
        array|Collection|null $sites = null,
        ?Site $selectedSite = null,
        array $config = [],
    ): array {
        return app(MenuHtml::class)->siteMenuItems($sites, $selectedSite, $config);
    }
}
