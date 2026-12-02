<?php

namespace Solspace\Freeform\Bundles\Form\Types\Surveys\EventListeners;

use Solspace\Freeform\Bundles\Form\Types\Surveys\SurveysBundle;
use Solspace\Freeform\Events\Freeform\RegisterSettingsNavigationEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\PermissionHelper;

class RegisterSettings extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))->listen(
            RegisterSettingsNavigationEvent::class,
            static function (RegisterSettingsNavigationEvent $event) {
                if (!PermissionHelper::checkPermission(SurveysBundle::PERMISSION_SURVEYS_ACCESS)) {
                    return;
                }

                $nav = $event->getNavigation();
                $after = isset($nav['ai']) ? 'ai' : 'spam';

                $event->addHeader('form-types', Freeform::t('Form Types'), $after);
                $event->addNavigationItem('surveys', Freeform::t('Surveys & Polls'), 'form-types');
            }
        );
    }

    public static function isProOnly(): bool
    {
        return true;
    }
}
