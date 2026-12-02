<?php

namespace Solspace\Freeform\Library\Integrations\Editors;

use craft\ckeditor\web\assets\BaseCkeditorPackageAsset;
use CraftCms\Cms\Cms;

/**
 * Extends CKEditor's base package asset without an explicit top-level import so the
 * class stays decoupled at parse time while retaining `instanceof BaseCkeditorPackageAsset`
 * for `Plugin::registerCkeditorPackage()` at runtime.
 *
 * @extends \craft\ckeditor\web\assets\BaseCkeditorPackageAsset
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
