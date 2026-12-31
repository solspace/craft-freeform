<?php

namespace Solspace\Freeform\Tests\Integrations\PaymentGateways;

use Illuminate\Database\Connection;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentStorageService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCallbackService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCheckoutService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripePriceService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Stripe;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Library\Helpers\EncryptionHelper;
use Solspace\Freeform\Library\Helpers\HashHelper;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Library\Helpers\SecurityHelper;
use Solspace\Freeform\Models\Eloquent\PaymentModel;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;
use Solspace\Freeform\Records\SavedFormRecord;
use Solspace\Freeform\Services\SubmissionsService;
use Solspace\Freeform\Tests\Helpers\TestMutex;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Stripe\PaymentIntent;
use Stripe\Service\PaymentIntentService;
use Stripe\StripeClient;
use Stripe\StripeObject;

#[CoversClass(StripeCallbackService::class)]
class StripeCallbackServiceTest extends TestCase
{
    use UsesCraft6Container;

    private mixed $previousApp;
    private Connection $db;
    private TestMutex $mutex;
    private StripeCallbackService $service;
    private StripeCheckoutService $checkpoint;
    private StripePriceService $prices;
    private Stripe $integration;
    private StripeField $field;
    private PaymentIntent $intent;
    private PaymentIntentService $intents;
    private SubmissionsService $submissions;
    private IsolatedTwig $twig;
    private LoggerInterface $logger;
    private int $submissionCount = 0;
    private bool $locked = false;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;

        $this->db = DB::connection();
        app()->instance('encrypter', new Encrypter(str_repeat('x', 32), 'AES-256-CBC'));
        DB::statement('CREATE TABLE freeform_saved_forms (id INTEGER PRIMARY KEY, formId INTEGER, token TEXT, payload TEXT, sessionId TEXT, dateCreated TEXT, dateUpdated TEXT, uid TEXT)');
        DB::statement('CREATE TABLE freeform_payments (
            id INTEGER PRIMARY KEY, integrationId INTEGER, fieldId INTEGER, submissionId INTEGER,
            resourceId TEXT, type TEXT, currency TEXT, amount INTEGER,
            status TEXT, link TEXT, metadata TEXT, dateCreated TEXT, dateUpdated TEXT, uid TEXT,
            UNIQUE(integrationId, resourceId)
        )');
        DB::table('freeform_saved_forms')->insert([
            'id' => 1, 'formId' => 7, 'token' => 'pi_test', 'payload' => EncryptionHelper::encryptByKey('secret', '{"formId":7,"properties":{},"attributes":{}}'),
        ]);

        $this->mutex = $this->createMock(TestMutex::class);
        $this->mutex->method('acquire')->willReturnCallback(function (): bool {
            if ($this->locked) {
                \Fiber::suspend('waiting for payment');
            }
            $this->locked = true;

            return true;
        });
        $this->mutex->method('release')->willReturnCallback(function (): bool {
            $this->locked = false;

            return true;
        });
        $this->configureApp();

        $this->intent = PaymentIntent::constructFrom([
            'id' => 'pi_test', 'client_secret' => 'secret', 'status' => 'succeeded',
            'amount' => 2500, 'amount_received' => 2500, 'currency' => 'usd', 'invoice' => null,
            'metadata' => ['hash' => HashHelper::hash([7, 2, 3]), 'freeform_checkout' => '7:1:2:3'],
            'last_payment_error' => null, 'payment_method' => null,
        ]);
        $this->intents = $this->createMock(PaymentIntentService::class);
        $client = $this->createMock(StripeClient::class);
        $client->method('__get')->with('paymentIntents')->willReturn($this->intents);
        $this->integration = $this->createMock(Stripe::class);
        $this->integration->method('getId')->willReturn(2);
        $this->integration->method('getPublicKey')->willReturn('pk_test_example');
        $this->integration->method('getStripeClient')->willReturn($client);
        $this->field = $this->createMock(StripeField::class);
        $this->field->method('getId')->willReturn(3);
        $this->field->method('allowsAdvancedPaymentTwig')->willReturn(true);
        $this->field->method('getIntegration')->willReturn($this->integration);
        $this->field->method('getCurrency')->willReturn('USD');
        $logger = $this->createStub(IntegrationLoggerProvider::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $logger->method('getLogger')->willReturn($this->logger);
        $this->submissions = $this->createMock(SubmissionsService::class);
        $this->submissions->method('handleSubmission')->willReturnCallback(function (Form $form): void {
            $form->getSubmission()->id = ++$this->submissionCount;
        });
        $this->twig = $this->createMock(IsolatedTwig::class);
        $this->prices = $this->createStub(StripePriceService::class);
        $this->prices->method('getAmount')->willReturn(2500);
        $this->checkpoint = new StripeCheckoutService($this->prices, $this->createStub(PaymentStorageService::class));
        $this->service = new StripeCallbackService($this->submissions, $logger, $this->twig, $this->checkpoint);
    }

    protected function tearDown(): void
    {
        PaymentModel::flushEventListeners();
        $this->db->disconnect();
        \Craft::$app = $this->previousApp;
    }

    #[TestWith(['callback', 'webhook'])]
    #[TestWith(['webhook', 'callback'])]
    public function testOverlappingRequestsCreateOnlyOneSubmission(string $first, string $second): void
    {
        // Both controllers read the row before either starts processing the payment.
        $savedForms = [SavedFormRecord::findOne(1), SavedFormRecord::findOne(1)];
        $forms = [$this->form(), $this->form()];
        $retrievals = 0;
        $this->intents->expects(self::once())->method('retrieve')->willReturnCallback(function () use (&$retrievals): PaymentIntent {
            if (0 === $retrievals++) {
                \Fiber::suspend('retrieving payment');
            }

            return $this->intent;
        });
        // Stop after the local payment is saved, without needing a running Craft URL service.
        // This also verifies that a metadata failure releases the lock for the waiting request.
        $this->twig->expects(self::once())->method('render')->willThrowException(new StripeMetadataTestException());
        $requests = [];
        foreach ([$first, $second] as $index => $entryPoint) {
            $requests[$entryPoint] = new \Fiber(function () use ($forms, $savedForms, $index): bool {
                try {
                    return $this->handle($forms[$index], $savedForms[$index]);
                } catch (StripeMetadataTestException) {
                    return true;
                }
            });
        }

        self::assertSame('retrieving payment', $requests[$first]->start());
        self::assertSame('waiting for payment', $requests[$second]->start());
        $requests[$first]->resume();
        $requests[$second]->resume();

        self::assertTrue($requests[$first]->getReturn());
        self::assertTrue($requests[$second]->getReturn());
        self::assertSame(1, $this->submissionCount);
        self::assertSame(1, (int) PaymentRecord::find()->count());
        self::assertSame(1, (int) PaymentRecord::findOne(['resourceId' => 'pi_test'])->submissionId);
        self::assertNull(SavedFormRecord::findOne(1));
        self::assertFalse($this->locked);
    }

    public function testAStaleSavedFormCannotCreateAnotherSubmissionEvenWithoutAPaymentRecord(): void
    {
        $savedForm = SavedFormRecord::findOne(1);
        SavedFormRecord::deleteAll(['id' => 1]);
        $this->submissions->expects(self::never())->method('handleSubmission');
        $this->intents->expects(self::never())->method('retrieve');

        self::assertFalse($this->handle($this->form(), $savedForm));
        self::assertFalse($this->locked);
    }

    public function testAnExistingPaymentCanUpdateItsStatusWithoutResubmitting(): void
    {
        DB::table('freeform_payments')->insert([
            'integrationId' => 2, 'fieldId' => 3, 'resourceId' => 'pi_test',
            'submissionId' => 42, 'status' => 'processing', 'amount' => 2500, 'currency' => 'usd',
        ]);
        $this->submissions->expects(self::never())->method('handleSubmission');
        $this->twig->expects(self::never())->method('render');

        self::assertTrue($this->handle($this->form(), SavedFormRecord::findOne(1)));
        self::assertSame('succeeded', PaymentRecord::findOne(['resourceId' => 'pi_test'])->status);
        self::assertSame(42, (int) PaymentRecord::findOne(['resourceId' => 'pi_test'])->submissionId);
    }

    public function testAMissingSavedFormAndPaymentDoNothing(): void
    {
        $this->submissions->expects(self::never())->method('handleSubmission');

        self::assertFalse($this->handle($this->form(), null));
        self::assertFalse($this->locked);
    }

    public function testALockTimeoutLeavesTheSavedFormUntouchedAndRaisesARetryableError(): void
    {
        $this->logger->expects(self::once())->method('error')->with('Timed out waiting to handle Stripe payment');
        $this->mutex = $this->createMock(TestMutex::class);
        $this->mutex->expects(self::once())->method('acquire')->with('freeform-stripe-payment-2-pi_test', 30)->willReturn(false);
        $this->mutex->expects(self::never())->method('release');
        $this->configureApp();
        $this->submissions->expects(self::never())->method('handleSubmission');

        try {
            $this->handle($this->form(), SavedFormRecord::findOne(1));
            self::fail('A lock timeout must not acknowledge a webhook as processed.');
        } catch (FreeformException) {
            self::assertNotNull(SavedFormRecord::findOne(1));
        }
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testAFailedPaymentSaveRaisesAnErrorAndReleasesTheLock(bool $throws): void
    {
        $this->logger->expects(self::once())->method('error')->with('Failed to save Stripe payment record');
        $this->intents->method('retrieve')->willReturn($this->intent);
        $message = $throws ? 'Payment storage failed.' : 'Failed to save Stripe payment record.';
        DB::getPdo()->exec("CREATE TRIGGER fail_stripe_payment BEFORE INSERT ON freeform_payments BEGIN SELECT RAISE(ABORT, '{$message}'); END");
        $this->twig->expects(self::never())->method('render');

        try {
            $this->handle($this->form(), SavedFormRecord::findOne(1));
            self::fail('A failed payment save must not report success.');
        } catch (FreeformException $exception) {
            self::assertSame('Failed to save Stripe payment record.', $exception->getMessage());
            self::assertFalse($this->locked);
        }
    }

    #[TestWith(['requires_payment_method'])]
    #[TestWith(['requires_action'])]
    #[TestWith(['processing'])]
    #[TestWith(['canceled'])]
    public function testAnIntentWithoutAConfirmedOutcomeKeepsTheSavedForm(string $status): void
    {
        $this->intent->status = $status;
        if ('requires_payment_method' === $status) {
            $this->intent->last_payment_error = StripeObject::constructFrom(['code' => 'card_declined']);
        }
        $this->submissions->expects(self::never())->method('handleSubmission');
        $this->intents->expects(self::never())->method('retrieve');

        self::assertFalse($this->handle($this->form(), SavedFormRecord::findOne(1)));
        self::assertNotNull(SavedFormRecord::findOne(1));
    }

    public function testACanceledPaymentWithAnErrorCanCreateAFailedSubmission(): void
    {
        $this->intent->status = 'canceled';
        $this->intent->last_payment_error = StripeObject::constructFrom(['code' => 'card_declined', 'payment_method' => null]);
        $this->intents->expects(self::once())->method('retrieve')->willReturn($this->intent);
        $this->twig->expects(self::once())->method('render')->willThrowException(new StripeMetadataTestException());

        try {
            $this->handle($this->form(), SavedFormRecord::findOne(1));
            self::fail('Expected the test metadata handler to run after submission.');
        } catch (StripeMetadataTestException) {
            self::assertSame(1, $this->submissionCount);
            self::assertNull(SavedFormRecord::findOne(1));
        }
    }

    public function testCheckoutIsStagedBeforeConfirmationAndRejectsAnUnexpectedSettlement(): void
    {
        $form = $this->form();
        $this->intent->status = 'requires_payment_method';
        $this->intent->amount_received = 0;
        $this->intents->method('retrieve')->willReturn($this->intent);
        $record = $this->checkpoint->save($form, $this->field, 'pi_test', 'secret');
        self::assertNotNull($record);
        self::assertStringStartsWith('stripe-checkpoint-v2:', $record->payload);

        $this->intent->status = 'succeeded';
        $this->intent->amount_received = 2400;
        $this->submissions->expects(self::never())->method('handleSubmission');
        self::assertFalse($this->handle($form, $record));
        self::assertNotNull(SavedFormRecord::findOne(1));

        $this->intent->amount_received = 2500;
        self::assertTrue($this->checkpoint->load($form, $this->integration, $this->field, $this->intent, $record));
    }

    public function testAnExistingV5CheckoutUsesItsOriginalTerms(): void
    {
        $form = $this->form();
        $prefix = 'stripe-checkpoint-v1:';
        $stored = json_encode([
            'scope' => '7:1:2:3',
            'intent' => 'pi_test',
            'terms' => ['price' => 2700, 'collect' => 2700, 'currency' => 'usd', 'interval' => null, 'intervalCount' => null, 'invoice' => null],
            'form' => ['formId' => 7, 'attributes' => [], 'properties' => []],
        ], \JSON_THROW_ON_ERROR);
        $record = SavedFormRecord::findOne(1);
        $record->payload = $prefix.base64_encode(SecurityHelper::encryptByKey($stored, SecurityHelper::getSecurityKey(), $prefix));
        $this->intent->amount = 2700;
        $this->intent->amount_received = 2700;

        self::assertTrue($this->checkpoint->load($form, $this->integration, $this->field, $this->intent, $record));
    }

    public function testAnAmountChangeRequiresRefreshingBeforeConfirmation(): void
    {
        $this->intent->status = 'requires_payment_method';
        $this->intent->amount = 2400;
        $this->intents->method('retrieve')->willReturn($this->intent);
        SavedFormRecord::deleteAll(['id' => 1]);

        self::assertNull($this->checkpoint->save($this->form(), $this->field, 'pi_test', 'secret'));
        self::assertSame(0, (int) SavedFormRecord::find()->count());
    }

    private function handle(Form $form, ?SavedFormRecord $savedForm): bool
    {
        return $this->service->handleSavedForm($form, $this->integration, $this->field, $this->intent, $savedForm);
    }

    private function form(): Form
    {
        $form = $this->getMockBuilder(Form::class)->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getSiteId', 'getHandle', 'quickLoad', 'setFinished', 'getProperties', 'getAttributes'])->getMock()
        ;
        $form->method('getId')->willReturn(7);
        $form->method('getHandle')->willReturn('payment');
        $form->method('getSiteId')->willReturn(1);
        $form->setSubmission($this->createStub(Submission::class));

        return $form;
    }

    private function configureApp(): void
    {
        \Craft::$app = new class($this->db, $this->mutex) {
            public function __construct(public Connection $db, private TestMutex $mutex) {}

            public function getDb(): Connection
            {
                return $this->db;
            }

            public function getMutex(): TestMutex
            {
                return $this->mutex;
            }
        };
    }
}

class StripeMetadataTestException extends \RuntimeException {}
