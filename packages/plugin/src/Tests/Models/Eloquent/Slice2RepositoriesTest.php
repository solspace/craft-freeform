<?php

namespace Solspace\Freeform\Tests\Models\Eloquent;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Models\Eloquent\FormFieldRepository;
use Solspace\Freeform\Models\Eloquent\IntegrationRepository;
use Solspace\Freeform\Models\Eloquent\NotificationTemplateRepository;
use Solspace\Freeform\Models\Eloquent\RowNormalizer;

/**
 * Pure row mapping — no Eloquent, runs on the Craft 5 vendor too.
 */
#[CoversClass(RowNormalizer::class)]
#[CoversClass(NotificationTemplateRepository::class)]
#[CoversClass(IntegrationRepository::class)]
#[CoversClass(FormFieldRepository::class)]
class Slice2RepositoriesTest extends TestCase
{
    public function testNormalizerKeepsColumnOrderCastsAndFormatsDates(): void
    {
        $row = RowNormalizer::normalize(
            ['b' => '2', 'a' => '1', 'flag' => 1, 'date' => new \DateTimeImmutable('2026-03-04 05:06:07'), 'extra' => 'x', 'nil' => null],
            ['a', 'b', 'flag', 'date', 'nil', 'missing'],
            ['a', 'b', 'nil'],
            ['flag'],
        );

        self::assertSame(['a', 'b', 'flag', 'date', 'nil', 'missing'], array_keys($row));
        self::assertSame(1, $row['a']);
        self::assertSame(2, $row['b']);
        self::assertTrue($row['flag']);
        self::assertSame('2026-03-04 05:06:07', $row['date']);
        self::assertNull($row['nil']);
        self::assertNull($row['missing']);
    }

    public function testNotificationTemplateRow(): void
    {
        $row = NotificationTemplateRepository::toRow([
            'id' => '4', 'formId' => null, 'wrapperId' => '2', 'autoText' => '0', 'includeAttachments' => 1,
            'sortOrder' => '7', 'name' => 'N', 'dropped' => true,
        ]);

        self::assertSame(NotificationTemplateRepository::ROW_COLUMNS, array_keys($row));
        self::assertSame(4, $row['id']);
        self::assertNull($row['formId']);
        self::assertSame(2, $row['wrapperId']);
        self::assertFalse($row['autoText']);
        self::assertTrue($row['includeAttachments']);
        self::assertSame(7, $row['sortOrder']);
        self::assertArrayNotHasKey('dropped', $row);
    }

    public function testIntegrationRowIncludesSlackTwigApproval(): void
    {
        $row = IntegrationRepository::toRow([
            'id' => '9', 'enabled' => 1, 'legacy' => 0, 'connectionEstablished' => null, 'allowAdvancedSlackTwig' => 1, 'metadata' => '{}',
            'dateCreated' => '2026-01-01 00:00:00',
        ]);

        self::assertSame(
            ['id', 'uid', 'enabled', 'legacy', 'connectionEstablished', 'allowAdvancedSlackTwig', 'name', 'handle', 'type', 'class', 'metadata'],
            array_keys($row),
        );
        self::assertSame(9, $row['id']);
        self::assertTrue($row['enabled']);
        self::assertFalse($row['legacy']);
        self::assertNull($row['connectionEstablished']);
        self::assertTrue($row['allowAdvancedSlackTwig']);
        self::assertSame('{}', $row['metadata']);
    }

    public function testFormFieldRowKeepsRowUid(): void
    {
        $row = FormFieldRepository::toRow([
            'id' => '3', 'formId' => '1', 'rowId' => '8', 'order' => '0', 'type' => 'T', 'rowUid' => 'abc',
        ]);

        self::assertSame(3, $row['id']);
        self::assertSame(1, $row['formId']);
        self::assertSame(8, $row['rowId']);
        self::assertSame(0, $row['order']);
        self::assertSame('abc', $row['rowUid']);
        self::assertContains('rowUid', array_keys($row));
    }
}
