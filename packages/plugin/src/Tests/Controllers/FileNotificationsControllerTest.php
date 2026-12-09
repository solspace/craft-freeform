<?php

namespace Solspace\Freeform\Tests\Controllers;

use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Cp\NotificationsPageController;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\Notifications\NotificationFilesService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[CoversClass(NotificationsPageController::class)]
class FileNotificationsControllerTest extends TestCase
{
    use UsesCraft6Container;

    public function testSaveRequiresFileTemplateEditingToBeEnabled(): void
    {
        $settings = $this->createStub(Settings::class);
        $settings->allowFileTemplateEdit = false;
        $settingsService = $this->createConfiguredStub(SettingsService::class, ['getSettingsModel' => $settings]);
        $plugin = $this->createStub(Freeform::class);
        $plugin->method('__get')->willReturnMap([['settings', $settingsService]]);
        app()->instance(Freeform::class, $plugin);
        app()->bind(NotificationFilesService::class, static fn () => self::fail('File templates must not be accessed when editing is disabled.'));

        $this->expectException(AccessDeniedHttpException::class);
        (new NotificationsPageController())->filesSave(Request::create('/admin/freeform/notifications/files/save', 'POST'));
    }
}
