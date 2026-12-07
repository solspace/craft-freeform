<?php

namespace Solspace\Freeform\Tests\Fields;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Fields\Implementations\OptionalFieldJavascript\OptionalFieldJavascriptBundle;
use Solspace\Freeform\Bundles\Form\Context\Request\DefaultValuesContext;
use Solspace\Freeform\Bundles\Form\Context\Request\StorageContext;
use Solspace\Freeform\Bundles\Translations\TranslationProvider;
use Solspace\Freeform\Events\Fields\ValidateEvent;
use Solspace\Freeform\Events\Forms\AttachFormAttributesEvent;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\Pro\DatetimeField;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Implementations\TextField;
use Solspace\Freeform\Form\Bags\PropertyBag;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Form\Layout\Layout;
use Solspace\Freeform\Form\Layout\Row;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Attributes\FormAttributesCollection;
use Solspace\Freeform\Library\Helpers\PreviewState;
use Solspace\Freeform\Library\Translations\TranslationTable;
use Solspace\Freeform\Services\Form\TranslationsService;
use yii\base\Event;

#[CoversClass(RepeaterField::class)]
#[CoversClass(OptionalFieldJavascriptBundle::class)]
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

    public function testBlankItemsDoNotSatisfyTheMinimumWhenChildFieldsAreOptional(): void
    {
        [$field, $form] = $this->makeField(minimum: 2, childRequired: false);
        $field->acceptPost(['complete' => '1', 'rows' => [
            3 => ['_present' => '1', 'name-uid' => 'Ada'],
            5 => ['_present' => '1'],
            9 => ['_present' => '1'],
        ]]);
        $field->validate($form);

        self::assertFalse($field->isValid());
        self::assertSame([], $field->getItemErrors());
        self::assertSame(['name-uid' => ''], $field->getValue()[1]);
        self::assertFalse($field->isItemMissing('3'));
        self::assertTrue($field->isItemMissing('5'));
        self::assertFalse($field->isItemMissing('9'));
        self::assertFalse($field->isItemMissing('__FF_REPEATER_ITEM__'));

        $layout = new FormLayout();
        $layout->getFields()->add($field);
        $properties = new PropertyBag($form);
        $properties->set(Form::PROPERTY_STORED_VALUES, ['attendees' => $field->getValue()]);
        $form->method('getLayout')->willReturn($layout);
        $form->method('getProperties')->willReturn($properties);
        $storage = (new \ReflectionClass(StorageContext::class))->newInstanceWithoutConstructor();
        $storage->loadStoredValues(new RegisterContextEvent($form));
        self::assertSame([3, 5, 9], array_keys($field->getItems()));
        self::assertTrue($field->isItemMissing('5'));

        $field->setValue([]);
        self::assertFalse($field->isItemMissing('5'));
    }

    public function testApiRowsWithZeroCountButWhitespaceOnlyRowsDoNot(): void
    {
        [$field, $form] = $this->makeField(minimum: 2, childRequired: false);
        $field->acceptApiValue([['name-uid' => 'Ada'], ['name-uid' => " \t"], ['name-uid' => 0]]);
        $field->validate($form);

        self::assertTrue($field->isValid());
        self::assertSame('0', $field->getValue()[2]['name-uid']);

        [$field, $form] = $this->makeField(minimum: 2, childRequired: false);
        $field->acceptApiValue([['name-uid' => 'Ada'], ['name-uid' => " \t"]]);
        $field->validate($form);

        self::assertFalse($field->isValid());
    }

    public function testHistoricalAnswersArePreservedButDoNotCountAsCurrentAnswers(): void
    {
        [$field, $form] = $this->makeField(minimum: 2, childRequired: false);
        $field->acceptPost(['complete' => '1', 'rows' => [
            ['_present' => '1', 'name-uid' => 'Ada'],
            ['_present' => '1'],
        ]], [[], ['removed-uid' => 'Historical answer']]);
        $field->validate($form);

        self::assertFalse($field->isValid());
        self::assertSame(['removed-uid' => 'Historical answer', 'name-uid' => ''], $field->getValue()[1]);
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

    public function testNestedDefaultsEvaluateFakerAndKeepSubmittedValues(): void
    {
        $expression = '{{ faker.uuid|raw }}';
        [$repeater] = $this->makeField($expression);

        $translations = $this->getMockBuilder(TranslationsService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getTranslationTable'])
            ->getMock()
        ;
        $translations->method('getTranslationTable')->willReturn(new TranslationTable());
        $context = new DefaultValuesContext(new TranslationProvider($translations));
        $plugin = (new \ReflectionClass(Freeform::class))->newInstanceWithoutConstructor();
        $plugin->set('translations', $translations);
        $previousApp = \Craft::$app;
        $previousYiiApp = \Yii::$app;
        \Yii::$app = (object) ['loadedModules' => []];
        Freeform::setInstance($plugin);
        \Craft::$app = new class {
            public function getLocale(): object
            {
                return (object) ['id' => 'en_US'];
            }
        };

        try {
            foreach (['0', '__FF_REPEATER_ITEM__'] as $index) {
                $value = $repeater->getItemLayout($index)[0][0]->getValue();
                self::assertMatchesRegularExpression('/^[a-f0-9-]{36}$/D', $value);
            }

            $first = $repeater->generateFakerValues();
            $second = $repeater->generateFakerValues();
            self::assertMatchesRegularExpression('/^[a-f0-9-]{36}$/D', $first['name-uid']);
            self::assertMatchesRegularExpression('/^[a-f0-9-]{36}$/D', $second['name-uid']);
            self::assertNotSame($first, $second);

            $repeater->setValue([['name-uid' => '']]);
            self::assertSame('', $repeater->getItemLayout('0')[0][0]->getValue());

            $repeater->acceptPost(['complete' => '1', 'rows' => [
                ['_present' => '1', 'name-uid' => $expression],
            ]]);
            self::assertSame($expression, $repeater->getItemLayout('0')[0][0]->getValue());
        } finally {
            \Craft::$app = $previousApp;
            \Yii::$app = $previousYiiApp;
            Event::off(Form::class, Form::EVENT_REGISTER_CONTEXT, [$context, 'handleDefaultValues']);
            Event::off(Form::class, Form::EVENT_BEFORE_HANDLE_REQUEST, [$context, 'handleDefaultValues']);
            Event::off(Form::class, Form::EVENT_QUICK_LOAD, [$context, 'handleDefaultValues']);
            Event::off(FieldInterface::class, FieldInterface::EVENT_RESOLVE_DEFAULT_VALUE, [$context, 'handleFieldDefaultValue']);
        }
    }

    public function testDatepickerAssetsAreEnabledWhenOnlyRepeaterChildrenUseThem(): void
    {
        $bundle = (new \ReflectionClass(OptionalFieldJavascriptBundle::class))->newInstanceWithoutConstructor();

        foreach (['freeform' => true, 'flatpickr' => true, 'browser' => false, 'none' => false] as $picker => $expected) {
            [$repeater, $form] = $this->makeField();
            $date = new DatetimeField($form);
            (new \ReflectionProperty(DatetimeField::class, 'picker'))->setValue($date, $picker);
            $repeater->getLayout()->getRows()->getIterator()->current()->getFields()->add($date);

            $layout = new FormLayout();
            $layout->getFields()->add($repeater);
            $attributes = new FormAttributesCollection();
            $form->method('getLayout')->willReturn($layout);
            $form->method('getAttributes')->willReturn($attributes);

            $bundle->attachAttributes(new AttachFormAttributesEvent($form));

            self::assertSame($expected, $attributes->get('data-scripts-datepicker') === true, $picker);
        }
    }

    private function makeField(string $defaultValue = '', int $minimum = 0, bool $childRequired = true): array
    {
        $form = $this->createMock(Form::class);
        $child = new TextField($form);
        foreach (['uid' => 'name-uid', 'handle' => 'renamedChild', 'label' => 'Renamed child', 'required' => $childRequired, 'defaultValue' => $defaultValue] as $key => $value) {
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
        foreach (['layout' => $layout, 'handle' => 'attendees', 'required' => $minimum > 0, 'minItems' => $minimum, 'maxItems' => $minimum > 0 ? 4 : 1] as $key => $value) {
            (new \ReflectionProperty(RepeaterField::class, $key))->setValue($field, $value);
        }

        return [$field, $form];
    }
}
