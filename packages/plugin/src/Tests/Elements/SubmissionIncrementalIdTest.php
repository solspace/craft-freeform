<?php

namespace Solspace\Freeform\Tests\Elements;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(Submission::class)]
class SubmissionIncrementalIdTest extends TestCase
{
    use UsesCraft6Container;

    private const LOCK = 'freeform-submission-incremental-id';

    protected function setUp(): void
    {
        app()->instance('db.transactions', new DatabaseTransactionsManager());
        app()->instance('cache', new Repository(new ArrayStore()));
        Facade::clearResolvedInstance('cache');
        $this->resetHeldLock();
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $this->resetHeldLock();
        Facade::clearResolvedInstance('cache');
    }

    #[DataProvider('transactionOutcomes')]
    public function testLockIsHeldUntilTheOuterTransactionFinishes(bool $commit): void
    {
        DB::beginTransaction();

        $this->lock();
        self::assertTrue($this->isLocked());

        if ($commit) {
            DB::commit();
        } else {
            DB::rollBack();
        }
        self::assertFalse($this->isLocked());
    }

    public static function transactionOutcomes(): iterable
    {
        yield 'commit' => [true];

        yield 'rollback' => [false];
    }

    #[DataProvider('nestedTransactionOutcomes')]
    public function testFinishingANestedSaveDoesNotReleaseTheOuterTransactionsLock(bool $commit, bool $commitOuter): void
    {
        DB::beginTransaction();
        DB::beginTransaction();

        $this->lock();
        if ($commit) {
            DB::commit();
        } else {
            DB::rollBack();
        }
        self::assertTrue($this->isLocked());

        if ($commitOuter) {
            DB::commit();
        } else {
            DB::rollBack();
        }
        self::assertFalse($this->isLocked());
    }

    public static function nestedTransactionOutcomes(): iterable
    {
        yield 'both commit' => [true, true];

        yield 'nested commit, outer rollback' => [true, false];

        yield 'nested rollback, outer commit' => [false, true];

        yield 'both rollback' => [false, false];
    }

    public function testMultipleSubmissionsInOneTransactionShareTheLock(): void
    {
        DB::beginTransaction();

        $this->lock();
        $this->lock();
        self::assertTrue($this->isLocked());

        DB::commit();
        self::assertFalse($this->isLocked());
    }

    public function testTheLockCanBeAcquiredAgainInTheNextTransaction(): void
    {
        DB::beginTransaction();
        $this->lock();
        DB::rollBack();
        self::assertFalse($this->isLocked());

        DB::beginTransaction();
        $this->lock();
        self::assertTrue($this->isLocked());
        DB::commit();
        self::assertFalse($this->isLocked());
    }

    public function testAnotherConnectionsTransactionDoesNotReleaseTheLock(): void
    {
        config(['database.connections.other' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        $other = DB::connection('other');
        DB::beginTransaction();
        $other->beginTransaction();

        $this->lock();
        $other->commit();
        self::assertTrue($this->isLocked());

        DB::commit();
        self::assertFalse($this->isLocked());
    }

    public function testAllocationWithoutATransactionDoesNotAcquireTheLock(): void
    {
        try {
            $this->lock();
            self::fail('Allocation outside of a transaction must be rejected.');
        } catch (FreeformException) {
            self::assertFalse($this->isLocked());
        }
    }

    public function testLockTimeoutStopsTheSaveInsteadOfAllocatingAnUnsafeId(): void
    {
        $lock = $this->createMock(Lock::class);
        $lock->expects(self::once())->method('block')->with(30)->willThrowException(new LockTimeoutException());
        $lock->expects(self::never())->method('release');
        $requested = [];
        app()->instance('cache', new class($lock, $requested) {
            public function __construct(private Lock $lock, private array &$requested) {}

            public function lock(string $name, int $seconds): Lock
            {
                $this->requested = [$name, $seconds];

                return $this->lock;
            }
        });
        Facade::clearResolvedInstance('cache');
        DB::beginTransaction();

        try {
            $this->lock();
            self::fail('A lock timeout must stop the save.');
        } catch (FreeformException) {
            self::assertSame([self::LOCK, 120], $requested);
            self::assertNull($this->heldLock());
        }
    }

    #[DataProvider('maximumIds')]
    public function testAllocationReadsTheLatestIdFromTheSubmissionsTable(array $existing, int $expected): void
    {
        DB::statement('CREATE TABLE '.Submission::TABLE_STD.' (id INTEGER PRIMARY KEY, incrementalId INTEGER)');
        foreach ($existing as $id => $incrementalId) {
            DB::table(Submission::TABLE_STD)->insert(['id' => $id + 1, 'incrementalId' => $incrementalId]);
        }
        $submission = (new \ReflectionClass(Submission::class))->newInstanceWithoutConstructor();

        self::assertSame($expected, (new \ReflectionMethod(Submission::class, 'getNewIncrementalId'))->invoke($submission));
    }

    public static function maximumIds(): iterable
    {
        yield 'empty submissions table' => [[], 1];

        yield 'existing submissions' => [[41, 42, 7], 43];
    }

    private function lock(): void
    {
        $submission = (new \ReflectionClass(Submission::class))->newInstanceWithoutConstructor();
        (new \ReflectionMethod(Submission::class, 'lockIncrementalId'))->invoke($submission);
    }

    private function isLocked(): bool
    {
        $probe = Cache::lock(self::LOCK, 1);
        if ($probe->get()) {
            $probe->release();

            return false;
        }

        return true;
    }

    private function heldLock(): ?Lock
    {
        return (new \ReflectionProperty(Submission::class, 'incrementalIdLock'))->getValue();
    }

    private function resetHeldLock(): void
    {
        (new \ReflectionProperty(Submission::class, 'incrementalIdLock'))->setValue(null, null);
    }
}
