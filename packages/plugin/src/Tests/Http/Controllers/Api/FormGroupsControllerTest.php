<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\FormGroupsController;

#[CoversClass(FormGroupsController::class)]
class FormGroupsControllerTest extends TestCase
{
    #[DataProvider('cardRangeProvider')]
    public function testResolveCardRange(mixed $stored, int $expected): void
    {
        $this->assertSame($expected, FormGroupsController::resolveCardRange($stored));
    }

    public static function cardRangeProvider(): iterable
    {
        yield 'null' => [null, 30];

        yield 'zero' => [0, 30];

        yield '7' => [7, 7];

        yield '90' => [90, 90];

        yield 'unsupported' => [14, 30];

        yield 'numeric string is not strict-equal' => ['7', 30];
    }

    public function testSplitArchivedReindexesBothLists(): void
    {
        $a = $this->form(1);
        $b = $this->form(2, '2026-01-01');
        $c = $this->form(3);

        [$active, $archived] = FormGroupsController::splitArchived([$a, $b, $c]);

        $this->assertSame([$a, $c], $active);
        $this->assertSame([$b], $archived);
    }

    public function testAssembleGroupsKeepsEntryOrderAndReturnsUngroupedForms(): void
    {
        $forms = [$this->form(1), $this->form(2), $this->form(3), $this->form(4)];

        $result = FormGroupsController::assembleGroups(
            [
                ['id' => 10, 'uid' => 'g-a', 'label' => 'A'],
                ['id' => 11, 'uid' => 'g-b', 'label' => 'B'],
            ],
            [
                10 => [3, 1],
                11 => [99], // archived / other-site form: kept in formIds, absent from forms
            ],
            $forms,
        );

        $this->assertSame(['g-a', 'g-b'], array_column($result['groups'], 'uid'));
        $this->assertSame([3, 1], $result['groups'][0]['formIds']);
        $this->assertSame([$forms[2], $forms[0]], $result['groups'][0]['forms']);
        $this->assertSame([99], $result['groups'][1]['formIds']);
        $this->assertSame([], $result['groups'][1]['forms']);
        $this->assertSame([$forms[1], $forms[3]], $result['remainingForms']);
    }

    public function testAssembleGroupsWithoutEntries(): void
    {
        $forms = [$this->form(1)];

        $result = FormGroupsController::assembleGroups(
            [['id' => 10, 'uid' => 'g', 'label' => 'Empty']],
            [],
            $forms,
        );

        $this->assertSame([], $result['groups'][0]['formIds']);
        $this->assertSame($forms, $result['remainingForms']);
    }

    private function form(int $id, ?string $dateArchived = null): object
    {
        return (object) ['id' => $id, 'dateArchived' => $dateArchived];
    }
}
