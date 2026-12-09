<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\FormDashboardWidgetsViewsController;
use Solspace\Freeform\Services\FormDashboardWidgetsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(FormDashboardWidgetsViewsController::class)]
class FormDashboardWidgetsViewsControllerTest extends TestCase
{
    use UsesCraft6Container;

    public function testBodyRouteLooksUpTheRequestedWidget(): void
    {
        $uid = 'caf5c1c3-da81-460b-bc9c-bc688699fa63';
        $widgets = $this->createMock(FormDashboardWidgetsService::class);
        $widgets->expects(self::once())->method('requireAccess')->with(2);
        $widgets->expects(self::once())->method('getItem')->with(2, $uid)
            ->willThrowException(new NotFoundHttpException())
        ;

        $this->expectException(NotFoundHttpException::class);
        $this->runRoute(Request::create('/admin/freeform/api/native/forms/widgets/'.$uid.'/body?siteId=2'), $widgets);
    }

    public function testEditorPostChecksAccessForTheSubmittedSite(): void
    {
        $widgets = $this->createMock(FormDashboardWidgetsService::class);
        $widgets->expects(self::once())->method('requireAccess')->with(2)
            ->willThrowException(new AccessDeniedHttpException())
        ;

        $this->expectException(AccessDeniedHttpException::class);
        $this->runRoute(Request::create(
            '/admin/freeform/api/native/forms/widgets/editor',
            'POST',
            server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'],
            content: 'siteId=2&type=recent',
        ), $widgets);
    }

    private function runRoute(Request $request, FormDashboardWidgetsService $widgets): void
    {
        $router = new Router(app('events'), app());
        app()->instance('router', $router);
        app()->instance('request', $request);
        app()->instance(FormDashboardWidgetsService::class, $widgets);
        $router->prefix('admin')->group(\dirname(__DIR__, 5).'/routes/cp.php');

        $router->getRoutes()->match($request)->run();
    }
}
