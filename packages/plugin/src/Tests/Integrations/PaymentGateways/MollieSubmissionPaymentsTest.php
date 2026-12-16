<?php

namespace Solspace\Freeform\Tests\Integrations\PaymentGateways;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Services\MollieSubmissionPayments;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;
use yii\db\Connection;
use yii\mutex\Mutex;

#[CoversClass(MollieSubmissionPayments::class)]
class MollieSubmissionPaymentsTest extends TestCase
{
    #[TestWith([true])]
    #[TestWith([false])]
    public function testDispatchWaitsForBothPaymentAndSpamCheckAndRunsOnce(bool $paymentFirst): void
    {
        $originalApp = \Craft::$app;
        $originalYiiApp = \Yii::$app;
        $db = new Connection(['dsn' => 'sqlite::memory:', 'schemaCache' => null, 'enableSchemaCache' => false]);
        $mutex = $this->createStub(Mutex::class);
        $mutex->method('acquire')->willReturn(true);
        $mutex->method('release')->willReturn(true);
        \Craft::$app = \Yii::$app = new class($db, $mutex) {
            public function __construct(public Connection $db, private Mutex $mutex) {}

            public function getDb(): Connection
            {
                return $this->db;
            }

            public function getMutex(): Mutex
            {
                return $this->mutex;
            }
        };

        try {
            $db->createCommand()->createTable(PaymentRecord::TABLE, [
                'id' => 'pk', 'submissionId' => 'integer', 'status' => 'string', 'metadata' => 'text',
            ])->execute();
            $db->createCommand()->insert(PaymentRecord::TABLE, [
                'submissionId' => 4,
                'status' => 'open',
                'metadata' => json_encode([
                    MollieSubmissionPayments::REQUIRE_CONFIRMATION => true,
                    MollieSubmissionPayments::REQUIRE_SPAM_CHECK => true,
                ], \JSON_THROW_ON_ERROR),
            ])->execute();

            $form = $this->createStub(Form::class);
            $layout = $this->createStub(FormLayout::class);
            $layout->method('hasFields')->willReturn(true);
            $form->method('getLayout')->willReturn($layout);
            $spamChecked = false;
            $form->method('isAsyncSpamValidated')->willReturnCallback(static function () use (&$spamChecked): bool {
                return $spamChecked;
            });
            $submission = $this->createStub(Submission::class);
            $submission->id = 4;
            $payments = new MollieSubmissionPayments();

            self::assertSame('Awaiting payment confirmation', $payments->getDeliveryHoldReason($submission));
            self::assertFalse($payments->claimDispatch($form, $submission));
            if ($paymentFirst) {
                $db->createCommand()->update(PaymentRecord::TABLE, ['status' => 'paid'])->execute();
            } else {
                $spamChecked = true;
            }

            self::assertFalse($payments->claimDispatch($form, $submission));
            self::assertSame(
                $paymentFirst ? 'Awaiting spam check' : 'Awaiting payment confirmation',
                $payments->getDeliveryHoldReason($submission),
            );
            if ($paymentFirst) {
                $spamChecked = true;
            } else {
                $db->createCommand()->update(PaymentRecord::TABLE, ['status' => 'paid'])->execute();
                $spamChecked = false;
            }

            self::assertTrue($payments->claimDispatch($form, $submission));
            self::assertNull($payments->getDeliveryHoldReason($submission));
            self::assertFalse($payments->claimDispatch($form, $submission));
        } finally {
            $db->close();
            \Craft::$app = $originalApp;
            \Yii::$app = $originalYiiApp;
        }
    }
}
