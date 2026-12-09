<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Dashboard\Dashboard;
use CraftCms\Cms\Support\Facades\HtmlStack;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Services\FormDashboardWidgetsService;
use Solspace\Freeform\Widgets\Pro\RecentWidget;
use Solspace\Freeform\Widgets\QuickFormWidget;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP: dashboard widget body refresh.
 *
 * Port of Yii `WidgetsController::actionRefresh`. {@see Dashboard} + {@see HtmlStack}
 * head/body drains after `getBodyHtml()`.
 */
final class WidgetsRefreshController
{
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FormDashboardWidgetsService $formDashboardWidgets,
    ) {}

    public function refresh(Request $request): JsonResponse
    {
        $post = $this->body($request);
        if ([] === $post) {
            $post = $request->all();
        }

        $widgetId = filter_var($post['widgetId'] ?? null, \FILTER_VALIDATE_INT);
        if (false === $widgetId) {
            throw new BadRequestHttpException('A widget ID is required.');
        }

        try {
            $widget = $widgetId < 0
                ? $this->formDashboardWidgets->findWidgetById($widgetId)
                : app(Dashboard::class)->getWidgetById($widgetId);
        } catch (ModelNotFoundException) {
            throw new NotFoundHttpException('Widget not found.');
        }
        if (!$widget instanceof RecentWidget && !$widget instanceof QuickFormWidget) {
            throw new NotFoundHttpException('Widget not found.');
        }

        $formId = $post['formId'] ?? null;
        if ($widget instanceof RecentWidget && null !== $formId) {
            if ('' !== $formId && false === filter_var($formId, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                throw new BadRequestHttpException('Invalid form filter.');
            }

            $widget->setFormFilter('' === $formId ? null : (int) $formId);
        }

        return $this->jsonPayload([
            'html' => $widget->getBodyHtml(),
            'headHtml' => HtmlStack::headHtml(),
            'bodyHtml' => HtmlStack::bodyHtml(),
        ]);
    }
}
