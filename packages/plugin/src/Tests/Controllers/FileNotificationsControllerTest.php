<?php

namespace Solspace\Freeform\Tests\Controllers;

use Illuminate\Filesystem\Filesystem;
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

    public function testSharedSaveCreatesAFileWithoutReplacingAnotherTemplate(): void
    {
        $directory = sys_get_temp_dir().'/freeform-shared-template-'.bin2hex(random_bytes(8));
        mkdir($directory);

        try {
            $settings = $this->createStub(Settings::class);
            $settings->emailTemplateMethod = Settings::EMAIL_TEMPLATE_METHOD_ALL;
            $settings->emailTemplateStorageType = Settings::EMAIL_TEMPLATE_STORAGE_TYPE_BOTH;
            $settings->allowFileTemplateEdit = true;
            $settings->method('getAbsoluteEmailTemplateDirectory')->willReturn($directory);

            $settingsService = $this->createConfiguredStub(SettingsService::class, ['getSettingsModel' => $settings]);
            $plugin = $this->createStub(Freeform::class);
            $plugin->method('__get')->willReturnMap([['settings', $settingsService]]);
            $plugin->method('settings')->willReturn($settingsService);
            app()->instance(Freeform::class, $plugin);

            $payload = [
                'storage' => 'files',
                'name' => 'Example template',
                'fromName' => 'Freeform',
                'fromEmail' => 'sender@example.test',
                'subject' => 'Example',
                'handle' => 'example',
                'bodyHtml' => '<p>Example body</p>',
                'autoText' => true,
            ];
            $save = static function (array $post): array {
                $request = Request::create(
                    '/admin/freeform/notifications/shared/save',
                    'POST',
                    server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
                    content: http_build_query($post),
                );

                return (new NotificationsPageController())->sharedSave($request)->getData(true);
            };

            self::assertSame(['.', '..'], scandir($directory));
            self::assertTrue($save($payload)['success']);
            $path = $directory.'/example.twig';
            self::assertStringContainsString('<p>Example body</p>', file_get_contents($path));

            $payload['bodyHtml'] = '<p>Different body</p>';
            self::assertFalse($save($payload)['success']);
            self::assertStringContainsString('<p>Example body</p>', file_get_contents($path));

            $settings->allowFileTemplateEdit = false;
            $this->expectException(AccessDeniedHttpException::class);
            $save($payload);
        } finally {
            (new Filesystem())->deleteDirectory($directory);
        }
    }
}
