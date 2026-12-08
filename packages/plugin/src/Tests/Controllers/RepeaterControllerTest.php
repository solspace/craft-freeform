<?php

namespace Solspace\Freeform\Tests\Controllers;

use craft\services\Security;
use craft\web\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\controllers\RepeaterController;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Services\FormsService;
use yii\helpers\Json;
use yii\web\NotFoundHttpException;
use yii\web\Response;

#[CoversClass(RepeaterController::class)]
class RepeaterControllerTest extends TestCase
{
    private mixed $previousApp;

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
    }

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

        $controller = $this->controller($forms);
        $security = new Security();
        $token = base64_encode($security->encryptByKey(
            Json::encode(['formId' => 12, 'site' => 'demo', 'fieldUid' => 'attendees-uid']),
            info: RepeaterField::SAMPLE_TOKEN_PURPOSE,
        ));
        $first = $controller->actionSampleValues(sampleToken: $token);
        $second = $controller->actionSampleValues(sampleToken: $token);

        self::assertSame(['name-uid' => 'Alex'], (array) $first->data['values']);
        self::assertSame(['name-uid' => 'Sam'], (array) $second->data['values']);
        self::assertSame('no-store, private', $second->getHeaders()->get('Cache-Control'));
    }

    public function testRejectsUntrustedReferencesBeforeLookingUpAnyForm(): void
    {
        $forms = $this->createMock(FormsService::class);
        $forms->expects(self::never())->method('getFormById');
        $controller = $this->controller($forms);

        $this->expectException(NotFoundHttpException::class);
        $controller->actionSampleValues(base64_encode(str_repeat('a', 256)));
    }

    private function controller(FormsService $forms): RepeaterController
    {
        $this->previousApp = \Craft::$app;
        \Craft::$app = new class {
            public function getSecurity(): Security
            {
                return new Security();
            }

            public function getConfig(): object
            {
                return new class {
                    public function getGeneral(): object
                    {
                        return (object) ['securityKey' => str_repeat('k', 32), 'blowfishHashCost' => 13];
                    }
                };
            }
        };

        $controller = $this->getMockBuilder(RepeaterController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getFormsService', 'asJson'])
            ->getMock()
        ;
        $controller->method('getFormsService')->willReturn($forms);
        $controller->method('asJson')->willReturnCallback(static fn ($data) => new Response(['data' => $data, 'charset' => 'UTF-8']));
        $request = $this->createMock(Request::class);
        $request->method('getIsGet')->willReturn(true);
        $controller->request = $request;

        return $controller;
    }
}
