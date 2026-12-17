<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Square\EventListeners;

use CraftCms\Cms\Element\Events\ElementLifecycleSaved;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Bundles\Rules\RuleValidator;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\AfterSubmitAttemptEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentStorageService;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Fields\SquareField;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Services\SquarePaymentService;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Square;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;

class FinalizePayment extends FeatureBundle
{
    private array $locks = [];
    private array $verifiedPayments = [];

    public function __construct(
        private FormIntegrationsProvider $integrationsProvider,
        private SquarePaymentService $paymentService,
        private RuleValidator $ruleValidator,
        private PaymentStorageService $storageService,
    ) {
        $dispatcher = app(FreeformDispatcher::class);
        $dispatcher->listen(SubmitEvent::class, [$this, 'onSubmit']);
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

        // Check the entire layout again at final submission, including earlier pages.
        foreach ($form->getLayout()->getFields(SquareField::class) as $field) {
            if ($this->ruleValidator->isFieldHidden($form, $field)) {
                continue;
            }

            $paymentId = $field->getValue();
            if (('' === $paymentId || null === $paymentId) && !$field->isRequired()) {
                continue;
            }

            try {
                if (!\is_string($paymentId) || '' === $paymentId) {
                    throw new \InvalidArgumentException('A completed Square payment is required.');
                }
                $configured = $field->getIntegration();
                $integration = $configured ? $this->integrationsProvider->getFirstForForm(
                    $form,
                    Square::class,
                    filter: static fn ($integration) => $integration->getId() === $configured->getId(),
                ) : null;
                if (!$integration) {
                    throw new \InvalidArgumentException('Square integration is unavailable.');
                }

                $this->storageService->assertCanStore($form, $integration, 'Square');

                $key = 'freeform-square-'.hash('sha256', $integration->getId().'|'.$paymentId);
                $formId = spl_object_id($form);
                if (isset($this->locks[$formId][$key])) {
                    throw new \InvalidArgumentException('Square payment is already being processed.');
                }
                $lock = Cache::lock($key, 60);

                try {
                    $lock->block(10);
                } catch (LockTimeoutException) {
                    throw new \InvalidArgumentException('Square payment is already being processed.');
                }
                $this->locks[$formId][$key] = $lock;

                // Use the primary database under the payment lock so a concurrent request
                // cannot reuse the payment before its payment record is committed.
                $payment = PaymentRecord::findOne([
                    'integrationId' => $integration->getId(),
                    'resourceId' => $paymentId,
                ]);
                if ($payment && ((int) $payment->submissionId !== (int) $submission->id || (int) $payment->fieldId !== $field->getId())) {
                    throw new \InvalidArgumentException('Square payment has already been used.');
                }

                $details = $this->paymentService->verify($form, $integration, $field, $paymentId);
                $this->verifiedPayments[spl_object_id($submission)][] = [$field, $integration, $paymentId, $details, $payment];
            } catch (\Throwable $exception) {
                $message = $exception instanceof \InvalidArgumentException
                    ? $exception->getMessage()
                    : 'Unable to verify the Square payment. If you see a charge, contact the site owner before trying again.';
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
        $submission = $event->element;
        if (!$submission instanceof Submission) {
            return;
        }

        $id = spl_object_id($submission);
        foreach ($this->verifiedPayments[$id] ?? [] as [$field, $integration, $paymentId, $details, $payment]) {
            $payment ??= new PaymentRecord();
            $payment->integrationId = $integration->getId();
            $payment->fieldId = $field->getId();
            $payment->submissionId = $submission->id;
            $payment->resourceId = $paymentId;
            $payment->type = 'payment';
            $payment->amount = $details['amount_money']['amount'];
            $payment->currency = $details['amount_money']['currency'];
            $payment->status = $details['status'];
            if (!$payment->save()) {
                // This event runs inside Craft's element-save transaction. A payment
                // persistence failure must roll back the submission as well.
                throw new \RuntimeException('Unable to store verified Square payment.');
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

        PaymentStorageService::releaseLocksAfterTransaction($keys);
    }
}
