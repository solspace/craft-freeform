<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\ActivityAlertsController;
use Solspace\Freeform\Http\Controllers\Api\Ai\AiController;
use Solspace\Freeform\Http\Controllers\Api\FormCardsController;
use Solspace\Freeform\Http\Controllers\Api\FormDashboardWidgetsController;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

#[CoversClass(AiController::class)]
#[CoversClass(ActivityAlertsController::class)]
#[CoversClass(FormCardsController::class)]
#[CoversClass(FormDashboardWidgetsController::class)]
class Slice4ControllersTest extends TestCase
{
    public function testAiStatusPayload(): void
    {
        $this->assertSame(
            ['enabled' => false, 'url' => '/integrations/ai/SolspaceAIV1'],
            AiController::statusPayload(null),
        );
        $this->assertSame(
            ['enabled' => true, 'url' => '/integrations/ai/SolspaceAIV1/7'],
            AiController::statusPayload(7),
        );
    }

    public function testAiUsageUrlEncodesLicenseAndTrimsBase(): void
    {
        $this->assertSame(
            'https://ai.example.com/freeform/usage?user_id=a%20b%2Fc',
            AiController::usageUrl('https://ai.example.com//', 'a b/c'),
        );
    }

    public function testAiPlansUrlOnlyAllowsKnownCurrencies(): void
    {
        $this->assertSame(
            'https://x.test/freeform/plans?locale=en-US&currency=eur',
            AiController::plansUrl('https://x.test/', 'en-US', 'EUR'),
        );
        $this->assertSame(
            'https://x.test/freeform/plans?locale=en-US',
            AiController::plansUrl('https://x.test', 'en-US', 'gbp'),
        );
        $this->assertSame(
            'https://x.test/freeform/plans?locale=en-US',
            AiController::plansUrl('https://x.test', 'en-US', ['usd']),
        );
    }

    public function testActivityAlertsErrorLogResolution(): void
    {
        $never = static fn (): bool => throw new \LogicException('should not be called');

        $this->assertSame('activity', ActivityAlertsController::resolveErrorLog('activity', true, $never));
        $this->assertSame('activity', ActivityAlertsController::resolveErrorLog('activity', false, static fn () => true));
        $this->assertNull(ActivityAlertsController::resolveErrorLog('activity', false, static fn () => false));
        $this->assertNull(ActivityAlertsController::resolveErrorLog('other', true, $never));
    }

    public function testActivityAlertsPayloadClampsRetentionAndDropsZeroWarnings(): void
    {
        $this->assertSame([
            'errors' => 3,
            'errorLog' => 'activity',
            'activityRetentionDays' => 365,
            'warningLogs' => [['log' => 'activity', 'count' => 2]],
        ], ActivityAlertsController::toPayload('activity', 3, 9999, ['activity' => 2, 'other' => 0]));

        $this->assertSame(1, ActivityAlertsController::toPayload('activity', 0, -5, [])['activityRetentionDays']);

        $this->assertSame([
            'errors' => 0,
            'errorLog' => null,
            'activityRetentionDays' => null,
            'warningLogs' => [],
        ], ActivityAlertsController::toPayload(null, 0, 30, []));
    }

    public function testFormCardsParseDays(): void
    {
        $this->requireHttpKernel();

        $this->assertSame(30, FormCardsController::parseDays('30'));

        $this->expectException(BadRequestHttpException::class);
        FormCardsController::parseDays('31337');
    }

    public function testFormCardsParseSiteId(): void
    {
        $this->requireHttpKernel();

        $this->assertSame(2, FormCardsController::parseSiteId('2', [1, 2]));

        $this->expectException(AccessDeniedHttpException::class);
        FormCardsController::parseSiteId('3', [1, 2]);
    }

    public function testFormCardsParseSiteIdRejectsInvalid(): void
    {
        $this->requireHttpKernel();

        $this->expectException(BadRequestHttpException::class);
        FormCardsController::parseSiteId(null, [1]);
    }

    public function testWidgetsParseSiteId(): void
    {
        $this->requireHttpKernel();

        $this->assertSame(4, FormDashboardWidgetsController::parseSiteId('4'));

        $this->expectException(BadRequestHttpException::class);
        FormDashboardWidgetsController::parseSiteId('0');
    }

    private function requireHttpKernel(): void
    {
        if (!class_exists(BadRequestHttpException::class)) {
            $this->markTestSkipped('symfony/http-kernel is not installed (Craft 6 provides it).');
        }
    }
}
