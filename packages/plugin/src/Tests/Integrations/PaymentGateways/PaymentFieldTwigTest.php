<?php

namespace Solspace\Freeform\Tests\Integrations\PaymentGateways;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldTwig;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;

#[CoversClass(PaymentFieldTwig::class)]
class PaymentFieldTwigTest extends TestCase
{
    public function testRestrictedFieldsKeepStandardVariablesAndFallBackOnUnsupportedTwig(): void
    {
        $form = $this->createStub(Form::class);
        $form->method('getName')->willReturn('Example');
        $field = $this->createStub(StripeField::class);
        $legacy = $this->createMock(IsolatedTwig::class);
        $legacy->expects(self::never())->method('render');

        self::assertSame('Payment for Example', PaymentFieldTwig::render($form, $field, $legacy, 'Payment for {{ form.name }}'));
        self::assertSame('/thank-you', PaymentFieldTwig::render($form, $field, $legacy, '{% include "confirmation.twig" %}', fallback: '/thank-you'));
    }

    public function testUpgradedPaymentFieldsUseLegacyRendering(): void
    {
        $form = $this->createStub(Form::class);
        $field = $this->createMock(StripeField::class);
        $field->expects(self::once())->method('allowsAdvancedPaymentTwig')->willReturn(true);
        $legacy = $this->createMock(IsolatedTwig::class);
        $legacy->expects(self::once())->method('render')->with('{{ form.name }}', ['form' => $form])->willReturn('Example');

        self::assertSame('Example', PaymentFieldTwig::render($form, $field, $legacy, '{{ form.name }}'));
    }
}
