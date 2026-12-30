<?php

namespace Solspace\Freeform\Tests\Integrations\PaymentGateways;

use craft\config\GeneralConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentStorageService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Controllers\PaymentIntentsController;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Controllers\StripeCustomerController;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCheckoutService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCustomerService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripePriceService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Stripe;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Stripe\Customer;
use Stripe\Invoice;
use Stripe\PaymentIntent;
use Stripe\Price;
use Stripe\Service\CustomerService;
use Stripe\Service\InvoiceService;
use Stripe\Service\PaymentIntentService;
use Stripe\Service\SubscriptionService;
use Stripe\StripeClient;
use Stripe\Subscription;
use yii\mutex\Mutex;
use yii\web\Request;
use yii\web\Response;

#[CoversClass(StripeCustomerController::class)]
#[CoversClass(PaymentIntentsController::class)]
#[CoversClass(StripeCheckoutService::class)]
#[CoversClass(StripeCustomerService::class)]
class StripeCustomerTest extends TestCase
{
    public function testSeparateCheckoutsWithTheSameEmailCreateSeparateCustomers(): void
    {
        $customers = $this->createMock(CustomerService::class);
        $customers->expects(self::never())->method('search');
        $customers->expects(self::never())->method('update');
        $properties = ['email' => 'reader@example.test', 'name' => 'Returning customer'];
        $requests = [];
        $customers->expects(self::exactly(2))->method('create')->willReturnCallback(
            static function (array $properties, ?array $options) use (&$requests): Customer {
                $requests[] = [$properties, $options];

                return Customer::constructFrom(['id' => 'cus_'.\count($requests), ...$properties]);
            },
        );

        $stripe = $this->createStub(StripeClient::class);
        $stripe->method('__get')->willReturnMap([['customers', $customers]]);
        $integration = $this->createStub(Stripe::class);
        $integration->method('getStripeClient')->willReturn($stripe);
        $service = new StripeCustomerService();

        self::assertSame('cus_1', $service->getOrCreateCustomer($integration, null, $properties)->id);
        self::assertSame('cus_2', $service->getOrCreateCustomer($integration, null, $properties)->id);
        self::assertSame([[$properties, null], [$properties, null]], $requests);
    }

    public function testRetriedCustomerCreationUsesTheSameCheckoutIdempotencyKey(): void
    {
        $customers = $this->createMock(CustomerService::class);
        $properties = ['email' => 'reader@example.test'];
        $customer = Customer::constructFrom(['id' => 'cus_checkout', ...$properties]);
        $customers->expects(self::exactly(2))->method('create')
            ->with($properties, ['idempotency_key' => 'freeform-customer-attempt'])
            ->willReturn($customer)
        ;
        $stripe = $this->createStub(StripeClient::class);
        $stripe->method('__get')->willReturnMap([['customers', $customers]]);
        $integration = $this->createStub(Stripe::class);
        $integration->method('getStripeClient')->willReturn($stripe);
        $service = new StripeCustomerService();

        self::assertSame($customer, $service->getOrCreateCustomer($integration, null, $properties, 'attempt'));
        self::assertSame($customer, $service->getOrCreateCustomer($integration, null, $properties, 'attempt'));
    }

    #[TestWith([StripeField::PAYMENT_TYPE_SINGLE])]
    #[TestWith([StripeField::PAYMENT_TYPE_SUBSCRIPTION])]
    public function testNewCheckoutBindsTheNewCustomerToThePayment(string $paymentType): void
    {
        $form = $this->createStub(Form::class);
        $form->method('getId')->willReturn(11);
        $field = $this->createStub(StripeField::class);
        $field->method('getPaymentType')->willReturn($paymentType);
        $field->method('getCurrency')->willReturn('usd');
        $integration = $this->createStub(Stripe::class);
        $type = new Type('Stripe', Type::TYPE_PAYMENT_GATEWAYS);
        $type->shortName = 'Stripe';
        $integration->method('getTypeDefinition')->willReturn($type);
        $integration->method('getMappedFieldValues')->willReturn(['email' => 'reader@example.test']);
        $integration->method('isSendSuccessMail')->willReturn(true);

        $checkoutOptions = ['idempotency_key' => 'attempt'];
        $customers = $this->createMock(CustomerService::class);
        $customers->expects(self::never())->method('search');
        $customers->expects(self::once())->method('create')
            ->with(['email' => 'reader@example.test'], ['idempotency_key' => 'freeform-customer-attempt'])
            ->willReturn(Customer::constructFrom(['id' => 'cus_checkout', 'email' => 'reader@example.test']))
        ;
        $intent = PaymentIntent::constructFrom(['id' => 'pi_checkout', 'client_secret' => 'checkout-secret']);
        $intents = $this->createMock(PaymentIntentService::class);
        $subscriptions = $this->createMock(SubscriptionService::class);
        $match = static fn (array $params): bool => 'cus_checkout' === ($params['customer'] ?? null)
            && 'cus_checkout' === ($params['metadata'][StripeCheckoutService::CUSTOMER_METADATA] ?? null)
            && '11:1:22:33' === ($params['metadata']['freeform_checkout'] ?? null);
        if (StripeField::PAYMENT_TYPE_SUBSCRIPTION === $paymentType) {
            $intents->expects(self::never())->method('create');
            $subscriptions->expects(self::once())->method('create')->with(self::callback($match), $checkoutOptions)
                ->willReturn(Subscription::constructFrom(['latest_invoice' => ['payment_intent' => $intent]]))
            ;
            $intents->expects(self::once())->method('update')->with(
                'pi_checkout',
                self::callback(static fn (array $params): bool => 'cus_checkout' === ($params['metadata'][StripeCheckoutService::CUSTOMER_METADATA] ?? null)),
            )->willReturn($intent);
        } else {
            $subscriptions->expects(self::never())->method('create');
            $intents->expects(self::once())->method('create')->with(
                self::callback(static fn (array $params): bool => $match($params) && 'reader@example.test' === ($params['receipt_email'] ?? null)),
                $checkoutOptions,
            )->willReturn($intent);
        }

        $stripe = $this->createStub(StripeClient::class);
        $stripe->method('__get')->willReturnMap([['paymentIntents', $intents], ['customers', $customers], ['subscriptions', $subscriptions]]);
        $integration->method('getStripeClient')->willReturn($stripe);
        $controller = $this->getMockBuilder(PaymentIntentsController::class)->disableOriginalConstructor()
            ->onlyMethods(['getRequestItems', 'checkoutScope', 'asSerializedJson'])->getMock()
        ;
        $controller->method('getRequestItems')->willReturn([$form, $integration, $field, 'form-hash', $checkoutOptions]);
        $controller->method('checkoutScope')->willReturn('11:1:22:33');
        $prices = $this->createStub(StripePriceService::class);
        $prices->method('getAmount')->willReturn(500);
        $prices->method('getPrice')->willReturn(Price::constructFrom(['id' => 'price_checkout']));
        foreach ([
            'customerService' => new StripeCustomerService(),
            'isolatedTwig' => $this->createStub(IsolatedTwig::class),
            'amountService' => $prices,
            'storageService' => $this->createStub(PaymentStorageService::class),
        ] as $property => $service) {
            (new \ReflectionProperty(PaymentIntentsController::class, $property))->setValue($controller, $service);
        }

        $response = $this->createStub(Response::class);
        $controller->expects(self::once())->method('asSerializedJson')->with([
            'customerId' => 'cus_checkout',
            'id' => 'pi_checkout',
            'secret' => 'checkout-secret',
        ], 201)->willReturn($response);

        $previousApp = \Craft::$app;
        \Craft::$app = new class {
            public function getConfig(): self
            {
                return $this;
            }

            public function getGeneral(): GeneralConfig
            {
                return GeneralConfig::create()->baseCpUrl('https://craft.example.test')->omitScriptNameInUrls();
            }

            public function getLoadingConfigFile(): ?string
            {
                return null;
            }

            public function getRequest(): Request
            {
                return new Request();
            }

            public function getIsInitialized(): bool
            {
                return false;
            }
        };

        try {
            self::assertSame($response, $controller->actionCreate());
        } finally {
            \Craft::$app = $previousApp;
        }
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testChangingTheFirstSubscriptionInvoicePreservesTheCustomer(bool $boundCustomer): void
    {
        $form = $this->createStub(Form::class);
        $field = $this->createStub(StripeField::class);
        $field->method('getPaymentType')->willReturn(StripeField::PAYMENT_TYPE_SUBSCRIPTION);
        $field->method('getCurrency')->willReturn('usd');
        $integration = $this->createStub(Stripe::class);
        $scope = ['freeform_checkout' => '11:1:22:33'];
        $binding = [StripeCheckoutService::CUSTOMER_METADATA => 'cus_checkout'];
        $metadata = $boundCustomer ? $scope + $binding : $scope;
        $original = PaymentIntent::constructFrom([
            'id' => 'pi_original',
            'client_secret' => 'checkout-secret',
            'customer' => 'cus_checkout',
            'status' => PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD,
            'currency' => 'usd',
            'metadata' => $metadata,
            'invoice' => Invoice::constructFrom([
                'id' => 'in_original',
                'billing_reason' => 'subscription_create',
                'status' => 'open',
                'subscription' => Subscription::constructFrom([
                    'customer' => 'cus_checkout',
                    'description' => 'Checkout subscription',
                    'status' => 'incomplete',
                    'latest_invoice' => 'in_original',
                    'metadata' => $scope + $binding,
                ]),
            ]),
        ]);
        $replacement = PaymentIntent::constructFrom(['id' => 'pi_replacement', 'client_secret' => 'replacement-secret', 'amount' => 700]);
        $intents = $this->createMock(PaymentIntentService::class);
        $intents->expects(self::once())->method('retrieve')->with('pi_original', ['expand' => ['invoice.subscription']])->willReturn($original);
        $updates = [];
        $intents->expects(self::exactly(2))->method('update')->willReturnCallback(
            static function (string $id, array $params) use (&$updates, $replacement): PaymentIntent {
                $updates[$id] = $params;

                return $replacement;
            },
        );
        $subscriptions = $this->createMock(SubscriptionService::class);
        $subscriptions->expects(self::once())->method('create')->with(self::callback(
            static fn (array $params): bool => 'cus_checkout' === $params['customer'] && $metadata === $params['metadata'],
        ))->willReturn(Subscription::constructFrom(['latest_invoice' => ['payment_intent' => $replacement]]));
        $invoices = $this->createMock(InvoiceService::class);
        $invoices->expects(self::once())->method('voidInvoice')->with('in_original')->willReturn(Invoice::constructFrom(['id' => 'in_original', 'status' => 'void']));
        $stripe = $this->createMock(StripeClient::class);
        $stripe->method('__get')->willReturnMap([['paymentIntents', $intents], ['subscriptions', $subscriptions], ['invoices', $invoices]]);
        $integration->method('getStripeClient')->willReturn($stripe);

        $controller = $this->getMockBuilder(PaymentIntentsController::class)->disableOriginalConstructor()
            ->onlyMethods(['getRequestItems', 'checkoutScope', 'asSerializedJson'])->getMock()
        ;
        $controller->method('getRequestItems')->willReturn([$form, $integration, $field, 'form-hash', null]);
        $controller->method('checkoutScope')->willReturn('11:1:22:33');
        $request = $this->createStub(Request::class);
        $request->method('getBodyParam')->with('paymentIntentClientSecret')->willReturn('checkout-secret');
        $controller->request = $request;
        $prices = $this->createStub(StripePriceService::class);
        $prices->method('getAmount')->willReturn(700);
        $prices->method('getPrice')->willReturn(Price::constructFrom(['id' => 'price_replacement']));
        (new \ReflectionProperty(PaymentIntentsController::class, 'amountService'))->setValue($controller, $prices);
        (new \ReflectionProperty(PaymentIntentsController::class, 'storageService'))->setValue($controller, $this->createStub(PaymentStorageService::class));
        $response = $this->createStub(Response::class);
        $controller->expects(self::once())->method('asSerializedJson')->with([
            'id' => 'pi_replacement',
            'client_secret' => 'replacement-secret',
            'amount' => 700,
            'recovered' => false,
        ], 201)->willReturn($response);

        $mutex = $this->createStub(Mutex::class);
        $mutex->method('acquire')->willReturn(true);
        $previousApp = \Craft::$app;
        \Craft::$app = new class($mutex) {
            public function __construct(private Mutex $mutex) {}

            public function getMutex(): Mutex
            {
                return $this->mutex;
            }
        };

        try {
            self::assertSame($response, $controller->actionUpdateAmount('pi_original'));
            self::assertSame(['metadata' => $metadata], $updates['pi_replacement']);
            self::assertSame(['metadata' => ['freeform_replacement' => 'pi_replacement']], $updates['pi_original']);
        } finally {
            \Craft::$app = $previousApp;
        }
    }

    #[TestWith(['cus_checkout', 'checkout-secret', PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD, 204, true])]
    #[TestWith(['cus_checkout', 'checkout-secret', PaymentIntent::STATUS_REQUIRES_CONFIRMATION, 204, true])]
    #[TestWith([null, 'checkout-secret', PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD, 204, false])]
    #[TestWith(['cus_other', 'checkout-secret', PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD, 204, false])]
    #[TestWith(['cus_checkout', null, PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD, 404, false])]
    #[TestWith(['cus_checkout', 'checkout-secret', PaymentIntent::STATUS_SUCCEEDED, 404, false])]
    public function testCheckoutCanOnlyUpdateItsOwnCustomer(
        ?string $customerBinding,
        ?string $secret,
        string $state,
        int $responseStatus,
        bool $updateCustomer,
    ): void {
        $form = $this->createStub(Form::class);
        $field = $this->createStub(StripeField::class);
        $integration = $this->createMock(Stripe::class);
        $properties = ['email' => 'reader@example.test', 'name' => 'Updated billing name'];
        $integration->expects($updateCustomer ? self::once() : self::never())->method('getMappedFieldValues')->with($form)->willReturn($properties);

        $intents = $this->createMock(PaymentIntentService::class);
        $metadata = ['freeform_checkout' => '11:1:22:33'];
        if (null !== $customerBinding) {
            $metadata[StripeCheckoutService::CUSTOMER_METADATA] = $customerBinding;
        }
        $intents->expects(self::once())->method('retrieve')->with('pi_checkout')->willReturn(PaymentIntent::constructFrom([
            'id' => 'pi_checkout',
            'customer' => 'cus_checkout',
            'client_secret' => 'checkout-secret',
            'status' => $state,
            'metadata' => $metadata,
        ]));
        $customers = $this->createMock(CustomerService::class);
        $customers->expects(self::never())->method('create');
        $customers->expects(self::never())->method('search');
        $customers->expects($updateCustomer ? self::once() : self::never())->method('update')
            ->with('cus_checkout', $properties)
            ->willReturn(Customer::constructFrom(['id' => 'cus_checkout', ...$properties]))
        ;
        $stripe = $this->createStub(StripeClient::class);
        $stripe->method('__get')->willReturnMap([['paymentIntents', $intents], ['customers', $customers]]);
        $integration->method('getStripeClient')->willReturn($stripe);

        $controller = $this->getMockBuilder(StripeCustomerController::class)->disableOriginalConstructor()
            ->onlyMethods(['getRequestItems', 'checkoutScope', 'asSerializedJson', 'asEmptyResponse'])->getMock()
        ;
        $controller->method('getRequestItems')->willReturn([$form, $integration, $field]);
        $controller->method('checkoutScope')->willReturn('11:1:22:33');
        $request = $this->createStub(Request::class);
        $request->method('getBodyParam')->with('paymentIntentClientSecret')->willReturn($secret);
        $controller->request = $request;
        (new \ReflectionProperty(StripeCustomerController::class, 'customerService'))->setValue($controller, new StripeCustomerService());

        $response = $this->createStub(Response::class);
        if (204 === $responseStatus) {
            $controller->expects(self::once())->method('asEmptyResponse')->with(204)->willReturn($response);
        } else {
            $controller->expects(self::once())->method('asSerializedJson')->with(['errors' => ['Payment checkout not found.']], 404)->willReturn($response);
        }

        self::assertSame($response, $controller->actionCustomer('pi_checkout'));
    }
}
