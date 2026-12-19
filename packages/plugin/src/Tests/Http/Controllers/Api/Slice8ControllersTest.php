<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Api;

use Carbon\Carbon;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\Months\Months;
use Solspace\Freeform\Http\Controllers\Api\AbTests\AbTestsController;
use Solspace\Freeform\Http\Controllers\Api\Ai\AiController;
use Solspace\Freeform\Http\Controllers\Api\Elements\EntryElementsController;
use Solspace\Freeform\Http\Controllers\Api\Elements\GroupElementsController;
use Solspace\Freeform\Http\Controllers\Api\Elements\UserElementsController;
use Solspace\Freeform\Http\Controllers\Api\FormCardsController;
use Solspace\Freeform\Http\Controllers\Api\FormDashboardWidgetsViewsController;
use Solspace\Freeform\Http\Controllers\Api\Forms\FormPreviewController;
use Solspace\Freeform\Http\Controllers\Api\Integrations\CrmIntegrationsController;
use Solspace\Freeform\Http\Controllers\Api\OptionsGenerateController;
use Solspace\Freeform\Http\Controllers\Api\Setup\SetupGuideController;
use Solspace\Freeform\Http\Controllers\Api\SubmissionsChartController;
use Solspace\Freeform\Http\Controllers\Api\Templates\DemoTemplateController;
use Solspace\Freeform\Http\Controllers\Api\Templates\NotificationTemplateToolsController;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

#[CoversClass(AiController::class)]
#[CoversClass(EntryElementsController::class)]
#[CoversClass(GroupElementsController::class)]
#[CoversClass(UserElementsController::class)]
#[CoversClass(CrmIntegrationsController::class)]
#[CoversClass(OptionsGenerateController::class)]
#[CoversClass(DemoTemplateController::class)]
#[CoversClass(NotificationTemplateToolsController::class)]
#[CoversClass(FormPreviewController::class)]
#[CoversClass(FormCardsController::class)]
#[CoversClass(FormDashboardWidgetsViewsController::class)]
#[CoversClass(AbTestsController::class)]
#[CoversClass(SubmissionsChartController::class)]
#[CoversClass(SetupGuideController::class)]
class Slice8ControllersTest extends TestCase
{
    // --- AI checkout -------------------------------------------------------------------------

    public function testCheckoutUrlAndHeaders(): void
    {
        $this->assertSame('https://ai.example/api/freeform/create-checkout-session', AiController::checkoutUrl('https://ai.example/api/'));

        $this->assertSame(
            ['Accept' => 'application/json', 'Content-Type' => 'application/json'],
            AiController::checkoutHeaders(null),
        );
        $this->assertSame(
            ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'Authorization' => 'Bearer key-1'],
            AiController::checkoutHeaders(' key-1 '),
        );
    }

    public function testCheckoutPayloadDropsEmptyOptionalValues(): void
    {
        $this->assertSame(
            ['license_key' => 'L', 'success_url' => 'https://ok', 'cancel_url' => 'https://no'],
            AiController::checkoutPayload('L', 'https://ok', 'https://no', ['plan' => '', 'currency' => null]),
        );

        $this->assertSame(
            ['license_key' => 'L', 'success_url' => 'https://ok', 'cancel_url' => 'https://no', 'plan' => 'pro', 'bundle_key' => 'b', 'currency' => 'eur'],
            AiController::checkoutPayload('L', 'https://ok', 'https://no', ['plan' => 'pro', 'bundle_key' => 'b', 'currency' => 'eur', 'other' => 1]),
        );
    }

    public function testFirstNonEmpty(): void
    {
        $this->assertSame('b', AiController::firstNonEmpty(null, '', 'b', 'c'));
        $this->assertNull(AiController::firstNonEmpty(null, '', ['x'], 5));
    }

    // --- Elements ----------------------------------------------------------------------------

    public function testParseEntryTypeId(): void
    {
        $this->assertSame(12, EntryElementsController::parseEntryTypeId('3:12'));
        $this->assertNull(EntryElementsController::parseEntryTypeId('3'));
        $this->assertNull(EntryElementsController::parseEntryTypeId('3:'));
        $this->assertNull(EntryElementsController::parseEntryTypeId('3:abc'));
        $this->assertNull(EntryElementsController::parseEntryTypeId('3:0'));
        $this->assertNull(EntryElementsController::parseEntryTypeId(null));
        $this->assertNull(EntryElementsController::parseEntryTypeId(['3:12']));
    }

    public function testEntryAttributesPayloadIsOptional(): void
    {
        $payload = EntryElementsController::attributesPayload();

        $this->assertSame(
            ['title', 'siteId', 'slug', 'authorId', 'postDate', 'expiryDate', 'enabled', 'dateCreated', 'dateUpdated'],
            array_column($payload, 'id'),
        );
        $this->assertSame([false], array_values(array_unique(array_column($payload, 'required'))));
    }

    public function testEntryBaseOptionsAddOrderByColumns(): void
    {
        $this->assertCount(4, EntryElementsController::baseOptions());
        $this->assertCount(7, EntryElementsController::baseOptions(true));
    }

    public function testUserAttributeMappingRequiresUsernameAndEmail(): void
    {
        $required = array_column(
            array_filter(UserElementsController::attributeMappingPayload(), static fn (array $a) => $a['required']),
            'id',
        );

        $this->assertSame(['username', 'email'], array_values($required));
        $this->assertCount(6, UserElementsController::baseOptions());
    }

    public function testGroupElementsAddCustomFields(): void
    {
        $collection = GroupElementsController::addCustomFields(
            GroupElementsController::baseOptions(),
            [(object) ['handle' => 'summary', 'name' => 'Summary']],
        );

        $this->assertSame(['id', 'title', 'summary'], array_map(static fn ($option) => $option->getValue(), $collection->getOptions()));
    }

    // --- CRM / email marketing ---------------------------------------------------------------

    public function testParseIntegrationId(): void
    {
        $this->assertSame(4, CrmIntegrationsController::parseId('4'));
        $this->assertSame(4, CrmIntegrationsController::parseId(4));
        $this->assertNull(CrmIntegrationsController::parseId('0'));
        $this->assertNull(CrmIntegrationsController::parseId('-3'));
        $this->assertNull(CrmIntegrationsController::parseId('x'));
        $this->assertNull(CrmIntegrationsController::parseId(null));
        $this->assertNull(CrmIntegrationsController::parseId(['4']));
    }

    #[DataProvider('refreshFlags')]
    public function testParseRefresh(mixed $value, bool $expected): void
    {
        $this->assertSame($expected, CrmIntegrationsController::parseRefresh($value));
    }

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function refreshFlags(): iterable
    {
        yield 'missing' => [null, false];

        yield 'one' => ['1', true];

        yield 'true' => ['true', true];

        yield 'zero' => ['0', false];

        yield 'false' => ['false', false];

        yield 'empty' => ['', false];
    }

    public function testIntegrationFieldsPayload(): void
    {
        $field = new class {
            public function getHandle(): string
            {
                return 'email';
            }

            public function getLabel(): string
            {
                return 'Email';
            }

            public function isRequired(): bool
            {
                return true;
            }

            public function getType(): string
            {
                return 'string';
            }

            public function getOptions(): array
            {
                return [];
            }
        };

        $this->assertSame(
            [['id' => 'email', 'label' => 'Email', 'required' => true, 'type' => 'string', 'options' => []]],
            CrmIntegrationsController::fieldsPayload([$field]),
        );
        $this->assertSame([], CrmIntegrationsController::fieldsPayload([]));
    }

    // --- Options generate --------------------------------------------------------------------

    public function testOptionProviderClassMustImplementTheInterface(): void
    {
        $this->assertTrue(OptionsGenerateController::isOptionProviderClass(
            Months::class,
        ));
        $this->assertFalse(OptionsGenerateController::isOptionProviderClass(\stdClass::class));
        $this->assertFalse(OptionsGenerateController::isOptionProviderClass('Not\A\Class'));
        $this->assertFalse(OptionsGenerateController::isOptionProviderClass(null));
        $this->assertFalse(OptionsGenerateController::isOptionProviderClass(['x']));
    }

    // --- Templates ---------------------------------------------------------------------------

    public function testDemoTemplateName(): void
    {
        $this->assertSame('My Template', DemoTemplateController::normalizeName('  My Template '));
        $this->assertSame('', DemoTemplateController::normalizeName(null));
        $this->assertSame('', DemoTemplateController::normalizeName(['x']));

        $this->assertTrue(DemoTemplateController::isValidName('My Template_1-b'));
        $this->assertFalse(DemoTemplateController::isValidName(''));
        $this->assertFalse(DemoTemplateController::isValidName('-leading'));
        $this->assertFalse(DemoTemplateController::isValidName('../escape'));
        $this->assertFalse(DemoTemplateController::isValidName("trailing newline\n"));
        $this->assertFalse(DemoTemplateController::isValidName(str_repeat('a', 81)));
        $this->assertTrue(DemoTemplateController::isValidName(str_repeat('a', 80)));
    }

    public function testDemoTemplateSlug(): void
    {
        $this->assertSame('my-template-1', DemoTemplateController::slugify('My  Template_1'));
        $this->assertSame('a-b', DemoTemplateController::slugify('a - b'));
    }

    public function testTemplateToolsParsers(): void
    {
        $this->assertSame(3, NotificationTemplateToolsController::parseFormId(['formId' => '3']));
        $this->assertSame('a@b.test', NotificationTemplateToolsController::parseTargetEmail(' a@b.test '));
        $this->assertNull(NotificationTemplateToolsController::parseTargetEmail('  '));
        $this->assertNull(NotificationTemplateToolsController::parseTargetEmail(null));
        $this->assertNull(NotificationTemplateToolsController::parseTargetEmail(['a@b.test']));

        $this->assertSame(9, NotificationTemplateToolsController::parseTemplateId('9'));
        $this->assertNull(NotificationTemplateToolsController::parseTemplateId('abc'));
        $this->assertNull(NotificationTemplateToolsController::parseTemplateId('0'));
        $this->assertNull(NotificationTemplateToolsController::parseTemplateId(null));

        $this->assertSame('de', NotificationTemplateToolsController::parseSiteHandle(['site' => 'de']));
        $this->assertNull(NotificationTemplateToolsController::parseSiteHandle(['site' => '']));
        $this->assertNull(NotificationTemplateToolsController::parseSiteHandle([]));
    }

    #[DataProvider('invalidFormIds')]
    public function testTemplateToolsRejectInvalidFormIds(array $body): void
    {
        $this->requireHttpKernel();

        $this->expectException(BadRequestHttpException::class);
        NotificationTemplateToolsController::parseFormId($body);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidFormIds(): iterable
    {
        yield 'missing' => [[]];

        yield 'zero' => [['formId' => 0]];

        yield 'text' => [['formId' => 'abc']];
    }

    public function testAttachmentSummary(): void
    {
        $summary = NotificationTemplateToolsController::attachmentSummary('a.pdf', 'application/pdf', 2048);

        $this->assertSame('a.pdf', $summary['filename']);
        $this->assertSame('application/pdf', $summary['mediaType']);
        $this->assertIsString($summary['size']);
        $this->assertNotSame('', $summary['size']);
    }

    // --- Form preview / cards ----------------------------------------------------------------

    public function testPreviewParamsMirrorYiiBodyParamCoercions(): void
    {
        $this->assertSame(
            ['values' => [], 'page' => 0, 'advance' => false, 'templateOverride' => null],
            FormPreviewController::parseParams([]),
        );

        $this->assertSame(
            ['values' => ['a' => 'b'], 'page' => 2, 'advance' => true, 'templateOverride' => 'sample'],
            FormPreviewController::parseParams(['values' => ['a' => 'b'], 'page' => '2', 'advance' => true, 'templateOverride' => 'sample']),
        );

        // Only the JSON boolean `true` advances (form-encoded "true" does not, as in Yii).
        $this->assertFalse(FormPreviewController::parseParams(['advance' => 'true'])['advance']);
        $this->assertSame(0, FormPreviewController::parseParams(['page' => ['1']])['page']);
    }

    public function testCardActivityWindowStartsAtTheBeginningOfTheFirstDay(): void
    {
        [$start, $end] = FormCardsController::activityWindow(7, Carbon::parse('2026-11-30 15:30:00', 'UTC'));

        $this->assertSame('2026-11-24 00:00:00', $start->toDateTimeString());
        $this->assertSame('2026-11-30 15:30:00', $end->toDateTimeString());
    }

    public function testCardActivityPayload(): void
    {
        $payload = FormCardsController::activityPayload(
            [
                ['id' => '12', 'dateCreated' => '2026-11-30 10:00:00', 'title' => 'Jane', 'statusName' => 'Pending', 'statusColor' => 'blue', 'statusHandle' => 'pending'],
                ['id' => '13', 'dateCreated' => '2026-11-29 09:00:00', 'title' => 'John', 'statusName' => 'Weird', 'statusColor' => 'not-a-colour'],
            ],
            static fn (int $id): string => '/admin/freeform/submissions/'.$id,
            ['gray', 'blue'],
        );

        $this->assertSame(12, $payload['submissions'][0]['id']);
        $this->assertSame('Jane', $payload['submissions'][0]['title']);
        $this->assertSame('2026-11-30T10:00:00+00:00', $payload['submissions'][0]['createdAt']);
        $this->assertSame('/admin/freeform/submissions/12', $payload['submissions'][0]['url']);
        $this->assertSame(['name' => 'Pending', 'color' => 'blue', 'fill' => 'pending'], $payload['submissions'][0]['status']);
        $this->assertSame('gray', $payload['submissions'][1]['status']['color']);
        $this->assertSame(['submissions' => []], FormCardsController::activityPayload([], static fn (): string => '', []));
    }

    // --- Dashboard widget iframes ------------------------------------------------------------

    public function testNewWidgetItem(): void
    {
        $this->assertSame(
            ['uid' => 'u', 'type' => 'linear', 'settings' => ['formIds' => '*'], 'size' => '2x2', 'groupUid' => null, 'beforeId' => null],
            FormDashboardWidgetsViewsController::newItem('u', 'linear'),
        );
    }

    public function testSettingsTemplatePerWidgetType(): void
    {
        $this->requireHttpKernel();

        $this->assertSame('linear-charts', FormDashboardWidgetsViewsController::settingsTemplate('linear'));
        $this->assertSame('radial-charts', FormDashboardWidgetsViewsController::settingsTemplate('radial'));
        $this->assertSame('quick-form', FormDashboardWidgetsViewsController::settingsTemplate('quick-form'));
        $this->assertSame('activity-health', FormDashboardWidgetsViewsController::settingsTemplate('activity-health'));
        $this->assertSame('integration-status', FormDashboardWidgetsViewsController::settingsTemplate('integration-status'));

        $this->expectException(BadRequestHttpException::class);
        FormDashboardWidgetsViewsController::settingsTemplate('nope');
    }

    public function testUnknownWidgetTypeHasNoTemplate(): void
    {
        $this->requireHttpKernel();

        $this->expectException(BadRequestHttpException::class);
        FormDashboardWidgetsViewsController::settingsTemplate(null);
    }

    public function testPostedWidgetItemState(): void
    {
        $this->requireHttpKernel();

        $this->assertSame(
            ['settings' => ['days' => '7'], 'revision' => 'rev', 'groupUid' => 'g-1'],
            FormDashboardWidgetsViewsController::postedItemState(['settings' => ['days' => '7'], 'groupUid' => 'g-1'], 'rev'),
        );
        $this->assertSame(
            ['settings' => [], 'revision' => 'rev', 'groupUid' => null],
            FormDashboardWidgetsViewsController::postedItemState(['groupUid' => ''], 'rev'),
        );

        $this->expectException(BadRequestHttpException::class);
        FormDashboardWidgetsViewsController::postedItemState(['settings' => 'nope'], 'rev');
    }

    public function testWidgetStringParam(): void
    {
        $this->assertSame('abc', FormDashboardWidgetsViewsController::stringParam('abc'));
        $this->assertSame('5', FormDashboardWidgetsViewsController::stringParam(5));
        $this->assertSame('', FormDashboardWidgetsViewsController::stringParam(null));
        $this->assertSame('', FormDashboardWidgetsViewsController::stringParam(['x']));
    }

    // --- A/B tests ---------------------------------------------------------------------------

    public function testParseVariants(): void
    {
        $this->assertSame([], AbTestsController::parseVariants(null));
        $this->assertSame([], AbTestsController::parseVariants('nope'));

        $this->assertSame(
            [
                ['id' => 4, 'formId' => 10, 'weight' => 3],
                ['id' => null, 'formId' => 11, 'weight' => 1],
                ['id' => null, 'formId' => 12, 'weight' => 1],
            ],
            AbTestsController::parseVariants([
                ['id' => '4', 'formId' => '10', 'weight' => '3'],
                ['formId' => 11],
                ['id' => 'x', 'formId' => 12, 'weight' => 'heavy'],
                ['id' => 5],
                ['formId' => 0],
                'junk',
            ]),
        );
    }

    public function testWinnerScores(): void
    {
        $this->assertSame(
            [3 => ['served' => 10, 'completed' => 2], 8 => ['served' => 0, 'completed' => 0]],
            AbTestsController::winnerScores([
                ['id' => 3, 'stats' => ['served' => 10, 'completed' => 2]],
                ['id' => 8, 'stats' => ['served' => 0, 'completed' => 0]],
            ]),
        );
    }

    public function testAbTestStringValue(): void
    {
        $this->assertSame('x', AbTestsController::stringValue('x'));
        $this->assertSame('3', AbTestsController::stringValue(3));
        $this->assertSame('', AbTestsController::stringValue(['x']));
        $this->assertSame('', AbTestsController::stringValue(null));
    }

    // --- Submissions chart -------------------------------------------------------------------

    public function testFormScopeForSingleForm(): void
    {
        $never = static fn (): array => throw new \LogicException('not needed');

        $this->assertSame(5, SubmissionsChartController::resolveFormScope('form:5', false, false, $never));
        $this->assertNull(SubmissionsChartController::resolveFormScope('form:0', false, false, $never));
        $this->assertNull(SubmissionsChartController::resolveFormScope('form:abc', false, false, $never));
        $this->assertNull(SubmissionsChartController::resolveFormScope(null, false, false, $never));
        $this->assertNull(SubmissionsChartController::resolveFormScope(['form:5'], false, false, $never));
        $this->assertNull(SubmissionsChartController::resolveFormScope('other', false, false, $never));
    }

    public function testFormScopeForAllSubmissionsRestrictsOnlyLimitedUsers(): void
    {
        $allowed = static fn (): array => [2, 3];

        $this->assertSame([2, 3], SubmissionsChartController::resolveFormScope('*', false, false, $allowed));
        $this->assertSame([], SubmissionsChartController::resolveFormScope('*', false, false, static fn (): array => []));
        $this->assertNull(SubmissionsChartController::resolveFormScope('*', true, false, $allowed));
        $this->assertNull(SubmissionsChartController::resolveFormScope('*', false, true, $allowed));
    }

    #[DataProvider('spamFlags')]
    public function testParseIsSpam(mixed $value, ?bool $expected): void
    {
        $this->assertSame($expected, SubmissionsChartController::parseIsSpam($value));
    }

    /**
     * @return iterable<string, array{mixed, ?bool}>
     */
    public static function spamFlags(): iterable
    {
        yield 'missing' => [null, null];

        yield 'empty' => ['', null];

        yield 'zero' => ['0', false];

        yield 'false' => [false, false];

        yield 'one' => ['1', true];

        yield 'true' => ['true', true];

        yield 'garbage' => ['maybe', null];
    }

    public function testIntervalDateFormats(): void
    {
        $this->requireHttpKernel();

        $date = new \DateTimeImmutable('2026-11-30 15:45:10');

        $this->assertSame('2026-01-01', $date->format(SubmissionsChartController::intervalDateFormat('year')));
        $this->assertSame('2026-11-01', $date->format(SubmissionsChartController::intervalDateFormat('month')));
        $this->assertSame('2026-11-30', $date->format(SubmissionsChartController::intervalDateFormat('day')));
        $this->assertSame('2026-11-30 15:00:00', $date->format(SubmissionsChartController::intervalDateFormat('hour')));

        $this->expectException(BadRequestHttpException::class);
        SubmissionsChartController::intervalDateFormat('week');
    }

    public function testChartColumnsAndTotal(): void
    {
        $this->assertSame('datetime', SubmissionsChartController::chartColumns('hour', 'Date', 'Submissions')[0]['type']);
        $this->assertSame('date', SubmissionsChartController::chartColumns('day', 'Date', 'Submissions')[0]['type']);
        $this->assertSame(
            [['type' => 'date', 'label' => 'D'], ['type' => 'number', 'label' => 'V']],
            SubmissionsChartController::chartColumns('month', 'D', 'V'),
        );

        $this->assertSame(0, SubmissionsChartController::total([]));
        $this->assertSame(7.0, SubmissionsChartController::total([['2026-11-01', 3.0], ['2026-11-02', 4.0]]));
    }

    // --- Setup guide -------------------------------------------------------------------------

    public function testSetupExceptionsMapToTheYiiStatuses(): void
    {
        $this->requireHttpKernel();

        $translate = static fn (string $message): string => '['.$message.']';

        $forbidden = SetupGuideController::mapException(new \DomainException('locked'), $translate);
        $this->assertInstanceOf(AccessDeniedHttpException::class, $forbidden);
        $this->assertSame('[locked]', $forbidden->getMessage());

        $bad = SetupGuideController::mapException(new \InvalidArgumentException('bad'), $translate);
        $this->assertInstanceOf(BadRequestHttpException::class, $bad);

        $conflict = SetupGuideController::mapException(new \RuntimeException('again'), $translate);
        $this->assertInstanceOf(ConflictHttpException::class, $conflict);

        $other = new \LogicException('boom');
        $this->assertSame($other, SetupGuideController::mapException($other, $translate));

        $http = new ConflictHttpException('already');
        $this->assertSame($http, SetupGuideController::mapException($http, $translate));
    }

    public function testSetupChoicesMustBeInTheCatalog(): void
    {
        $catalog = [
            'defaultFormattingTemplate' => [['value' => 'flexbox.html', 'label' => 'Flexbox']],
            'defaultUploadSource' => [],
            'defaultAiIntegration' => [],
        ];

        SetupGuideController::validateChoices(['defaultFormattingTemplate' => 'flexbox.html'], true, true, $catalog);
        SetupGuideController::validateChoices(['defaultFormattingTemplate' => ''], true, true, $catalog);
        SetupGuideController::validateChoices(['unrelated' => 1], false, false, $catalog);

        $this->expectException(\InvalidArgumentException::class);
        SetupGuideController::validateChoices(['defaultUploadSource' => '4'], true, true, $catalog);
    }

    public function testSetupEditionGates(): void
    {
        $this->assertThrows(
            static fn () => SetupGuideController::validateChoices(['abTests' => true], false, true, []),
            'A/B Testing requires Freeform Pro.',
        );
        $this->assertThrows(
            static fn () => SetupGuideController::validateChoices(['clientDigestFrequency' => 'weekly'], true, false, []),
            'Email alerts and digests require Freeform Lite or Pro.',
        );

        SetupGuideController::validateChoices(['abTests' => true, 'clientDigestFrequency' => 'weekly'], true, true, []);
        $this->addToAssertionCount(1);
    }

    public function testSetupFingerprintIsStableAndSensitive(): void
    {
        $a = SetupGuideController::fingerprint(['x' => 1], ['x' => 0], ['requestId' => 'r']);

        $this->assertSame($a, SetupGuideController::fingerprint(['x' => 1], ['x' => 0], ['requestId' => 'r']));
        $this->assertNotSame($a, SetupGuideController::fingerprint(['x' => 2], ['x' => 0], ['requestId' => 'r']));
        $this->assertSame(64, \strlen($a));
    }

    public function testSetupCatalogPayload(): void
    {
        $template = new class {
            public function getFileName(): string
            {
                return 'flexbox.html';
            }

            public function getName(): string
            {
                return 'Flexbox';
            }
        };

        $this->assertSame(
            [
                'defaultFormattingTemplate' => [['value' => 'flexbox.html', 'label' => 'Flexbox']],
                'defaultUploadSource' => [['value' => '7', 'label' => 'Uploads']],
                'defaultAiIntegration' => [['value' => 'uid-1', 'label' => 'OpenAI']],
            ],
            SetupGuideController::catalogPayload(
                [$template],
                [(object) ['id' => 7, 'name' => 'Uploads']],
                [['uid' => 'uid-1', 'name' => 'OpenAI']],
            ),
        );
    }

    private function assertThrows(callable $callback, string $message): void
    {
        try {
            $callback();
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame($message, $exception->getMessage());

            return;
        }

        $this->fail('Expected an InvalidArgumentException: '.$message);
    }

    private function requireHttpKernel(): void
    {
        if (!class_exists(BadRequestHttpException::class)) {
            $this->markTestSkipped('symfony/http-kernel is not installed (Craft 6 provides it).');
        }
    }
}
