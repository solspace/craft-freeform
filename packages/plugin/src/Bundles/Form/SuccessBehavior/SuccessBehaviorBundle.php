<?php

namespace Solspace\Freeform\Bundles\Form\SuccessBehavior;

use Solspace\Freeform\Events\Forms\ReturnUrlEvent;
use Solspace\Freeform\Events\Forms\SubmitResponseEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Settings\Implementations\BehaviorSettings;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use yii\base\Event;

class SuccessBehaviorBundle extends FeatureBundle
{
    public function __construct()
    {
        Event::on(
            Form::class,
            Form::EVENT_ON_SUBMIT_RESPONSE,
            [$this, 'handleSuccessBehavior']
        );

        Event::on(
            Form::class,
            Form::EVENT_GENERATE_RETURN_URL,
            [$this, 'generateReturnUrl']
        );
    }

    public function handleSuccessBehavior(SubmitResponseEvent $event): void
    {
        $form = $event->getForm();
        $request = \Craft::$app->request;

        $behaviorSettings = $form->getSettings()->getBehavior();
        $reload = ReturnUrlPolicy::validateDestination($request->getUrl()) ?? '/';

        switch ($behaviorSettings->successBehavior) {
            case BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_RETURN_URL:
                $returnUrl = $this->plugin()->forms->getReturnUrl($form);

                $event->getResponse()->redirect($returnUrl ?? $reload);

                break;

            case BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_ENTRY:
                $entryIds = $form->getSettings()->getBehavior()->entryId;
                $entryId = reset($entryIds);
                if (!$entryId) {
                    return;
                }

                $entry = \Craft::$app->entries->getEntryById($entryId);
                if (!$entry) {
                    return;
                }

                $event->getResponse()->redirect(ReturnUrlPolicy::validateDestination($entry->getUrl()) ?? $reload);

                break;

            case BehaviorSettings::SUCCESS_BEHAVIOR_LOAD_SUCCESS_TEMPLATE:
            case BehaviorSettings::SUCCESS_BEHAVIOR_RELOAD:
            default:
                $event->getResponse()->redirect($reload);

                break;
        }
    }

    public function generateReturnUrl(ReturnUrlEvent $event): void
    {
        $form = $event->getForm();

        $behaviorSettings = $form->getSettings()->getBehavior();
        if ($behaviorSettings->successBehavior !== BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_ENTRY) {
            return;
        }

        $entryIds = $form->getSettings()->getBehavior()->entryId;
        $entryId = reset($entryIds);
        if (!$entryId) {
            return;
        }

        $entry = \Craft::$app->entries->getEntryById($entryId);
        if (!$entry) {
            return;
        }

        $event->setReturnUrl($entry->getUrl());
    }
}
