<?php

namespace Solspace\Freeform\Library\Cp;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Env;
use CraftCms\Cms\View\Enums\Position;
use CraftCms\Cms\View\HtmlStack;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Routing\Events\RouteMatched;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Configuration\FreeformConfig;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Library\Resources\ControlPanelApiLegacyAsset;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\FreeformClientLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;

use function CraftCms\Cms\template;

final class NativeClientScreen
{
    private const PAGE = 'freeform::Client';

    public static function isEnabled(): bool
    {
        return filter_var(Env::get('FREEFORM_NATIVE_CLIENT_SCREEN') ?? false, \FILTER_VALIDATE_BOOLEAN);
    }

    public static function registerPage(RouteMatched $event): void
    {
        $request = $event->request;
        if (!self::isEnabled() || !$request->isCpRequest() || $request->inertia() || $request->wantsJson()
            || $event->route->named('freeform.api.native.forms.widgets.body')) {
            return;
        }

        foreach (['client-screen.js', 'template-screen.js'] as $file) {
            $script = ResourceUrlHelper::publishedUrl('@freeform-resources/js/scripts/cp/craft6/'.$file);
            if ($script) {
                app(HtmlStack::class)->jsFile($script, ['type' => 'module', 'position' => Position::BodyEnd->value]);
            }
        }
    }

    public static function screen(string $subnavItem): CpScreenResponse
    {
        $htmlStack = app(HtmlStack::class);
        SoftAssetRegistrar::register(Craft6CpLegacyAsset::class);
        app(ControlPanelApiLegacyAsset::class)->registerAt($htmlStack, Position::BodyEnd);
        $clientUrl = app(FreeformClientLegacyAsset::class)->prepareClient($htmlStack);
        if (AppShellContext::DEFAULT_SUBNAV_ITEM === $subnavItem) {
            template('freeform/_components/activity-table-styles', templateMode: TemplateMode::Cp);
            template('freeform/_components/form-trash-styles', templateMode: TemplateMode::Cp);
        }

        return new CpScreenResponse()
            ->docTitle(Freeform::t(match ($subnavItem) {
                AppShellContext::DEFAULT_SUBNAV_ITEM => 'Forms',
                'ab-tests' => 'A/B Tests',
                'integrations' => 'Integrations',
                'settings' => 'Settings',
                default => 'Import / Export',
            }))
            ->selectedSubnavItem($subnavItem)
            ->inertiaPage(self::PAGE, [
                'config' => app(FreeformConfig::class)->jsonSerialize(),
                'clientUrl' => $clientUrl,
            ])
        ;
    }
}
