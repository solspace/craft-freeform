<?php

namespace Solspace\Freeform\Tests\Services;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Jobs\ProcessSpamValidationJob;
use Solspace\Freeform\Services\SubmissionsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(SubmissionsService::class)]
class PendingAsyncSpamValidationTest extends TestCase
{
    use UsesCraft6Container;

    public function testOnlyPendingLegacySpamJobsForTheSubmissionAreRecognized(): void
    {
        Schema::create('queue', static function (Blueprint $table): void {
            $table->binary('job');
            $table->boolean('fail');
            $table->dateTime('dateReserved')->nullable();
        });
        DB::table('queue')->insert([
            ['job' => 'invalid queue data', 'fail' => false, 'dateReserved' => null],
            ['job' => serialize((object) ['submissionId' => 12]), 'fail' => false, 'dateReserved' => null],
            ['job' => serialize(new ProcessSpamValidationJob(['submissionId' => 12])), 'fail' => true, 'dateReserved' => null],
            ['job' => serialize(new ProcessSpamValidationJob(['submissionId' => 12])), 'fail' => false, 'dateReserved' => '2026-12-01 12:00:00'],
            ['job' => serialize(new ProcessSpamValidationJob(['submissionId' => 42])), 'fail' => false, 'dateReserved' => null],
        ]);

        $this->assertOnlySubmission42HasPendingSpamValidation();
    }

    public function testOnlyPendingLaravelSpamJobsForTheSubmissionAreRecognized(): void
    {
        Schema::create('work_queue', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('queue');
            $table->text('payload');
            $table->integer('attempts');
            $table->integer('reserved_at')->nullable();
            $table->integer('available_at');
            $table->integer('created_at');
        });
        config([
            'queue.default' => 'testing',
            'queue.connections.testing' => ['driver' => 'database', 'table' => 'work_queue'],
        ]);
        $queue = new DatabaseQueue(DB::connection(), 'work_queue', 'freeform');
        $queue->setContainer(app());
        $reserved = $queue->push(new ProcessSpamValidationJob(['submissionId' => 12]));
        $queue->push(new ProcessSpamValidationJob(['submissionId' => 42]));
        DB::table('work_queue')->where('id', $reserved)->update(['reserved_at' => time()]);

        $this->assertOnlySubmission42HasPendingSpamValidation();
    }

    private function assertOnlySubmission42HasPendingSpamValidation(): void
    {
        $service = new SubmissionsService();
        $submission = $this->createStub(Submission::class);

        self::assertFalse($service->hasPendingAsyncSpamValidation($submission));
        $submission->id = 12;
        self::assertFalse($service->hasPendingAsyncSpamValidation($submission));
        $submission->id = 42;
        self::assertTrue($service->hasPendingAsyncSpamValidation($submission));
    }
}
