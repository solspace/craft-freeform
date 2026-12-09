<?php

namespace Solspace\Freeform\Tests\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Http\Controllers\Cp\RepeaterController;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(RepeaterController::class)]
class RepeaterControllerTest extends TestCase
{
    use UsesCraft6Container;

    public function testResolvesOnlyTheReferencedRepeaterAndDisablesCaching(): void
    {
        $repeater = $this->createMock(RepeaterField::class);
        $repeater->method('getUid')->willReturn('attendees-uid');
        $repeater->expects(self::exactly(2))->method('generateFakerValues')
            ->willReturnOnConsecutiveCalls(['name-uid' => 'Alex'], ['name-uid' => 'Sam'])
        ;
        $layout = new FormLayout();
        $layout->getFields()->add($repeater);
        $form = $this->createMock(Form::class);
        $form->method('getLayout')->willReturn($layout);
        $forms = $this->createMock(FormsService::class);
        $forms->expects(self::exactly(2))->method('getFormById')->with(12, 'demo')->willReturn($form);

        $controller = new RepeaterController();
        $token = Crypt::encryptString(json_encode([
            'purpose' => RepeaterField::SAMPLE_TOKEN_PURPOSE,
            'formId' => 12,
            'site' => 'demo',
            'fieldUid' => 'attendees-uid',
        ], \JSON_THROW_ON_ERROR));
        $request = Request::create('/freeform/repeater/sample-values', 'GET', ['sampleToken' => $token]);
        $first = $controller->sampleValues($request, $forms);
        $second = $controller->sampleValues($request, $forms);

        self::assertSame(['name-uid' => 'Alex'], $first->getData(true)['values']);
        self::assertSame(['name-uid' => 'Sam'], $second->getData(true)['values']);
        self::assertSame('no-store, private', $second->headers->get('Cache-Control'));
    }

    public function testRejectsUntrustedReferencesBeforeLookingUpAnyForm(): void
    {
        $forms = $this->createMock(FormsService::class);
        $forms->expects(self::never())->method('getFormById');
        $request = Request::create('/freeform/repeater/sample-values', 'GET', ['sampleToken' => 'untrusted']);

        $this->expectException(NotFoundHttpException::class);
        (new RepeaterController())->sampleValues($request, $forms);
    }
}
