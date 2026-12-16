<?php

namespace Solspace\Freeform\Tests\Bundles\Form\Context\Request;

use craft\web\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\Context\Request\HeadlessRequestContext;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveFormsHelper;
use Solspace\Freeform\Events\Forms\HeadlessRequestEvent;
use Solspace\Freeform\Fields\Implementations\TextField;
use Solspace\Freeform\Form\Bags\PropertyBag;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Library\Collections\FieldCollection;
use yii\base\Event;

#[CoversClass(HeadlessRequestContext::class)]
class HeadlessRequestContextTest extends TestCase
{
    public function testProfileCanClearProtectedDraftFieldWithoutClearingOtherDraftValues(): void
    {
        $protected = $this->createStub(TextField::class);
        $protected->method('getHandle')->willReturn('locked');
        $protected->method('getValue')->willReturn('previous value');

        $ordinary = $this->createStub(TextField::class);
        $ordinary->method('getHandle')->willReturn('ordinary');
        $ordinary->method('getValue')->willReturn('keep this draft value');

        $layout = $this->createStub(FormLayout::class);
        $layout->method('getFields')->willReturn(new FieldCollection([$protected, $ordinary]));

        $form = $this->createMock(Form::class);
        $bag = new PropertyBag($form, [SaveFormsHelper::BAG_KEY_LOADED => true]);
        $form->method('getLayout')->willReturn($layout);
        $form->method('getProperties')->willReturn($bag);
        $form->expects(self::once())->method('setFieldValues')->with(['locked' => null]);

        $context = new HeadlessRequestContext();
        $handler = [$context, 'handleRequest'];

        try {
            $handler(new HeadlessRequestEvent(
                $form,
                $this->createStub(Request::class),
                ['locked' => null, 'ordinary' => null],
                forcedFieldValues: ['locked' => null],
            ));
        } finally {
            Event::off(Form::class, Form::EVENT_HEADLESS_REQUEST, $handler);
        }
    }
}
