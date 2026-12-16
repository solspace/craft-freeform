<?php

namespace Solspace\Freeform\Tests\Integrations\PaymentGateways;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Fields\SquareField;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Services\SquarePaymentService;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Services\SquarePriceService;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Square;

#[CoversClass(SquarePaymentService::class)]
class SquarePaymentServiceTest extends TestCase
{
    #[DataProvider('paymentCases')]
    public function testVerifiesProviderPayment(array $replacements, bool $accepted): void
    {
        $form = $this->createStub(Form::class);
        $form->method('getUid')->willReturn('form-uid');
        $field = $this->createStub(SquareField::class);
        $field->method('getUid')->willReturn('field-uid');
        $field->method('getCurrency')->willReturn('USD');
        $integration = $this->createStub(Square::class);
        $integration->method('getLocationId')->willReturn('location');

        $payment = array_replace([
            'id' => 'payment',
            'status' => 'COMPLETED',
            'reference_id' => SquarePaymentService::getReference($form, $field),
            'location_id' => 'location',
            'amount_money' => ['amount' => 1500, 'currency' => 'USD'],
        ], $replacements);
        $response = new Response(200, [], json_encode(['payment' => $payment], \JSON_THROW_ON_ERROR));
        $client = new Client(['base_uri' => 'https://square.example', 'handler' => new MockHandler([$response])]);
        $provider = $this->createStub(IntegrationClientProvider::class);
        $provider->method('getAuthorizedClient')->willReturn($client);
        $price = $this->createStub(SquarePriceService::class);
        $price->method('getAmount')->willReturn(1500);

        $service = new SquarePaymentService($provider, $price);
        if (!$accepted) {
            $this->expectException(\InvalidArgumentException::class);
        }

        self::assertSame($payment, $service->verify($form, $integration, $field, 'payment'));
    }

    public static function paymentCases(): iterable
    {
        yield 'confirmed capture' => [[], true];

        yield 'approval still awaiting capture' => [['status' => 'APPROVED'], false];

        yield 'different form field' => [['reference_id' => 'different'], false];

        yield 'different location' => [['location_id' => 'different'], false];

        yield 'incorrect amount' => [['amount_money' => ['amount' => 500, 'currency' => 'USD']], false];

        yield 'incorrect currency' => [['amount_money' => ['amount' => 1500, 'currency' => 'CAD']], false];

        yield 'refunded payment' => [['refunded_money' => ['amount' => 1500, 'currency' => 'USD']], false];
    }
}
