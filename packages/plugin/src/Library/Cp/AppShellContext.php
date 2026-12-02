<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Library\Cp;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Configuration\FreeformConfig;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\FreeformClientLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;

/**
 * Setup shared by every page that hosts the React client (`freeform/app` template). CP
 * Renders native HTML shells used by `Http\Controllers\Cp\{Forms,AppShell}PageController`
 * (integrations / surveys shells included when FREEFORM_NATIVE_CP=1).
 */
final class AppShellContext
{
    /** `freeform/forms` is the only sub-nav item for which the Forms builder is the selected tab. */
    public const DEFAULT_SUBNAV_ITEM = 'forms';

    /**
     * Registers the React client LegacyAssets and returns the template variables
     * (`config` is the serialisable client config). CP loads all locale translations
     * via `window.Craft.translations` (Yii `registerTranslations` is a no-op).
     *
     * @param null|object $view Unused (kept for call-site compatibility)
     *
     * @return array{config: FreeformConfig, selectedSubnavItem: string}
     */
    public static function prepare(?object $view = null, string $selectedSubnavItem = self::DEFAULT_SUBNAV_ITEM): array
    {
        SoftAssetRegistrar::register(
            FreeformClientLegacyAsset::class,
            Craft6CpLegacyAsset::class,
        );

        return [
            'config' => app(FreeformConfig::class),
            'selectedSubnavItem' => $selectedSubnavItem,
        ];
    }

    /**
     * @return string[]
     */
    public static function translationKeys(): array
    {
        return array_keys(include __DIR__.'/../../translations/en/freeform.php');
    }

    /**
     * The nav item the shell highlights for a CP URL segment (`freeform/{segment}/…`).
     */
    public static function selectedSubnavItem(?string $segment): string
    {
        return match ($segment) {
            'settings' => 'settings',
            'integrations' => 'integrations',
            'ab-tests' => 'ab-tests',
            'import', 'export' => 'export',
            default => self::DEFAULT_SUBNAV_ITEM,
        };
    }
}
