<?php

namespace Solspace\Freeform\Tests\Bundles\Form\SaveForm;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveFormsHelper;
use Solspace\Freeform\Form\Bags\PropertyBag;
use Solspace\Freeform\Form\Form;

#[CoversClass(SaveFormsHelper::class)]
class SaveFormRedirectTest extends TestCase
{
    public function testRedirectOverrideExpandsOnlyTheSupportedPlaceholders(): void
    {
        $form = $this->createMock(Form::class);
        $properties = new PropertyBag($form);
        $properties->set(SaveFormsHelper::BAG_REDIRECT, '/resume/{form.handle}?session-token={token}&key={{ key }}&label={{ title }}');

        $form->method('getProperties')->willReturn($properties);
        $form->method('getHandle')->willReturn('contact');
        $form->expects(self::never())->method('getCurrentPage');

        self::assertSame(
            '/resume/contact?session-token=a%2Bb&key=c%2Fd&label={{ title }}',
            SaveFormsHelper::renderConfiguredRedirectUrl($form, 'a+b', 'c/d'),
        );
    }
}
