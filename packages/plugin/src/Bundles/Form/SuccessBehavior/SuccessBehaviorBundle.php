<?php

namespace Solspace\Freeform\Bundles\Form\SuccessBehavior;

use CraftCms\Cms\Support\Facades\Entries;
use Solspace\Freeform\Events\Forms\ReturnUrlEvent;
use Solspace\Freeform\Events\Forms\SubmitResponseEvent;
use Solspace\Freeform\Form\Settings\Implementations\BehaviorSettings;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;

class SuccessBehaviorBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(SubmitResponseEvent::class, [$this, 'handleSuccessBehavior'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ReturnUrlEvent::class, [$this, 'generateReturnUrl'])
        ;
    }

    public function handleSuccessBehavior(SubmitResponseEvent $event): void
    {
        $form = $event->getForm();

        $behaviorSettings = $form->getSettings()->getBehavior();

        switch ($behaviorSettings->successBehavior) {
            case BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_RETURN_URL:
                $returnUrl = $this->plugin()->forms->getReturnUrl($form);

                $event->setResponse(redirect($returnUrl ?? $this->reloadUrl()));

                break;

            case BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_ENTRY:
                $entryIds = $form->getSettings()->getBehavior()->entryId;
                $entryId = reset($entryIds);
                if (!$entryId) {
                    return;
                }

                $entry = Entries::getEntryById((int) $entryId);
                if (!$entry) {
                    return;
                }

                $event->setResponse(redirect($entry->getUrl()));

                break;

            case BehaviorSettings::SUCCESS_BEHAVIOR_LOAD_SUCCESS_TEMPLATE:
            case BehaviorSettings::SUCCESS_BEHAVIOR_RELOAD:
            default:
                $event->setResponse(redirect($this->reloadUrl()));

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

        $entry = Entries::getEntryById((int) $entryId);
        if (!$entry) {
            return;
        }

        $event->setReturnUrl($entry->getUrl());
    }

    private function reloadUrl(): string
    {
        $uri = request()->getRequestUri();

        return str_starts_with($uri, '/') && !str_starts_with($uri, '//')
            ? (ReturnUrlPolicy::validateDestination($uri) ?? '/')
            : '/';
    }
}
