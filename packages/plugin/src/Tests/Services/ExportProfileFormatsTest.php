<?php

namespace Solspace\Freeform\Tests\Services;

use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Site\Sites;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Export\Collections\FieldDescriptorCollection;
use Solspace\Freeform\Elements\Db\SubmissionQuery;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Cp\ExportPagesController;
use Solspace\Freeform\Library\Configuration\ExportFormatting;
use Solspace\Freeform\Library\Helpers\EditionHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Templates\NotificationTemplateTwig;
use Solspace\Freeform\Models\Pro\ExportProfileModel;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Pro\ExportProfilesService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

#[CoversClass(ExportProfilesService::class)]
#[CoversClass(ExportNotificationRecord::class)]
#[CoversClass(NotificationTemplateTwig::class)]
class ExportProfileFormatsTest extends TestCase
{
    use UsesCraft6Container;

    public function testRestrictedExportTwigErrorsNameTheFunctionWithoutInternalTemplateNames(): void
    {
        $notification = new ExportNotificationRecord();
        $notification->setAttribute('fileName', '{{ form.handle }} {{ max(1, 2) }}');
        $notification->setAttribute('message', "Hello\n\n{{ max(1, 2) }}");

        self::assertFalse(NotificationTemplateTwig::validate($notification, ExportNotificationRecord::TWIG_FIELDS, false));
        self::assertSame(['The `max` function is unavailable in restricted Twig.'], $notification->getErrors('fileName'));
        self::assertSame(['Line 3: The `max` function is unavailable in restricted Twig.'], $notification->getErrors('message'));
    }

    public function testExistingProfilesAllowAllRegisteredFormatsIncludingExtensions(): void
    {
        $service = $this->service();
        $profile = new ExportProfileModel();
        self::assertSame(['excel', 'csv', 'json', 'xml', 'text', 'custom'], array_keys($service->getAllowedExporterTypes($profile)));
        self::assertTrue($service->validateAllowedExportTypes($profile));
        self::assertFalse($service->isExportTypeAllowed($profile, 'unknown'));
    }

    public function testProfileEditingRequiresBothFormAndSiteAccess(): void
    {
        $allowedSite = new Site(['id' => 1, 'handle' => 'default']);
        $sites = $this->createStub(Sites::class);
        $sites->method('getEditableSites')->willReturn(collect([$allowedSite]));
        app()->instance(Sites::class, $sites);
        $settings = $this->createStub(SettingsService::class);
        $settings->method('isSitesEnabled')->willReturn(true);
        $form = $this->createStub(Form::class);
        $form->method('getId')->willReturn(11);
        $forms = $this->createMock(FormsService::class);
        $forms->method('getAllowedReadFormIds')->willReturn(['11', '22']);
        $forms->method('getAllForms')->with(false, ['default'])->willReturn([$form]);
        $profile = new ExportProfileModel(['id' => 4, 'formId' => 22]);
        $exports = $this->getMockBuilder(ExportProfilesService::class)->onlyMethods(['getProfileById'])->getMock();
        $exports->method('getProfileById')->with(4)->willReturn($profile);
        $plugin = $this->getMockBuilder(Freeform::class)->disableOriginalConstructor()->onlyMethods(['__get', 'edition'])->getMock();
        $plugin->method('edition')->willReturn(new EditionHelper(Freeform::EDITION_PRO, [Freeform::EDITION_PRO]));
        $plugin->method('__get')->willReturnMap([
            ['settings', $settings],
            ['forms', $forms],
            ['exportProfiles', $exports],
        ]);
        app()->instance(Freeform::class, $plugin);

        self::assertSame([11], $exports->getReadableFormIds());
        $this->expectException(AccessDeniedHttpException::class);
        PermissionHelper::asAuthenticatedUser(
            static fn () => (new ExportPagesController())->editProfile(4),
            [Freeform::PERMISSION_EXPORT_PROFILES_MANAGE],
        );
    }

    public function testRestrictedProfilesOnlyOfferSelectedFormatsInRegisteredOrder(): void
    {
        $service = $this->service();
        $profile = new ExportProfileModel(['allowedExportTypes' => ['json', 'csv']]);
        self::assertSame(['csv' => 'CSV', 'json' => 'JSON'], $service->getAllowedExporterTypes($profile));
        self::assertTrue($service->validateAllowedExportTypes($profile));
        self::assertFalse($service->isExportTypeAllowed($profile, 'excel'));
    }

    #[TestWith([[]])]
    #[TestWith([['unknown']])]
    #[TestWith([['csv', ['excel']]])]
    public function testEmptyUnknownOrMalformedSelectionsCannotBeSaved(array $types): void
    {
        $profile = new ExportProfileModel(['allowedExportTypes' => $types]);
        self::assertFalse($this->service()->save($profile));
        self::assertTrue($profile->errors()->has('allowedExportTypes'));
    }

    public function testRemovingAFormatUsedByAnActiveNotificationIsBlocked(): void
    {
        $service = $this->service([$this->notification('excel')]);
        $profile = new ExportProfileModel(['id' => 12, 'allowedExportTypes' => ['csv']]);
        self::assertFalse($service->save($profile));
        self::assertStringContainsString('active export notification', $profile->getFirstError('allowedExportTypes'));
    }

    public function testFormatsCanBeRemovedWhenNoActiveNotificationUsesThem(): void
    {
        $service = $this->service([$this->notification('csv')]);
        $profile = new ExportProfileModel(['id' => 12, 'allowedExportTypes' => ['csv']]);
        self::assertTrue($service->validateAllowedExportTypes($profile));
    }

    public function testDisallowedDownloadIsRejectedBeforeLoadingSubmissions(): void
    {
        $profile = $this->getMockBuilder(ExportProfileModel::class)->onlyMethods(['getForm', 'getQuery', 'getFieldDescriptors'])->getMock();
        $profile->allowedExportTypes = ['csv'];
        $profile->expects(self::never())->method('getForm');
        $profile->expects(self::never())->method('getQuery');
        $profile->expects(self::never())->method('getFieldDescriptors');

        $this->expectException(BadRequestHttpException::class);
        $this->service()->createProfileExporter('excel', $profile);
    }

    #[TestWith(['csv', false])]
    #[TestWith(['excel', true])]
    #[TestWith(['unknown', true])]
    public function testNotificationFileTypesAreValidatedAgainstTheirProfile(string $type, bool $invalid): void
    {
        $service = $this->service();
        $plugin = $this->getMockBuilder(Freeform::class)->disableOriginalConstructor()->onlyMethods(['__get'])->getMock();
        $plugin->method('__get')->with('exportProfiles')->willReturn($service);
        app()->instance(Freeform::class, $plugin);

        try {
            $notification = $this->notification($type, new ExportProfileModel(['allowedExportTypes' => ['csv']]));
            $notification->validateFileType('fileType');
            self::assertSame($invalid, $notification->errors()->has('fileType'));
        } finally {
        }
    }

    public function testMissingNotificationProfilesProduceAValidationError(): void
    {
        $notification = $this->notification('csv');
        $notification->validateFileType('fileType');
        self::assertTrue($notification->errors()->has('profileId'));
    }

    public function testScheduledExportsUseProfileFormattingWithoutAnInteractiveUser(): void
    {
        $previous = \Craft::$app;
        \Craft::$app = new class {
            public object $projectConfig;

            public function __construct()
            {
                $this->projectConfig = new class {
                    public function get($key)
                    {
                        return 'Europe/Berlin';
                    }
                };
            }

            public function getUser(): void
            {
                throw new \LogicException('Scheduled exports have no interactive user.');
            }
        };

        try {
            $profile = $this->getMockBuilder(ExportProfileModel::class)->onlyMethods(['getForm', 'getQuery', 'getFieldDescriptors'])->getMock();
            $profile->method('getForm')->willReturn($this->createMock(Form::class));
            $profile->method('getQuery')->willReturn($this->createMock(SubmissionQuery::class));
            $profile->method('getFieldDescriptors')->willReturn(new FieldDescriptorCollection());
            $profile->formatting = ['headings' => 'handles', 'options' => 'values', 'multiline' => 'singleLine', 'tracking' => 'include'];
            $exporter = (new ExportProfilesService())->createProfileExporter('csv', $profile);
            self::assertTrue($exporter->getSettings()->isHandlesAsNames());
            self::assertFalse($exporter->getSettings()->isExportLabels());
            self::assertTrue($exporter->getSettings()->isRemoveNewlines());
            self::assertTrue($exporter->getSettings()->isExportTrackedUrlParameters());
            self::assertSame('Europe/Berlin', $exporter->getSettings()->getTimezone());
        } finally {
            \Craft::$app = $previous;
        }
    }

    #[TestWith([['headings' => 'handles']])]
    #[TestWith([['headings' => ['labels']]])]
    #[TestWith([['headings' => 'unknown']])]
    public function testMalformedFormattingCannotReplaceAProfile(array $formatting): void
    {
        $profile = new ExportProfileModel(['formatting' => $formatting]);
        self::assertFalse($this->service()->save($profile));
        self::assertTrue($profile->errors()->has('formatting'));
    }

    public function testNewProfilesHaveCompleteIndependentFormattingDefaults(): void
    {
        $first = new ExportProfileModel();
        $second = new ExportProfileModel();
        $first->formatting['headings'] = 'handles';
        self::assertSame(ExportFormatting::DEFAULTS, $second->formatting);
        self::assertTrue(ExportFormatting::isValid($second->formatting));
    }

    private function service(array $activeNotifications = []): ExportProfilesService
    {
        $service = $this->getMockBuilder(ExportProfilesService::class)->onlyMethods(['getExporterTypes', 'getActiveNotificationsForProfile'])->getMock();
        $service->method('getExporterTypes')->willReturn(['excel' => 'Excel', 'csv' => 'CSV', 'json' => 'JSON', 'xml' => 'XML', 'text' => 'Text', 'custom' => 'Custom']);
        $service->method('getActiveNotificationsForProfile')->willReturn($activeNotifications);

        return $service;
    }

    private function notification(string $type, ?ExportProfileModel $profile = null): ExportNotificationRecord
    {
        $notification = new ExportFormatTestNotification();
        $notification->testProfile = $profile;
        $notification->fileType = $type;
        $notification->name = 'Sales report';

        return $notification;
    }
}

class ExportFormatTestNotification extends ExportNotificationRecord
{
    public string $fileType;
    public string $name;
    public ?ExportProfileModel $testProfile = null;

    public function __construct() {}

    public function getProfile(): ?ExportProfileModel
    {
        return $this->testProfile;
    }
}
