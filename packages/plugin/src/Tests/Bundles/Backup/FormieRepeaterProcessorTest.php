<?php

namespace Solspace\Freeform\Tests\Bundles\Backup;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Backup\Export\FormieV3\Fields\Processors\RepeaterProcessor;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;

/**
 * @coversNothing
 */
class FormieRepeaterProcessorTest extends TestCase
{
    #[TestWith([['addLabel' => 'Add attendee'], 'Add attendee'])]
    #[TestWith([['addRowLabel' => 'Add guest'], 'Add guest'])]
    #[TestWith([['addLabel' => 'Add attendee', 'addRowLabel' => 'Add guest'], 'Add attendee'])]
    #[TestWith([[], 'Add item'])]
    public function testMapsAddButtonLabel(array $settings, string $expected): void
    {
        $source = (object) (['handle' => 'attendees'] + $settings);
        $field = (new RepeaterProcessor())->process($source, 'form-uid', 0);

        self::assertSame(RepeaterField::class, $field->type);
        self::assertSame($expected, $field->metadata['addLabel']);
    }
}
