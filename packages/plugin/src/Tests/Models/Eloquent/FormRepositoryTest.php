<?php

namespace Solspace\Freeform\Tests\Models\Eloquent;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Models\Eloquent\FormRepository;

#[CoversClass(FormRepository::class)]
class FormRepositoryTest extends TestCase
{
    private false|string $previousFlag;

    protected function setUp(): void
    {
        $this->previousFlag = getenv(FormRepository::ENV_FLAG);
    }

    protected function tearDown(): void
    {
        if (false === $this->previousFlag) {
            putenv(FormRepository::ENV_FLAG);
            unset($_ENV[FormRepository::ENV_FLAG], $_SERVER[FormRepository::ENV_FLAG]);
        } else {
            putenv(FormRepository::ENV_FLAG.'='.$this->previousFlag);
        }
    }

    public function testToRowKeepsOnlyLegacyColumnsInYiiShape(): void
    {
        $row = FormRepository::toRow([
            'id' => '5',
            'uid' => 'abc',
            'type' => 'Solspace\Freeform\Form\Types\Regular\Regular',
            'name' => 'Contact',
            'handle' => 'contact',
            'metadata' => '{"a":1}',
            'spamBlockCount' => '4',
            'createdByUserId' => '2',
            'updatedByUserId' => null,
            'dateCreated' => '2026-01-01 00:00:00',
            'dateUpdated' => '2026-01-02 00:00:00',
            'dateArchived' => null,
            'order' => 3,
            'somethingElse' => 'dropped',
        ]);

        self::assertSame(FormRepository::ROW_COLUMNS, array_keys($row));
        self::assertSame(5, $row['id']);
        self::assertSame(4, $row['spamBlockCount']);
        self::assertSame(2, $row['createdByUserId']);
        self::assertNull($row['updatedByUserId']);
        self::assertNull($row['dateArchived']);
        self::assertSame('{"a":1}', $row['metadata']);
        self::assertSame('2026-01-01 00:00:00', $row['dateCreated']);
        self::assertArrayNotHasKey('order', $row);
        self::assertArrayNotHasKey('somethingElse', $row);
    }

    public function testToRowFormatsDateObjectsAsRawDbStrings(): void
    {
        $row = FormRepository::toRow([
            'id' => 1,
            'dateCreated' => new \DateTimeImmutable('2026-03-04 05:06:07'),
        ]);

        self::assertSame('2026-03-04 05:06:07', $row['dateCreated']);
        self::assertNull($row['dateUpdated']);
    }

    public function testFlagIsOffByDefaultAndParsesBooleans(): void
    {
        putenv(FormRepository::ENV_FLAG);
        unset($_ENV[FormRepository::ENV_FLAG], $_SERVER[FormRepository::ENV_FLAG]);
        self::assertFalse(FormRepository::isFlagEnabled());
        self::assertFalse(FormRepository::isAvailable());

        foreach (['1', 'true', 'on'] as $on) {
            putenv(FormRepository::ENV_FLAG.'='.$on);
            self::assertTrue(FormRepository::isFlagEnabled(), $on);
        }

        foreach (['0', 'false', 'off', ''] as $off) {
            putenv(FormRepository::ENV_FLAG.'='.$off);
            self::assertFalse(FormRepository::isFlagEnabled(), $off);
        }
    }
}
