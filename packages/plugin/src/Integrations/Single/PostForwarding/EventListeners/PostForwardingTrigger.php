<?php

namespace Solspace\Freeform\Integrations\Single\PostForwarding\EventListeners;

use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Cms;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\RequestOptions;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\Events\Forms\AfterAsyncSpamValidationEvent;
use Solspace\Freeform\Events\Forms\AfterSubmitEvent;
use Solspace\Freeform\Events\Forms\OutputAsJsonEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Events\PostForwarding\PostForwardingEvent;
use Solspace\Freeform\Events\Submissions\ProcessSubmissionEvent;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\Captchas\FriendlyCaptcha\FriendlyCaptcha;
use Solspace\Freeform\Integrations\Captchas\hCaptcha\hCaptcha;
use Solspace\Freeform\Integrations\Captchas\ReCaptcha\ReCaptcha;
use Solspace\Freeform\Integrations\Captchas\Turnstile\Turnstile;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Services\MollieSubmissionPayments;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingDestination;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\GuzzleHelper;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Library\Integrations\Types\Captchas\CaptchaIntegrationInterface;
use Solspace\Freeform\Library\Logging\FreeformLogger;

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
        ?FreeformDispatcher $dispatcher = null,
        private PostForwardingDestination $destination = new PostForwardingDestination(),
    ) {
        $dispatcher ??= app(FreeformDispatcher::class);
        $dispatcher->listen(AfterSubmitEvent::class, [$this, 'sendPostPayloadAfterSubmit']);
        $dispatcher->listen(AfterAsyncSpamValidationEvent::class, [$this, 'sendPostPayloadAfterAsyncSpamValidation']);
        $dispatcher->listen(ProcessSubmissionEvent::class, [$this, 'sendAfterPaymentConfirmation']);
        $dispatcher->listen(OutputAsJsonEvent::class, [$this, 'attachToJson']);
    }

    public function sendPostPayloadAfterSubmit(AfterSubmitEvent $event): void
    {
        // When hold is enabled, forwarding is triggered only after async spam validation.
        if ($this->integrationsProvider->shouldDeferPostProcessForAsyncSpam($event->getForm())) {
            return;
        }

        $this->sendUnlessPaymentIsPending($event);
    }

    public function sendPostPayloadAfterAsyncSpamValidation(AfterAsyncSpamValidationEvent $event): void
    {
        $this->sendUnlessPaymentIsPending($event);
    }

    public function sendAfterPaymentConfirmation(ProcessSubmissionEvent $event): void
    {
        if (app(MollieSubmissionPayments::class)->handles($event->getForm(), $event->getSubmission())) {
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

    private function sendUnlessPaymentIsPending(SubmitEvent $event): void
    {
        $submission = $event->getSubmission();
        if (!$submission || !app(MollieSubmissionPayments::class)->handles($event->getForm(), $submission)) {
            $this->sendPostPayload($event);
        }
    }

    private function sendPostPayload(SubmitEvent $event): void
    {
        $form = $event->getForm();
        $submission = $event->getSubmission();

        if ($form->isDisabled()->payload || $form->isMarkedAsSpam()) {
            return;
        }

        $integration = $this->integrationsProvider->getSingleton($form, PostForwarding::class);
        if (!$integration) {
            return;
        }

        $logger = $this->loggerProvider->getLogger($integration);

        $source = $integration->getUrl();
        $url = $this->isolatedTwig->render($source, ['form' => $form, 'submission' => $submission]);
        $triggerPhrase = $integration->getErrorTrigger();
        $triggerPhrase = $this->isolatedTwig->render($triggerPhrase, ['form' => $form, 'submission' => $submission]);

        if (!$url) {
            $logger->debug('POST forwarding URL is not set', ['form' => $form->getHandle(), 'submission' => $submission?->id]);

            return;
        }

        $origin = null;

        try {
            $destination = new Uri($url);
            if (!\in_array($destination->getScheme(), ['http', 'https'], true) || '' === $destination->getHost()) {
                throw new \InvalidArgumentException('The Post Forwarding URL must use HTTP or HTTPS.');
            }
            if (!$integration->allowsAdvancedDestinations()) {
                $origin = $this->destination->getFixedOrigin($source);
                $this->destination->requireSameOrigin($origin, $destination);
            }
        } catch (\InvalidArgumentException $exception) {
            Freeform::getInstance()->logger->getLogger(FreeformLogger::PAYLOAD_FORWARDING)->error($exception->getMessage(), [
                'form' => $form->getHandle(),
                'submission' => $submission?->id,
            ]);

            return;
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
                    $resource = $asset->getStream();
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

        $csrfTokenName = (string) (Cms::config()->csrfTokenName ?: config('session.csrf_token_name', '_token'));

        $payload[$csrfTokenName] = csrf_token();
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
                        $payload[$fieldName] = request()->post($fieldName);

                        break 2;
                    }
                }
            }
        }

        // Detect and grab manual Captcha integration response values
        foreach ($responseFields as $class => $fieldName) {
            if (request()->post($fieldName)) {
                $payload[$fieldName] = request()->post($fieldName);

                break;
            }
        }

        $client = GuzzleHelper::client();
        $payloadEvent = new PostForwardingEvent(
            $client,
            new Request('POST', $destination),
            $url,
            [],
            $payload
        );

        $payloadEvent = app(FreeformDispatcher::class)->dispatch($payloadEvent);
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
            } elseif (!\in_array($request->getUri()->getScheme(), ['http', 'https'], true) || '' === $request->getUri()->getHost()) {
                throw new \InvalidArgumentException('The Post Forwarding request must use HTTP or HTTPS.');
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
