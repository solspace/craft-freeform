<?php

namespace Solspace\Freeform\Tests\Integrations\PaymentGateways;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Services\MollieSubmissionPayments;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(MollieSubmissionPayments::class)]
class MollieSubmissionPaymentsTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([true])]
    #[TestWith([false])]
    public function testDispatchWaitsForBothPaymentAndSpamCheckAndRunsOnce(bool $paymentFirst): void
    {
        Cache::swap(new Repository(new ArrayStore()));
        Schema::create('freeform_payments', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('submissionId');
            $table->string('status');
            $table->text('metadata');
            $table->dateTime('dateUpdated')->nullable();
        });
        DB::table('freeform_payments')->insert([
            'submissionId' => 4,
            'status' => 'open',
            'metadata' => json_encode([
                MollieSubmissionPayments::REQUIRE_CONFIRMATION => true,
                MollieSubmissionPayments::REQUIRE_SPAM_CHECK => true,
            ], \JSON_THROW_ON_ERROR),
        ]);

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
            DB::table('freeform_payments')->update(['status' => 'paid']);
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
            DB::table('freeform_payments')->update(['status' => 'paid']);
            $spamChecked = false;
        }

        $payments->recordSpamCheck($form, $submission);
        $spamChecked = false; // The queued job reloads the form.
        self::assertTrue($payments->claimDispatch($form, $submission));
        self::assertNull($payments->getDeliveryHoldReason($submission));
        self::assertFalse($payments->claimDispatch($form, $submission));
    }
}
