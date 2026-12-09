<?php

namespace Solspace\Freeform\Bundles\Form\SpamControl\Checks;

use Solspace\Freeform\Events\Forms\BeforeValidateEvent;
use Solspace\Freeform\Events\Forms\ValidationEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\SettingsService;

use function CraftCms\Cms\craftAuth;

abstract class AbstractCheck extends FeatureBundle
{
    private SettingsService $settingsService;

    private Settings $settings;

    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        $this->settingsService = Freeform::getInstance()->settings;
        $this->settings = $this->settingsService->getSettingsModel();

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeValidateEvent::class, function (ValidationEvent $event) {
                if ($this->settingsService->isBypassSpamCheckOnLoggedInUsers() && craftAuth()->id()) {
                    return;
                }

                $this->handleCheck($event);
            })
        ;
    }

    abstract public function handleCheck(ValidationEvent $event);

    protected function isDisplayErrors(): bool
    {
        return $this->getSettingsService()->isSpamBehaviorDisplayErrors();
    }

    protected function getSettings(): Settings
    {
        return $this->settings;
    }

    protected function getSettingsService(): SettingsService
    {
        return $this->settingsService;
    }
}
