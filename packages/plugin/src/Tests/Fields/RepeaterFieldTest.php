<?php

namespace Solspace\Freeform\Tests\Fields;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Fields\Implementations\OptionalFieldJavascript\OptionalFieldJavascriptBundle;
use Solspace\Freeform\Bundles\Fields\Implementations\PhoneField\PhoneFieldBundle;
use Solspace\Freeform\Bundles\Fields\Validation\ConfirmationFieldValidation;
use Solspace\Freeform\Bundles\Fields\Validation\Helpers\FileUploadValidationHelper;
use Solspace\Freeform\Bundles\Fields\Validation\PhoneValidation;
use Solspace\Freeform\Bundles\Fields\Validation\RangeFieldValidation;
use Solspace\Freeform\Bundles\Fields\Validation\RatingFieldValidation;
use Solspace\Freeform\Bundles\Form\Context\Request\DefaultValuesContext;
use Solspace\Freeform\Bundles\Form\Context\Request\StorageContext;
use Solspace\Freeform\Bundles\Translations\TranslationProvider;
use Solspace\Freeform\Events\Fields\ValidateEvent;
use Solspace\Freeform\Events\Forms\AttachFormAttributesEvent;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\CheckboxField;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\HiddenField;
use Solspace\Freeform\Fields\Implementations\Pro\ConfirmationField;
use Solspace\Freeform\Fields\Implementations\Pro\DatetimeField;
use Solspace\Freeform\Fields\Implementations\Pro\FileDragAndDropField;
use Solspace\Freeform\Fields\Implementations\Pro\InvisibleField;
use Solspace\Freeform\Fields\Implementations\Pro\LocationField;
use Solspace\Freeform\Fields\Implementations\Pro\PasswordField;
use Solspace\Freeform\Fields\Implementations\Pro\PhoneField;
use Solspace\Freeform\Fields\Implementations\Pro\RangeField;
use Solspace\Freeform\Fields\Implementations\Pro\RatingField;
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
use Solspace\Freeform\Services\SubmissionsService;
use yii\base\Event;

#[CoversClass(RepeaterField::class)]
#[CoversClass(OptionalFieldJavascriptBundle::class)]
#[CoversClass(PhoneFieldBundle::class)]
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

    public function testUncheckedRequiredCheckboxIsValidatedInItsOwnRow(): void
    {
        [$repeater, $form] = $this->makeField(minimum: 2, childRequired: false);
        $checkbox = new CheckboxField($form);
        (new \ReflectionProperty(CheckboxField::class, 'required'))->setValue($checkbox, true);
        $this->addItemFields($repeater, ['consent' => $checkbox]);

        $validate = static function (ValidateEvent $event): void {
            $field = $event->getField();
            if ($field instanceof CheckboxField && $field->isRequired() && '' === $field->getValue()) {
                $field->addError('Please confirm.');
            }
        };
        Event::on(FieldInterface::class, FieldInterface::EVENT_VALIDATE, $validate);

        try {
            $repeater->acceptPost(['complete' => '1', 'rows' => [
                2 => ['_present' => '1', 'name-uid' => 'Ada', 'consent' => 'yes'],
                5 => ['_present' => '1', 'name-uid' => 'Lin'],
            ]]);
            $repeater->validate($form);

            self::assertFalse($repeater->isValid());
            self::assertSame(['attendees[rows][5][consent]' => ['Please confirm.']], $repeater->getItemErrors());
            self::assertSame(['yes', ''], array_column($repeater->getValue(), 'consent'));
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

    public function testRepeaterPhoneRatingAndRangeUseTheirOwnValidationAndStorage(): void
    {
        [$repeater, $form] = $this->makeField(minimum: 2, childRequired: false);
        $phone = new PhoneField($form);
        (new \ReflectionProperty(PhoneField::class, 'international'))->setValue($phone, true);
        (new \ReflectionProperty(PhoneField::class, 'allowedCountries'))->setValue($phone, 'US,GB');
        $fields = ['phone' => $phone, 'rating' => new RatingField($form), 'range' => new RangeField($form)];
        $row = $repeater->getLayout()->getRows()->getIterator()->current();
        foreach ($fields as $uid => $field) {
            (new \ReflectionProperty($field, 'uid'))->setValue($field, $uid);
            $row->getFields()->add($field);
            $row->getAllFields()->add($field);
        }

        $layout = new FormLayout();
        $layout->getFields()->add($repeater);
        $form->method('getLayout')->willReturn($layout);
        $assets = $this->createMock(RenderTagEvent::class);
        $assets->method('isGenerateTag')->willReturn(true);
        $assets->method('getForm')->willReturn($form);
        $assets->expects(self::once())->method('addScript')->with('js/scripts/front-end/fields/phone.js')->willReturnSelf();
        $bundle = (new \ReflectionClass(PhoneFieldBundle::class))->newInstanceWithoutConstructor();
        $bundle->attachScripts($assets);

        $validators = [new PhoneValidation(), new RatingFieldValidation(), new RangeFieldValidation()];

        try {
            $repeater->acceptPost(['complete' => '1', 'rows' => [
                2 => ['_present' => '1', 'phone' => '(415) 555-2671', 'rating' => '4', 'range' => '22'],
                5 => ['_present' => '1', 'phone' => '+44 20 7946 0018', 'rating' => '', 'range' => '0'],
            ]]);
            $repeater->validate($form);

            self::assertTrue($repeater->isValid());
            self::assertSame([
                ['name-uid' => '', 'phone' => '+14155552671', 'rating' => '4', 'range' => 22],
                ['name-uid' => '', 'phone' => '+442079460018', 'rating' => null, 'range' => 0],
            ], $repeater->getValue());
        } finally {
            foreach ($validators as $validator) {
                Event::off(FieldInterface::class, FieldInterface::EVENT_VALIDATE, [$validator, 'validate']);
            }
        }
    }

    public function testPrivateValuesAreValidatedPerItemAndNeverStored(): void
    {
        [$repeater, $form] = $this->makeField(minimum: 2, childRequired: false);
        $password = new PasswordField($form);
        (new \ReflectionProperty(PasswordField::class, 'label'))->setValue($password, 'Password');
        $confirmation = new ConfirmationField($form);
        (new \ReflectionProperty(ConfirmationField::class, 'targetField'))->setValue($confirmation, $password);
        $invisible = new InvisibleField($form);
        (new \ReflectionProperty(InvisibleField::class, 'defaultValue'))->setValue($invisible, 'server value');
        $this->addItemFields($repeater, [
            'password' => $password,
            'confirm' => $confirmation,
            'hidden' => new HiddenField($form),
            'invisible' => $invisible,
            'location' => new LocationField($form),
        ]);

        $translations = $this->getMockBuilder(TranslationsService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getTranslationTable'])
            ->getMock()
        ;
        $translations->method('getTranslationTable')->willReturn(new TranslationTable());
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

        $validator = new ConfirmationFieldValidation();

        try {
            $repeater->acceptPost(['complete' => '1', 'rows' => [
                2 => ['_present' => '1', 'password' => 'First123!', 'confirm' => 'First123!', 'hidden' => 'reference', 'invisible' => 'spoofed', 'location' => ['city' => 'Winnipeg']],
                5 => ['_present' => '1', 'password' => 'Second123!', 'confirm' => 'First123!', 'location' => ['city' => 'Calgary']],
            ]]);
            $repeater->validate($form);

            self::assertSame(['attendees[rows][5][confirm]'], array_keys($repeater->getItemErrors()));
            self::assertSame([
                ['name-uid' => '', 'hidden' => 'reference', 'invisible' => 'server value', 'location' => ['city' => 'Winnipeg']],
                ['name-uid' => '', 'hidden' => '', 'invisible' => 'server value', 'location' => ['city' => 'Calgary']],
            ], $repeater->getValue());
        } finally {
            \Craft::$app = $previousApp;
            \Yii::$app = $previousYiiApp;
            Event::off(FieldInterface::class, FieldInterface::EVENT_VALIDATE, [$validator, 'validate']);
            Event::off(SubmissionsService::class, SubmissionsService::EVENT_BEFORE_SUBMIT, [$validator, 'beforeSubmit']);
        }
    }

    public function testSubmissionEditUsesPendingTopLevelConfirmationTarget(): void
    {
        [$repeater, $form] = $this->makeField();
        $reference = new TextField($form);
        (new \ReflectionProperty(TextField::class, 'uid'))->setValue($reference, 'reference-uid');
        $reference->setValue('Form default');
        $form->method('get')->with('reference-uid')->willReturn($reference);

        $confirmation = new ConfirmationField($form);
        (new \ReflectionProperty(ConfirmationField::class, 'targetField'))->setValue($confirmation, $reference);
        $this->addItemFields($repeater, ['confirm' => $confirmation]);
        $repeater->acceptPost(['complete' => '1', 'rows' => [
            ['_present' => '1', 'name-uid' => 'Ada revised', 'confirm' => 'Pending reference'],
        ]]);

        $validator = new ConfirmationFieldValidation();

        try {
            $pendingReference = (clone $reference)->setValue('Pending reference');
            $repeater->validateForSubmissionEdit(
                $form,
                static fn (string $uid) => 'reference-uid' === $uid ? $pendingReference : null,
            );

            self::assertTrue($repeater->isValid());
            self::assertSame([], $repeater->getItemErrors());
            self::assertSame('Form default', $reference->getValue());
        } finally {
            Event::off(FieldInterface::class, FieldInterface::EVENT_VALIDATE, [$validator, 'validate']);
            Event::off(SubmissionsService::class, SubmissionsService::EVENT_BEFORE_SUBMIT, [$validator, 'beforeSubmit']);
        }
    }

    public function testFileReferencesAreScopedToAnExistingRow(): void
    {
        [$repeater, $form] = $this->makeField(minimum: 2, childRequired: false);
        $this->addItemFields($repeater, [
            'manual' => new FileUploadField($form),
            'drop' => new FileDragAndDropField($form),
        ]);
        $previous = [
            0 => ['manual' => [31, 32], 'drop' => [33]],
            1 => ['manual' => [34], 'drop' => [35]],
        ];
        $repeater->acceptPost([
            'complete' => '1',
            'rows' => [
                0 => ['_present' => '1', 'manual' => ['31', '34'], 'drop' => ['35']],
                1 => ['_present' => '1'],
            ],
            'retainFiles' => [0 => ['manual' => '1'], 1 => ['drop' => '1']],
        ], $previous);

        self::assertSame([31], $repeater->getItemUploadField('attendees[rows][0][manual]')->getValue());
        self::assertSame([33], $repeater->getItemUploadField('attendees[rows][0][drop]')->getValue());
        self::assertSame([34], $repeater->getItemUploadField('attendees[rows][1][manual]')->getValue());
        self::assertSame([], $repeater->getItemUploadField('attendees[rows][1][drop]')->getValue());
        self::assertNull($repeater->getItemUploadField('attendees[rows][2147483648][drop]'));
        self::assertNull($repeater->getItemUploadField('other[rows][0][drop]'));

        $_FILES['attendees'] = ['name' => ['rows' => [1 => ['manual' => ['ticket.pdf']]]]];

        try {
            self::assertSame(['ticket.pdf'], FileUploadValidationHelper::getPostedFiles('attendees[rows][1][manual]')['name']);
            self::assertSame([], FileUploadValidationHelper::getPostedFiles('attendees[rows][0][manual]'));
        } finally {
            unset($_FILES['attendees']);
        }
    }

    private function addItemFields(RepeaterField $repeater, array $fields): void
    {
        $row = $repeater->getLayout()->getRows()->getIterator()->current();
        foreach ($fields as $uid => $field) {
            (new \ReflectionProperty($field, 'uid'))->setValue($field, $uid);
            $row->getFields()->add($field);
            $row->getAllFields()->add($field);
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
