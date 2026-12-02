<?php

namespace Solspace\Freeform\Tests\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Jobs\ProcessSpamValidationJob;
use Solspace\Freeform\Services\SubmissionsService;
use yii\db\Connection;

#[CoversClass(SubmissionsService::class)]
class PendingAsyncSpamValidationTest extends TestCase
{
    public function testOnlyPendingSpamJobsForTheSubmissionAreRecognized(): void
    {
        $previousCraft = \Craft::$app;
        $previousYii = \Yii::$app;
        $db = new Connection(['dsn' => 'sqlite::memory:']);
        \Craft::$app = \Yii::$app = new class($db) {
            public function __construct(private Connection $db) {}

            public function getDb(): Connection
            {
                return $this->db;
            }
        };

        try {
            $db->createCommand('CREATE TABLE queue (job BLOB, fail BOOLEAN, dateReserved DATETIME)')->execute();
            $rows = [
                ['invalid queue data', false, null],
                [serialize((object) ['submissionId' => 12]), false, null],
                [serialize(new ProcessSpamValidationJob(['submissionId' => 12])), true, null],
                [serialize(new ProcessSpamValidationJob(['submissionId' => 12])), false, '2026-12-01 12:00:00'],
                [serialize(new ProcessSpamValidationJob(['submissionId' => 42, 'postedData' => ['field' => 'value']])), false, null],
            ];
            foreach ($rows as [$payload, $fail, $dateReserved]) {
                $db->createCommand('INSERT INTO queue (job, fail, dateReserved) VALUES (:job, :fail, :reserved)')
                    ->bindValue(':job', $payload, \PDO::PARAM_LOB)
                    ->bindValue(':fail', $fail)
                    ->bindValue(':reserved', $dateReserved)
                    ->execute()
                ;
            }

            $service = new SubmissionsService();
            $submission = $this->createStub(Submission::class);

            self::assertFalse($service->hasPendingAsyncSpamValidation($submission));
            $submission->id = 12;
            self::assertFalse($service->hasPendingAsyncSpamValidation($submission));
            $submission->id = 42;
            self::assertTrue($service->hasPendingAsyncSpamValidation($submission));
        } finally {
            $db->close();
            \Craft::$app = $previousCraft;
            \Yii::$app = $previousYii;
        }
    }
}
