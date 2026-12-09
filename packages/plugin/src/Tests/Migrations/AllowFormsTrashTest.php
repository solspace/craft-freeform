<?php

namespace Solspace\Freeform\Tests\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\migrations\m261123_225500_AllowFormsTrash;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(m261123_225500_AllowFormsTrash::class)]
class AllowFormsTrashTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([false, false])]
    #[TestWith([true, false])]
    #[TestWith([true, true])]
    public function testUpgradePreservesTrashDatesAndCanBeRetried(bool $hasLegacyColumn, bool $hasFinalColumns): void
    {
        $tableName = FormRecord::TABLE_STD;
        Schema::create($tableName, static function (Blueprint $table) use ($hasLegacyColumn, $hasFinalColumns): void {
            $table->increments('id');
            if ($hasLegacyColumn) {
                $table->dateTime('dateMergeTrashed')->nullable();
            }
            if ($hasFinalColumns) {
                $table->dateTime('dateTrashed')->nullable();
                $table->boolean('trashedFromMerge')->default(false);
            }
        });

        $mergeDate = '2026-11-23 15:20:00';
        $manualDate = '2026-11-24 15:20:00';
        DB::table($tableName)->insert(['id' => 1] + ($hasLegacyColumn ? ['dateMergeTrashed' => $mergeDate] : []));
        DB::table($tableName)->insert(['id' => 2] + ($hasFinalColumns ? ['dateTrashed' => $manualDate] : []));

        $migration = new m261123_225500_AllowFormsTrash();
        self::assertTrue($migration->up());
        self::assertTrue($migration->up());
        self::assertFalse(Schema::hasColumn($tableName, 'dateMergeTrashed'));

        $rows = DB::table($tableName)->orderBy('id')->get();
        self::assertSame($hasLegacyColumn ? $mergeDate : null, $rows[0]->dateTrashed);
        self::assertSame($hasLegacyColumn, (bool) $rows[0]->trashedFromMerge);
        self::assertSame($hasFinalColumns ? $manualDate : null, $rows[1]->dateTrashed);
        self::assertFalse((bool) $rows[1]->trashedFromMerge);
    }
}
