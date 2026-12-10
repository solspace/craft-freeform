<?php

namespace Solspace\Freeform\Integrations\Elements;

use CraftCms\Cms\Support\Facades\Elements;
use Solspace\Freeform\Bundles\Integrations\Elements\ElementFieldMappingHelper;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\Bundles\Rules\Types\IntegrationRuleValidator;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Forms\BeforeValidateEvent as FormBeforeValidateEvent;
use Solspace\Freeform\Events\Forms\ValidationEvent;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\AfterConnectEvent;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\AfterValidateEvent;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\BeforeConnectEvent;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\BeforeValidateEvent;
use Solspace\Freeform\Events\Integrations\RegisterIntegrationTypesEvent;
use Solspace\Freeform\Events\Mailer\RenderEmailEvent;
use Solspace\Freeform\Events\Submissions\ProcessSubmissionEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\ClassMapHelper;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Library\Integrations\Types\Elements\ElementIntegrationInterface;

class ElementsBundle extends FeatureBundle
{
    private FreeformDispatcher $dispatcher;

    public function __construct(
        private FormIntegrationsProvider $integrationsProvider,
        private IntegrationRuleValidator $ruleValidator,
        private ElementFieldMappingHelper $mappingHelper,
        private IntegrationLoggerProvider $loggerProvider,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        $this->dispatcher = $dispatcher ?? app(FreeformDispatcher::class);

        $this->dispatcher->listen(RegisterIntegrationTypesEvent::class, [$this, 'registerTypes']);
        $this->dispatcher->listen(FormBeforeValidateEvent::class, [$this, 'validate']);
        $this->dispatcher->listen(ProcessSubmissionEvent::class, [$this, 'connect']);
    }

    public function registerTypes(RegisterIntegrationTypesEvent $event): void
    {
        $path = ResourceUrlHelper::alias('@freeform/Integrations/Elements');

        $classMap = ClassMapHelper::getMap($path);
        $classes = array_keys($classMap);

        foreach ($classes as $class) {
            $event->addType($class);
        }
    }

    public function validate(ValidationEvent $event): void
    {
        $edition = Freeform::getInstance()->edition();
        $form = $event->getForm();

        $integrations = $this->getElementIntegrations($form);
        foreach ($integrations as $integration) {
            if (!$integration->getTypeDefinition()->editionCheck($edition)) {
                continue;
            }

            $element = $integration->buildElement($form);
            $logger = $this->loggerProvider->getLogger($integration);

            $beforeEvent = $this->dispatcher->dispatch(new BeforeValidateEvent($form, $integration, $element));
            if (!$beforeEvent->isValid) {
                $logger->debug('Element integration validation skipped', ['form' => $form->getHandle()]);

                continue;
            }

            $element->validate();

            $this->dispatcher->dispatch(new AfterValidateEvent($form, $integration, $element));

            $errors = $element->errors();
            if ($errors->isNotEmpty()) {
                $this->mappingHelper->attachErrors($form, $element, $integration);
                $logger->debug('Element integration validation failed', ['form' => $form->getHandle(), 'errors' => $errors->getMessages()]);
            }
        }
    }

    public function connect(FormEventInterface $event): void
    {
        $edition = Freeform::getInstance()->edition();
        $form = $event->getForm();

        if (!$event->isValid) {
            return;
        }

        if ($form->isDisabled()->elements) {
            return;
        }

        $integrations = $this->getElementIntegrations($form);
        foreach ($integrations as $integration) {
            if (!$integration->getTypeDefinition()->editionCheck($edition)) {
                continue;
            }

            if (!$this->ruleValidator->isPassing($integration, $form)) {
                continue;
            }

            $element = $integration->buildElement($form);
            $logger = $this->loggerProvider->getLogger($integration);
            $integration->onBeforeConnect($form, $element);

            $beforeEvent = $this->dispatcher->dispatch(new BeforeConnectEvent($form, $integration, $element));
            if (!$beforeEvent->isValid) {
                continue;
            }

            $isSaved = Elements::saveElement($element, true, true, true);
            if (!$isSaved) {
                $errors = $element->errors()->getMessages();
                $logger->debug('Element integration failed to save', ['form' => $form->getHandle(), 'errors' => $errors]);
                foreach ($errors as $fieldErrors) {
                    $form->addErrors($fieldErrors);
                }

                continue;
            }

            $integration->onAfterConnect($form, $element);
            $this->mappingHelper->applyRelationships($form, $element, $integration);

            $this->dispatcher->dispatch(new AfterConnectEvent($form, $integration, $element));

            $logger->debug('Element integration saved', ['form' => $form->getHandle(), 'elementId' => $element->id]);

            $this->dispatcher->listen(
                RenderEmailEvent::class,
                static function (RenderEmailEvent $event) use ($element) {
                    $value = $event->getTwigVariable('element');
                    if (null === $value) {
                        $value = $element;
                    } elseif (\is_array($value)) {
                        $value[] = $element;
                    } else {
                        $value = [$value, $element];
                    }

                    $event->setTwigVariable('element', $value);
                }
            );
        }
    }

    /**
     * @return ElementIntegrationInterface[]
     */
    private function getElementIntegrations(Form $form): array
    {
        $integrations = $this->integrationsProvider->getForForm($form, ElementIntegrationInterface::class);

        return array_values(
            array_filter(
                $integrations,
                static fn (ElementIntegrationInterface $integration) => $integration->isConnectable()
            )
        );
    }
}
