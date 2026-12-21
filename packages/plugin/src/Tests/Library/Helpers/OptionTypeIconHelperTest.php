<?php

namespace Solspace\Freeform\Tests\Library\Helpers;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Fields\Properties\Options\Elements\Types\Users\Users;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\Countries\Countries;
use Solspace\Freeform\Library\Helpers\OptionTypeIconHelper;
use Solspace\Freeform\Services\FormIconService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(OptionTypeIconHelper::class)]
class OptionTypeIconHelperTest extends TestCase
{
    use UsesCraft6Container;

    public function testGetSvgResolvesElementsAndPredefinedTypesWithoutTypeError(): void
    {
        $icons = $this->createMock(FormIconService::class);
        $icons->expects(self::exactly(2))
            ->method('getSvg')
            ->willReturnMap([
                ['user-group', '<svg data-icon="user-group"></svg>'],
                ['earth-americas', '<svg data-icon="earth-americas"></svg>'],
            ])
        ;
        app()->instance(FormIconService::class, $icons);

        self::assertSame('<svg data-icon="user-group"></svg>', OptionTypeIconHelper::getSvg(Users::class));
        self::assertSame('<svg data-icon="earth-americas"></svg>', OptionTypeIconHelper::getSvg(Countries::class));
        self::assertNull(OptionTypeIconHelper::getSvg('Not\An\OptionType'));
    }
}
