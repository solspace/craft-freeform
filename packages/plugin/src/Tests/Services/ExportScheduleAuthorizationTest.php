<?php

namespace Solspace\Freeform\Tests\Services;

use craft\db\Connection;
use craft\elements\User;
use craft\models\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\EditionHelper;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Models\Pro\ExportProfileModel;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\MailerService;
use Solspace\Freeform\Services\Pro\ExportNotificationsService;
use Solspace\Freeform\Services\SettingsService;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

#[CoversClass(ExportNotificationsService::class)]
class ExportScheduleAuthorizationTest extends TestCase
{
    private Connection $db;
    private mixed $previousCraft;
    private mixed $previousYii;
    private object $app;
    private Form $form;
    private array $permissions;
    private Settings $settings;

    protected function setUp(): void
    {
        $this->previousCraft = \Craft::$app;
        $this->previousYii = \Yii::$app;
        $this->db = new Connection(['dsn' => 'sqlite::memory:', 'schemaCache' => null]);
        $this->db->createCommand()->createTable(ExportNotificationRecord::TABLE, [
            'id' => 'pk',
            'profileId' => 'integer',
            'enabled' => 'boolean',
            'name' => 'text',
            'subject' => 'text',
            'message' => 'text',
            'fileName' => 'text',
            'allowAdvancedTwig' => 'boolean NOT NULL DEFAULT FALSE',
        ])->execute();

        $this->permissions = [
            'accessCp',
            'accessPlugin-freeform',
            Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE,
            Freeform::PERMISSION_SUBMISSIONS_READ.':42',
            'editSite:qa-site',
        ];
        $user = $this->createStub(User::class);
        $user->id = 19;
        $user->method('getStatus')->willReturn(User::STATUS_ACTIVE);
        $user->method('can')->willReturnCallback(fn (string $permission) => \in_array($permission, $this->permissions, true));
        $this->form = $this->createStub(Form::class);
        $this->form->method('getHandle')->willReturn('qaForm');
        $settings = $this->createStub(SettingsService::class);
        $settings->method('isSitesEnabled')->willReturn(true);
        $settings->method('getSettingsModel')->willReturn($this->settings = (new \ReflectionClass(Settings::class))->newInstanceWithoutConstructor());
        $twig = new Environment(new ArrayLoader());
        $mailer = $this->createStub(MailerService::class);
        $mailer->method('renderString')->willReturnCallback(
            static fn (string $source, array $context): string => $twig->createTemplate($source)->render($context),
        );
        $forms = $this->createStub(FormsService::class);
        $forms->method('getFormById')->willReturnMap([[42, 'qa', null, $this->form]]);
        $plugin = $this->getMockBuilder(Freeform::class)->disableOriginalConstructor()
            ->onlyMethods(['__get', 'edition'])->getMock()
        ;
        $plugin->method('__get')->willReturnMap([['forms', $forms], ['settings', $settings], ['mailer', $mailer]]);
        $plugin->method('edition')->willReturn(new EditionHelper(Freeform::EDITION_PRO, Freeform::editions()));
        $site = new Site(['id' => 8, 'uid' => 'qa-site', 'handle' => 'qa']);

        \Craft::$app = \Yii::$app = $this->app = new class($this->db, $plugin, $user, $site) {
            public array $loadedModules;
            public ?User $owner;

            public function __construct(private Connection $db, Freeform $plugin, User $user, private Site $site)
            {
                $this->loadedModules = [Freeform::class => $plugin];
                $this->owner = $user;
            }

            public function getDb(): Connection
            {
                return $this->db;
            }

            public function getIsInstalled(): bool
            {
                return false;
            }

            public function getUser(): self
            {
                return $this;
            }

            public function getIdentity(): ?User
            {
                return $this->owner;
            }

            public function getIsAdmin(): bool
            {
                return false;
            }

            public function getI18n(): self
            {
                return $this;
            }

            public function translate(string $category, string $message): string
            {
                return $message;
            }

            public function getSites(): self
            {
                return $this;
            }

            public function getCurrentSite(): Site
            {
                return $this->site;
            }

            public function __get(string $name): object
            {
                return 'sites' === $name ? $this : (object) ['isConsoleRequest' => true];
            }

            public function getIsMultiSite(): bool
            {
                return true;
            }

            public function getTimeZone(): string
            {
                return 'UTC';
            }
        };
    }

    protected function tearDown(): void
    {
        $this->db->close();
        \Craft::$app = $this->previousCraft;
        \Yii::$app = $this->previousYii;
    }

    public function testUserWithFormAndSiteAccessCanSaveTheSchedule(): void
    {
        $profile = new ExportProfileModel(['id' => 7, 'formId' => 42]);
        $record = $this->schedule($profile);
        $record->expects(self::once())->method('save')->with(false)->willReturn(true);
        $record->fileName = '{{ form.handle }}-{{ date.toDateString }}';

        $service = new ExportNotificationsService();
        self::assertTrue($service->save($record));
        self::assertMatchesRegularExpression('/^qaForm-\d{4}-\d{2}-\d{2}$/', FormTemplateTwig::render($record->fileName, $service->getTemplateContext($profile, $this->form)));
    }

    #[TestWith(['accessCp'])]
    #[TestWith(['accessPlugin-freeform'])]
    #[TestWith([Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE])]
    #[TestWith([Freeform::PERMISSION_SUBMISSIONS_READ.':42'])]
    #[TestWith(['editSite:qa-site'])]
    public function testMissingPermissionPreventsSavingASchedule(string $permission): void
    {
        $this->permissions = array_diff($this->permissions, [$permission]);
        $record = $this->schedule(new ExportProfileModel(['id' => 7, 'formId' => 42]));
        $record->expects(self::never())->method('save');

        self::assertFalse((new ExportNotificationsService())->save($record));
        self::assertTrue($record->hasErrors('profileId'));
    }

    #[TestWith(['fileName'])]
    #[TestWith(['subject'])]
    #[TestWith(['message'])]
    public function testUnsupportedTwigPreventsSavingARestrictedSchedule(string $field): void
    {
        $record = $this->schedule(new ExportProfileModel(['id' => 7, 'formId' => 42]));
        $record->expects(self::never())->method('save');
        $record->{$field} = '{{ date.format("Y") }}';

        self::assertFalse((new ExportNotificationsService())->save($record));
        self::assertTrue($record->hasErrors($field));
    }

    public function testAdvancedSchedulesPreserveLegacyTwigAndAllowBasicEdits(): void
    {
        $profile = new ExportProfileModel(['id' => 7, 'formId' => 42, 'name' => 'Workshop report']);
        $record = $this->schedule($profile);
        $record->setOldAttributes(['id' => 1, 'allowAdvancedTwig' => true, 'fileName' => '{{ date.format("Y") }}']);
        $record->allowAdvancedTwig = true;
        $record->fileName = '{{ date.format("Y") }}';
        $record->message = '<p>{{ profile.name }}</p>';
        $record->expects(self::once())->method('save')->with(false)->willReturn(true);

        $service = new ExportNotificationsService();
        self::assertTrue($service->save($record));
        self::assertSame('{{ date.format("Y") }}', $record->fileName);
        self::assertTrue(BasicTwig::isBasic($record->message));
        $render = $service->getTemplateRenderer($record, $profile, $this->form);
        self::assertMatchesRegularExpression('/^\d{4}$/', $render($record->fileName));
        self::assertSame('<p>Workshop report</p>', $render($record->message, true));
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testChangingSavedAdvancedTwigRequiresEditorPermission(bool $allowed): void
    {
        $this->settings->allowDelegatedAdvancedTwigEditing = $allowed;
        $record = $this->schedule(new ExportProfileModel(['id' => 7, 'formId' => 42]));
        $record->setOldAttributes(['id' => 1, 'allowAdvancedTwig' => true, 'subject' => '{{ date.format("Y") }}']);
        $record->allowAdvancedTwig = true;
        $record->subject = '{{ date.format("Y-m") }}';
        $record->expects($allowed ? self::once() : self::never())->method('save')->willReturn(true);

        self::assertSame($allowed, (new ExportNotificationsService())->save($record));
        self::assertSame($allowed ? '{{ date.format("Y-m") }}' : '{{ date.format("Y") }}', $record->subject);
    }

    private function schedule(ExportProfileModel $profile): ExportNotificationRecord
    {
        $record = $this->createPartialMock(ExportNotificationRecord::class, ['getProfile', 'validate', 'save']);
        $record->method('getProfile')->willReturn($profile);
        $record->method('validate')->willReturn(true);

        return $record;
    }
}
