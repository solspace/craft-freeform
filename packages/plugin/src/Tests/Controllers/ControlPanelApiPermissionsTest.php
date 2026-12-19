<?php

namespace Solspace\Freeform\Tests\Controllers;

use CraftCms\Cms\User\Elements\User;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Fields\Types\FieldTypesProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Api\Fields\FieldTypeGroupsController;
use Solspace\Freeform\Http\Controllers\Api\FormLayoutController;
use Solspace\Freeform\Http\Controllers\Api\Forms\FormWizardController;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\FormPreviewService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\FormWizardService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(FieldTypeGroupsController::class)]
#[CoversClass(FormLayoutController::class)]
#[CoversClass(FormWizardController::class)]
class ControlPanelApiPermissionsTest extends TestCase
{
    use UsesCraft6Container;

    public function testAutosuggestRouteExistsOnlyUnderTheControlPanel(): void
    {
        $router = $this->registerRoutes();
        $this->expectException(NotFoundHttpException::class);
        $router->getRoutes()->match(Request::create('/freeform/api/native/autosuggest/env'));
    }

    public function testControlPanelApiRequiresFreeformPluginAccess(): void
    {
        $route = $this->registerRoutes()->getRoutes()->match(Request::create('/admin/freeform/api/native/autosuggest/env'));

        self::assertContains('can:accessPlugin-freeform', $route->gatherMiddleware());
    }

    #[TestWith([42, true])]
    #[TestWith([84, false])]
    public function testFormLayoutRequiresPermissionForRequestedForm(int $formId, bool $hasFormPermission): void
    {
        $this->authenticate([]);
        $permissions = [strtolower(PermissionHelper::prepareNestedPermission(Freeform::PERMISSION_FORMS_ACCESS, 42))];
        $forms = $this->createMock(FormsService::class);
        $forms->expects($hasFormPermission ? self::once() : self::never())->method('getFormById')->willReturn(null);
        $controller = new FormLayoutController($forms);

        $this->expectException($hasFormPermission ? NotFoundHttpException::class : AccessDeniedHttpException::class);
        PermissionHelper::asAuthenticatedUser(static fn () => $controller($formId), $permissions);
    }

    public function testDelegatedFormEditorCannotChangeGlobalFieldGroups(): void
    {
        $permissions = [
            strtolower(Freeform::PERMISSION_FORMS_ACCESS),
            strtolower(PermissionHelper::prepareNestedPermission(Freeform::PERMISSION_FORMS_MANAGE, 42)),
        ];
        $this->authenticate($permissions);
        $controller = new FieldTypeGroupsController($this->createStub(FieldTypesProvider::class));
        $request = Request::create('/admin/freeform/api/native/fields/groups', 'POST');

        $this->expectException(AccessDeniedHttpException::class);
        PermissionHelper::asAuthenticatedUser(static fn () => $controller->store($request), $permissions);
    }

    public function testQuickSetupStartingPointUsesItsOwnNativeEndpoint(): void
    {
        $request = Request::create('/admin/freeform/api/native/forms/wizard/create-starting-point', 'POST');
        $route = $this->registerRoutes()->getRoutes()->match($request);

        self::assertSame(FormWizardController::class.'@createStartingPoint', $route->getActionName());
        self::assertContains('can:accessPlugin-freeform', $route->gatherMiddleware());
    }

    public function testQuickSetupStartingPointRespectsTheSettingBeforeCreatingAForm(): void
    {
        $permissions = [Freeform::PERMISSION_FORMS_CREATE];
        $this->authenticate($permissions);
        $wizard = $this->createMock(FormWizardService::class);
        $wizard->expects(self::once())->method('canUseQuickSetupStartingPoints')->willReturn(false);
        $wizard->expects(self::never())->method('create');

        $token = '123e4567-e89b-12d3-a456-426614174000';
        $lock = $this->createMock(Lock::class);
        $lock->expects(self::once())->method('get')->willReturn(true);
        $lock->expects(self::once())->method('release')->willReturn(true);
        $key = FormWizardController::idempotencyKey((int) \CraftCms\Cms\craftAuth()->id(), $token);
        Cache::shouldReceive('lock')->with($key, 10)->once()->andReturn($lock);
        Cache::shouldReceive('get')->with($key)->once()->andReturn(null);

        $request = Request::create(
            '/admin/freeform/api/native/forms/wizard/create-starting-point',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['requestToken' => $token]),
        );
        $controller = new FormWizardController(
            $wizard,
            $this->createStub(FormPreviewService::class),
            $this->createStub(FormsService::class),
        );
        $response = PermissionHelper::asAuthenticatedUser(
            static fn () => $controller->createStartingPoint($request),
            $permissions,
        );

        self::assertSame(400, $response->getStatusCode());
    }

    private function authenticate(array $permissions): void
    {
        $user = $this->createStub(User::class);
        $user->method('can')->willReturnCallback(static fn (string $permission): bool => \in_array($permission, $permissions, true));
        \CraftCms\Cms\craftAuth()->setUser($user);
    }

    private function registerRoutes(): Router
    {
        $router = new Router(app('events'), app());
        app()->instance('router', $router);
        $router->prefix('admin')->group(\dirname(__DIR__, 3).'/routes/cp.php');

        return $router;
    }
}
