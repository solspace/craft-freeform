<?php

namespace Solspace\Freeform\Library\Integrations\Editors;

use craft\ckeditor\web\assets\BaseCkeditorPackageAsset;
use CraftCms\Cms\Cms;

/**
 * Extends CKEditor's base package asset; `ContentIntegrationsBundle` gates
 * registration behind `class_exists('craft\ckeditor\Plugin')` until
 * `craftcms/ckeditor` exposes a native Craft 6 namespace.
 */
class CkeditorAsset extends BaseCkeditorPackageAsset
{
    public array $pluginNames = ['FreeformForm'];
    public array $toolbarItems = ['freeformForm'];
    public string $namespace = '@solspace/ckeditor5-freeform';

    public function init(): void
    {
        $this->sourcePath = __DIR__.'/assets';
        $this->publishOptions['forceCopy'] = Cms::config()->devMode;
        parent::init();
    }
}
