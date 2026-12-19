<?php

namespace Solspace\Freeform\Library\Resources;

use CraftCms\Cms\Cp\Cp;
use CraftCms\Cms\View\Enums\Position;
use CraftCms\Cms\View\HtmlStack;
use CraftCms\Cms\View\LegacyAssets\LegacyAssetInterface;

/**
 * Supplies Craft module helpers to Freeform scripts that still use the legacy JavaScript API.
 */
final class ControlPanelApiLegacyAsset implements LegacyAssetInterface
{
    public array $depends = [];

    public function register(HtmlStack $htmlStack): void
    {
        $this->registerAt($htmlStack, Position::Head);
    }

    public function registerAt(HtmlStack $htmlStack, Position $position): void
    {
        // Standalone widget frames do not get the Inertia control panel import map.
        $module = json_encode(Cp::sharedModules()['@craftcms/cp'], \JSON_HEX_TAG | \JSON_THROW_ON_ERROR);

        $htmlStack->js(
            <<<JS
                window.freeformCpApiReady = import({$module}).then((api) => {
                    const craft = window.Craft ??= {};
                    craft.getCpUrl ??= api.getCpUrl;
                    craft.getActionUrl ??= api.getActionUrl;
                    craft.getUrl ??= api.getUrl;
                    craft.t ??= (category, message, params) => message === undefined
                        ? api.t(category)
                        : api.t(message, params, category);
                    craft.createElementSelectorModal ??= api.createElementSelectorModal;
                    window.FreeformCpNotices = {
                        displaySuccess: api.showSuccess,
                        displayNotice: api.showNotice,
                        displayError: api.showError,
                    };
                });
                JS,
            $position,
            'freeform-cp-api'
        );
    }
}
