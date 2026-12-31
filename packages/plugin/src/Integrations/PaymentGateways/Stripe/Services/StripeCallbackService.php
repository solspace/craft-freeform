<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services;

use CraftCms\Cms\Support\Url;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldTwig;
use Solspace\Freeform\Integrations\PaymentGateways\Events\AfterUpdateMetadataEvent;
use Solspace\Freeform\Integrations\PaymentGateways\Events\BeforeUpdateMetadataEvent;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Stripe;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Models\Eloquent\PaymentRepository;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;
use Solspace\Freeform\Records\SavedFormRecord;
use Solspace\Freeform\Services\SubmissionsService;
use Stripe\PaymentIntent;

class StripeCallbackService
{
    public function __construct(
        private SubmissionsService $submissionsService,
        private IntegrationLoggerProvider $loggerProvider,
        private IsolatedTwig $isolatedTwig,
        private StripeCheckoutService $checkout,
    ) {}

    public function handleSavedForm(
        Form $form,
        Stripe $integration,
        StripeField $field,
        PaymentIntent $paymentIntent,
        ?SavedFormRecord $savedForm,
    ): bool {
        $lockKey = 'freeform-stripe-payment-'.$integration->getId().'-'.$paymentIntent->id;
        $lock = Cache::lock($lockKey, 60);

        try {
            $lock->block(30);
        } catch (LockTimeoutException) {
            $this->loggerProvider->getLogger($integration)->error('Timed out waiting to handle Stripe payment', [
                'paymentIntent' => $paymentIntent->id,
            ]);

            throw new FreeformException('Timed out waiting to handle Stripe payment.');
        }

        try {
            return $this->processSavedForm($form, $integration, $field, $paymentIntent, $savedForm);
        } finally {
            $lock->release();
        }
    }

    private function processSavedForm(
        Form $form,
        Stripe $integration,
        StripeField $field,
        PaymentIntent $paymentIntent,
        ?SavedFormRecord $savedForm,
    ): bool {
        $logger = $this->loggerProvider->getLogger($integration);
        $logger->debug('Handling saved form', ['form' => $form->getHandle(), 'paymentIntent' => $paymentIntent->id]);

        $stripe = $integration->getStripeClient();
        $payment = PaymentRecord::findOne([
            'fieldId' => $field->getId(),
            'integrationId' => $integration->getId(),
            'resourceId' => $paymentIntent->id,
        ]);

        // Controllers may have loaded the saved form before another request consumed it.
        if ($payment) {
            $savedForm = null;
            if (PaymentIntent::STATUS_SUCCEEDED === $payment->status) {
                return true;
            }

            if (PaymentIntent::STATUS_SUCCEEDED === $paymentIntent->status
                && ((int) $payment->amount !== $paymentIntent->amount_received || $payment->currency !== $paymentIntent->currency)
            ) {
                $logger->warning('Stripe payment requires review. The amount or currency differs from the recorded payment.', [
                    'paymentIntent' => $paymentIntent->id,
                    'submissionId' => $payment->submissionId,
                ]);

                return false;
            }
        }

        if (!$payment && $savedForm) {
            // An incomplete intent can still be confirmed later. Keep its saved form.
            if (!self::canFinalize($paymentIntent)) {
                return false;
            }

            $savedForm = SavedFormRecord::findOne($savedForm->id);
            if (!$savedForm) {
                $logger->debug('Saved form already handled. Exiting.', ['paymentIntent' => $paymentIntent->id]);

                return false;
            }

            $paymentIntent = $stripe->paymentIntents->retrieve(
                $paymentIntent->id,
                ['expand' => ['customer', 'payment_method', 'invoice.subscription.plan.product']]
            );
            if (!self::canFinalize($paymentIntent)) {
                return false;
            }

            if (!$this->checkout->load($form, $integration, $field, $paymentIntent, $savedForm)) {
                $logger->warning('Stripe payment requires review. Freeform could not verify the checkout terms.', [
                    'form' => $form->getHandle(),
                    'paymentIntent' => $paymentIntent->id,
                ]);

                return false;
            }

            if (1 !== SavedFormRecord::deleteAll(['id' => $savedForm->id])) {
                return false;
            }

            if (PaymentIntent::STATUS_SUCCEEDED !== $paymentIntent->status && $integration->isSuppressOnFail()) {
                $form->disableFunctionality(['notifications', 'api']);
            }

            $form->setFinished(true);
            $this->submissionsService->handleSubmission($form);

            $type = null !== $paymentIntent->invoice ? 'subscription' : 'payment';

            if (!$form->getSubmission()->id) {
                $logger->debug('Submission not found', ['form' => $form->getHandle(), 'paymentIntent' => $paymentIntent->id]);

                return false;
            }

            $payment = new PaymentRecord();
            $payment->integrationId = $integration->getId();
            $payment->fieldId = $field->getId();
            $payment->submissionId = $form->getSubmission()->id;
            $payment->resourceId = $paymentIntent->id;
            $payment->type = $type;
            $payment->currency = $paymentIntent->currency;
            $payment->amount = $paymentIntent->amount;
        }

        if (!$payment) {
            $logger->debug('Payment record not found. Exiting.');

            return false;
        }

        $payment->status = $paymentIntent->status;
        $payment->link = $this->generateLink($paymentIntent, $integration);

        $metadata = [];
        $paymentMethod = null;
        if ($paymentIntent->last_payment_error) {
            $error = $paymentIntent->last_payment_error->toArray();
            unset($error['payment_method']);

            $paymentMethod = $paymentIntent->last_payment_error->payment_method;
            $metadata['error'] = $error;

            $logger->debug('Payment error', ['error' => $error]);
        } elseif ($paymentIntent->payment_method) {
            $paymentMethod = $paymentIntent->payment_method;
        }

        if ($paymentMethod) {
            if (\is_string($paymentMethod)) {
                $paymentMethod = $stripe->paymentMethods->retrieve($paymentMethod);
            }

            $metadata['type'] = $paymentMethod->type;

            $details = $paymentMethod->{$paymentMethod->type};
            if (\is_object($details)) {
                $metadata['details'] = $details->toArray();
            } elseif (\is_array($details)) {
                $metadata['details'] = $details;
            } else {
                try {
                    $metadata['details'] = json_decode($details, true);
                } catch (\Exception $e) {
                    $logger->error('Failed to decode payment method details', ['details' => $details]);
                    $metadata['details'] = [];
                }
            }

            $logger->debug('Payment method found', ['paymentMethod' => $paymentMethod->id]);
        }

        $planName = $paymentIntent?->invoice?->subscription?->plan?->product?->name ?? null;
        if ($planName) {
            $metadata['planName'] = $planName;
            $metadata['interval'] = $paymentIntent?->invoice?->subscription?->plan?->interval ?? null;
            $metadata['frequency'] = $paymentIntent?->invoice?->subscription?->plan?->interval_count ?? null;

            $logger->debug('Subscription plan found', ['planName' => $planName, 'interval' => $metadata['interval'], 'frequency' => $metadata['frequency']]);
        }

        $payment->metadata = $metadata;

        try {
            if (PaymentRepository::isAvailable()) {
                $row = (new PaymentRepository())->persistFromRecord($payment);
                if (null === $row) {
                    throw new FreeformException('Failed to save Stripe payment record.');
                }
                PaymentRecord::hydrateFromRow($payment, $row);
            } elseif (!$payment->save()) {
                throw new FreeformException('Failed to save Stripe payment record.');
            }
        } catch (\Throwable $exception) {
            $logger->error('Failed to save Stripe payment record', [
                'paymentIntent' => $paymentIntent->id,
                'submissionId' => $payment->submissionId,
                'errors' => $payment->getErrors(),
                'exception' => $exception,
            ]);

            throw $exception;
        }

        $logger->debug('Payment record saved', ['id' => $payment->id]);

        if ($savedForm) {
            $description = PaymentFieldTwig::render(
                $form,
                $field,
                $this->isolatedTwig,
                $field->getDescription(),
                ['submission' => $form->getSubmission(), 'field' => $field],
            );

            $paymentMetadata = $paymentIntent->metadata->toArray();
            $event = app(FreeformDispatcher::class)->dispatch(
                new BeforeUpdateMetadataEvent($form, $integration, $paymentMetadata)
            );

            $paymentMetadata = $event->getCompiledMetadata();
            if (isset($paymentMetadata['description'])) {
                $description = $paymentMetadata['description'];
                unset($paymentMetadata['description']);
            }

            $submissionMetadata = [
                'submission' => Url::cpUrl('freeform/submissions/'.$form->getSubmission()->id),
            ];

            $event = app(FreeformDispatcher::class)->dispatch(
                new AfterUpdateMetadataEvent($form, $integration, $submissionMetadata)
            );

            $submissionMetadata = $event->getCompiledMetadata();

            $logger->debug('Stripe payment metadata updated', ['submissionMetadata' => $submissionMetadata]);

            if ($paymentIntent?->invoice?->subscription) {
                $stripe->subscriptions->update(
                    $paymentIntent->invoice->subscription->id,
                    [
                        'description' => $description,
                        'metadata' => array_merge(
                            $paymentIntent->invoice->subscription->metadata->toArray(),
                            $submissionMetadata,
                        ),
                    ]
                );
            }

            $paymentIntentData = [
                'description' => $description,
                'metadata' => array_merge(
                    $paymentMetadata,
                    $submissionMetadata,
                ),
            ];

            if ($integration->isSendSuccessMail()) {
                $paymentIntentData['receipt_email'] = $paymentIntent->customer->email;
            }

            $stripe->paymentIntents->update($paymentIntent->id, $paymentIntentData);
        }

        return true;
    }

    private static function canFinalize(PaymentIntent $paymentIntent): bool
    {
        if (PaymentIntent::STATUS_SUCCEEDED === $paymentIntent->status) {
            return true;
        }

        return PaymentIntent::STATUS_CANCELED === $paymentIntent->status
            && null !== ($paymentIntent->last_payment_error ?? null)
            && !isset($paymentIntent->metadata->freeform_replacement);
    }

    private function generateLink(PaymentIntent $paymentIntent, Stripe $integration): string
    {
        $isTestEnv = str_starts_with($integration->getPublicKey(), 'pk_test_');
        $isSubscription = null !== $paymentIntent->invoice && null !== $paymentIntent->invoice->subscription;

        $base = $isTestEnv ? 'https://dashboard.stripe.com/test/' : 'https://dashboard.stripe.com/';
        $link = $base;
        if ($isSubscription) {
            $link .= 'subscriptions/';
            if (\is_string($paymentIntent->invoice->subscription)) {
                $link .= $paymentIntent->invoice->subscription;
            } else {
                $link .= $paymentIntent->invoice->subscription->id;
            }
        } else {
            $link .= 'payments/'.$paymentIntent->id;
        }

        return $link;
    }
}
