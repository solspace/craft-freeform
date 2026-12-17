<?php

namespace Solspace\Freeform\Tests\Bundles\Form\SaveForm;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\SaveForm\Events\SavedFormsPurgedEvent;
use Solspace\Freeform\Bundles\Form\SaveForm\SavedFormCleanup;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveForm;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationLoggerProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\Headless\HeadlessDraftService;
use Solspace\Freeform\Services\LockService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

/**
 * Illuminate Schema/DB. FREEFORM_SAVED_FORM_TEST_* env vars no longer apply.
 */
#[CoversClass(SavedFormCleanup::class)]
#[CoversClass(SavedFormsPurgedEvent::class)]
#[CoversClass(SaveForm::class)]
class SavedFormCleanupTest extends TestCase
{
    use UsesCraft6Container;

    private SavedFormCleanup $cleanup;
    private array $events = [];

    protected function setUp(): void
    {
        $this->ensureTable();
        $this->cleanup = new SavedFormCleanup();
        $this->events = [];
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('freeform_saved_forms');
        Schema::dropIfExists('saved_form_references');
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testTtlOnlyDeletesExpiredRecordsAndReportsIdentifiersAfterDeletion(bool $listen): void
    {
        $this->seed(1, '2026-10-01 11:59:59');
        $this->seed(2, '2026-10-01 12:00:00');
        $this->seed(3, '2026-10-29 12:00:00', 'other-session');
        if ($listen) {
            $this->listen();
        }

        $this->cleanup->purgeExpired(new \DateTimeImmutable('2026-10-01T07:00:00-05:00'), 28);

        self::assertSame([2, 3], $this->ids());
        self::assertCount($listen ? 1 : 0, $this->events);
        if ($listen) {
            self::assertSame([
                'records' => [['id' => 1, 'token' => 'token-1', 'formId' => 7]],
                'reason' => 'ttl_expired',
                'cutoff' => '2026-10-01 12:00:00',
                'ttlDays' => 28,
            ], $this->events[0]->toArray());
        }

        $this->cleanup->purgeExpired(new \DateTimeImmutable('2026-10-01T12:00:00Z'), 28);
        self::assertCount($listen ? 1 : 0, $this->events, 'An empty cleanup must not emit another event.');
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testSessionLimitKeepsNewestRecordsAndOtherSessions(bool $listen): void
    {
        $this->seed(1, '2026-10-27 12:00:00');
        $this->seed(2, '2026-10-28 12:00:00');
        $this->seed(3, '2026-10-29 12:00:00');
        $this->seed(4, '2026-10-01 12:00:00', 'other-session');
        $this->seed(5, '2026-10-01 12:00:00');
        DB::table('freeform_saved_forms')->where('id', 5)->update(['countsTowardSessionLimit' => null]);
        if ($listen) {
            $this->listen();
        }

        $this->cleanup->purgeForSession('session', 2);

        self::assertSame([2, 3, 4, 5], $this->ids());
        if ($listen) {
            self::assertCount(1, $this->events);
            self::assertSame([
                'records' => [['id' => 1, 'token' => 'token-1', 'formId' => 7]],
                'reason' => 'session_limit',
                'cutoff' => null,
                'ttlDays' => null,
            ], $this->events[0]->toArray());
        }
        $this->cleanup->purgeForSession('session', 2);
        self::assertCount($listen ? 1 : 0, $this->events);
    }

    #[TestWith(['session', 0])]
    #[TestWith(['session', -1])]
    #[TestWith(['', 1])]
    public function testDisabledLimitAndMissingSessionDoNotDeleteOrNotify(string $sessionId, int $limit): void
    {
        $this->seed(1);
        $this->seed(2);
        $this->listen();

        $this->cleanup->purgeForSession($sessionId, $limit);

        self::assertSame([1, 2], $this->ids());
        self::assertSame([], $this->events);
    }

    public function testTiedSessionTimestampsKeepTheNewestId(): void
    {
        $this->seed(1);
        $this->seed(2);
        $this->seed(3);
        $this->listen();

        $this->cleanup->purgeForSession('session', 1);

        self::assertSame([3], $this->ids());
        self::assertSame([2, 1], array_column($this->events[0]->records, 'id'));
    }

    #[TestWith(['ttl_expired'])]
    #[TestWith(['session_limit'])]
    public function testLargePurgesAreBatchedWithoutMissingOrRepeatingRecords(string $reason): void
    {
        for ($id = 1; $id <= 205; ++$id) {
            $this->seed($id, formId: $id % 2 + 7);
        }
        $this->seed(206, '2026-10-29 12:00:00');
        $this->listen();

        if ('ttl_expired' === $reason) {
            $this->cleanup->purgeExpired(new \DateTimeImmutable('2026-10-01T12:00:00Z'), 28);
        } else {
            $this->cleanup->purgeForSession('session', 1);
        }

        self::assertSame([206], $this->ids());
        self::assertSame([100, 100, 5], array_map(static fn ($event) => \count($event->records), $this->events));
        $deleted = array_merge(...array_map(static fn ($event) => $event->records, $this->events));
        $ids = array_column($deleted, 'id');
        sort($ids);
        self::assertSame(range(1, 205), $ids);
        self::assertEqualsCanonicalizing([7, 8], array_unique(array_column($deleted, 'formId'), \SORT_NUMERIC));
    }

    public function testListenerCanRefreshAnotherDraftBetweenBatches(): void
    {
        for ($id = 1; $id <= 102; ++$id) {
            $this->seed($id);
        }
        $this->listen();
        app(FreeformDispatcher::class)->listen(SavedFormsPurgedEvent::class, static function (): void {
            DB::table('freeform_saved_forms')->where('id', 102)->update(['dateUpdated' => '2026-10-29 12:00:00']);
        });

        $this->cleanup->purgeExpired(new \DateTimeImmutable('2026-10-01T12:00:00Z'), 28);

        self::assertSame([102], $this->ids());
        self::assertSame([100, 1], array_map(static fn ($event) => \count($event->records), $this->events));
    }

    public function testThrowingListenerDoesNotInterruptCleanup(): void
    {
        for ($id = 1; $id <= 101; ++$id) {
            $this->seed($id);
        }
        $this->listen();
        app(FreeformDispatcher::class)->listen(SavedFormsPurgedEvent::class, static function (): void {
            throw new \RuntimeException('Test listener failure');
        });

        $this->cleanup->purgeExpired(new \DateTimeImmutable('2026-10-01T12:00:00Z'), 28);

        self::assertSame([], $this->ids());
        self::assertCount(2, $this->events);
    }

    public function testUnrelatedDatabaseDeletionDoesNotEmitCleanupEvent(): void
    {
        $this->seed(1);
        $this->listen();

        DB::table('freeform_saved_forms')->where('id', 1)->delete();

        self::assertSame([], $this->events);
    }

    #[TestWith([28])]
    #[TestWith([0])]
    #[TestWith([-1])]
    public function testStartupWaitsForListenersAndUsesEffectiveTtl(int $ttl): void
    {
        $this->withApp($ttl, function (SavedFormCleanupTestApp $app): void {
            $this->seed(1);
            $this->seed(2, '2026-10-29 12:00:00');
            $this->clearBootedCallbacks();
            new SaveForm($this->createMock(NotificationLoggerProvider::class));
            $callbacks = $this->takeBootedCallbacks();
            self::assertSame([1, 2], $this->ids(), 'Startup must allow listeners to register first.');
            self::assertCount(1, $callbacks);
            $this->listen();

            $callbacks[0](app());

            self::assertSame([2], $this->ids());
            self::assertCount(1, $this->events);
            $effectiveTtl = $app->settings->saveFormTtl > 0 ? $app->settings->saveFormTtl : Settings::SAVE_FORM_TTL;
            self::assertSame($effectiveTtl, $this->events[0]->ttlDays);
            self::assertSame(Carbon::now('UTC')->subDays($effectiveTtl)->format('Y-m-d H:i:s'), $this->events[0]->cutoff);
        });
    }

    public function testStartupHonorsCleanupLock(): void
    {
        $this->withApp(28, function (SavedFormCleanupTestApp $app): void {
            $this->seed(1);
            $this->clearBootedCallbacks();
            new SaveForm($this->createMock(NotificationLoggerProvider::class));
            $callbacks = $this->takeBootedCallbacks();
            $app->locked = true;
            $this->listen();

            $callbacks[0](app());

            self::assertSame([1], $this->ids());
            self::assertSame([], $this->events);
        });
    }

    public function testStartupSkipsMissingTable(): void
    {
        $this->withApp(28, function (): void {
            Schema::dropIfExists('freeform_saved_forms');
            $this->clearBootedCallbacks();
            new SaveForm($this->createMock(NotificationLoggerProvider::class));
            $callbacks = $this->takeBootedCallbacks();
            $this->listen();

            $callbacks[0](app());
            self::assertSame([], $this->events);
        });
    }

    #[TestWith([SaveForm::class])]
    #[TestWith([HeadlessDraftService::class])]
    public function testClassicAndHeadlessSessionCleanupUseTheSameEvent(string $class): void
    {
        $this->withApp(28, function () use ($class): void {
            $this->seed(1);
            $this->seed(2, '2026-10-29 12:00:00');
            $this->listen();
            $service = (new \ReflectionClass($class))->newInstanceWithoutConstructor();

            (new \ReflectionMethod($class, 'cleanupForSession'))->invoke($service, 'session');

            self::assertSame([2], $this->ids());
            self::assertCount(1, $this->events);
            self::assertSame(SavedFormsPurgedEvent::REASON_SESSION_LIMIT, $this->events[0]->reason);
        });
    }

    private function withApp(int $ttl, callable $callback): void
    {
        $previousApp = \Craft::$app;
        $previousYiiApp = \Yii::$app;
        $app = new SavedFormCleanupTestApp();
        \Craft::$app = \Yii::$app = $app;
        Carbon::setTestNow(new Carbon('2026-10-29T12:00:00Z'));

        try {
            $app->settings = (new \ReflectionClass(Settings::class))->newInstanceWithoutConstructor();
            $app->settings->saveFormTtl = $ttl;
            $app->settings->saveFormSessionLimit = 1;
            $settings = $this->createMock(SettingsService::class);
            $settings->method('getSettingsModel')->willReturn($app->settings);
            $lock = $this->createMock(LockService::class);
            $lock->method('isLocked')->with(SaveForm::CLEANUP_CACHE_KEY, SaveForm::CLEANUP_CACHE_TTL)->willReturnCallback(static fn () => $app->locked);
            $plugin = $this->createMock(Freeform::class);
            app()->instance(Freeform::class, $plugin);
            $plugin->method('__get')->willReturnCallback(static fn ($name) => ['settings' => $settings, 'lock' => $lock][$name] ?? null);
            $app->loadedModules = [Freeform::class => $plugin];

            $callback($app);
        } finally {
            Schema::dropIfExists('freeform_saved_forms');
            Carbon::setTestNow();
            \Craft::$app = $previousApp;
            \Yii::$app = $previousYiiApp;
        }
    }

    private function ensureTable(): void
    {
        Schema::dropIfExists('freeform_saved_forms');
        Schema::create('freeform_saved_forms', static function ($table): void {
            $table->increments('id');
            $table->integer('formId');
            $table->string('token', 100);
            $table->string('sessionId', 100);
            $table->text('payload');
            $table->dateTime('dateUpdated');
            $table->boolean('countsTowardSessionLimit')->nullable();
        });
    }

    private function seed(int $id, string $dateUpdated = '2026-09-01 12:00:00', string $sessionId = 'session', int $formId = 7): void
    {
        DB::table('freeform_saved_forms')->insert([
            'id' => $id,
            'formId' => $formId,
            'token' => 'token-'.$id,
            'sessionId' => $sessionId,
            'payload' => 'encrypted-private-data',
            'countsTowardSessionLimit' => true,
            'dateUpdated' => $dateUpdated,
        ]);
    }

    /** @return list<int> */
    private function ids(): array
    {
        return array_map('intval', DB::table('freeform_saved_forms')->orderBy('id')->pluck('id')->all());
    }

    private function clearBootedCallbacks(): void
    {
        $this->takeBootedCallbacks();
    }

    /** @return list<callable> */
    private function takeBootedCallbacks(): array
    {
        $ref = new \ReflectionProperty(app(), 'bootedCallbacks');
        $callbacks = $ref->getValue(app());
        $ref->setValue(app(), []);

        return $callbacks;
    }

    private function listen(): void
    {
        app(FreeformDispatcher::class)->listen(SavedFormsPurgedEvent::class, function (SavedFormsPurgedEvent $event): void {
            foreach ($event->records as $record) {
                self::assertFalse(DB::table('freeform_saved_forms')->where('id', $record['id'])->exists());
            }
            $this->events[] = $event;
        });
    }
}

class SavedFormCleanupTestApp
{
    public array $loadedModules = [];
    public array $initCallbacks = [];
    public bool $locked = false;
    public Settings $settings;

    public function onInit(callable $callback): void
    {
        $this->initCallbacks[] = $callback;
    }
}
