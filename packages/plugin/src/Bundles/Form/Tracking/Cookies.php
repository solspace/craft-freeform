<?php

namespace Solspace\Freeform\Bundles\Form\Tracking;

use Solspace\Freeform\Bundles\Form\Limiting\DuplicateCheckScope;
use Solspace\Freeform\Bundles\Form\Limiting\FormLimiting;
use Solspace\Freeform\Events\Forms\AfterSubmitEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class Cookies extends FeatureBundle
{
    private const COOKIE_BEHAVIORS = [
        FormLimiting::LIMIT_ONCE_PER_USER_OR_COOKIE,
        FormLimiting::LIMIT_ONCE_PER_USER_OR_IP_OR_COOKIE,
    ];

    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterSubmitEvent::class, [$this, 'setPostedCookie'])
        ;
    }

    public static function getCookieName(Form $form): string
    {
        return 'form_posted_'.$form->getId();
    }

    public function setPostedCookie(SubmitEvent $event): void
    {
        if (app()->runningInConsole()) {
            return;
        }

        $form = $event->getForm();
        $behaviorSettings = $form->getSettings()->getBehavior();
        $behavior = $behaviorSettings->duplicateCheck;

        if (DuplicateCheckScope::isEnabled($form)) {
            return;
        }

        if (!\in_array($behavior, self::COOKIE_BEHAVIORS, true)) {
            return;
        }

        $name = self::getCookieName($form);
        $value = time();

        setcookie(
            $name,
            $value,
            [
                'expires' => (int) strtotime('+1 year'),
                'path' => '/',
                'domain' => (string) config('session.domain', ''),
                'secure' => true,
                'httponly' => true,
                'samesite' => (string) (config('session.same_site') ?? 'Lax'),
            ]
        );

        $_COOKIE[$name] = $value;
    }
}
