<?php

namespace Solspace\Freeform\Http\Controllers\Payments\Mollie;

use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Psr\Log\LoggerInterface;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Controllers\MollieWebhookController;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Fields\MollieField;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Mollie;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Services\MolliePaymentService;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Services\MollieSubmissionPayments;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;

/**
 * Craft 6 controller for Yii {@see MollieWebhookController}.
 *
 * Site: `POST freeform/payments/mollie/webhook` (CSRF excluded).
 */
final class WebhookController
{
    use RespondsWithSerializedJson;

    private const SUPPORTED_STATUSES = [
        'paid',
        'failed',
        'canceled',
        'expired',
    ];

    private const WEBHOOK_HANDLED = 'paidWebhookHandled';

    private LoggerInterface $logger;

    public function __construct(
        IntegrationLoggerProvider $loggerProvider,
        private readonly IntegrationClientProvider $clientProvider,
    ) {
        $this->logger = $loggerProvider->getLogger(Mollie::class);
    }

    public function index(Request $request): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->emptyJson(405);
        }

        $rawBody = $request->getContent();
        $signature = $request->header('X-Mollie-Signature');
        $signatureValue = $signature ? preg_replace('/^sha256=/', '', (string) $signature) : null;

        if (empty($rawBody)) {
            return $this->emptyJson(400);
        }

        try {
            $paymentId = $this->extractPaymentId($request, $rawBody);
            if (!$paymentId) {
                return $this->emptyJson(400);
            }

            $record = PaymentRecord::findOne(['resourceId' => $paymentId]);
            if (!$record || !$record->integrationId) {
                return $this->emptyJson(400);
            }

            $integration = Freeform::getInstance()->integrations->getIntegrationObjectById((int) $record->integrationId);
            if (!$integration instanceof Mollie) {
                return $this->emptyJson(400);
            }

            $this->clientProvider->getAuthorizedClient($integration);
            $paymentService = new MolliePaymentService($integration);

            if (!$this->verifyWebhookSignature($paymentService, $signatureValue, $rawBody)) {
                return $this->emptyJson(401);
            }

            $payment = $paymentService->getPayment($paymentId);
            $status = $payment['status'] ?? 'unknown';

            if (!\in_array($status, self::SUPPORTED_STATUSES, true)) {
                return $this->emptyJson(200);
            }

            $lock = Cache::lock('freeform-mollie-webhook-'.hash('sha256', $paymentId), 60);

            return $lock->block(10, fn (): Response => $this->processPaymentStatus($payment, $status));
        } catch (IntegrationException $e) {
            $this->logger->error('Mollie webhook processing error', [
                'error' => $e->getMessage(),
            ]);

            return $this->serializedJson(['error' => $e->getMessage()], 500);
        } catch (\Exception $e) {
            $this->logger->error('Unexpected webhook error', [
                'error' => $e->getMessage(),
            ]);

            return $this->serializedJson(['error' => 'Internal server error'], 500);
        }
    }

    private function verifyWebhookSignature(MolliePaymentService $paymentService, ?string $signatureValue, string $rawBody): bool
    {
        if (!$signatureValue) {
            return true;
        }

        if (!$paymentService->verifyWebhookSignature($rawBody, $signatureValue)) {
            $this->logger->error('Invalid webhook signature received');

            return false;
        }

        return true;
    }

    private function extractPaymentId(Request $request, string $rawBody): ?string
    {
        $paymentId = $request->input('id');
        if (!$paymentId) {
            $webhookData = json_decode($rawBody, true);
            $paymentId = \is_array($webhookData) ? ($webhookData['id'] ?? null) : null;
        }

        return $paymentId;
    }

    private function processPaymentStatus(array $payment, string $status): Response
    {
        $paymentId = $payment['id'] ?? null;
        if (!$paymentId) {
            return $this->emptyJson(400);
        }

        try {
            if ('paid' === $status) {
                $this->processPaidPayment($payment);
            } else {
                $this->updatePaymentStatus($paymentId, $status);
            }

            return $this->emptyJson(200);
        } catch (\Exception $e) {
            $this->logger->error("Failed to process {$status} payment", [
                'payment_id' => $paymentId,
                'error' => $e->getMessage(),
            ]);

            return $this->serializedJson(['error' => 'Payment processing failed'], 500);
        }
    }

    private function processPaidPayment(array $payment): void
    {
        $paymentId = $payment['id'] ?? null;
        if (!$paymentId) {
            throw new \Exception('Payment missing ID');
        }

        $record = PaymentRecord::findOne(['resourceId' => $paymentId]);
        if (!$record || !$record->submissionId) {
            throw new \RuntimeException('Submission not found for payment');
        }

        if (app(MollieSubmissionPayments::class)->confirm($record, $payment)) {
            return;
        }

        $metadata = json_decode($record->metadata ?? '', true) ?: [];
        if ($metadata[self::WEBHOOK_HANDLED] ?? false) {
            return;
        }

        $submission = Freeform::getInstance()->submissions->getSubmissionById((int) $record->submissionId);
        if (!$submission) {
            throw new \Exception('Submission not found for payment');
        }

        $form = Freeform::getInstance()->forms->getFormById($submission->formId);
        if (!$form) {
            throw new \Exception('Form not found for submission');
        }

        $this->updatePaymentRecord($record, $payment, $submission, $form);
        $form->setSubmission($submission);
        $this->updatePaymentFieldValue($form, $submission, $paymentId);

        $submissionsService = Freeform::getInstance()->submissions;
        if (!$submissionsService->storeSubmission($form, $submission)) {
            throw new \RuntimeException('Could not save the Mollie submission.');
        }

        $metadata = json_decode($record->metadata ?? '', true) ?: [];
        $metadata[self::WEBHOOK_HANDLED] = true;
        $record->metadata = json_encode($metadata, \JSON_THROW_ON_ERROR);
        if (!$record->save(false)) {
            throw new \RuntimeException('Could not record that the Mollie webhook was handled.');
        }

        $submission = $submissionsService->getSubmissionById((int) $submission->id) ?? $submission;
        if ($submission->isSpam) {
            return;
        }

        if (
            $submissionsService->shouldDeferPostProcessForAsyncSpam($form)
            && $submissionsService->hasPendingAsyncSpamValidation($submission)
        ) {
            return;
        }

        $form->setSubmission($submission);
        $submissionsService->postProcessSubmission($form, $submission);
    }

    private function findSubmissionByPaymentId(string $paymentId): ?Submission
    {
        $paymentRecord = PaymentRecord::findOne(['resourceId' => $paymentId]);
        if (!$paymentRecord || !$paymentRecord->submissionId) {
            return null;
        }

        return Freeform::getInstance()->submissions->getSubmissionById((int) $paymentRecord->submissionId);
    }

    private function updatePaymentRecord(PaymentRecord $record, array $payment, Submission $submission, $form): void
    {
        $paymentId = $payment['id'] ?? '';
        $amountValue = (string) ($payment['amount']['value'] ?? '0');
        $currency = (string) ($payment['amount']['currency'] ?? 'EUR');
        $amount = (float) $amountValue;

        $record->submissionId = $submission->id;
        $record->resourceId = $paymentId;
        $record->type = 'payment';
        $record->currency = strtoupper($currency);
        $record->amount = $amount;
        $record->status = (string) ($payment['status'] ?? 'paid');
        $record->metadata = json_encode([
            'type' => ($payment['method'] ?? 'card'),
            'details' => ($payment['details'] ?? null),
            'method' => ($payment['method'] ?? null),
        ]);

        if (!$record->fieldId) {
            $field = $form->getLayout()->getFields()->getByType(MollieField::class)[0] ?? null;
            if ($field) {
                $record->fieldId = $field->getId();
            }
        }

        if (!$record->integrationId) {
            $integration = Freeform::getInstance()->integrations->getFirstForForm($form, Mollie::class);
            if ($integration) {
                $record->integrationId = $integration->getId();
            }
        }

        $record->save(false);
    }

    private function updatePaymentFieldValue($form, $submission, string $paymentId): void
    {
        try {
            $paymentField = $form->getLayout()->getFields()->getByType(MollieField::class)[0] ?? null;
            if ($paymentField) {
                $submission->setFormFieldValue($paymentField, $paymentId);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Failed to update payment field value', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function updatePaymentStatus(string $paymentId, string $paymentStatus): void
    {
        $this->updateRecordStatus($paymentId, $paymentStatus);
        $this->updateSubmissionStatusByPaymentId($paymentId, 'failed');
    }

    private function updateRecordStatus(string $paymentId, string $status): void
    {
        if (!$paymentId) {
            return;
        }

        $record = PaymentRecord::findOne(['resourceId' => $paymentId]);
        if ($record) {
            $record->status = $status;
            $record->save(false);
        }
    }

    private function updateSubmissionStatusByPaymentId(string $paymentId, string $statusHandle): void
    {
        if (!$paymentId) {
            return;
        }

        $record = PaymentRecord::findOne(['resourceId' => $paymentId]);
        if (!$record || !$record->submissionId) {
            return;
        }

        $submission = Freeform::getInstance()->submissions->getSubmissionById((int) $record->submissionId);
        if (!$submission) {
            return;
        }

        $status = Freeform::getInstance()->statuses->getStatusByHandle($statusHandle);
        if ($status) {
            $submission->statusId = $status->id;
            Elements::saveElement($submission, false);
        }
    }
}
