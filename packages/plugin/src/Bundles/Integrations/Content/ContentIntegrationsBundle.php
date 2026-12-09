<?php

namespace Solspace\Freeform\Bundles\Integrations\Content;

use CraftCms\Cms\Cms;
use CraftCms\Cms\View\TemplateMode;
use CraftCms\Cms\View\TemplateRoots;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Integrations\Editors\CkeditorAsset;
use Solspace\Freeform\Library\Integrations\ExternalIntegrations;

/**
 * TemplateRoots kept. gate CKEditor via string FQCN —
 * Plugin twin does not exist; craft\ckeditor\Plugin remains the register API.
 */
class ContentIntegrationsBundle extends FeatureBundle
{
    private const string CKEDITOR_PLUGIN = 'craft\ckeditor\Plugin';

    public function __construct()
    {
        app(TemplateRoots::class)->register(
            TemplateMode::Site,
            'freeform-integrations',
            __DIR__.'/Templates',
        );

        if (version_compare(Cms::version(), '5.0', '>=')) {
            $this->registerEditors();
        }
    }

    private function registerEditors(): void
    {
        $plugin = self::CKEDITOR_PLUGIN;
        if (class_exists($plugin)
            && (new ExternalIntegrations())->canRegister('ckeditor')) {
            $plugin::registerCkeditorPackage(CkeditorAsset::class, 'ckeditor.js');
        }
    }
}
