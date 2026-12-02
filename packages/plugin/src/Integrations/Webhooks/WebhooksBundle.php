<?php

namespace Solspace\Freeform\Integrations\Webhooks;

use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Bundles\Rules\Types\IntegrationRuleValidator;
use Solspace\Freeform\Events\Integrations\FailedRequestEvent;
use Solspace\Freeform\Events\Integrations\RegisterIntegrationTypesEvent;
use Solspace\Freeform\Events\Submissions\ProcessSubmissionEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\ClassMapHelper;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Library\Integrations\Types\Webhooks\WebhookIntegrationInterface;

class WebhooksBundle extends FeatureBundle
{
    public function __construct(
        private FormIntegrationsProvider $formIntegrationsProvider,
        private IntegrationRuleValidator $ruleValidator,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterIntegrationTypesEvent::class, [$this, 'registerTypes'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ProcessSubmissionEvent::class, [$this, 'triggerWebhooks'])
        ;
    }

    public function registerTypes(RegisterIntegrationTypesEvent $event): void
    {
        $path = ResourceUrlHelper::alias('@freeform/Integrations/Webhooks');

        $classMap = ClassMapHelper::getMap($path);
        $classes = array_keys($classMap);

        foreach ($classes as $class) {
            $event->addType($class);
        }
    }

    public function triggerWebhooks(ProcessSubmissionEvent $event): void
    {
        $form = $event->getForm();
        if ($form->isMarkedAsSpam()) {
            return;
        }

        /** @var WebhookIntegrationInterface[] $webhooks */
        $webhooks = $this->formIntegrationsProvider->getForForm($form, Type::TYPE_WEBHOOKS);
        foreach ($webhooks as $webhook) {
            if (!$this->ruleValidator->isPassing($webhook, $form)) {
                continue;
            }

            try {
                $this->plugin()->get('activity')->observeIntegration($form, static fn () => $webhook->trigger($form), $webhook->getId());
            } catch (\Exception $exception) {
                app(FreeformDispatcher::class)->dispatch(
                    new FailedRequestEvent($form, $webhook, $exception),
                );
            }
        }
    }
}
