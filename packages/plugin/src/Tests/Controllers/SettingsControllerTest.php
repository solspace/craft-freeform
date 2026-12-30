<?php

namespace Solspace\Freeform\Tests\Controllers;

use craft\config\GeneralConfig;
use craft\services\Config;
use craft\web\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\controllers\SettingsController;
use Solspace\Freeform\Library\DataObjects\Form\Defaults\Defaults;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\SettingsService;
use yii\web\ForbiddenHttpException;

#[CoversClass(SettingsController::class)]
class SettingsControllerTest extends TestCase
{
    #[TestWith([['requireMcpDestructiveConfirmation' => '']])]
    #[TestWith([['allowMcpDestructiveActionsWithoutConfirmation' => '1']])]
    #[TestWith([['allowMcpDestructiveActionsWithoutConfirmation' => '']])]
    #[TestWith([['allowMcpSubmissionValues' => '1']])]
    #[TestWith([['headlessEnabled' => '1']])]
    #[TestWith([['allowFileTemplateEdit' => '1']])]
    #[TestWith([['allowFileTemplateEdit' => '0']])]
    #[TestWith([['allowedUploadVolumes' => '*']])]
    #[TestWith([['allowedUploadVolumes' => ['forms']]])]
    #[TestWith([['allowedUploadVolumes' => '']])]
    #[TestWith([['classicUploadMaxFiles' => '600']])]
    #[TestWith([['classicUploadMaxMiB' => '2048']])]
    #[TestWith([['defaults' => ['allowAdvancedHtmlBlockTwig' => '1']]])]
    #[TestWith([['defaults' => ['allowAdvancedHtmlBlockTwig' => '']]])]
    #[TestWith([['defaults' => ['twigInHtml' => '1']]])]
    #[TestWith([['defaults' => ['twigInHtml' => '']]])]
    public function testSettingsAccessAloneCannotChangeAdminSettings(array $posted): void
    {
        $settings = $this->createMock(SettingsService::class);
        $settings->expects(self::never())->method('saveSettings');

        $this->expectException(ForbiddenHttpException::class);
        $this->expectExceptionMessage('User is not permitted to perform this action.');
        $this->saveSettings($posted, $settings);
    }

    public function testAdminCanChangeUploadSettings(): void
    {
        $posted = ['allowedUploadVolumes' => ['forms'], 'classicUploadMaxFiles' => '600', 'classicUploadMaxMiB' => '2048'];
        $settings = $this->createMock(SettingsService::class);
        $settings->method('getSettingsModel')->willReturn($this->createStub(Settings::class));
        $settings->expects(self::once())->method('saveSettings')
            ->with($posted)
            ->willThrowException(new \RuntimeException('Request reached settings save.'))
        ;

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Request reached settings save.');
        $this->saveSettings($posted, $settings, true);
    }

    #[TestWith([false, ['previewHtml' => '1', 'twigIsolation' => '']])]
    #[TestWith([true, ['previewHtml' => '', 'twigIsolation' => '1']])]
    public function testSavingOtherFormBuilderSettingsPreservesAdvancedTwig(bool $enabled, array $postedDefaults): void
    {
        $settings = $this->createMock(SettingsService::class);
        $model = $this->createStub(Settings::class);
        $model->defaults = $this->createStub(Defaults::class);
        $model->defaults->twigInHtml = true;
        $model->defaults->allowAdvancedHtmlBlockTwig = $enabled;
        $settings->method('getSettingsModel')->willReturn($model);
        $expected = ['previewHtml' => $postedDefaults['previewHtml'], 'twigInHtml' => true, 'allowAdvancedHtmlBlockTwig' => $enabled];
        $settings->expects(self::once())->method('saveSettings')
            ->with(['defaults' => $expected])
            ->willThrowException(new \RuntimeException('Request reached settings save.'))
        ;

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Request reached settings save.');
        $this->saveSettings(['defaults' => $postedDefaults], $settings);
    }

    private function saveSettings(array $posted, SettingsService $settings, bool $admin = false): void
    {
        $request = $this->createStub(Request::class);
        $request->method('getIsPost')->willReturn(true);
        $request->method('getIsCpRequest')->willReturn(true);
        $request->method('post')->willReturn($posted);
        $settings->method('isAllowAdminEdit')->willReturn(true);
        $config = $this->createStub(Config::class);
        $config->method('getGeneral')->willReturn(GeneralConfig::create()->allowAdminChanges(true));
        $controller = $this->getMockBuilder(SettingsController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getSettingsService'])
            ->getMock()
        ;
        $controller->request = $request;
        $controller->method('getSettingsService')->willReturn($settings);
        $previousApp = \Craft::$app;
        \Craft::$app = new class($request, $config, $admin) {
            public function __construct(public Request $request, private Config $config, private bool $admin) {}

            public function getConfig(): Config
            {
                return $this->config;
            }

            public function getUser(): object
            {
                return new class($this->admin) {
                    public function __construct(private bool $admin) {}

                    public function getIsAdmin(): bool
                    {
                        return $this->admin;
                    }

                    public function getIsGuest(): bool
                    {
                        return false;
                    }

                    public function checkPermission(string $permission): bool
                    {
                        return true;
                    }
                };
            }
        };

        try {
            $controller->actionSaveSettings();
        } finally {
            \Craft::$app = $previousApp;
        }
    }
}
