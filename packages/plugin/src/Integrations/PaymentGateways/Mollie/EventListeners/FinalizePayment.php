<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Mollie\EventListeners;

use CraftCms\Cms\Element\Events\ElementLifecycleSaved;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Bundles\Rules\RuleValidator;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\AfterSubmitAttemptEvent;
use Solspace\Freeform\Events\Forms\AfterSubmitEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentStorageService;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Fields\MollieField;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Mollie;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Services\MolliePaymentService;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Services\MolliePriceService;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Services\MollieSubmissionPayments;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;

class FinalizePayment extends FeatureBundle
{
    private array $verifiedPayments = [];
    private array $locks = [];
    private array $forms = [];

    public function __construct(
        private FormIntegrationsProvider $integrationsProvider,
        private IntegrationClientProvider $clientProvider,
        private RuleValidator $ruleValidator,
        private PaymentStorageService $storageService,
    ) {
        $dispatcher = app(FreeformDispatcher::class);
        $dispatcher->listen(SubmitEvent::class, [$this, 'onSubmit']);
        $dispatcher->listen(AfterSubmitEvent::class, [$this, 'onAfterSubmit']);
        $dispatcher->listen(ElementLifecycleSaved::class, [$this, 'onSubmissionSaved']);
        $dispatcher->listen(AfterSubmitAttemptEvent::class, [$this, 'releaseLocks']);
    }

    public function onSubmit(SubmitEvent $event): void
    {
        $form = $event->getForm();
        if (!$event->isValid || $form->getActions()) {
            return;
        }

        $submission = $form->getSubmission();
        if (!$submission) {
            return;
        }

        $instanceId = spl_object_id($form);
        foreach ($form->getLayout()->getFields(MollieField::class) as $field) {
            if ($this->ruleValidator->isFieldHidden($form, $field)) {
                continue;
            }

            $paymentId = $field->getValue();
            if ((null === $paymentId || '' === $paymentId) && !$field->isRequired()) {
                continue;
            }

            try {
                if (!\is_string($paymentId) || '' === $paymentId) {
                    throw new \InvalidArgumentException('A Mollie checkout is required.');
                }

                $configured = $field->getIntegration();
                $integration = $configured ? $this->integrationsProvider->getFirstForForm(
                    $form,
                    Mollie::class,
                    filter: static fn (Mollie $candidate) => $candidate->getId() === $configured->getId(),
                ) : null;
                if (!$integration) {
                    throw new \InvalidArgumentException('Mollie integration is unavailable.');
                }

                $this->storageService->assertCanStore($form, $integration, 'Mollie');

                $lock = 'freeform-mollie-webhook-'.hash('sha256', $paymentId);
                if (isset($this->locks[$instanceId][$lock])) {
                    throw new \InvalidArgumentException('This Mollie payment is already being processed.');
                }
                $paymentLock = Cache::lock($lock, 60);

                try {
                    $paymentLock->block(5);
                } catch (LockTimeoutException) {
                    throw new \InvalidArgumentException('This Mollie payment is already being processed.');
                }
                $this->locks[$instanceId][$lock] = $paymentLock;

                $existing = PaymentRecord::findOne([
                    'integrationId' => $integration->getId(),
                    'resourceId' => $paymentId,
                ]);
                if ($existing) {
                    throw new \InvalidArgumentException('This Mollie payment has already been used.');
                }

                $this->clientProvider->getAuthorizedClient($integration);
                $payment = (new MolliePaymentService($integration))->getPayment($paymentId);
                $amount = (new MolliePriceService())->getAmount($form, $field);

                if (
                    ($payment['id'] ?? null) !== $paymentId
                    || (int) ($payment['metadata']['formId'] ?? 0) !== $form->getId()
                    || ($payment['metadata']['fieldHandle'] ?? null) !== $field->getHandle()
                    || ($payment['amount']['value'] ?? null) !== number_format($amount / 100, 2, '.', '')
                    || ($payment['amount']['currency'] ?? null) !== strtoupper($field->getCurrency())
                    || !\in_array($payment['status'] ?? null, ['open', 'pending', 'authorized', 'paid'], true)
                ) {
                    throw new \InvalidArgumentException('Mollie did not confirm a payment for this form.');
                }

                $this->verifiedPayments[$instanceId][] = [$field, $integration, $payment];
                $this->forms[spl_object_id($submission)] = $form;
            } catch (\Throwable $exception) {
                $message = $exception instanceof \InvalidArgumentException
                    ? $exception->getMessage()
                    : 'Unable to verify the Mollie checkout. Please try again.';
                $field->addError(Freeform::t($message));
                $form->addError(Freeform::t($message));
                $event->isValid = false;

                return;
            }
        }
    }

    public function onSubmissionSaved(ElementLifecycleSaved $event): void
    {
        $submission = $event->element;
        if (!$submission instanceof Submission) {
            return;
        }

        $key = spl_object_id($submission);
        $form = $this->forms[$key] ?? null;
        unset($this->forms[$key]);
        if (!$form) {
            return;
        }

        foreach ($this->verifiedPayments[spl_object_id($form)] ?? [] as [$field, $integration, $verified]) {
            $payment = new PaymentRecord();
            $payment->integrationId = $integration->getId();
            $payment->fieldId = $field->getId();
            $payment->submissionId = $submission->id;
            $payment->resourceId = $verified['id'];
            $payment->type = 'payment';
            $payment->currency = $verified['amount']['currency'];
            $payment->amount = (float) $verified['amount']['value'];
            $payment->status = $verified['status'];
            $metadata = $this->buildMetadata($verified, $payment, $payment->resourceId);
            $metadata[MollieSubmissionPayments::REQUIRE_CONFIRMATION] = true;
            $metadata[MollieSubmissionPayments::REQUIRE_SPAM_CHECK]
                = Freeform::getInstance()->submissions->shouldDeferPostProcessForAsyncSpam($form);
            $payment->metadata = json_encode($metadata, \JSON_THROW_ON_ERROR);

            if (!$payment->save()) {
                throw new \RuntimeException('Could not store the verified Mollie payment.');
            }
        }
    }

    public function onAfterSubmit(SubmitEvent $event): void
    {
        $form = $event->getForm();
        if (!$form->getSubmission()?->id) {
            return;
        }

        foreach ($this->verifiedPayments[spl_object_id($form)] ?? [] as [,, $verified]) {
            $this->storeReturnContext($form, $verified['id']);
        }
    }

    public function releaseLocks(SubmitEvent $event): void
    {
        $id = spl_object_id($event->getForm());
        $keys = $this->locks[$id] ?? [];
        unset($this->locks[$id], $this->verifiedPayments[$id]);
        if ($submission = $event->getForm()->getSubmission()) {
            unset($this->forms[spl_object_id($submission)]);
        }

        if (!$keys) {
            return;
        }

        PaymentStorageService::releaseLocksAfterTransaction($keys);
    }

    private function storeReturnContext(Form $form, string $paymentId): void
    {
        if (app()->runningInConsole() || !request()->hasSession()) {
            return;
        }

        $sourceUrl = (string) request()->input(Form::SOURCE_URL_KEY);
        if ('' === $sourceUrl) {
            $payload = $form->getProperties()->get('headlessPayload');
            if (\is_array($payload)) {
                $sourceUrl = (string) ($payload['context']['sourceUrl'] ?? '');
            }
        }

        if ('' !== $sourceUrl && false === filter_var($sourceUrl, \FILTER_VALIDATE_URL)) {
            $sourceUrl = '';
        }

        request()->session()->put(
            Mollie::SESSION_RETURN_KEY.$form->getId(),
            [
                'paymentId' => $paymentId,
                'sourceUrl' => $sourceUrl,
            ]
        );
    }

    private function buildMetadata(array $molliePayment, PaymentRecord $payment, string $paymentId): array
    {
        return [
            'gateway' => 'mollie',
            'paymentId' => $paymentId,
            'method' => $molliePayment['method'] ?? null,
            'description' => $molliePayment['description'] ?? null,
            'status' => $molliePayment['status'] ?? 'pending',
            'amount' => $molliePayment['amount']['value'] ?? $payment->amount,
            'currency' => $molliePayment['amount']['currency'] ?? $payment->currency,
            'createdAt' => $molliePayment['createdAt'] ?? null,
            'paidAt' => $molliePayment['paidAt'] ?? null,
        ];
    }
}
