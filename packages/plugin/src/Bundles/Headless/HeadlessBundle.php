<?php

namespace Solspace\Freeform\Bundles\Headless;

use Solspace\Freeform\Bundles\Form\Context\Request\HeadlessRequestContext;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\Headless\HeadlessDraftService;
use Solspace\Freeform\Services\Headless\HeadlessResponseHelper;
use Solspace\Freeform\Services\Headless\HeadlessStateService;
use Solspace\Freeform\Services\Headless\HeadlessSubmitService;
use Solspace\Freeform\Services\Headless\Manifest\FormSecuritySerializer;
use Solspace\Freeform\Services\Headless\Manifest\ManifestConditionalSerializer;
use Solspace\Freeform\Services\Headless\Manifest\ManifestExtensionResolver;
use Solspace\Freeform\Services\Headless\Manifest\ManifestFieldSerializer;
use Solspace\Freeform\Services\Headless\Manifest\ManifestLayoutSerializer;
use Solspace\Freeform\Services\Headless\ManifestService;
use Solspace\Freeform\Services\Headless\MultipartRequestParser;
use Solspace\Freeform\Services\Headless\Profile\HeadlessProfileRegistry;
use Solspace\Freeform\Services\Headless\Profile\ProfileAccessService;
use Solspace\Freeform\Services\Headless\Profile\ProfilePropertyExtractor;

class HeadlessBundle extends FeatureBundle
{
    public function __construct()
    {
        $this->registerServices();
        app(HeadlessRequestContext::class);
    }

    private function registerServices(): void
    {
        // Laravel singleton instead of Yii setSingleton.
        foreach ([
            HeadlessProfileRegistry::class,
            ProfilePropertyExtractor::class,
            ProfileAccessService::class,
            HeadlessAccessService::class,
            HeadlessResponseHelper::class,
            MultipartRequestParser::class,
            ManifestLayoutSerializer::class,
            ManifestExtensionResolver::class,
            FormSecuritySerializer::class,
            ManifestFieldSerializer::class,
            ManifestConditionalSerializer::class,
            ManifestService::class,
            HeadlessDraftService::class,
            HeadlessStateService::class,
            HeadlessSubmitService::class,
            HeadlessRequestContext::class,
        ] as $class) {
            if (!app()->bound($class)) {
                app()->singleton($class);
            }
        }
    }
}
