<?php

namespace Solspace\Freeform\Integrations\Elements\User\EventListeners;

use Solspace\Freeform\Events\Integrations\ElementIntegrations\ProcessValueEvent;
use Solspace\Freeform\Integrations\Elements\User\User;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class PasswordTransform extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ProcessValueEvent::class, [$this, 'processPassword'])
        ;
    }

    public function processPassword(ProcessValueEvent $event): void
    {
        if (!$event->getIntegration() instanceof User) {
            return;
        }

        if ('newPassword' !== $event->getHandle()) {
            return;
        }

        $value = $event->getValue();
        if (empty($value)) {
            $event->setValue(null);
        }
    }
}
