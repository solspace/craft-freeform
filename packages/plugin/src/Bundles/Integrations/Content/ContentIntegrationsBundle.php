<?php

namespace Solspace\Freeform\Bundles\Integrations\Content;

use CraftCms\Ckeditor\Data\CkeditorPackage;
use CraftCms\Ckeditor\Events\HtmlSanitizerConfigResolving;
use CraftCms\Ckeditor\Plugin as CkeditorPlugin;
use CraftCms\Ckeditor\Support\CkeditorAssets;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\View\TemplateMode;
use CraftCms\Cms\View\TemplateRoots;
use Illuminate\Support\Facades\Event;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Library\Integrations\Editors\PickerLegacyAsset;
use Solspace\Freeform\Library\Integrations\ExternalIntegrations;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;

class ContentIntegrationsBundle extends FeatureBundle
{
    public function __construct()
    {
        app(TemplateRoots::class)->register(
            TemplateMode::Site,
            'freeform-integrations',
            __DIR__.'/Templates',
        );

        if (!(new ExternalIntegrations())->canRegister('ckeditor')
            || !class_exists(CkeditorAssets::class)
            || !(Plugins::getPlugin('ckeditor') instanceof CkeditorPlugin)
        ) {
            return;
        }

        $url = ResourceUrlHelper::publishedUrl('@freeform/Library/Integrations/Editors/assets/ckeditor.js');
        if (null === $url) {
            return;
        }

        app(CkeditorAssets::class)->registerPackage(new CkeditorPackage(
            namespace: '@solspace/ckeditor5-freeform',
            url: $url,
            pluginNames: ['FreeformForm'],
            toolbarItems: ['freeformForm'],
        ));

        Event::listen(static function (HtmlSanitizerConfigResolving $event): void {
            $event->config = $event->config->allowAttribute('data-freeform-form', ['div']);
        });

        if (!app()->runningInConsole() && request()->isCpRequest()) {
            SoftAssetRegistrar::register(PickerLegacyAsset::class);
        }
    }
}
