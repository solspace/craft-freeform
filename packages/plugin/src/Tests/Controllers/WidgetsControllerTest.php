<?php

namespace Solspace\Freeform\Tests\Controllers;

use CraftCms\Cms\Dashboard\Dashboard;
use CraftCms\Cms\Support\Facades\HtmlStack;
use CraftCms\Cms\View\HtmlStack as HtmlStackService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Cp\WidgetsRefreshController;
use Solspace\Freeform\Services\FormDashboardWidgetsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Solspace\Freeform\Widgets\Pro\LinearChartsWidget;
use Solspace\Freeform\Widgets\Pro\RecentWidget;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(WidgetsRefreshController::class)]
class WidgetsControllerTest extends TestCase
{
    use UsesCraft6Container;

    public function testRefreshUsesTheUserScopedWidgetLookupAndReturnsFreshMarkup(): void
    {
        $widget = $this->getMockBuilder(RecentWidget::class)->disableOriginalConstructor()->onlyMethods(['getBodyHtml'])->getMock();
        $widget->expects(self::once())->method('getBodyHtml')->willReturn('<div>Fresh submissions</div>');

        $response = $this->controller($widget)->refresh($this->request(['widgetId' => 33]));
        self::assertSame('<div>Fresh submissions</div>', $response->getData(true)['html']);
        self::assertArrayHasKey('headHtml', $response->getData(true));
        self::assertArrayHasKey('bodyHtml', $response->getData(true));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    public function testAWidgetNotOwnedByTheUserIsNotRendered(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->controller(null)->refresh($this->request(['widgetId' => 33]));
    }

    public function testUnrelatedWidgetTypesCannotBeRendered(): void
    {
        $widget = $this->getMockBuilder(LinearChartsWidget::class)->disableOriginalConstructor()->onlyMethods(['getBodyHtml'])->getMock();
        $widget->expects(self::never())->method('getBodyHtml');
        $this->expectException(NotFoundHttpException::class);
        $this->controller($widget)->refresh($this->request(['widgetId' => 33]));
    }

    public function testRefreshPassesASelectedFormToTheWidget(): void
    {
        $widget = $this->getMockBuilder(RecentWidget::class)->disableOriginalConstructor()->onlyMethods(['getBodyHtml', 'setFormFilter'])->getMock();
        $widget->expects(self::once())->method('setFormFilter')->with(200);
        $widget->method('getBodyHtml')->willReturn('<div>Selected form</div>');
        $this->controller($widget)->refresh($this->request(['widgetId' => 33, 'formId' => '200']));
    }

    public function testClearingTheFilterReturnsToAllConfiguredForms(): void
    {
        $widget = $this->getMockBuilder(RecentWidget::class)->disableOriginalConstructor()->onlyMethods(['getBodyHtml', 'setFormFilter'])->getMock();
        $widget->expects(self::once())->method('setFormFilter')->with(null);
        $widget->method('getBodyHtml')->willReturn('<div>All forms</div>');
        $this->controller($widget)->refresh($this->request(['widgetId' => 33, 'formId' => '']));
    }

    public function testMalformedFormFilterIsRejectedBeforeRendering(): void
    {
        $widget = $this->getMockBuilder(RecentWidget::class)->disableOriginalConstructor()->onlyMethods(['getBodyHtml'])->getMock();
        $widget->expects(self::never())->method('getBodyHtml');
        $this->expectException(BadRequestHttpException::class);
        $this->controller($widget)->refresh($this->request(['widgetId' => 33, 'formId' => ['200']]));
    }

    private function request(array $body): Request
    {
        return Request::create('/admin/freeform/widgets/refresh', 'POST', $body, [], [], [
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
            'HTTP_ACCEPT' => 'application/json',
        ]);
    }

    private function controller(?object $widget): WidgetsRefreshController
    {
        $dashboard = $this->createMock(Dashboard::class);
        if (null === $widget) {
            $dashboard->expects(self::once())->method('getWidgetById')->with(33)->willThrowException(new ModelNotFoundException());
        } else {
            $dashboard->expects(self::once())->method('getWidgetById')->with(33)->willReturn($widget);
        }
        app()->instance(Dashboard::class, $dashboard);
        app()->instance(HtmlStackService::class, $this->createStub(HtmlStackService::class));
        HtmlStack::clearResolvedInstances();

        return new WidgetsRefreshController($this->createStub(FormDashboardWidgetsService::class));
    }
}
