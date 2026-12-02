<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Dashboard\Contracts\WidgetInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Services\ActivityHealthService;
use Solspace\Freeform\Services\FormDashboardWidgetsService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Widgets\Pro\ActivityHealthWidget;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Native Craft 6 CP endpoint — dashboard widgets list.
 * Legacy Yii: `GET freeform/api/forms/widgets?siteId=…`.
 *
 * **Not ported:** `layout` / `remove` (POST writes), `editor` / `body` (render Twig templates via the Yii view).
 * Dependencies: widgets are stored as user preferences (identity / preference store),
 * widget classes are Craft `Widget` components, and `SitesHelper` editable sites →.
 */
final class FormDashboardWidgetsController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FormDashboardWidgetsService $widgets,
        private readonly SettingsService $settings,
        private readonly ActivityHealthService $activityHealth,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $siteId = self::parseSiteId($request->input('siteId'));
        $this->requireAccess($siteId);

        $style = $this->settings->getSettingsModel()->getEffectiveLoggingStyle();
        $canSeeActivityHealth = ActivityHealthService::canAccess();

        $items = [];
        foreach ($this->widgets->getItems($siteId) as $item) {
            if ('activity-health' === $item['type'] && !$canSeeActivityHealth) {
                continue;
            }

            try {
                $widget = $this->widgets->createWidget($siteId, $item);
                $metadata = array_diff_key($item, ['settings' => true]) + [
                    'title' => $widget->getTitle(),
                    'replacesBanner' => $widget instanceof ActivityHealthWidget && (bool) $widget->replaceBanner,
                ];
                if ($widget instanceof ActivityHealthWidget) {
                    $metadata['navigation'] = $this->activityHealth->navigation((int) $widget->days);
                }

                $items[] = $metadata;
            } catch (\Throwable) {
                // Settings remain stored if access is temporarily lost.
            }
        }

        return $this->jsonPayload([
            'items' => $items,
            'types' => self::typesPayload($this->widgets->getAvailableTypes($style)),
        ]);
    }

    /**
     * @param array<string, class-string<WidgetInterface>> $types
     *
     * @return list<array{type: string, name: string}>
     */
    public static function typesPayload(array $types): array
    {
        return array_map(
            static fn (string $type, string $class) => ['type' => $type, 'name' => $class::displayName()],
            array_keys($types),
            array_values($types),
        );
    }

    /**
     * @throws BadRequestHttpException
     */
    public static function parseSiteId(mixed $value): int
    {
        $id = filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) {
            throw new BadRequestHttpException('Invalid site.');
        }

        return $id;
    }

    private function requireAccess(int $siteId): void
    {
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_ACCESS)) {
            throw new AccessDeniedHttpException('User is not permitted to perform this action');
        }

        if (!Freeform::getInstance()->isPro() || !\in_array($siteId, SitesHelper::getEditableSiteIds(), true)) {
            throw new AccessDeniedHttpException('Widgets are not available for this site.');
        }
    }
}
