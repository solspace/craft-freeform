<?php

namespace Solspace\Freeform\Tests\Bundles\Persistence;

use craft\services\Config;
use craft\web\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Attributes\Form\SettingsProvider;
use Solspace\Freeform\Bundles\Persistence\FormPersistence;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Exceptions\Api\ApiException;
use Solspace\Freeform\Library\FileUploads\UploadVolumePolicy;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Services\FormsService;
use yii\di\Container;

#[CoversClass(FormPersistence::class)]
class FormPersistenceTest extends TestCase
{
    private mixed $previousApp;
    private mixed $previousContainer;
    private array $configuredForms = [];

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
        $this->previousContainer = \Craft::$container;
        \Craft::$container = new Container();
        \Craft::$app = new class {
            public object $config;
            public object $request;

            public function getUser(): object
            {
                return new class {
                    public function getIdentity(): object
                    {
                        return (object) ['id' => 1];
                    }

                    public function getIsAdmin(): bool
                    {
                        return false;
                    }
                };
            }
        };
        \Craft::$app->config = $this->createStub(Config::class);
        \Craft::$app->config->method('getConfigFromFile')->willReturnCallback(fn () => [
            'headless' => ['enabled' => true, 'forms' => $this->configuredForms],
        ]);
        \Craft::$app->request = $this->createStub(Request::class);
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

    public function testNewFormRecordErrorsKeepCreateModalFormat(): void
    {
        [$bundle, $forms, $record, $event] = $this->fixture(isNew: true);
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

    private function fixture(bool $isNew = false, string $metadata = '{}', string $oldHandle = 'existingHandle'): array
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
            ->onlyMethods(['__get', '__set', 'getIsNewRecord', 'getOldAttribute', 'save', 'getErrors'])
            ->getMock()
        ;
        $record->method('__get')->willReturnMap([
            ['id', $isNew ? null : 7],
            ['handle', 'existingHandle'],
            ['metadata', $metadata],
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
