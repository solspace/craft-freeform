<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Mollie\Services;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Fields\MollieField;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;

class MollieSubmissionPayments
{
    public const REQUIRE_CONFIRMATION = 'requiresMollieConfirmation';
    public const REQUIRE_SPAM_CHECK = 'requiresAsyncSpamCheck';

    private const SPAM_CHECK_PASSED = 'asyncSpamCheckPassed';
    private const DISPATCHED = 'mollieSubmissionDispatched';

    public function handles(Form $form, Submission $submission): bool
    {
        return $submission->id && $form->getLayout()->hasFields(MollieField::class)
            && [] !== $this->getPendingFlowRecords($submission);
    }

    public function recordSpamCheck(Form $form, Submission $submission): void
    {
        if (!$form->isAsyncSpamValidated() || !$submission->id || !$form->getLayout()->hasFields(MollieField::class)) {
            return;
        }

        $this->withSubmissionLock((int) $submission->id, function () use ($submission): void {
            $records = $this->getPendingFlowRecords($submission);
            if (!$records) {
                return;
            }

            $first = reset($records);
            $metadata = json_decode($first->metadata, true, 512, \JSON_THROW_ON_ERROR);
            if (empty($metadata[self::SPAM_CHECK_PASSED])) {
                $metadata[self::SPAM_CHECK_PASSED] = true;
                $this->saveMetadata($first, $metadata);
            }
        });
    }

    public function claimDispatch(Form $form, Submission $submission): bool
    {
        if (!$submission->id || !$form->getLayout()->hasFields(MollieField::class)) {
            return true;
        }

        return $this->withSubmissionLock((int) $submission->id, function () use ($form, $submission): bool {
            $records = $this->getPendingFlowRecords($submission);
            if (!$records) {
                return true;
            }

            $first = reset($records);
            $metadata = json_decode($first->metadata, true, 512, \JSON_THROW_ON_ERROR);
            if ($submission->isSpam || !empty($metadata[self::DISPATCHED])) {
                return false;
            }

            if ($form->isAsyncSpamValidated() && empty($metadata[self::SPAM_CHECK_PASSED])) {
                $metadata[self::SPAM_CHECK_PASSED] = true;
                $this->saveMetadata($first, $metadata);
            }
            if (!empty($metadata[self::REQUIRE_SPAM_CHECK]) && empty($metadata[self::SPAM_CHECK_PASSED])) {
                return false;
            }

            foreach ($records as $record) {
                if ('paid' !== $record->status) {
                    return false;
                }
            }

            $metadata[self::DISPATCHED] = true;
            $this->saveMetadata($first, $metadata);

            return true;
        });
    }

    public function getDeliveryHoldReason(Submission $submission): ?string
    {
        if (!$submission->id || $submission->isSpam) {
            return null;
        }

        $records = $this->getPendingFlowRecords($submission);
        if (!$records) {
            return null;
        }

        $metadata = json_decode(reset($records)->metadata, true);
        if (!empty($metadata[self::DISPATCHED])) {
            return null;
        }

        foreach ($records as $record) {
            if ('paid' !== $record->status) {
                return 'Awaiting payment confirmation';
            }
        }

        if (!empty($metadata[self::REQUIRE_SPAM_CHECK]) && empty($metadata[self::SPAM_CHECK_PASSED])) {
            return 'Awaiting spam check';
        }

        return null;
    }

    public function confirm(PaymentRecord $record, array $payment): bool
    {
        if (!self::requiresConfirmation($record)) {
            return false;
        }

        $submissionId = (int) $record->submissionId;
        $this->withSubmissionLock($submissionId, function () use ($record, $payment): void {
            $record = PaymentRecord::findOne($record->id);
            if (!$record) {
                throw new \RuntimeException('Mollie payment record no longer exists.');
            }

            if (
                ($payment['id'] ?? null) !== $record->resourceId
                || ($payment['status'] ?? null) !== 'paid'
                || ($payment['amount']['currency'] ?? null) !== $record->currency
                || ($payment['amount']['value'] ?? null) !== number_format((float) $record->amount, 2, '.', '')
            ) {
                throw new \RuntimeException('Mollie did not confirm the expected payment.');
            }

            $record->status = 'paid';
            $metadata = json_decode($record->metadata, true, 512, \JSON_THROW_ON_ERROR);
            $metadata['status'] = 'paid';
            $metadata['paidAt'] = $payment['paidAt'] ?? null;
            $metadata['method'] = $payment['method'] ?? null;
            $metadata['details'] = $payment['details'] ?? null;
            $metadata['type'] = $payment['method'] ?? 'card';
            $this->saveMetadata($record, $metadata);
        });

        $plugin = Freeform::getInstance();
        $submission = $plugin->submissions->getSubmissionById($submissionId);
        if (!$submission || $submission->isSpam) {
            return true;
        }

        $form = $plugin->forms->getFormById((int) $submission->formId);
        if ($form) {
            $form->setSubmission($submission);
            $form->setFieldValues($submission->getFormFieldValues());
            $plugin->submissions->postProcessSubmission($form, $submission);
        }

        return true;
    }

    public static function requiresConfirmation(PaymentRecord $record): bool
    {
        $metadata = json_decode($record->metadata ?? '', true);

        return !empty($metadata[self::REQUIRE_CONFIRMATION]);
    }

    private function getPendingFlowRecords(Submission $submission): array
    {
        $records = PaymentRecord::find()
            ->where(['submissionId' => $submission->id])
            ->orderBy(['id' => \SORT_ASC])
            ->all()
        ;

        return array_filter($records, self::requiresConfirmation(...));
    }

    private function saveMetadata(PaymentRecord $record, array $metadata): void
    {
        $record->metadata = json_encode($metadata, \JSON_THROW_ON_ERROR);
        if (!$record->save(false)) {
            throw new \RuntimeException('Could not save Mollie submission payment state.');
        }
    }

    private function withSubmissionLock(int $submissionId, callable $callback): mixed
    {
        $lock = Cache::lock('freeform-mollie-submission-'.$submissionId, 60);

        try {
            return $lock->block(10, $callback);
        } catch (LockTimeoutException $exception) {
            throw new \RuntimeException('Mollie submission payment state is busy.', previous: $exception);
        }
    }
}
