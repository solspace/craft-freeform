<?php

namespace Solspace\Freeform\Integrations\Single\PostForwarding\EventListeners;

use craft\elements\Asset;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\RequestOptions;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\OutputAsJsonEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Events\PostForwarding\PostForwardingEvent;
use Solspace\Freeform\Events\Submissions\ProcessSubmissionEvent;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\Captchas\FriendlyCaptcha\FriendlyCaptcha;
use Solspace\Freeform\Integrations\Captchas\hCaptcha\hCaptcha;
use Solspace\Freeform\Integrations\Captchas\ReCaptcha\ReCaptcha;
use Solspace\Freeform\Integrations\Captchas\Turnstile\Turnstile;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Services\MollieSubmissionPayments;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingDestination;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Library\Integrations\Types\Captchas\CaptchaIntegrationInterface;
use Solspace\Freeform\Library\Logging\FreeformLogger;
use yii\base\Event;

class PostForwardingTrigger extends FeatureBundle
{
    private const VALID_OPTIONS = [
        RequestOptions::MULTIPART,
        RequestOptions::FORM_PARAMS,
        RequestOptions::JSON,
        RequestOptions::BODY,
    ];

    public function __construct(
        private FormIntegrationsProvider $integrationsProvider,
        private IsolatedTwig $isolatedTwig,
        private IntegrationLoggerProvider $loggerProvider,
        private MollieSubmissionPayments $molliePayments = new MollieSubmissionPayments(),
        private PostForwardingDestination $destination = new PostForwardingDestination(),
    ) {
        Event::on(
            Form::class,
            Form::EVENT_AFTER_SUBMIT,
            [$this, 'sendPostPayloadAfterSubmit']
        );

        Event::on(
            Form::class,
            Form::EVENT_AFTER_ASYNC_SPAM_VALIDATION,
            [$this, 'sendPostPayloadAfterAsyncSpamValidation']
        );

        Event::on(
            Submission::class,
            Submission::EVENT_PROCESS_SUBMISSION,
            [$this, 'sendPostPayloadAfterMollieConfirmation']
        );

        Event::on(
            Form::class,
            Form::EVENT_OUTPUT_AS_JSON,
            [$this, 'attachToJson']
        );
    }

    public function sendPostPayloadAfterSubmit(SubmitEvent $event): void
    {
        // When hold is enabled, forwarding is triggered only after async spam validation.
        if ($this->integrationsProvider->shouldDeferPostProcessForAsyncSpam($event->getForm())) {
            return;
        }

        $this->sendPostPayloadAfterAsyncSpamValidation($event);
    }

    public function sendPostPayloadAfterAsyncSpamValidation(SubmitEvent $event): void
    {
        if (!$this->molliePayments->handles($event->getForm(), $event->getSubmission())) {
            $this->sendPostPayload($event);
        }
    }

    public function sendPostPayloadAfterMollieConfirmation(ProcessSubmissionEvent $event): void
    {
        if ($this->molliePayments->handles($event->getForm(), $event->getSubmission())) {
            $this->sendPostPayload(new SubmitEvent($event->getForm()));
        }
    }

    public function attachToJson(OutputAsJsonEvent $event): void
    {
        $form = $event->getForm();

        if ($form->isDisabled()->payload) {
            return;
        }

        $integration = $this->integrationsProvider->getSingleton($form, PostForwarding::class);
        if (!$integration) {
            return;
        }

        $event->add('postForwarding', [
            'url' => $integration->getUrl(),
            'errorTrigger' => $integration->getErrorTrigger(),
            'sendFiles' => $integration->isSendFiles(),
        ]);
    }

    private function sendPostPayload(SubmitEvent $event): void
    {
        $form = $event->getForm();
        $submission = $form->getSubmission();

        if ($form->isDisabled()->payload || $form->isMarkedAsSpam()) {
            return;
        }

        $integration = $this->integrationsProvider->getSingleton($form, PostForwarding::class);
        if (!$integration) {
            return;
        }

        $logger = $this->loggerProvider->getLogger($integration);

        $urlTemplate = $integration->getUrl();
        $url = $this->isolatedTwig->render($urlTemplate, ['form' => $form, 'submission' => $submission]);
        $triggerPhrase = $integration->getErrorTrigger();
        $triggerPhrase = $this->isolatedTwig->render($triggerPhrase, ['form' => $form, 'submission' => $submission]);

        if (!$url) {
            $logger->debug('POST forwarding URL is not set', ['form' => $form->getHandle(), 'submission' => $submission?->id]);

            return;
        }

        $origin = null;
        if (!$integration->allowsAdvancedDestinations()) {
            try {
                $origin = $this->destination->getFixedOrigin($urlTemplate);
                $this->destination->requireSameOrigin($origin, new Uri($url));
            } catch (\InvalidArgumentException $exception) {
                Freeform::getInstance()->logger->getLogger(FreeformLogger::PAYLOAD_FORWARDING)->error($exception->getMessage(), [
                    'form' => $form->getHandle(),
                    'submission' => $submission?->id,
                ]);

                return;
            }
        }

        $fields = $form->getLayout()->getFields();

        $payload = [];
        $files = [];

        foreach ($fields as $field) {
            if (!$field->getHandle()) {
                continue;
            }

            if ($field instanceof FileUploadField && $integration->isSendFiles()) {
                $assets = $field->getAssets()->all();

                /** @var Asset $asset */
                foreach ($assets as $asset) {
                    $resource = $asset->getVolume()->getFileStream($asset->getPath());
                    $files[] = [
                        'name' => $field->getHandle(),
                        'contents' => $resource,
                        'filename' => $asset->getFilename(),
                    ];
                }
            } else {
                $payload[$field->getHandle()] = $field->getValue();
            }
        }

        $csrfTokenName = \Craft::$app->config->general->csrfTokenName;

        $payload[$csrfTokenName] = \Craft::$app->request->csrfToken;
        $payload['submission-id'] = $submission->id;
        $payload['submission-token'] = $submission->token;
        $payload['submission-title'] = $submission->title;
        $payload['submission-ip'] = $submission->ip;

        $responseFields = [
            ReCaptcha::class => 'g-recaptcha-response',
            hCaptcha::class => 'h-captcha-response',
            Turnstile::class => 'cf-turnstile-response',
            FriendlyCaptcha::class => 'frc-captcha-response',
        ];

        if (!$form->isDisabled()->captchas) {
            $integrations = $this->integrationsProvider->getForForm($form, CaptchaIntegrationInterface::class);
            foreach ($integrations as $integration) {
                foreach ($responseFields as $class => $fieldName) {
                    if ($integration instanceof $class) {
                        $payload[$fieldName] = \Craft::$app->request->post($fieldName);

                        break 2;
                    }
                }
            }
        }

        // Detect and grab manual Captcha integration response values
        foreach ($responseFields as $class => $fieldName) {
            if (\Craft::$app->request->post($fieldName)) {
                $payload[$fieldName] = \Craft::$app->request->post($fieldName);

                break;
            }
        }

        $client = \Craft::createGuzzleClient($origin ? ['handler' => HandlerStack::create(new CurlHandler())] : []);
        $payloadEvent = new PostForwardingEvent(
            $client,
            new Request('POST', $url),
            $url,
            [],
            $payload
        );

        Event::trigger(PostForwarding::class, PostForwarding::EVENT_POST_FORWARDING, $payloadEvent);
        if (!$payloadEvent->isValid) {
            $logger->debug('POST forwarding event was not valid', ['form' => $form->getHandle(), 'submission' => $submission?->id]);

            return;
        }

        $client = $payloadEvent->getClient();
        $request = $payloadEvent->getRequest();

        $options = $payloadEvent->getOptions();
        $payload = $payloadEvent->getPayload();

        $isOptionValid = array_intersect(array_keys($options), self::VALID_OPTIONS);
        if (!$isOptionValid) {
            if (empty($files) || !$integration->isSendFiles()) {
                $options[RequestOptions::FORM_PARAMS] = $payload;
            } else {
                $options[RequestOptions::MULTIPART] = array_merge(
                    $files,
                    array_map(
                        static fn ($key, $value) => ['name' => $key, 'contents' => $value],
                        array_keys($payload),
                        array_values($payload),
                    ),
                );
            }
        }

        $baseLogger = Freeform::getInstance()->logger->getLogger(FreeformLogger::PAYLOAD_FORWARDING);

        $logger->debug(
            'Sending POST payload',
            [
                'form' => $form->getHandle(),
                'submission' => $submission?->id,
                'url' => $url,
                'payload' => $payload,
            ],
        );

        try {
            if ($origin) {
                $options = array_replace($options, $this->destination->getRequestOptions($origin, $request));
            }
            $response = $client->send($request, $options);
            $status = $response->getStatusCode();

            $logContext = [
                'url' => $url,
                'form' => $form->getHandle(),
                'submission' => $submission?->id,
                'response' => (string) $response->getBody(),
            ];

            if ($status >= 200 && $status < 300) {
                if ($triggerPhrase) {
                    if (false !== strripos($logContext['response'], $triggerPhrase)) {
                        $baseLogger->error('POST forwarding failed', ['form' => $form->getHandle(), $logContext]);
                    }
                }

                $logger->info('POST forwarding successful', $logContext);
            } else {
                $logger->error('POST forwarding failed', $logContext);
            }
        } catch (\Exception $e) {
            $message = $e->getMessage();

            $logContext = [
                'url' => $url,
                'form' => $form->getHandle(),
                'submission' => $submission?->id,
                'message' => $message,
            ];

            if (method_exists($e, 'getResponse') && $e->getResponse()) {
                $logContext['response'] = (string) $e->getResponse()->getBody();
            }

            $logger->error('POST forwarding could not send payload', $logContext);
        }
    }
}
