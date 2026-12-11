<?php

namespace Solspace\Freeform\Tests\Controllers;

use craft\web\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\controllers\notifications\FilesController;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\SettingsService;
use yii\web\ForbiddenHttpException;

#[CoversClass(FilesController::class)]
class FileNotificationsControllerTest extends TestCase
{
    public function testSaveRequiresFileTemplateEditingToBeEnabled(): void
    {
        $request = $this->createStub(Request::class);
        $request->method('getIsPost')->willReturn(true);
        $settings = $this->createStub(Settings::class);
        $settings->allowFileTemplateEdit = false;
        $settingsService = $this->createStub(SettingsService::class);
        $settingsService->method('getSettingsModel')->willReturn($settings);
        $controller = $this->getMockBuilder(FilesController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getSettingsService', 'getService'])
            ->getMock()
        ;
        $controller->request = $request;
        $controller->method('getSettingsService')->willReturn($settingsService);
        $controller->expects(self::never())->method('getService');

        $this->expectException(ForbiddenHttpException::class);
        $controller->actionSave();
    }
}
