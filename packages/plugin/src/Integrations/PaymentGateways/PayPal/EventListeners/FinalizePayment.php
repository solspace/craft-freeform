<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\PayPal\EventListeners;

use CraftCms\Cms\Element\Events\ElementLifecycleSaved;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as SoftEvent;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Bundles\Rules\RuleValidator;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\AfterSubmitAttemptEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentStorageService;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\Fields\PayPalField;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\PayPal;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\Services\PayPalPaymentService;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Models\Eloquent\PaymentRepository;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;

class FinalizePayment extends FeatureBundle
{
    private array $locks = [];
    private array $verifiedPayments = [];

    public function __construct(
        private FormIntegrationsProvider $integrationsProvider,
        private PayPalPaymentService $paymentService,
        private RuleValidator $ruleValidator,
        private PaymentStorageService $storageService,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(SubmitEvent::class, [$this, 'onSubmit'])
        ;
        SoftEvent::listen(ElementLifecycleSaved::class, [$this, 'onSubmissionSaved']);
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterSubmitAttemptEvent::class, [$this, 'releaseLocks'])
        ;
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

        // Check the entire layout again at final submission, including earlier pages.
        foreach ($form->getLayout()->getFields(PayPalField::class) as $field) {
            if ($this->ruleValidator->isFieldHidden($form, $field)) {
                continue;
            }

            $orderId = $field->getValue();
            if (('' === $orderId || null === $orderId) && !$field->isRequired()) {
                continue;
            }

            try {
                if (!\is_string($orderId) || '' === $orderId) {
                    throw new \InvalidArgumentException('A completed PayPal payment is required.');
                }
                $configured = $field->getIntegration();
                $integration = $configured ? $this->integrationsProvider->getFirstForForm(
                    $form,
                    PayPal::class,
                    filter: static fn ($integration) => $integration->getId() === $configured->getId(),
                ) : null;
                if (!$integration) {
                    throw new \InvalidArgumentException('PayPal integration is unavailable.');
                }

                $this->storageService->assertCanStore($form, $integration, 'PayPal');

                $key = 'freeform-paypal-'.hash('sha256', $integration->getId().'|'.$orderId);
                $formId = spl_object_id($form);
                $lock = Cache::lock($key, 10);
                if (isset($this->locks[$formId][$key]) || !$lock->get()) {
                    throw new \InvalidArgumentException('PayPal payment is already being processed.');
                }
                $this->locks[$formId][$key] = $lock;

                // Under the order lock so a concurrent request cannot reuse the order
                // before its payment record is committed.
                $payment = PaymentRecord::findOne([
                    'integrationId' => $integration->getId(),
                    'resourceId' => $orderId,
                ]);
                if ($payment && ((int) $payment->submissionId !== (int) $submission->id || (int) $payment->fieldId !== $field->getId())) {
                    throw new \InvalidArgumentException('PayPal payment has already been used.');
                }

                [$order, $capture] = $this->paymentService->verify($form, $integration, $field, $orderId);
                $this->verifiedPayments[spl_object_id($submission)][] = [$field, $integration, $orderId, $order, $capture, $payment];
            } catch (\Throwable $exception) {
                $message = $exception instanceof \InvalidArgumentException
                    ? $exception->getMessage()
                    : 'Unable to verify PayPal payment. Please try again.';
                $field->addError(Freeform::t($message));
                $form->addError(Freeform::t($message));
                $event->isValid = false;
                $this->releaseLocks($event);

                return;
            }
        }
    }

    public function onSubmissionSaved(ElementLifecycleSaved $event): void
    {
        if (!$event->element instanceof Submission) {
            return;
        }

        $submission = $event->element;
        $id = spl_object_id($submission);
        foreach ($this->verifiedPayments[$id] ?? [] as [$field, $integration, $orderId, $order, $capture, $payment]) {
            $payment ??= new PaymentRecord();
            $payment->integrationId = $integration->getId();
            $payment->fieldId = $field->getId();
            $payment->submissionId = $submission->id;
            $payment->resourceId = $orderId;
            $payment->type = 'payment';
            $payment->amount = (float) $capture->amount->value;
            $payment->currency = $capture->amount->currency_code;
            $payment->status = $capture->status;
            $payment->metadata = json_encode($this->buildMetadata($order, $capture, $payment, $orderId));
            if (PaymentRepository::isAvailable()) {
                $row = (new PaymentRepository())->persistFromRecord($payment);
                if (null === $row) {
                    throw new \RuntimeException('Unable to store verified PayPal payment.');
                }
                PaymentRecord::hydrateFromRow($payment, $row);
            } elseif (!$payment->save()) {
                // This event runs inside Craft's element-save transaction. A payment
                // persistence failure must roll back the submission as well.
                throw new \RuntimeException('Unable to store verified PayPal payment.');
            }
        }
        unset($this->verifiedPayments[$id]);
    }

    public function releaseLocks(SubmitEvent $event): void
    {
        $form = $event->getForm();
        $id = spl_object_id($form);
        $keys = $this->locks[$id] ?? [];
        unset($this->locks[$id]);
        if ($submission = $form->getSubmission()) {
            unset($this->verifiedPayments[spl_object_id($submission)]);
        }
        if (!$keys) {
            return;
        }

        $release = static function () use ($keys): void {
            foreach ($keys as $lock) {
                if ($lock instanceof Lock) {
                    $lock->release();
                }
            }
        };
        $connection = DB::connection();
        $transaction = app('db.transactions')->getPendingTransactions()->first(
            static fn ($transaction) => $transaction->connection === $connection->getName() && 1 === $transaction->level
        );
        if ($transaction) {
            // Craft 6 commits through Laravel, including native element saves.
            $transaction->addCallback($release);
            $transaction->addCallbackForRollback($release);
        } else {
            $release();
        }
    }

    private function buildMetadata(object $order, ?object $capture, PaymentRecord $payment, string $orderId): array
    {
        $payer = $order->payment_source->paypal ?? $order->payer ?? null;
        $payerEmail = $payer->email_address ?? null;
        $payerGiven = $payer->name->given_name ?? null;
        $payerSurname = $payer->name->surname ?? null;
        $payerId = $payer->payer_id ?? $payer->account_id ?? null;
        $captureId = $capture->id ?? null;

        $captureSelfLink = null;
        foreach (($capture->links ?? []) as $l) {
            if (($l->rel ?? '') === 'self') {
                $captureSelfLink = $l->href ?? null;

                break;
            }
        }

        $paypalFee = $capture->seller_receivable_breakdown->paypal_fee->value ?? null;
        $netAmount = $capture->seller_receivable_breakdown->net_amount->value ?? null;

        return [
            'gateway' => 'paypal',
            'status' => $payment->status,
            'currency' => $payment->currency,
            'amount' => $payment->amount,
            'orderId' => (string) ($order->id ?? $orderId),
            'captureId' => $captureId,
            'captureLink' => $captureSelfLink,
            'payerEmail' => $payerEmail,
            'payerGivenName' => $payerGiven,
            'payerSurname' => $payerSurname,
            'payerId' => $payerId,
            'paypalFee' => $paypalFee,
            'netAmount' => $netAmount,
            'unit' => 'dollars',
        ];
    }
}
