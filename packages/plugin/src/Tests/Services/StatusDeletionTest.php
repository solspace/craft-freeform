<?php

namespace Solspace\Freeform\Tests\Services;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Records\StatusRecord;
use Solspace\Freeform\Services\StatusesService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(StatusesService::class)]
final class StatusDeletionTest extends TestCase
{
    use UsesCraft6Container;

    protected function setUp(): void
    {
        Schema::enableForeignKeyConstraints();
        Schema::create(StatusRecord::TABLE_STD, static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('handle');
            $table->string('color');
            $table->integer('sortOrder');
        });
        Schema::create(Submission::TABLE_STD, static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('statusId');
            $table->foreign('statusId')->references('id')->on(StatusRecord::TABLE_STD)->cascadeOnDelete();
        });

        DB::table(StatusRecord::TABLE_STD)->insert([
            ['id' => 71, 'name' => 'Default', 'handle' => 'default', 'color' => 'green', 'sortOrder' => 1],
            ['id' => 72, 'name' => 'Pending', 'handle' => 'pending', 'color' => 'orange', 'sortOrder' => 2],
            ['id' => 73, 'name' => 'Closed', 'handle' => 'closed', 'color' => 'red', 'sortOrder' => 3],
        ]);
        DB::table(Submission::TABLE_STD)->insert([
            ['id' => 1, 'statusId' => 72],
            ['id' => 2, 'statusId' => 72],
            ['id' => 3, 'statusId' => 71],
            ['id' => 4, 'statusId' => 73],
        ]);
    }

    public function testDeleteMovesSubmissionsWithoutDeletingThem(): void
    {
        self::assertTrue($this->statuses(71)->deleteById(72));
        self::assertFalse(DB::table(StatusRecord::TABLE_STD)->where('id', 72)->exists());
        self::assertSame([1 => 71, 2 => 71, 3 => 71, 4 => 73], $this->submissionStatuses());
    }

    public function testRejectsDeletingTheDefaultStatusOrDeletingWithoutOne(): void
    {
        self::assertFalse($this->statuses(71)->deleteById(71));
        self::assertFalse($this->statuses(99)->deleteById(72));
        self::assertSame(3, DB::table(StatusRecord::TABLE_STD)->count());
        self::assertSame([1 => 72, 2 => 72, 3 => 71, 4 => 73], $this->submissionStatuses());
    }

    public function testDeleteMovesSubmissionsToTheChosenStatus(): void
    {
        self::assertTrue($this->statuses(71)->deleteById(72, 73));
        self::assertFalse(DB::table(StatusRecord::TABLE_STD)->where('id', 72)->exists());
        self::assertSame([1 => 73, 2 => 73, 3 => 71, 4 => 73], $this->submissionStatuses());
    }

    public function testRejectsAnInvalidDestination(): void
    {
        self::assertFalse($this->statuses(71)->deleteById(72, 72));
        self::assertFalse($this->statuses(71)->deleteById(72, 99));
        self::assertFalse($this->statuses(71)->deleteById(71, 73));
        self::assertSame(3, DB::table(StatusRecord::TABLE_STD)->count());
        self::assertSame([1 => 72, 2 => 72, 3 => 71, 4 => 73], $this->submissionStatuses());
    }

    public function testFailedDeleteRollsBackTheSubmissionMove(): void
    {
        DB::unprepared('CREATE TRIGGER block_status_delete BEFORE DELETE ON freeform_statuses BEGIN SELECT RAISE(ABORT, \'Status is locked\'); END');

        try {
            $this->statuses(71)->deleteById(72);
            self::fail('The database should reject the delete.');
        } catch (QueryException $exception) {
            self::assertStringContainsString('Status is locked', $exception->getMessage());
        }

        self::assertTrue(DB::table(StatusRecord::TABLE_STD)->where('id', 72)->exists());
        self::assertSame([1 => 72, 2 => 72, 3 => 71, 4 => 73], $this->submissionStatuses());
    }

    private function statuses(int $defaultId): StatusesService
    {
        $statuses = $this->createPartialMock(StatusesService::class, ['getDefaultStatusId']);
        $statuses->method('getDefaultStatusId')->willReturn($defaultId);

        return $statuses;
    }

    private function submissionStatuses(): array
    {
        return DB::table(Submission::TABLE_STD)->orderBy('id')->pluck('statusId', 'id')->all();
    }
}
