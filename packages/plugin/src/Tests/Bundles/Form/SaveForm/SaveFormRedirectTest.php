<?php

namespace Solspace\Freeform\Tests\Bundles\Form\SaveForm;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveFormsHelper;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveRedirectTwig;
use Solspace\Freeform\Form\Bags\PropertyBag;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\Page;
use Solspace\Freeform\Form\Layout\Page\Buttons\PageButtons;

#[CoversClass(SaveFormsHelper::class)]
#[CoversClass(SaveRedirectTwig::class)]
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

    public function testConfiguredRedirectExpandsAndEncodesSimplePlaceholders(): void
    {
        $form = $this->createStub(Form::class);
        $form->method('getProperties')->willReturn(new PropertyBag($form));
        $form->method('getHandle')->willReturn('contact');
        $buttons = $this->createStub(PageButtons::class);
        $buttons->method('getSaveRedirectUrl')->willReturn('/resume/{form.handle}?session-token={{ object.token }}&key={key}');
        $page = $this->createStub(Page::class);
        $page->method('getButtons')->willReturn($buttons);
        $form->method('getCurrentPage')->willReturn($page);

        self::assertSame(
            '/resume/contact?session-token=a%2Bb&key=c%2Fd',
            SaveFormsHelper::renderConfiguredRedirectUrl($form, 'a+b', 'c/d'),
        );
    }

    #[TestWith(['/continue/{{ form.handle|upper }}'])]
    #[TestWith(['/continue/{% if form.id %}{{ form.id }}{% endif %}'])]
    #[TestWith(['/continue/`{key}`'])]
    public function testLegacyTwigExpressionsKeepTheirRenderer(string $template): void
    {
        self::assertTrue(SaveRedirectTwig::requiresAdvancedTwig($template));
    }
}
