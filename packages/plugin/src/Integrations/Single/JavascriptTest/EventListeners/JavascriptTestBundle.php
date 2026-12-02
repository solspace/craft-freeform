<?php

namespace Solspace\Freeform\Integrations\Single\JavascriptTest\EventListeners;

use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\Events\Forms\BeforeValidateEvent;
use Solspace\Freeform\Events\Forms\CollectScriptsEvent;
use Solspace\Freeform\Events\Forms\OutputAsJsonEvent;
use Solspace\Freeform\Events\Forms\PrepareAjaxResponsePayloadEvent;
use Solspace\Freeform\Events\Forms\RenderAfterClosingTagEvent;
use Solspace\Freeform\Events\Forms\RenderAfterOpenTagEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Events\Forms\ValidationEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\Single\JavascriptTest\JavascriptTest;
use Solspace\Freeform\Library\Attributes\Attributes;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\DataObjects\SpamReason;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\CryptoHelper;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Services\Headless\HeadlessPayloadHelper;
use Solspace\Freeform\Services\SettingsService;

use function CraftCms\Cms\craftAuth;

class JavascriptTestBundle extends FeatureBundle
{
    public function __construct(
        private FormIntegrationsProvider $integrationsProvider,
        private IntegrationLoggerProvider $loggerProvider,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(OutputAsJsonEvent::class, [$this, 'attachToJson'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RenderAfterOpenTagEvent::class, [$this, 'addJavascriptTestInputToForm'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RenderAfterClosingTagEvent::class, [$this, 'addJavascriptTestScript'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(CollectScriptsEvent::class, [$this, 'collectScripts'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeValidateEvent::class, [$this, 'validateJavascript'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(PrepareAjaxResponsePayloadEvent::class, [$this, 'attachToAjaxPayload'])
        ;
    }

    public function addJavascriptTestInputToForm(RenderTagEvent $event): void
    {
        $form = $event->getForm();
        $integration = $this->getIntegration($form);
        if (!$integration) {
            return;
        }

        $event->addChunk($this->getJavascriptTestInput($form));
    }

    public function attachToJson(OutputAsJsonEvent $event): void
    {
        $form = $event->getForm();
        $integration = $this->getIntegration($form);
        if (!$integration) {
            return;
        }

        $event->add('javascriptTest', $this->getIntegrationAttributes($integration));
    }

    public function validateJavascript(ValidationEvent $event): void
    {
        $form = $event->getForm();
        $integration = $this->getIntegration($form);
        if (!$integration) {
            return;
        }

        $logger = $this->loggerProvider->getLogger($integration);

        $javascriptTestInputName = $integration->getInputName();
        $settings = $this->getSettingsService();
        if ($settings->isBypassSpamCheckOnLoggedInUsers() && craftAuth()->id()) {
            $logger->debug('Skipping Javascript Test check for logged in user');

            return;
        }

        if ($form->isGraphQLPosted()) {
            $logger->debug('Skipping Javascript Test check for GraphQL request');

            return;
        }

        $postedValue = null;

        if ($form->isHeadlessPosted()) {
            $meta = HeadlessPayloadHelper::getMeta($form);
            $values = HeadlessPayloadHelper::getValues($form);

            if (
                isset($meta['javascriptTest']['name'], $meta['javascriptTest']['value'])
                && $javascriptTestInputName === $meta['javascriptTest']['name']
                && '' === $meta['javascriptTest']['value']
            ) {
                $logger->debug('Javascript Test passed for headless meta');

                return;
            }

            if (\array_key_exists($javascriptTestInputName, $values) && '' === $values[$javascriptTestInputName]) {
                $logger->debug('Javascript Test passed for headless values');

                return;
            }

            $postedValue = $values[$javascriptTestInputName] ?? $meta['javascriptTest']['value'] ?? null;
        } else {
            /** @var array $postValues */
            $postedValue = request()->post($javascriptTestInputName);
            if ('' === $postedValue) {
                $logger->debug('Javascript Test passed successfully.');

                return;
            }
        }

        if ($settings->isSpamBehaviorDisplayErrors()) {
            $errorMessage = $integration->getErrorMessage();
            if (!$errorMessage) {
                $errorMessage = 'Javascript Test is invalid';
            }

            $form->addError(Freeform::t($errorMessage));
        }

        $form->markAsSpam(SpamReason::TYPE_JS_TEST, 'Javascript Test failed', $postedValue);
        $logger->debug('Javascript Test failed.', ['value' => $postedValue]);
    }

    public function getJavascriptTestInput(Form $form): string
    {
        $integration = $this->getIntegration($form);
        if (!$integration) {
            return '';
        }

        $name = $integration->getInputName();
        $fieldPrefix = $form->getFieldPrefix();
        $id = $fieldPrefix.$name;

        $attributes = new Attributes([
            'type' => 'text',
            'value' => CryptoHelper::getUniqueToken(20),
            'name' => $name,
            'id' => $id,
            'aria-hidden' => 'true',
            'autocomplete' => 'off',
            'tabindex' => '-1',
        ]);

        return <<<EOS
            <div class="{$id} ff-optical" aria-hidden="true" tabindex="-1">
                <label data-ff-check aria-hidden="true" tabindex="-1" for="{$id}">Freeform Check</label>
                <input {$attributes} />
            </div>
            EOS;
    }

    public function addJavascriptTestScript(RenderTagEvent $event): void
    {
        if (!$event->isGenerateTag()) {
            return;
        }

        $form = $event->getForm();
        $integration = $this->getIntegration($form);
        if (!$integration) {
            return;
        }

        $event->addScript(__DIR__.'/../Scripts/js-test.js');
    }

    public function collectScripts(CollectScriptsEvent $event): void
    {
        $event->addScript('freeform.js-test', __DIR__.'/../Scripts/js-test.js');
    }

    public function attachToAjaxPayload(PrepareAjaxResponsePayloadEvent $event): void
    {
        $form = $event->getForm();
        $integration = $this->getIntegration($form);
        if (!$integration) {
            return;
        }

        $event->add('javascriptTest', $this->getIntegrationAttributes($integration));
    }

    private function getIntegration(Form $form): ?JavascriptTest
    {
        if ($form->isDisabled()->javascriptTest) {
            return null;
        }

        $integration = $this->integrationsProvider->getSingleton($form, JavascriptTest::class);
        if (!$integration) {
            return null;
        }

        return $integration;
    }

    private function getIntegrationAttributes(IntegrationInterface $integration): array
    {
        return [
            'errorMessage' => $integration->getErrorMessage(),
            'name' => $integration->getInputName(),
        ];
    }

    private function getSettingsService(): SettingsService
    {
        return $this->plugin()->settings;
    }
}
