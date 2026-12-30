<?php

namespace Solspace\Freeform\Tests\Form\Layout;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Layout\Page\Buttons\PageButtons;

#[CoversClass(PageButtons::class)]
class PageButtonsTest extends TestCase
{
    #[TestWith(['submit', false, false, [['submit']]])]
    #[TestWith(['submit', true, false, [['save', 'submit']]])]
    #[TestWith([' submit', true, true, [[''], ['save', 'back', 'submit']]])]
    #[TestWith(['submit|back|save ', true, true, [['submit', 'back', 'save'], ['']]])]
    public function testParsedLayoutIncludesEnabledButtons(string $layout, bool $save, bool $back, array $expected): void
    {
        $buttons = $this->createPartialMock(PageButtons::class, ['getLayout', 'isSave', 'isBack']);
        $buttons->method('getLayout')->willReturn($layout);
        $buttons->method('isSave')->willReturn($save);
        $buttons->method('isBack')->willReturn($back);

        self::assertSame($expected, $buttons->getParsedLayout());
    }
}
