<?php

namespace Solspace\Freeform\Tests\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\migrations\m261212_120000_AddAiFieldFailuresPrimaryKey;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(m261212_120000_AddAiFieldFailuresPrimaryKey::class)]
class AddAiFieldFailuresTest extends TestCase
{
    use UsesCraft6Container;

    private const TABLE = 'freeform_ai_field_failures';

    public function testLeavesExistingPrimaryKeyAndRowsIntact(): void
    {
        Schema::create(self::TABLE, static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('reasonCode');
        });
        DB::table(self::TABLE)->insert(['reasonCode' => 11]);

        (new m261212_120000_AddAiFieldFailuresPrimaryKey())->up();

        self::assertSame(11, DB::table(self::TABLE)->where('id', 1)->value('reasonCode'));
    }

    public function testRejectsAnIdColumnWithoutAPrimaryKey(): void
    {
        Schema::create(self::TABLE, static function (Blueprint $table): void {
            $table->integer('id');
        });
        $this->expectExceptionMessage('has an ID column without a primary key');

        (new m261212_120000_AddAiFieldFailuresPrimaryKey())->up();
    }
}
