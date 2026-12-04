<?php

namespace Solspace\Freeform\Tests\Fields;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Fields\ValidateEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Implementations\TextField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Form\Layout\Layout;
use Solspace\Freeform\Form\Layout\Row;
use Solspace\Freeform\Library\Helpers\PreviewState;
use yii\base\Event;

#[CoversClass(RepeaterField::class)]
class RepeaterFieldTest extends TestCase
{
    public function testHistoricalRowsAndRemovedChildValuesSurviveAnEdit(): void
    {
        [$field] = $this->makeField();
        $rows = [
            ['name-uid' => 'Ada', 'removed-uid' => 'Historical answer'],
            ['name-uid' => 'Lin'],
        ];
        $field->setValue(json_encode($rows, \JSON_THROW_ON_ERROR));
        self::assertSame($rows, $field->getValue());

        $field->acceptPost(['complete' => '1', 'rows' => [
            0 => ['_present' => '1', 'name-uid' => 'Ada revised'],
            1 => ['_present' => '1', 'name-uid' => 'Lin'],
        ]], $rows);

        self::assertSame([
            ['removed-uid' => 'Historical answer', 'name-uid' => 'Ada revised'],
            ['name-uid' => 'Lin'],
        ], $field->getValue());
    }

    public function testTooManyRowsAndIncompletePostsFailValidation(): void
    {
        [$field, $form] = $this->makeField();
        $field->acceptPost(['complete' => '1', 'rows' => [
            ['_present' => '1', 'name-uid' => 'Ada'],
            ['_present' => '1', 'name-uid' => 'Lin'],
        ]]);
        $field->validate($form);
        self::assertFalse($field->isValid());
        self::assertSame([], $field->getValue());

        [$field, $form] = $this->makeField();
        $field->acceptPost(['rows' => [['_present' => '1', 'name-uid' => 'Ada']]]);
        $field->validate($form);
        self::assertFalse($field->isValid());
    }

    public function testChildErrorsUseTheSubmittedItemIndex(): void
    {
        [$field, $form] = $this->makeField();
        $validate = static function (ValidateEvent $event): void {
            $child = $event->getField();
            if ($child instanceof TextField && '' === $child->getValue()) {
                $child->addError('Enter a name.');
            }
        };
        Event::on(FieldInterface::class, FieldInterface::EVENT_VALIDATE, $validate);

        try {
            $field->acceptPost(['complete' => '1', 'rows' => [
                7 => ['_present' => '1', 'name-uid' => ''],
            ]]);
            $field->validate($form);
            self::assertSame(['attendees[rows][7][name-uid]'], array_keys($field->getItemErrors()));
            self::assertSame('', $field->getValue()[0]['name-uid']);
        } finally {
            Event::off(FieldInterface::class, FieldInterface::EVENT_VALIDATE, $validate);
        }
    }

    public function testPreviewRestoresRepeatedAnswersFromAnotherPage(): void
    {
        [$field, $form] = $this->makeField();
        $layout = new FormLayout();
        $layout->getFields()->add($field);
        $form->method('isPreview')->willReturn(true);
        $form->method('getLayout')->willReturn($layout);
        $draft = PreviewState::validateValues(['attendees' => ['{"name-uid":"Ada"}']]);

        self::assertSame(['attendees'], PreviewState::apply($form, $draft));
        self::assertSame([['name-uid' => 'Ada']], $field->getValue());
    }

    private function makeField(): array
    {
        $form = $this->createMock(Form::class);
        $child = new TextField($form);
        foreach (['uid' => 'name-uid', 'handle' => 'renamedChild', 'label' => 'Renamed child', 'required' => true] as $key => $value) {
            (new \ReflectionProperty(TextField::class, $key))->setValue($child, $value);
        }

        $layout = new Layout();
        $row = new Row();
        $row->getAllFields()->add($child);
        $row->getFields()->add($child);
        $layout->getAllRows()->add($row);
        $layout->getRows()->add($row);

        $field = $this->getMockBuilder(RepeaterField::class)
            ->setConstructorArgs([$form])
            ->onlyMethods(['translate'])
            ->getMock()
        ;
        $field->method('translate')->willReturnCallback(static fn ($key, $default) => $default);
        foreach (['layout' => $layout, 'handle' => 'attendees', 'maxItems' => 1] as $key => $value) {
            (new \ReflectionProperty(RepeaterField::class, $key))->setValue($field, $value);
        }

        return [$field, $form];
    }
}
