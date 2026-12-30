<?php

namespace Solspace\Freeform\Tests\Bundles\Persistence;

use craft\services\Config;
use craft\web\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Attributes\Form\SettingsProvider;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveRedirectTwig;
use Solspace\Freeform\Bundles\Persistence\FormPersistence;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Fields\Implementations\TextField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Settings\Implementations\BehaviorSettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Exceptions\Api\ApiException;
use Solspace\Freeform\Library\FileUploads\UploadVolumePolicy;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Services\FormsService;
use yii\di\Container;

#[CoversClass(FormPersistence::class)]
class FormPersistenceTest extends TestCase
{
    private mixed $previousApp;
    private mixed $previousContainer;
    private array $configuredForms = [];
    private bool $isAdmin = false;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
        $this->previousContainer = \Craft::$container;
        \Craft::$container = new Container();
        \Craft::$app = new class(fn () => $this->isAdmin) {
            public object $config;
            public object $request;
            public string $language = 'en-US';

            public function __construct(private \Closure $isAdmin) {}

            public function getUser(): self
            {
                return $this;
            }

            public function getIdentity(): object
            {
                return (object) ['id' => 1];
            }

            public function getIsAdmin(): bool
            {
                return ($this->isAdmin)();
            }

            public function getI18n(): self
            {
                return $this;
            }

            public function translate(string $category, string $message): string
            {
                return $message;
            }
        };
        \Craft::$app->config = $this->createStub(Config::class);
        \Craft::$app->config->method('getConfigFromFile')->willReturnCallback(fn () => [
            'headless' => ['enabled' => true, 'forms' => $this->configuredForms],
        ]);
        \Craft::$app->request = $this->createStub(Request::class);
        \Craft::$app->request->method('getIsCpRequest')->willReturn(true);
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
        \Craft::$container = $this->previousContainer;
    }

    public function testDuplicateHandleOnExistingFormReturnsFieldErrorInsteadOfSuccess(): void
    {
        [$bundle, $forms, $record, $event] = $this->fixture();
        $record->expects(self::once())->method('save')->willReturn(false);
        $record->method('getErrors')->willReturn(['handle' => ['Handle has already been taken.']]);
        $forms->expects(self::never())->method('getFormById');

        $this->update($bundle, $event, $record);

        self::assertSame(400, $event->getStatus());
        self::assertSame(['general' => ['handle' => ['Handle has already been taken.']]], $event->getErrorsFor('form'));
        self::assertNull($event->getForm());
    }

    public function testNewFormWithPresetFieldsKeepsCreateModalErrorFormat(): void
    {
        [$bundle, $forms, $record, $event] = $this->fixture(isNew: true);
        $this->isAdmin = true;
        $event->getPayload()->layout = (object) ['fields' => [
            (object) ['uid' => 'name-field', 'typeClass' => TextField::class, 'properties' => (object) ['label' => 'Name']],
        ]];
        $record->expects(self::once())->method('save')->willReturn(false);
        $record->method('getErrors')->willReturn(['handle' => ['Handle has already been taken.']]);
        $forms->expects(self::never())->method('getFormById');

        $this->update($bundle, $event, $record);

        self::assertSame(400, $event->getStatus());
        self::assertSame(['name' => ['Handle has already been taken.']], $event->getErrorsFor('form'));
    }

    public function testValidSaveStillLoadsPersistedForm(): void
    {
        [$bundle, $forms, $record, $event] = $this->fixture();
        $form = $this->createMock(Form::class);
        $record->expects(self::once())->method('save')->willReturn(true);
        $forms->expects(self::once())->method('getFormById')->with(7)->willReturn($form);

        $this->update($bundle, $event, $record);

        self::assertFalse($event->hasErrors());
        self::assertSame($form, $event->getForm());
    }

    public function testBuilderSavePreservesOnlyTheStoredRetainedFieldIds(): void
    {
        [$bundle, , $record, $event] = $this->fixture(metadata: '{"retainedFieldIds":[42]}');
        $event->getPayload()->form->settings->retainedFieldIds = [9];
        $metadata = null;
        $record->method('__set')->willReturnCallback(static function (string $attribute, mixed $value) use (&$metadata): void {
            if ('metadata' === $attribute) {
                $metadata = $value;
            }
        });
        $record->expects(self::once())->method('save')->willReturn(true);

        $this->update($bundle, $event, $record);
        self::assertFalse($event->hasErrors());
        self::assertSame([42], $metadata[FormRecord::RETAINED_FIELD_IDS]);
    }

    public function testDisallowedUploadDestinationDoesNotWriteFormOrLoadPersistedValues(): void
    {
        [$bundle, $forms, $record, $event] = $this->fixture();
        $policy = $this->createMock(UploadVolumePolicy::class);
        $errors = ['upload' => ['assetSourceId' => ['Choose an allowed upload volume.']]];
        $policy->method('validatePayload')->with($event->getPayload())->willReturn($errors);
        (new \ReflectionProperty(FormPersistence::class, 'uploadVolumePolicy'))->setValue($bundle, $policy);
        $record->expects(self::never())->method('save');
        $forms->expects(self::never())->method('getFormById');
        $this->update($bundle, $event, $record);
        self::assertSame(400, $event->getStatus());
        self::assertSame($errors, $event->getErrorsFor('fields'));
    }

    public function testSettingsValidationFailureDoesNotSaveOrLoadForm(): void
    {
        [$bundle, $forms, $record, $event] = $this->fixture();
        $event->addErrorsToResponse('form', ['general' => ['name' => ['Name is required.']]]);
        $record->expects(self::never())->method('save');
        $forms->expects(self::never())->method('getFormById');

        $this->update($bundle, $event, $record);

        self::assertSame(400, $event->getStatus());
        self::assertNull($event->getForm());
    }

    public function testTrustedEditorCanEnableHeadlessAccess(): void
    {
        [$bundle, , $record, $event] = $this->fixture();
        $event->getPayload()->form->settings->general->allowHeadlessAccess = true;
        $saved = $this->captureSavedHeadlessAccess($record);

        PermissionHelper::asAuthenticatedUser(
            fn () => $this->update($bundle, $event, $record),
            [strtolower(Freeform::PERMISSION_FORMS_MANAGE_HEADLESS_ACCESS)]
        );
        self::assertTrue($saved->value);
    }

    public function testConfigManagedFormKeepsItsSavedPreference(): void
    {
        $this->configuredForms['existingHandle'] = ['exposeManifest' => false];
        [$bundle, , $record, $event] = $this->fixture(metadata: '{"general":{"allowHeadlessAccess":true}}');
        $event->getPayload()->form->settings->general->allowHeadlessAccess = false;
        $saved = $this->captureSavedHeadlessAccess($record);

        PermissionHelper::asAuthenticatedUser(
            fn () => $this->update($bundle, $event, $record),
            [strtolower(Freeform::PERMISSION_FORMS_MANAGE_HEADLESS_ACCESS)]
        );
        self::assertTrue($saved->value);
    }

    public function testOrdinarySaveCanOmitTheHeadlessPreference(): void
    {
        [$bundle, , $record, $event] = $this->fixture(metadata: '{"general":{"allowHeadlessAccess":true}}');
        $saved = $this->captureSavedHeadlessAccess($record);

        PermissionHelper::asAuthenticatedUser(fn () => $this->update($bundle, $event, $record), []);
        self::assertTrue($saved->value);
    }

    public function testEditorWithoutPermissionCannotEnableHeadlessAccess(): void
    {
        [$bundle, , $record, $event] = $this->fixture();
        $event->getPayload()->form->settings->general->allowHeadlessAccess = true;
        $record->expects(self::never())->method('save');

        $this->expectException(ApiException::class);
        $this->expectExceptionCode(403);

        try {
            PermissionHelper::asAuthenticatedUser(fn () => $this->update($bundle, $event, $record), []);
        } catch (ApiException $exception) {
            self::assertSame(
                ['permissions' => ['allowHeadlessAccess' => ['You do not have permission to change headless access.']]],
                $exception->getErrors()->asArray(),
            );

            throw $exception;
        }
    }

    #[TestWith([['oldHandle' => ['exposeManifest' => false]], true])]
    #[TestWith([['existingHandle' => ['allowSubmit' => true]], false])]
    public function testRenameThatGrantsAccessReturnsAnErrorOnTheHandle(array $configuredForms, bool $savedAccess): void
    {
        $this->configuredForms = $configuredForms;
        $metadata = json_encode(['general' => ['allowHeadlessAccess' => $savedAccess]], \JSON_THROW_ON_ERROR);
        [$bundle, , $record, $event] = $this->fixture(metadata: $metadata, oldHandle: 'oldHandle');
        $record->expects(self::never())->method('save');

        $this->expectException(ApiException::class);
        $this->expectExceptionCode(403);

        try {
            PermissionHelper::asAuthenticatedUser(fn () => $this->update($bundle, $event, $record), []);
        } catch (ApiException $exception) {
            self::assertSame(
                ['form' => ['general' => ['handle' => ['Changing this handle would grant public headless access. You need the Manage Headless Access permission to make this change.']]]],
                $exception->getErrors()->asArray(),
            );

            throw $exception;
        }
    }

    #[TestWith([false, false, null, '/thanks/{{ form.handle }}', null, true])]
    #[TestWith([false, false, null, '/thanks/{{ max(3, 7) }}', null, false])]
    #[TestWith([false, false, true, '/thanks/{{ max(3, 7) }}', null, false])]
    #[TestWith([false, true, null, '/thanks/{{ max(3, 7) }}', null, true])]
    #[TestWith([false, true, false, '/thanks/{{ max(3, 7) }}', null, true])]
    #[TestWith([true, false, true, '/thanks/{{ max(3, 7) }}', true, true])]
    #[TestWith([true, true, false, '/thanks/{{ form.handle }}', false, true])]
    #[TestWith([true, true, false, '/thanks/{{ max(3, 7) }}', null, false])]
    public function testReturnUrlTwigSave(bool $admin, bool $enabled, ?bool $requested, string $url, ?bool $updated, bool $saved): void
    {
        $this->isAdmin = $admin;
        $metadata = '{"behavior":{"returnUrl":"/old"}}';
        [$bundle, , $record, $event] = $this->fixture(metadata: $metadata);
        $settings = $this->createStub(SettingsProvider::class);
        $settings->method('getSettingNamespaces')->willReturn([(object) [
            'handle' => 'behavior',
            'properties' => [(object) ['handle' => 'returnUrl', 'value' => '', 'validators' => []]],
        ]]);
        (new \ReflectionProperty(FormPersistence::class, 'settingsProvider'))->setValue($bundle, $settings);
        $record->method('getAttribute')->willReturnMap([
            ['metadata', $metadata],
            ['allowAdvancedReturnUrlTwig', $enabled],
        ]);
        $event->getPayload()->form->settings->behavior = (object) [
            'returnUrl' => $url,
            'allowAdvancedReturnUrlTwig' => $requested,
        ];

        $attributes = [];
        $record->method('__set')->willReturnCallback(static function (string $attribute, mixed $value) use (&$attributes): void {
            $attributes[$attribute] = $value;
        });
        $record->expects($saved ? self::once() : self::never())->method('save')->willReturn(true);

        $this->update($bundle, $event, $record);

        self::assertSame($saved, !$event->hasErrors());
        if ($saved) {
            self::assertSame($updated, $attributes['allowAdvancedReturnUrlTwig'] ?? null);
            self::assertSame(['returnUrl' => $url], (array) $attributes['metadata']['behavior']);
        } else {
            self::assertNotEmpty($event->getErrorsFor('form')['behavior']['returnUrl']);
        }
    }

    #[TestWith([false, 'https://{{ form.handle }}.example/thanks', null, 'Type the website address directly in the Return URL, or ask an admin to approve the sites Twig can redirect to.'])]
    #[TestWith([true, 'https://{{ form.handle }}.example/thanks', null, 'Enter the scheme and hostname of each destination in Allowed Return URL Origins, or use fixed URLs.', ReturnUrlPolicy::ALLOWED_ORIGINS])]
    #[TestWith([false, 'https://{{ form.handle }}.example/thanks', 'https://events.example', 'Only admins can change the allowed Return URL origins.'])]
    #[TestWith([true, 'https://{{ form.handle }}.example/thanks', 'https://events.example', null])]
    #[TestWith([false, '{% if form.id %}https://events.example/register{% else %}/thanks{% endif %}', null, null])]
    #[TestWith([true, 'ftp://events.example/thanks', null, 'Use a site-relative path or an HTTP or HTTPS Return URL without credentials.'])]
    public function testReturnUrlDestinationsOnSave(bool $admin, string $url, ?string $approval, ?string $error, string $errorField = 'returnUrl'): void
    {
        $this->isAdmin = $admin;
        $metadata = '{"behavior":{"returnUrl":"/old"}}';
        [$bundle, , $record, $event] = $this->fixture(metadata: $metadata);
        $settings = $this->createStub(SettingsProvider::class);
        $settings->method('getSettingNamespaces')->willReturn([(object) [
            'handle' => 'behavior',
            'properties' => [
                (object) ['handle' => 'successBehavior', 'value' => BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_RETURN_URL, 'validators' => []],
                (object) ['handle' => 'returnUrl', 'value' => '', 'validators' => []],
                (object) ['handle' => ReturnUrlPolicy::ALLOWED_ORIGINS, 'value' => '', 'validators' => []],
            ],
        ]]);
        (new \ReflectionProperty(FormPersistence::class, 'settingsProvider'))->setValue($bundle, $settings);
        $record->method('getAttribute')->willReturnMap([['metadata', $metadata]]);
        $event->getPayload()->form->settings->behavior = (object) [
            'returnUrl' => $url,
            ReturnUrlPolicy::ALLOWED_ORIGINS => $approval,
        ];
        $record->expects(null === $error ? self::once() : self::never())->method('save')->willReturn(true);

        $this->update($bundle, $event, $record);

        self::assertSame(null === $error, !$event->hasErrors());
        self::assertSame(null === $error ? [] : [$error], $event->getErrorsFor('form')['behavior'][$errorField] ?? []);
    }

    #[TestWith([true, BehaviorSettings::SUCCESS_BEHAVIOR_RELOAD])]
    #[TestWith([false, BehaviorSettings::SUCCESS_BEHAVIOR_RELOAD])]
    #[TestWith([true, BehaviorSettings::SUCCESS_BEHAVIOR_LOAD_SUCCESS_TEMPLATE])]
    #[TestWith([false, BehaviorSettings::SUCCESS_BEHAVIOR_LOAD_SUCCESS_TEMPLATE])]
    #[TestWith([true, BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_ENTRY])]
    #[TestWith([false, BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_ENTRY])]
    public function testSwitchingAwayPreservesTheSavedReturnUrlAndIgnoresItsDraft(bool $admin, string $successBehavior): void
    {
        $this->isAdmin = $admin;
        $savedUrl = 'https://{{ form.handle }}.example/thanks';
        $metadata = json_encode(['behavior' => [
            'successBehavior' => BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_RETURN_URL,
            'returnUrl' => $savedUrl,
        ]], \JSON_THROW_ON_ERROR);
        [$bundle, , $record, $event] = $this->fixture(metadata: $metadata);
        $settings = $this->createStub(SettingsProvider::class);
        $settings->method('getSettingNamespaces')->willReturn([(object) [
            'handle' => 'behavior',
            'properties' => [
                (object) ['handle' => 'successBehavior', 'value' => BehaviorSettings::SUCCESS_BEHAVIOR_RELOAD, 'validators' => []],
                (object) ['handle' => 'returnUrl', 'value' => '', 'validators' => []],
                (object) ['handle' => ReturnUrlPolicy::ALLOWED_ORIGINS, 'value' => '', 'validators' => []],
                (object) ['handle' => 'successMessage', 'value' => '', 'validators' => []],
            ],
        ]]);
        (new \ReflectionProperty(FormPersistence::class, 'settingsProvider'))->setValue($bundle, $settings);
        $record->method('getAttribute')->willReturnMap([
            ['metadata', $metadata],
            [ReturnUrlPolicy::LEGACY_SOURCE, hash('sha256', $savedUrl)],
        ]);
        $event->getPayload()->form->settings->behavior = (object) [
            'successBehavior' => $successBehavior,
            'returnUrl' => 'https://{{ form.handle }}.example/new',
            ReturnUrlPolicy::ALLOWED_ORIGINS => '',
            'successMessage' => 'Saved alongside the success behavior.',
        ];
        $record->expects(self::never())->method('setAttribute');
        $record->expects(self::once())->method('save')->willReturn(true);
        $saved = null;
        $record->method('__set')->willReturnCallback(static function (string $attribute, mixed $value) use (&$saved): void {
            if ('metadata' === $attribute) {
                $saved = (array) $value['behavior'];
            }
        });

        $this->update($bundle, $event, $record);

        self::assertFalse($event->hasErrors());
        self::assertSame([
            'successBehavior' => $successBehavior,
            'returnUrl' => $savedUrl,
            'successMessage' => 'Saved alongside the success behavior.',
        ], $saved);
        self::assertSame([
            'returnUrl' => $savedUrl,
            ReturnUrlPolicy::ALLOWED_ORIGINS => '',
            'allowAdvancedReturnUrlTwig' => false,
        ], $event->getResponseData()['returnUrlSettings']);
        self::assertSame(200, $event->getStatus());
    }

    #[TestWith(['/new', true])]
    #[TestWith(['https://{{ form.handle }}.example/new', false])]
    public function testVisibleReturnUrlCanBeEditedWithoutChangingSuccessBehavior(string $url, bool $saved): void
    {
        $this->isAdmin = true;
        $metadata = '{"behavior":{"successBehavior":"reload","returnUrl":"/old"}}';
        [$bundle, , $record, $event] = $this->fixture(metadata: $metadata, advancedReturnUrlTwig: true);
        $settings = $this->createStub(SettingsProvider::class);
        $settings->method('getSettingNamespaces')->willReturn([(object) [
            'handle' => 'behavior',
            'properties' => [
                (object) ['handle' => 'successBehavior', 'value' => BehaviorSettings::SUCCESS_BEHAVIOR_RELOAD, 'validators' => []],
                (object) ['handle' => 'returnUrl', 'value' => '', 'validators' => []],
                (object) ['handle' => ReturnUrlPolicy::ALLOWED_ORIGINS, 'value' => '', 'validators' => []],
            ],
        ]]);
        (new \ReflectionProperty(FormPersistence::class, 'settingsProvider'))->setValue($bundle, $settings);
        $record->method('getAttribute')->willReturnMap([
            ['metadata', $metadata],
            ['allowAdvancedReturnUrlTwig', true],
        ]);
        $event->getPayload()->form->settings->behavior = (object) [
            'successBehavior' => BehaviorSettings::SUCCESS_BEHAVIOR_RELOAD,
            'returnUrl' => $url,
            'allowAdvancedReturnUrlTwig' => true,
            ReturnUrlPolicy::ALLOWED_ORIGINS => 'unfinished origin',
        ];
        $record->expects($saved ? self::once() : self::never())->method('save')->willReturn(true);
        $savedUrl = null;
        $record->method('__set')->willReturnCallback(static function (string $attribute, mixed $value) use (&$savedUrl): void {
            if ('metadata' === $attribute) {
                $savedUrl = $value['behavior']->returnUrl;
            }
        });

        $this->update($bundle, $event, $record);

        self::assertSame($saved, !$event->hasErrors());
        if ($saved) {
            self::assertSame($url, $savedUrl);
        } else {
            self::assertSame(['returnUrl' => [
                'Select Redirect to URL to approve the websites Twig can redirect to, or type the website address directly.',
            ]], $event->getErrorsFor('form')['behavior']);
        }
    }

    #[TestWith([false, true, false])]
    #[TestWith([true, false, false])]
    #[TestWith([true, true, true])]
    #[TestWith([true, null, true])]
    #[TestWith([false, 'yes', false])]
    public function testFormEditorCannotChangeAdvancedSaveRedirectTwig(bool $enabled, mixed $requested, bool $saved): void
    {
        [$bundle, , $record, $event] = $this->fixture();
        $record->method('getAttribute')->willReturnMap([[SaveRedirectTwig::SETTING, $enabled]]);
        $event->getPayload()->form->settings->behavior = (object) [SaveRedirectTwig::SETTING => $requested];
        $record->expects($saved ? self::once() : self::never())->method('save')->willReturn(true);

        $this->update($bundle, $event, $record);

        self::assertSame($saved, !$event->hasErrors());
    }

    #[TestWith([false, null, true, false])]
    #[TestWith([false, 2, false, false])]
    #[TestWith([false, 2, true, true])]
    #[TestWith([true, 2, false, true])]
    #[TestWith([true, null, 'true', false])]
    public function testPostForwardingPreferenceCanOnlyBeChangedByAnAdmin(bool $admin, ?int $current, mixed $requested, bool $saved): void
    {
        $this->isAdmin = $admin;
        [$bundle, , $record, $event] = $this->fixture();
        $record->method('getAttribute')->willReturnMap([[FormRecord::ADVANCED_POST_FORWARDING, $current]]);
        $event->getPayload()->integrations = [(object) [
            'id' => 2,
            'values' => (object) ['allowAdvancedPostForwardingDestinations' => $requested],
        ]];
        $record->expects($saved ? self::once() : self::never())->method('save')->willReturn(true);

        $this->update($bundle, $event, $record);

        self::assertSame($saved, !$event->hasErrors());
        if (!$saved) {
            self::assertNotEmpty($event->getErrorsFor('integrations')[2]['allowAdvancedPostForwardingDestinations']);
        }
    }

    #[TestWith([false, 0, true, null, false])]
    #[TestWith([false, 15, false, null, false])]
    #[TestWith([false, 15, true, null, true])]
    #[TestWith([true, 0, true, 4, true])]
    #[TestWith([true, 15, false, 11, true])]
    #[TestWith([true, 0, '1', null, false])]
    public function testLegacyTwigPreferencesRequireAdminAndPreserveOtherScopes(bool $admin, int $current, mixed $requested, ?int $expected, bool $saved): void
    {
        $this->isAdmin = $admin;
        [$bundle, , $record, $event] = $this->fixture();
        $record->method('getAttribute')->willReturnMap([[FormTwigScope::COLUMN, $current]]);
        $setting = FormTwigScope::FieldAttributes->setting();
        $event->getPayload()->form->settings->general->{$setting} = $requested;
        $record->expects($saved ? self::once() : self::never())->method('save')->willReturn(true);
        $record->expects(null === $expected ? self::never() : self::once())->method('setAttribute')->with(FormTwigScope::COLUMN, $expected);

        $this->update($bundle, $event, $record);

        self::assertSame($saved, !$event->hasErrors());
    }

    private function fixture(bool $isNew = false, string $metadata = '{}', string $oldHandle = 'existingHandle', bool $advancedReturnUrlTwig = false): array
    {
        $forms = $this->createMock(FormsService::class);
        $settings = $this->createMock(SettingsProvider::class);
        $settings->method('getSettingNamespaces')->willReturn([]);
        $bundle = (new \ReflectionClass(FormPersistence::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(FormPersistence::class, 'formsService'))->setValue($bundle, $forms);
        (new \ReflectionProperty(FormPersistence::class, 'settingsProvider'))->setValue($bundle, $settings);
        (new \ReflectionProperty(FormPersistence::class, 'uploadVolumePolicy'))->setValue($bundle, $this->createMock(UploadVolumePolicy::class));

        $record = $this->getMockBuilder(FormRecord::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['__get', '__set', 'getAttribute', 'getIsNewRecord', 'getOldAttribute', 'save', 'getErrors', 'setAttribute'])
            ->getMock()
        ;
        $record->method('__get')->willReturnMap([
            ['id', $isNew ? null : 7],
            ['handle', 'existingHandle'],
            ['metadata', $metadata],
            ['allowAdvancedReturnUrlTwig', $advancedReturnUrlTwig],
        ]);
        $record->method('getIsNewRecord')->willReturn($isNew);
        $record->method('getOldAttribute')->with('handle')->willReturn($isNew ? null : $oldHandle);
        $event = new PersistFormEvent((object) [
            'form' => (object) [
                'settings' => (object) [
                    'general' => (object) ['name' => 'Rating', 'handle' => 'existingHandle'],
                ],
            ],
        ], $isNew ? null : 7);

        return [$bundle, $forms, $record, $event];
    }

    private function update(FormPersistence $bundle, PersistFormEvent $event, FormRecord $record): void
    {
        (new \ReflectionMethod(FormPersistence::class, 'update'))->invoke($bundle, $event, $record);
    }

    private function captureSavedHeadlessAccess(FormRecord $record): \stdClass
    {
        $saved = (object) ['value' => null];
        $record->method('__set')->willReturnCallback(static function (string $attribute, mixed $value) use ($saved): void {
            if ('metadata' === $attribute) {
                $saved->value = $value['general']->allowHeadlessAccess;
            }
        });
        $record->expects(self::once())->method('save')->willReturn(true);

        return $saved;
    }
}
