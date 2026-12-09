<?php

namespace Solspace\Freeform\Tests\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Activity\ActivityExport;
use Solspace\Freeform\Library\Activity\ActivityInput;
use Solspace\Freeform\Library\Activity\ActivityQuery;
use Solspace\Freeform\migrations\m261106_220000_ClassifyActivityNotices;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(m261106_220000_ClassifyActivityNotices::class)]
class ClassifyActivityNoticesTest extends TestCase
{
    use UsesCraft6Container;

    public function testExistingNoticesAreReclassifiedAndRemainFilterableAndExportable(): void
    {
        ob_start();

        try {
            $migration = new m261106_220000_ClassifyActivityNotices();
            self::assertTrue($migration->safeUp()); // Safe before Activity has been installed.
            Schema::create('freeform_activity', static function (Blueprint $table): void {
                $table->increments('id');
                $table->string('event');
                $table->string('level');
                $table->string('category');
                $table->string('dateCreated');
                $table->string('dateUpdated')->nullable();
                $table->string('resolvedAt')->nullable();
                $table->text('metadata')->nullable();
                $table->integer('formId')->nullable();
                $table->integer('submissionId')->nullable();
            });
            DB::table('freeform_activity')->insert([
                ['id' => 1, 'event' => 'spam', 'level' => 'warning', 'category' => 'spam', 'dateCreated' => '2026-11-06 08:00:00', 'dateUpdated' => '2026-11-06 08:00:00'],
                ['id' => 2, 'event' => 'validation', 'level' => 'warning', 'category' => 'submissions', 'dateCreated' => '2026-11-06 08:00:00', 'dateUpdated' => '2026-11-06 08:00:00'],
                ['id' => 3, 'event' => 'warning', 'level' => 'warning', 'category' => 'system', 'dateCreated' => '2026-11-06 08:00:00', 'dateUpdated' => '2026-11-06 08:00:00'],
                ['id' => 4, 'event' => 'email-error', 'level' => 'error', 'category' => 'email', 'dateCreated' => '2026-11-06 08:00:00', 'dateUpdated' => '2026-11-06 08:00:00'],
            ]);
            self::assertTrue($migration->safeUp());
            self::assertTrue($migration->safeUp()); // Re-running leaves the same history.
            self::assertSame(['notice', 'notice', 'warning', 'error'], DB::table('freeform_activity')->orderBy('id')->pluck('level')->all());
            self::assertSame(['2026-11-06 08:00:00'], DB::table('freeform_activity')->distinct()->pluck('dateUpdated')->all());

            $notices = ActivityQuery::filtered(ActivityInput::filters(['level' => 'notice']), '2026-11-01')
                ->get()->map(static fn ($row) => (array) $row)->all()
            ;
            self::assertCount(2, $notices);
            self::assertSame(1, (int) ActivityQuery::filtered(ActivityInput::filters(['level' => 'warning']), '2026-11-01')->count());
            self::assertSame(2, (int) ActivityQuery::filtered(ActivityInput::filters(['resolution' => 'open']), '2026-11-01')->count());
            $stream = fopen('php://temp', 'w+');
            self::assertSame(2, ActivityExport::write($stream, $notices, 'json'));
            rewind($stream);
            self::assertSame(['notice', 'notice'], array_column(json_decode(stream_get_contents($stream), true), 'level'));
            fclose($stream);
        } finally {
            Schema::dropIfExists('freeform_activity');
            ob_end_clean();
        }
    }
}
