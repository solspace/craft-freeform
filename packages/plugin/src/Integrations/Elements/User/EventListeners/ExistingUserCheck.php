<?php

namespace Solspace\Freeform\Integrations\Elements\User\EventListeners;

use CraftCms\Cms\Support\Query;
use CraftCms\Cms\User\Elements\User as CraftUser;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\AfterValidateEvent;
use Solspace\Freeform\Integrations\Elements\User\User;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class ExistingUserCheck extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterValidateEvent::class, [$this, 'checkForExistingUser'])
        ;
    }

    public function checkForExistingUser(AfterValidateEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof User) {
            return;
        }

        $element = $event->getElement();
        if (!$element instanceof CraftUser) {
            return;
        }

        $mapping = $integration->getAttributeMapping();
        $isEmailMapped = $mapping->isSourceMapped('email');
        $isUsernameMapped = $mapping->isSourceMapped('username');

        if ($isUsernameMapped) {
            $usernameSearch = CraftUser::find()->username(Query::escapeParam($element->username));
            if ($element->id) {
                $usernameSearch->id('!= '.$element->id);
            }

            if ($usernameSearch->exists()) {
                $element->addError('username', \CraftCms\Cms\t('Username already exists.', [], 'app'));
            }
        }

        if ($isEmailMapped) {
            $emailSearch = CraftUser::find()->email(Query::escapeParam($element->email));
            if ($element->id) {
                $emailSearch->id('!= '.$element->id);
            }

            if ($emailSearch->exists()) {
                $element->addError('email', \CraftCms\Cms\t('Email is in use already.', [], 'app'));
            }
        }
    }
}
