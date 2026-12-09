<?php

namespace Solspace\Freeform\Integrations\SpamBlocking;

use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Forms\AfterFieldValidationEvent;
use Solspace\Freeform\Events\Forms\AfterSubmitEvent;
use Solspace\Freeform\Events\Forms\BeforeValidateEvent;
use Solspace\Freeform\Events\Forms\ValidationEvent;
use Solspace\Freeform\Events\Integrations\RegisterIntegrationTypesEvent;
use Solspace\Freeform\Integrations\Single\FormMonitor\Providers\FormMonitorProvider;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\ProcessSpamValidationJob;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\ClassMapHelper;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Library\Integrations\Types\SpamBlocking\AsyncSpamBlockingIntegrationInterface;
use Solspace\Freeform\Library\Integrations\Types\SpamBlocking\SpamBlockingIntegrationInterface;

use function CraftCms\Cms\craftAuth;

class SpamBlockingBundle extends FeatureBundle
{
    public function __construct(
        private FormIntegrationsProvider $integrationsProvider,
        private FreeformQueueHandler $queueHandler,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterIntegrationTypesEvent::class, [$this, 'registerTypes'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeValidateEvent::class, [$this, 'validate'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterFieldValidationEvent::class, [$this, 'validateRemoteFilters'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterSubmitEvent::class, [$this, 'validateAsync'])
        ;
    }

    public function registerTypes(RegisterIntegrationTypesEvent $event): void
    {
        $path = ResourceUrlHelper::alias('@freeform/Integrations/SpamBlocking');

        $classMap = ClassMapHelper::getMap($path);
        $classes = array_keys($classMap);

        foreach ($classes as $class) {
            $event->addType($class);
        }
    }

    public function validate(ValidationEvent $event): void
    {
        $form = $event->getForm();
        $settings = $this->plugin()->settings;
        $isDisplayErrors = $settings->isSpamBehaviorDisplayErrors();

        if ($settings->isBypassSpamCheckOnLoggedInUsers() && craftAuth()->id()) {
            return;
        }

        $integrations = $this
            ->integrationsProvider
            ->getForForm(
                $form,
                SpamBlockingIntegrationInterface::class,
                filter: static fn ($integration) => !$integration instanceof AsyncSpamBlockingIntegrationInterface && !$integration instanceof RemoteSpamFilter
            )
        ;

        foreach ($integrations as $integration) {
            $integration->validate($form, $isDisplayErrors);
        }
    }

    public function validateRemoteFilters(ValidationEvent $event): void
    {
        $form = $event->getForm();
        if (!$event->isValid || !$form->isValid() || (!$form->isLastPage() && !$form->isGraphQLPosted()) || $form->isMarkedAsSpam()) {
            return;
        }

        if ($form->isHeadlessPosted() && !\in_array($form->getProperties()->get('headlessIntent'), ['submit', 'next'], true)) {
            return;
        }

        $settings = $this->plugin()->settings;
        if ($settings->isBypassSpamCheckOnLoggedInUsers() && craftAuth()->id()) {
            return;
        }

        if (app(FormMonitorProvider::class)->isRequestFromFormMonitor($form)) {
            return;
        }

        foreach ($this->integrationsProvider->getForForm($form, RemoteSpamFilter::class) as $integration) {
            $integration->validate($form, $settings->isSpamBehaviorDisplayErrors());
            if ($form->isMarkedAsSpam()) {
                break;
            }
        }

        if ($form->hasErrors()) {
            $event->setValidationOverride(false);
        }
    }

    public function validateAsync(FormEventInterface $event): void
    {
        $form = $event->getForm();
        $settings = $this->plugin()->settings;
        $isQueueEnabled = $settings->isQueueEnabled();

        if (!$this->integrationsProvider->hasAsyncSpamBlocking($form)) {
            return;
        }

        $formMonitorProvider = app(FormMonitorProvider::class);
        if ($formMonitorProvider->isRequestFromFormMonitor($form)) {
            return;
        }

        if ($settings->isBypassSpamCheckOnLoggedInUsers() && craftAuth()->id()) {
            return;
        }

        if ($form->isMarkedAsSpam()) {
            return;
        }

        // Store-data-off path already ran AI inline in handleSubmission.
        if ($form->isAsyncSpamValidated()) {
            return;
        }

        $submission = $form->getSubmission();
        if (!$submission?->id) {
            return;
        }

        $settingsPriority = $this->plugin()->settings->getQueuePriority();
        if (null !== $settingsPriority) {
            $priority = $settingsPriority - 10;
        } else {
            $priority = 200;
        }

        $job = new ProcessSpamValidationJob([
            'formId' => $form->getId(),
            'submissionId' => $submission->getId(),
            'postedData' => $submission->getFormFieldValues(),
            'displayErrors' => false,
        ]);

        $this->queueHandler->queueJob($job, $priority, $isQueueEnabled);
    }
}
