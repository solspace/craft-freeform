<?php

namespace Solspace\Freeform\Tests\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Cp\ActivityPageController;
use Solspace\Freeform\Library\Activity\ActivityFeed;
use Solspace\Freeform\Library\Activity\ActivityInput;
use Solspace\Freeform\Library\Activity\ActivityQuery;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[CoversClass(ActivityService::class)]
class ActivityResolutionTest extends TestCase
{
    use UsesCraft6Container;

    private mixed $previousApp;
    private ActivityService $service;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
        Schema::dropIfExists('freeform_activity');
        Schema::create('freeform_activity', static function ($table): void {
            $table->increments('id');
            $table->string('resolvedAt')->nullable();
            $table->string('event');
            $table->string('category');
            $table->string('level');
            $table->integer('formId')->nullable();
            $table->integer('submissionId')->nullable();
            $table->string('dateCreated');
        });
        $settings = (new \ReflectionClass(Settings::class))->newInstanceWithoutConstructor();
        $provider = $this->createStub(SettingsService::class);
        $provider->method('getSettingsModel')->willReturn($settings);
        $this->service = $this->getMockBuilder(ActivityService::class)->onlyMethods(['getSettingsService'])->getMock();
        $this->service->method('getSettingsService')->willReturn($provider);
        $now = gmdate('Y-m-d H:i:s');
        foreach ([
            [1, 'email-error', 'email', 'error', 1, 10, $now],
            [2, 'warning', 'system', 'warning', 1, 10, $now],
            [3, 'spam', 'spam', 'warning', 1, 10, $now],
            [4, 'validation', 'submissions', 'warning', 1, 10, $now],
            [5, 'error', 'system', 'error', 2, 10, $now],
            [6, 'error', 'system', 'error', 1, 20, $now],
            [7, 'error', 'system', 'error', 1, 10, $now],
            [8, 'error', 'system', 'error', 1, 10, gmdate('Y-m-d H:i:s', time() - 86400 * 31)],
        ] as [$id, $event, $category, $level, $formId, $submissionId, $dateCreated]) {
            DB::table('freeform_activity')->insert(compact('id', 'event', 'category', 'level', 'formId', 'submissionId', 'dateCreated') + ['resolvedAt' => null]);
        }
        \Craft::$app = (object) [
            'request' => new class {
                public function getIsConsoleRequest(): bool
                {
                    return true;
                }
            },
        ];
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('freeform_activity');
        \Craft::$app = $this->previousApp;
    }

    public function testSubmissionResolutionKeepsHistoryNewerFailuresAndOtherFormsOpen(): void
    {
        self::assertSame(4, $this->service->getErrorCount());
        self::assertSame(1, $this->service->getOperationalWarningCount());
        self::assertSame(2, $this->service->setResolved(1, 2, true, true));
        self::assertSame(3, $this->service->getErrorCount());
        self::assertSame(0, $this->service->getOperationalWarningCount());
        self::assertSame(8, (int) DB::table('freeform_activity')->count());
        self::assertSame([1, 2], array_map('intval', DB::table('freeform_activity')->whereNotNull('resolvedAt')->orderBy('id')->pluck('id')->all()));
        self::assertSame([7, 6, 5], array_map('intval', array_column($this->service->getOperationalEvents(new \DateTimeImmutable('-40 days'), new \DateTimeImmutable('+1 minute')), 'id')));
        self::assertSame(2, $this->service->setResolved(1, 2, false, true));
        self::assertSame(4, $this->service->getErrorCount());
        self::assertSame(1, $this->service->getOperationalWarningCount());
    }

    public function testEventResolutionIsIdempotentAndCannotResolveSpamOrValidation(): void
    {
        self::assertSame(1, $this->service->setResolved(1, 7, true));
        self::assertSame(0, $this->service->setResolved(1, 7, true));
        self::assertSame(0, $this->service->setResolved(3, 7, true));
        self::assertSame(0, $this->service->setResolved(4, 7, true));
        self::assertSame(1, $this->service->getOperationalWarningCount());
        self::assertSame(1, $this->service->setResolved(1, 7, false));
        self::assertSame(4, $this->service->getErrorCount());
    }

    public function testGroupedResolvedStateRequiresAllRetainedIssuesToBeResolved(): void
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - 86400 * 30);
        $query = DB::table('freeform_activity')->where('dateCreated', '>=', $cutoff)->where('formId', 1)->where('submissionId', 10);
        $this->service->setResolved(1, 2, true, true);
        $row = ActivityFeed::page($query, $cutoff)['rows'][0];
        self::assertFalse($row['isResolved']);
        self::assertSame(1, $row['chainOpenIssues']);
        $this->service->setResolved(1, 7, true, true);
        $row = ActivityFeed::page(clone $query, $cutoff)['rows'][0];
        self::assertTrue($row['isResolved']);
        self::assertSame(0, $row['chainOpenIssues']);
    }

    public function testResolutionFiltersMatchTheSameIssuesAsDashboardCounts(): void
    {
        $this->service->setResolved(1, 2, true, true);
        $filters = ActivityInput::filters(['resolution' => 'open']);
        $cutoff = gmdate('Y-m-d H:i:s', time() - 86400 * 30);
        $open = ActivityQuery::filtered($filters, $cutoff)->orderByDesc('id')->get()->map(static fn ($row) => (array) $row)->all();
        self::assertSame([7, 6, 5], array_map('intval', array_column($open, 'id')));
        $filters['resolution'] = 'resolved';
        self::assertSame(2, (int) ActivityQuery::filtered($filters, $cutoff)->count());
        $this->service->setResolved(1, 7, true, true);
        DB::table('freeform_activity')->insert([
            'id' => 9,
            'event' => 'warning',
            'category' => 'system',
            'level' => 'warning',
            'formId' => 1,
            'submissionId' => 10,
            'dateCreated' => gmdate('Y-m-d H:i:s'),
            'resolvedAt' => null,
        ]);
        $row = ActivityFeed::page(
            DB::table('freeform_activity')->where('formId', 1)->where('submissionId', 10)->where('dateCreated', '>=', $cutoff),
            $cutoff
        )['rows'][0];
        self::assertSame(9, (int) $row['id']);
        self::assertFalse($row['isResolved']);
    }

    public function testSubmissionTimelineScopesEventsAndKeepsTheLatestThirty(): void
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - 86400 * 30);
        self::assertSame([7, 4, 3, 2, 1], array_map('intval', array_column(ActivityQuery::submissionTimeline(1, 10, $cutoff), 'id')));

        $now = gmdate('Y-m-d H:i:s');
        $rows = array_map(static fn (int $id) => [
            'id' => $id,
            'event' => 'email-sent',
            'category' => 'email',
            'level' => 'success',
            'formId' => 1,
            'submissionId' => 10,
            'dateCreated' => $now,
        ], range(9, 40));
        DB::table('freeform_activity')->insert($rows);

        self::assertSame(range(40, 11), array_map('intval', array_column(ActivityQuery::submissionTimeline(1, 10, $cutoff), 'id')));
        self::assertSame('error', ActivityQuery::submissionAttention(1, 10, $cutoff));
        DB::table('freeform_activity')->whereIn('id', [1, 7])->update(['resolvedAt' => $now]);
        self::assertSame('warning', ActivityQuery::submissionAttention(1, 10, $cutoff));
        DB::table('freeform_activity')->whereIn('id', [2, 3, 4])->update(['resolvedAt' => $now]);
        self::assertNull(ActivityQuery::submissionAttention(1, 10, $cutoff));
    }

    public function testResolvingRequiresActivityManagementPermission(): void
    {
        \Craft::$app = new class {
            public object $request;

            public function __construct()
            {
                $this->request = new class {
                    public function getIsConsoleRequest(): bool
                    {
                        return true;
                    }
                };
            }

            public function getUser(): object
            {
                return new class {
                    public function getIsAdmin(): bool
                    {
                        return false;
                    }

                    public function checkPermission($name): bool
                    {
                        return false;
                    }
                };
            }
        };
        $controller = (new \ReflectionClass(ActivityPageController::class))->newInstanceWithoutConstructor();
        $this->expectException(AccessDeniedHttpException::class);
        PermissionHelper::asAuthenticatedUser(static function () use ($controller): void {
            $method = new \ReflectionMethod(ActivityPageController::class, 'requireFreeformPermission');
            $method->setAccessible(true);
            $method->invoke($controller, Freeform::PERMISSION_ACTIVITY_MANAGE);
        }, []);
    }

    public function testStaleOrInvalidTargetCannotAcknowledgeNewerEvents(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->setResolved(7, 2, true, true);
    }
}
