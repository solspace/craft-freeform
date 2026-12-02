<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\FormCardPreferencesController;
use Solspace\Freeform\Http\Controllers\Api\FormDashboardWidgetsMutationsController;
use Solspace\Freeform\Http\Controllers\Api\FormGroupsMutationsController;
use Solspace\Freeform\Http\Controllers\Api\FormsActionsController;
use Solspace\Freeform\Http\Controllers\Api\IntegrationPropertiesController;
use Solspace\Freeform\Http\Controllers\Api\IntegrationsSaveController;
use Solspace\Freeform\Http\Controllers\Api\IntegrationStatusController;
use Solspace\Freeform\Http\Controllers\Api\LimitedUsersSaveController;
use Solspace\Freeform\Http\Controllers\Api\NotificationTemplatesSaveController;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

#[CoversClass(FormGroupsMutationsController::class)]
#[CoversClass(FormCardPreferencesController::class)]
#[CoversClass(FormDashboardWidgetsMutationsController::class)]
#[CoversClass(LimitedUsersSaveController::class)]
#[CoversClass(FormsActionsController::class)]
#[CoversClass(IntegrationsSaveController::class)]
#[CoversClass(IntegrationStatusController::class)]
#[CoversClass(IntegrationPropertiesController::class)]
#[CoversClass(NotificationTemplatesSaveController::class)]
class Slice6ControllersTest extends TestCase
{
    // --- Form groups -------------------------------------------------------------------------

    public function testParseGroupsEmptyClearsEverything(): void
    {
        $this->assertSame([], FormGroupsMutationsController::parseGroups(null));
        $this->assertSame([], FormGroupsMutationsController::parseGroups([]));
        $this->assertSame([], FormGroupsMutationsController::parseGroups(''));
    }

    public function testParseGroupsNormalisesGroups(): void
    {
        $this->assertSame(
            [
                ['uid' => 'abc', 'label' => 'One', 'formIds' => [3, 1]],
                ['uid' => null, 'label' => '', 'formIds' => []],
            ],
            FormGroupsMutationsController::parseGroups([
                5 => ['uid' => 'abc', 'label' => 'One', 'formIds' => ['3', 1]],
                9 => ['formIds' => []],
            ]),
        );
    }

    #[DataProvider('invalidGroups')]
    public function testParseGroupsRejectsMalformedPayload(mixed $groups): void
    {
        $this->requireHttpKernel();

        $this->expectException(BadRequestHttpException::class);
        FormGroupsMutationsController::parseGroups($groups);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidGroups(): iterable
    {
        yield 'not an array' => ['nope'];

        yield 'group not an array' => [['x']];

        yield 'empty uid' => [[['uid' => '', 'formIds' => []]]];

        yield 'non-string uid' => [[['uid' => 5, 'formIds' => []]]];

        yield 'formIds not an array' => [[['uid' => 'a', 'formIds' => 'x']]];

        yield 'bad form id' => [[['uid' => 'a', 'formIds' => [0]]]];

        yield 'non numeric form id' => [[['uid' => 'a', 'formIds' => ['x']]]];
    }

    public function testParseMove(): void
    {
        $this->requireHttpKernel();

        $this->assertSame(
            ['formId' => 4, 'beforeId' => null, 'groupUid' => null, 'siteId' => 1, 'widgets' => null],
            FormGroupsMutationsController::parseMove(['formId' => '4', 'siteId' => 1]),
        );

        $this->assertSame(
            ['formId' => 4, 'beforeId' => 7, 'groupUid' => 'g-1', 'siteId' => 2, 'widgets' => [['uid' => 'w']]],
            FormGroupsMutationsController::parseMove(['formId' => 4, 'beforeId' => '7', 'groupUid' => 'g-1', 'siteId' => 2, 'widgets' => [['uid' => 'w']]]),
        );
    }

    #[DataProvider('invalidMoves')]
    public function testParseMoveRejectsInvalid(array $body): void
    {
        $this->requireHttpKernel();

        $this->expectException(BadRequestHttpException::class);
        FormGroupsMutationsController::parseMove($body);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidMoves(): iterable
    {
        yield 'no form' => [['siteId' => 1]];

        yield 'no site' => [['formId' => 1]];

        yield 'bad before' => [['formId' => 1, 'siteId' => 1, 'beforeId' => 'x']];

        yield 'zero before' => [['formId' => 1, 'siteId' => 1, 'beforeId' => 0]];

        yield 'empty group' => [['formId' => 1, 'siteId' => 1, 'groupUid' => '']];

        yield 'array group' => [['formId' => 1, 'siteId' => 1, 'groupUid' => ['a']]];
    }

    public function testParseWidgetsLimits(): void
    {
        $this->requireHttpKernel();

        $this->assertNull(FormGroupsMutationsController::parseWidgets(null));
        $this->assertSame([], FormGroupsMutationsController::parseWidgets([]));

        $this->expectException(BadRequestHttpException::class);
        FormGroupsMutationsController::parseWidgets(array_fill(0, 31, ['uid' => 'x']));
    }

    // --- Form cards --------------------------------------------------------------------------

    public function testCardSizePayload(): void
    {
        $this->requireHttpKernel();

        $this->assertSame(
            ['formId' => 3, 'siteId' => 1, 'size' => '2x2'],
            FormCardPreferencesController::parseSizePayload(['formId' => '3', 'siteId' => '1', 'size' => '2x2']),
        );
    }

    #[DataProvider('invalidSizes')]
    public function testCardSizePayloadRejectsInvalid(array $body): void
    {
        $this->requireHttpKernel();

        $this->expectException(BadRequestHttpException::class);
        FormCardPreferencesController::parseSizePayload($body);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidSizes(): iterable
    {
        yield 'bad size' => [['formId' => 1, 'siteId' => 1, 'size' => '9x9']];

        yield 'missing size' => [['formId' => 1, 'siteId' => 1]];

        yield 'array size' => [['formId' => 1, 'siteId' => 1, 'size' => ['1x1']]];

        yield 'missing form' => [['siteId' => 1, 'size' => '1x1']];

        yield 'missing site' => [['formId' => 1, 'size' => '1x1']];
    }

    public function testContentPreferenceKeepsFieldIdOnlyForField(): void
    {
        $never = static fn (): array => throw new \LogicException('fields must not be loaded');

        $this->assertSame(
            ['content' => 'overview', 'fieldId' => null],
            FormCardPreferencesController::resolveContentPreference('overview', '12', $never),
        );

        $this->assertSame(
            ['content' => 'field', 'fieldId' => 12],
            FormCardPreferencesController::resolveContentPreference('field', '12', static fn (): array => [11, 12]),
        );
    }

    public function testContentPreferenceRejectsUnavailableField(): void
    {
        $this->requireHttpKernel();

        $this->expectException(BadRequestHttpException::class);
        FormCardPreferencesController::resolveContentPreference('field', 99, static fn (): array => [1, 2]);
    }

    public function testContentPreferenceRejectsMissingField(): void
    {
        $this->requireHttpKernel();

        $this->expectException(BadRequestHttpException::class);
        FormCardPreferencesController::resolveContentPreference('field', null, static fn (): array => [1]);
    }

    public function testContentNeedsSubmissions(): void
    {
        $this->assertTrue(FormCardPreferencesController::contentNeedsSubmissions('activity'));
        $this->assertTrue(FormCardPreferencesController::contentNeedsSubmissions('statistics'));
        $this->assertTrue(FormCardPreferencesController::contentNeedsSubmissions('field'));
        $this->assertFalse(FormCardPreferencesController::contentNeedsSubmissions('overview'));
        $this->assertFalse(FormCardPreferencesController::contentNeedsSubmissions('monitor'));
    }

    // --- Dashboard widgets -------------------------------------------------------------------

    public function testWidgetPlacementsAreReindexed(): void
    {
        $this->requireHttpKernel();

        $this->assertSame(
            [['uid' => 'a'], ['uid' => 'b']],
            FormDashboardWidgetsMutationsController::parsePlacements([3 => ['uid' => 'a'], 7 => ['uid' => 'b']]),
        );
    }

    public function testWidgetPlacementsRejectInvalid(): void
    {
        $this->requireHttpKernel();

        foreach ([null, 'x', ['a'], array_fill(0, 31, ['uid' => 'x'])] as $value) {
            try {
                FormDashboardWidgetsMutationsController::parsePlacements($value);
                $this->fail('Expected a BadRequestHttpException');
            } catch (BadRequestHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testWidgetUid(): void
    {
        $this->requireHttpKernel();

        $this->assertSame('abc', FormDashboardWidgetsMutationsController::parseUid('abc'));

        foreach ([null, 5, ['x']] as $value) {
            try {
                FormDashboardWidgetsMutationsController::parseUid($value);
                $this->fail('Expected a BadRequestHttpException');
            } catch (BadRequestHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testWidgetSiteIdPrefersQueryOverBody(): void
    {
        $this->requireHttpKernel();

        $this->assertSame(2, FormDashboardWidgetsMutationsController::resolveSiteId('2', ['siteId' => 5]));
        $this->assertSame(5, FormDashboardWidgetsMutationsController::resolveSiteId(null, ['siteId' => 5]));
    }

    // --- Limited users -----------------------------------------------------------------------

    public function testLimitedUsersAttributesDefaults(): void
    {
        $this->assertSame(
            ['items' => [], 'name' => 'Limited Functionality', 'description' => ''],
            LimitedUsersSaveController::parseAttributes([]),
        );

        $this->assertSame(
            ['items' => [], 'name' => 'Limited Functionality', 'description' => ''],
            LimitedUsersSaveController::parseAttributes(['items' => 'x', 'name' => ['a'], 'description' => 5]),
        );

        $this->assertSame(
            ['items' => [['id' => 'a']], 'name' => 'Editors', 'description' => 'Desc'],
            LimitedUsersSaveController::parseAttributes(['items' => [['id' => 'a']], 'name' => 'Editors', 'description' => 'Desc']),
        );
    }

    // --- Forms actions -----------------------------------------------------------------------

    public function testArchiveToggle(): void
    {
        $now = new \DateTimeImmutable('2026-11-30 10:00:00');

        $this->assertSame('2026-11-30', FormsActionsController::toggledArchiveDate(null, $now));
        $this->assertNull(FormsActionsController::toggledArchiveDate(new \DateTimeImmutable('2026-01-01'), $now));
        $this->assertNull(FormsActionsController::toggledArchiveDate('2026-01-01', $now));
    }

    public function testOrderedFormIdsKeepOnlyPositiveIntegers(): void
    {
        $this->assertSame([3, 1, 2], FormsActionsController::parseOrderedFormIds(['3', 1, 'x', 0, -4, 2.0, null]));
        $this->assertSame([], FormsActionsController::parseOrderedFormIds('1,2'));
        $this->assertSame([], FormsActionsController::parseOrderedFormIds(null));
    }

    public function testDeleteFormIdCoercion(): void
    {
        $this->assertSame(12, FormsActionsController::parseFormId('12'));
        $this->assertSame(12, FormsActionsController::parseFormId(12));
        $this->assertSame(0, FormsActionsController::parseFormId(null));
        $this->assertSame(0, FormsActionsController::parseFormId(['1']));
        $this->assertSame(0, FormsActionsController::parseFormId('abc'));
    }

    public function testStatsDaysDefault(): void
    {
        $this->assertSame(90, FormsActionsController::parseDays(null));
        $this->assertSame(90, FormsActionsController::parseDays(['x']));
        $this->assertSame(30, FormsActionsController::parseDays('30'));
    }

    // --- Integrations ------------------------------------------------------------------------

    public function testIntegrationPayloadSplitsMetadata(): void
    {
        $this->assertSame(
            ['class' => 'Foo\Bar', 'values' => ['name' => 'N', 'enabled' => true], 'metadata' => ['apiKey' => 'k']],
            IntegrationsSaveController::parsePayload([
                'class' => 'Foo\Bar',
                'values' => ['name' => 'N', 'enabled' => true, 'metadata' => ['apiKey' => 'k']],
            ]),
        );
    }

    public function testIntegrationPayloadIsDefensive(): void
    {
        $this->assertSame(
            ['class' => null, 'values' => [], 'metadata' => []],
            IntegrationsSaveController::parsePayload(['class' => ['x'], 'values' => 'oops']),
        );
        $this->assertSame(
            ['class' => null, 'values' => ['a' => 1], 'metadata' => []],
            IntegrationsSaveController::parsePayload(['class' => '', 'values' => ['a' => 1, 'metadata' => 'bad']]),
        );
    }

    public function testIntegrationStatusPayloads(): void
    {
        $this->assertSame(['status' => 'unauthorized', 'errors' => null], IntegrationStatusController::payload(IntegrationStatusController::STATUS_UNAUTHORIZED));
        $this->assertSame(['status' => 'error', 'errors' => ['x']], IntegrationStatusController::payload(IntegrationStatusController::STATUS_ERROR, ['x']));
        $this->assertSame('authorized', IntegrationStatusController::connectionStatus(true));
        $this->assertSame('unauthorized', IntegrationStatusController::connectionStatus(false));
    }

    public function testIntegrationStatusErrorMessagePrefersResponseBody(): void
    {
        $this->assertSame('{"error":"bad token"}', IntegrationStatusController::errorMessage('Client error', '{"error":"bad token"}'));
        $this->assertSame('Client error', IntegrationStatusController::errorMessage('Client error', ''));
        $this->assertSame('Client error', IntegrationStatusController::errorMessage('Client error', null));
    }

    public function testFindTypeDefinition(): void
    {
        $crm = (object) ['type' => 'crm', 'shortName' => 'hubspot'];
        $email = (object) ['type' => 'email-marketing', 'shortName' => 'hubspot'];

        $this->assertSame($email, IntegrationPropertiesController::findTypeDefinition([$crm, $email], 'email-marketing', 'hubspot'));
        $this->assertNull(IntegrationPropertiesController::findTypeDefinition([$crm, $email], 'crm', 'salesforce'));
        $this->assertNull(IntegrationPropertiesController::findTypeDefinition([], 'crm', 'hubspot'));
    }

    // --- Notification templates --------------------------------------------------------------

    public function testNotificationTemplateEditDetection(): void
    {
        $this->assertTrue(NotificationTemplatesSaveController::isEdit(['id' => 5]));
        $this->assertTrue(NotificationTemplatesSaveController::isEdit(['id' => '5']));
        $this->assertFalse(NotificationTemplatesSaveController::isEdit(['id' => '']));
        $this->assertFalse(NotificationTemplatesSaveController::isEdit(['id' => 0]));
        $this->assertFalse(NotificationTemplatesSaveController::isEdit(['formId' => 3]));
    }

    public function testNotificationTemplateFormId(): void
    {
        $this->requireHttpKernel();

        $this->assertSame(3, NotificationTemplatesSaveController::parseFormId(['formId' => '3']));

        $this->expectException(BadRequestHttpException::class);
        NotificationTemplatesSaveController::parseFormId(['formId' => 'x']);
    }

    public function testNotificationTemplateCreateAttributesAreMadeUnique(): void
    {
        $taken = ['notification' => true, 'notification2' => true];
        $exists = static fn (string $handle): bool => $taken[$handle] ?? false;

        $result = NotificationTemplatesSaveController::prepareCreateAttributes(
            ['name' => 'Notification', 'handle' => 'notification', 'autoText' => 1, 'subject' => 'S'],
            $exists,
        );

        $this->assertSame('Notification 3', $result['name']);
        $this->assertSame('notification3', $result['handle']);
        $this->assertTrue($result['autoText']);
        $this->assertSame('S', $result['subject']);
    }

    public function testNotificationTemplateCreateAttributesKeepFreeHandle(): void
    {
        $result = NotificationTemplatesSaveController::prepareCreateAttributes([], static fn (): bool => false);

        $this->assertSame('', $result['name']);
        $this->assertSame('', $result['handle']);
        $this->assertFalse($result['autoText']);
    }

    private function requireHttpKernel(): void
    {
        if (!class_exists(BadRequestHttpException::class)) {
            $this->markTestSkipped('symfony/http-kernel is not installed (Craft 6 provides it).');
        }
    }
}
