<?php

namespace Solspace\Freeform\Tests\Models\Eloquent;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Models\Eloquent\AbTestRepository;
use Solspace\Freeform\Models\Eloquent\EloquentFlags;
use Solspace\Freeform\Models\Eloquent\ExportNotificationRepository;
use Solspace\Freeform\Models\Eloquent\ExportProfileRepository;
use Solspace\Freeform\Models\Eloquent\ExportSettingRepository;
use Solspace\Freeform\Models\Eloquent\FavoriteFieldRepository;
use Solspace\Freeform\Models\Eloquent\FieldTypeGroupRepository;
use Solspace\Freeform\Models\Eloquent\FormFieldRepository;
use Solspace\Freeform\Models\Eloquent\FormGroupRepository;
use Solspace\Freeform\Models\Eloquent\FormIntegrationRepository;
use Solspace\Freeform\Models\Eloquent\FormLayoutRepository;
use Solspace\Freeform\Models\Eloquent\FormNotificationRepository;
use Solspace\Freeform\Models\Eloquent\FormPageRepository;
use Solspace\Freeform\Models\Eloquent\FormRepository;
use Solspace\Freeform\Models\Eloquent\FormSiteRepository;
use Solspace\Freeform\Models\Eloquent\FormTranslationRepository;
use Solspace\Freeform\Models\Eloquent\IntegrationFieldRepository;
use Solspace\Freeform\Models\Eloquent\IntegrationRepository;
use Solspace\Freeform\Models\Eloquent\IntegrationsQueueRepository;
use Solspace\Freeform\Models\Eloquent\LimitedUsersRepository;
use Solspace\Freeform\Models\Eloquent\NotificationLogRepository;
use Solspace\Freeform\Models\Eloquent\NotificationTemplateRepository;
use Solspace\Freeform\Models\Eloquent\NotificationWrapperRepository;
use Solspace\Freeform\Models\Eloquent\PaymentRepository;
use Solspace\Freeform\Models\Eloquent\PdfTemplateRepository;
use Solspace\Freeform\Models\Eloquent\RuleRepository;
use Solspace\Freeform\Models\Eloquent\SavedFormRepository;
use Solspace\Freeform\Models\Eloquent\SpamReasonRepository;
use Solspace\Freeform\Models\Eloquent\StatusRepository;
use Solspace\Freeform\Models\Eloquent\SubmissionNoteRepository;
use Solspace\Freeform\Models\Eloquent\UnfinalizedFileRepository;

#[CoversClass(EloquentFlags::class)]
class EloquentFlagsTest extends TestCase
{
    private const FLAGS = [
        EloquentFlags::ENV_ALL,
        FormRepository::ENV_FLAG,
        NotificationTemplateRepository::ENV_FLAG,
        IntegrationRepository::ENV_FLAG,
        FormFieldRepository::ENV_FLAG,
        FormNotificationRepository::ENV_FLAG,
        FormIntegrationRepository::ENV_FLAG,
        FormPageRepository::ENV_FLAG,
        StatusRepository::ENV_FLAG,
        FormGroupRepository::ENV_FLAG,
        NotificationWrapperRepository::ENV_FLAG,
        FavoriteFieldRepository::ENV_FLAG,
        PdfTemplateRepository::ENV_FLAG,
        LimitedUsersRepository::ENV_FLAG,
        SubmissionNoteRepository::ENV_FLAG,
        SavedFormRepository::ENV_FLAG,
        ExportProfileRepository::ENV_FLAG,
        ExportNotificationRepository::ENV_FLAG,
        ExportSettingRepository::ENV_FLAG,
        FormLayoutRepository::ENV_FLAG,
        FormSiteRepository::ENV_FLAG,
        FormTranslationRepository::ENV_FLAG,
        IntegrationFieldRepository::ENV_FLAG,
        PaymentRepository::ENV_FLAG,
        SpamReasonRepository::ENV_FLAG,
        UnfinalizedFileRepository::ENV_FLAG,
        IntegrationsQueueRepository::ENV_FLAG,
        NotificationLogRepository::ENV_FLAG,
        FieldTypeGroupRepository::ENV_FLAG,
        RuleRepository::ENV_FLAG,
        AbTestRepository::ENV_FLAG,
    ];

    /** @var array<string, false|string> */
    private array $previous = [];

    protected function setUp(): void
    {
        foreach (self::FLAGS as $flag) {
            $this->previous[$flag] = getenv($flag);
            $this->unsetFlag($flag);
        }
    }

    protected function tearDown(): void
    {
        foreach (self::FLAGS as $flag) {
            if (false === $this->previous[$flag]) {
                $this->unsetFlag($flag);
            } else {
                putenv($flag.'='.$this->previous[$flag]);
            }
        }
    }

    public function testEverythingIsOffByDefault(): void
    {
        foreach ($this->repositories() as $repository) {
            self::assertFalse($repository::isFlagEnabled(), $repository);
            self::assertFalse($repository::isAvailable(), $repository);
        }
    }

    public function testUmbrellaFlagEnablesEveryRepository(): void
    {
        putenv(EloquentFlags::ENV_ALL.'=1');

        foreach ($this->repositories() as $repository) {
            self::assertTrue($repository::isFlagEnabled(), $repository);
        }
    }

    public function testSiblingFlagAloneOnlyEnablesItsOwnRepository(): void
    {
        putenv(IntegrationRepository::ENV_FLAG.'=true');

        self::assertTrue(IntegrationRepository::isFlagEnabled());
        self::assertFalse(NotificationTemplateRepository::isFlagEnabled());
        self::assertFalse(FormFieldRepository::isFlagEnabled());
        self::assertFalse(FormRepository::isFlagEnabled());
    }

    public function testExplicitSiblingFalseOverridesUmbrella(): void
    {
        putenv(EloquentFlags::ENV_ALL.'=1');
        putenv(FormFieldRepository::ENV_FLAG.'=0');

        self::assertFalse(FormFieldRepository::isFlagEnabled());
        self::assertTrue(FormRepository::isFlagEnabled());
        self::assertTrue(IntegrationRepository::isFlagEnabled());
    }

    public function testSlice3SiblingFlagsAreIndependentAndOverrideTheUmbrella(): void
    {
        putenv(StatusRepository::ENV_FLAG.'=1');

        self::assertTrue(StatusRepository::isFlagEnabled());
        self::assertFalse(FormGroupRepository::isFlagEnabled());
        self::assertFalse(NotificationWrapperRepository::isFlagEnabled());
        self::assertFalse(FavoriteFieldRepository::isFlagEnabled());

        putenv(EloquentFlags::ENV_ALL.'=1');
        putenv(FavoriteFieldRepository::ENV_FLAG.'=false');

        self::assertTrue(FormGroupRepository::isFlagEnabled());
        self::assertTrue(NotificationWrapperRepository::isFlagEnabled());
        self::assertFalse(FavoriteFieldRepository::isFlagEnabled());
    }

    public function testSlice3EnvFlagNames(): void
    {
        self::assertSame('FREEFORM_ELOQUENT_STATUSES', StatusRepository::ENV_FLAG);
        self::assertSame('FREEFORM_ELOQUENT_FORM_GROUPS', FormGroupRepository::ENV_FLAG);
        self::assertSame('FREEFORM_ELOQUENT_WRAPPERS', NotificationWrapperRepository::ENV_FLAG);
        self::assertSame('FREEFORM_ELOQUENT_FAVORITES', FavoriteFieldRepository::ENV_FLAG);
    }

    public function testSlice4SiblingFlagsAreIndependentAndOverrideTheUmbrella(): void
    {
        putenv(PdfTemplateRepository::ENV_FLAG.'=1');

        self::assertTrue(PdfTemplateRepository::isFlagEnabled());
        self::assertFalse(LimitedUsersRepository::isFlagEnabled());
        self::assertFalse(ExportProfileRepository::isFlagEnabled());

        putenv(EloquentFlags::ENV_ALL.'=1');
        putenv(ExportNotificationRepository::ENV_FLAG.'=false');

        self::assertTrue(SavedFormRepository::isFlagEnabled());
        self::assertTrue(SubmissionNoteRepository::isFlagEnabled());
        self::assertFalse(ExportNotificationRepository::isFlagEnabled());
    }

    public function testSlice4EnvFlagNames(): void
    {
        self::assertSame('FREEFORM_ELOQUENT_PDF_TEMPLATES', PdfTemplateRepository::ENV_FLAG);
        self::assertSame('FREEFORM_ELOQUENT_LIMITED_USERS', LimitedUsersRepository::ENV_FLAG);
        self::assertSame('FREEFORM_ELOQUENT_NOTES', SubmissionNoteRepository::ENV_FLAG);
        self::assertSame('FREEFORM_ELOQUENT_SAVED_FORMS', SavedFormRepository::ENV_FLAG);
        self::assertSame('FREEFORM_ELOQUENT_EXPORT_PROFILES', ExportProfileRepository::ENV_FLAG);
        self::assertSame('FREEFORM_ELOQUENT_EXPORT_NOTIFICATIONS', ExportNotificationRepository::ENV_FLAG);
    }

    public function testPhase7FormNotificationFlagName(): void
    {
        self::assertSame('FREEFORM_ELOQUENT_FORM_NOTIFICATIONS', FormNotificationRepository::ENV_FLAG);
    }

    public function testPhase7FormIntegrationAndPageFlagNames(): void
    {
        self::assertSame('FREEFORM_ELOQUENT_FORM_INTEGRATIONS', FormIntegrationRepository::ENV_FLAG);
        self::assertSame('FREEFORM_ELOQUENT_FORM_PAGES', FormPageRepository::ENV_FLAG);
    }

    public function testPhase7RulesAndAbTestFlagNames(): void
    {
        self::assertSame('FREEFORM_ELOQUENT_RULES', RuleRepository::ENV_FLAG);
        self::assertSame('FREEFORM_ELOQUENT_AB_TESTS', AbTestRepository::ENV_FLAG);
    }

    #[DataProvider('booleans')]
    public function testParsesBooleans(string $value, bool $expected): void
    {
        putenv(EloquentFlags::ENV_ALL.'='.$value);

        self::assertSame($expected, EloquentFlags::isFlagEnabled(NotificationTemplateRepository::ENV_FLAG));
    }

    public static function booleans(): iterable
    {
        yield ['1', true];

        yield ['true', true];

        yield ['on', true];

        yield ['0', false];

        yield ['false', false];

        yield ['off', false];

        yield ['nonsense', false];
    }

    /**
     * @return class-string[]
     */
    private function repositories(): array
    {
        return [
            FormRepository::class,
            NotificationTemplateRepository::class,
            IntegrationRepository::class,
            FormFieldRepository::class,
            FormNotificationRepository::class,
            FormIntegrationRepository::class,
            FormPageRepository::class,
            StatusRepository::class,
            FormGroupRepository::class,
            NotificationWrapperRepository::class,
            FavoriteFieldRepository::class,
            PdfTemplateRepository::class,
            LimitedUsersRepository::class,
            SubmissionNoteRepository::class,
            SavedFormRepository::class,
            ExportProfileRepository::class,
            ExportNotificationRepository::class,
            ExportSettingRepository::class,
            FormLayoutRepository::class,
            FormSiteRepository::class,
            FormTranslationRepository::class,
            IntegrationFieldRepository::class,
            PaymentRepository::class,
            SpamReasonRepository::class,
            UnfinalizedFileRepository::class,
            IntegrationsQueueRepository::class,
            NotificationLogRepository::class,
            FieldTypeGroupRepository::class,
            RuleRepository::class,
            AbTestRepository::class,
        ];
    }

    private function unsetFlag(string $flag): void
    {
        putenv($flag);
        unset($_ENV[$flag], $_SERVER[$flag]);
    }
}
