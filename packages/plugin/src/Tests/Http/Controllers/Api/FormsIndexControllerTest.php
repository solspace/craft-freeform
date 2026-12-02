<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Http\Controllers\Api\FormsIndexController;

#[CoversClass(FormsIndexController::class)]
class FormsIndexControllerTest extends TestCase
{
    public function testToPayloadMapsFormFields(): void
    {
        $form = $this->createMock(Form::class);
        $form->method('getId')->willReturn(7);
        $form->method('getUid')->willReturn('uid-7');
        $form->method('getName')->willReturn('Contact');
        $form->method('getHandle')->willReturn('contact');

        $this->assertSame(
            [[
                'id' => 7,
                'uid' => 'uid-7',
                'name' => 'Contact',
                'handle' => 'contact',
            ]],
            FormsIndexController::toPayload([$form])
        );
    }
}
