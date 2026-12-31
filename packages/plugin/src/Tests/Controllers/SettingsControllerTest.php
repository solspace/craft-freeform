<?php

namespace Solspace\Freeform\Tests\Controllers;

use CraftCms\Cms\User\Elements\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Cp\SettingsPageController;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

#[CoversClass(SettingsPageController::class)]
class SettingsControllerTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith(['/admin/freeform/settings/general', 'general'])]
    #[TestWith(['/admin/freeform/settings/form-behavior', 'form-behavior'])]
    #[TestWith(['/admin/freeform/settings/spam', 'spam'])]
    #[TestWith(['/admin/freeform/settings/submission-replies', 'submission-replies'])]
    #[TestWith(['/admin/freeform/native/settings/general', 'general'])]
    #[TestWith(['/admin/freeform/settings/save-settings', null])]
    public function testSettingsFormsPostToTheNativeSaveHandler(string $path, ?string $section): void
    {
        $route = $this->settingsRouter()->getRoutes()->match(Request::create($path, 'POST'));

        self::assertSame(SettingsPageController::class.'@saveSettings', $route->getActionName());
        self::assertSame($section, $route->parameter('section'));
    }

    public function testSettingsRedirectAliasDoesNotAcceptSaves(): void
    {
        $this->expectException(MethodNotAllowedHttpException::class);
        $this->settingsRouter()->getRoutes()->match(Request::create('/admin/freeform/settings/external-integrations', 'POST'));
    }

    #[TestWith(['requireMcpDestructiveConfirmation', ''])]
    #[TestWith(['allowMcpSubmissionValues', '1'])]
    #[TestWith(['headlessEnabled', '1'])]
    #[TestWith(['fillWithGet', '0'])]
    #[TestWith(['fillWithGet', '1'])]
    #[TestWith(['fillWithGet', '$FREEFORM_PREFILL'])]
    #[TestWith(['bypassSpamCheckOnLoggedInUsers', '0'])]
    #[TestWith(['bypassSpamCheckOnLoggedInUsers', '1'])]
    #[TestWith(['bypassSpamCheckOnLoggedInUsers', '$FREEFORM_SKIP_SPAM_CHECKS'])]
    #[TestWith(['defaults', ['twigAccess' => 'craft']])]
    #[TestWith(['defaults', ['twigAccess' => 'disabled']])]
    #[TestWith(['defaults', ['twigInHtml' => '0']])]
    #[TestWith(['defaults', ['twigIsolation' => '0']])]
    #[TestWith(['defaults', ['allowAdvancedHtmlBlockTwig' => '1']])]
    public function testSettingsAccessAloneCannotChangeAdminSettings(string $setting, array|string $value): void
    {
        $request = Request::create(
            '/admin/freeform/settings/save-settings',
            'POST',
            server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'],
            content: http_build_query(['settings' => [$setting => $value]]),
        );
        $settings = $this->createMock(SettingsService::class);
        $settings->method('isAllowAdminEdit')->willReturn(true);
        $settings->expects(self::never())->method('saveSettings');
        $user = $this->createStub(User::class);
        $user->method('can')->willReturn(true);
        \CraftCms\Cms\craftAuth()->setUser($user);
        app()->instance(Freeform::class, $this->createStub(Freeform::class));
        $controller = new SettingsPageController($settings);

        $this->expectException(AccessDeniedHttpException::class);
        PermissionHelper::asAuthenticatedUser(
            static fn () => $controller->saveSettings($request),
            [strtolower(Freeform::PERMISSION_SETTINGS_ACCESS)],
        );
    }

    private function settingsRouter(): Router
    {
        $router = new Router(app('events'), app());
        app()->instance('router', $router);
        $router->prefix('admin')->group(\dirname(__DIR__, 3).'/routes/cp.php');

        return $router;
    }
}
