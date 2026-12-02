<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Concerns\TranslatesYiiExceptions;
use Solspace\Freeform\Services\FormDashboardWidgetsService;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Native Craft 6 CP endpoints — dashboard widget writes.
 *
 *  `POST freeform/api/native/forms/widgets/layout` → {@see self::layout()} body `{siteId, placements[]}`
 *  `POST freeform/api/native/forms/widgets/remove` → {@see self::remove()} body `{siteId, uid}`
 *
 * Mirror Yii {@see \Solspace\Freeform\controllers\api\FormDashboardWidgetsController::actionLayout()} /
 * `actionRemove()` (including its `beforeAction`: `siteId` from query **or** body, Pro + `FORMS_ACCESS` +
 * editable-site gate through {@see FormDashboardWidgetsService::requireAccess()}). Both answer `{"success": true}`.
 *
 * **Not ported:** `editor` / `{uid}/body` (Yii-rendered Twig, see).
 * Widgets are still Craft `Widget` components stored as user preferences; the service throws
 * `yii\web\HttpException`s which are re-thrown as Symfony exceptions here.
 */
final class FormDashboardWidgetsMutationsController
{
    use ReadsRequestBody;
    use RespondsWithSerializedJson;
    use TranslatesYiiExceptions;

    public const MAX_PLACEMENTS = 30;

    public function __construct(
        private readonly FormDashboardWidgetsService $widgets,
    ) {}

    public function layout(Request $request): JsonResponse
    {
        $body = $this->body($request);
        $siteId = $this->authorizedSiteId($request, $body);

        $placements = self::parsePlacements($body['placements'] ?? null);
        $this->translatingYiiExceptions(fn () => $this->widgets->updateLayout($siteId, $placements));

        return $this->jsonPayload(['success' => true]);
    }

    public function remove(Request $request): JsonResponse
    {
        $body = $this->body($request);
        $siteId = $this->authorizedSiteId($request, $body);

        $uid = self::parseUid($body['uid'] ?? null);
        $this->translatingYiiExceptions(fn () => $this->widgets->remove($siteId, $uid));

        return $this->jsonPayload(['success' => true]);
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws BadRequestHttpException
     */
    public static function parsePlacements(mixed $placements): array
    {
        if (!\is_array($placements) || \count($placements) > self::MAX_PLACEMENTS || array_filter($placements, static fn ($value) => !\is_array($value))) {
            throw new BadRequestHttpException('Invalid widget layout.');
        }

        return array_values($placements);
    }

    /**
     * A missing uid is "Missing required parameter" in Yii (`getRequiredBodyParam`); both are 400.
     *
     * @throws BadRequestHttpException
     */
    public static function parseUid(mixed $uid): string
    {
        if (null === $uid) {
            throw new BadRequestHttpException('Missing required parameter uid');
        }

        if (!\is_string($uid)) {
            throw new BadRequestHttpException('Invalid widget.');
        }

        return $uid;
    }

    /**
     * Yii `getParam('siteId')`: query string first, then the body.
     *
     * @param array<int|string, mixed> $body
     */
    public static function resolveSiteId(?string $query, array $body): int
    {
        return FormDashboardWidgetsController::parseSiteId($query ?? $body['siteId'] ?? null);
    }

    /**
     * @param array<int|string, mixed> $body
     */
    private function authorizedSiteId(Request $request, array $body): int
    {
        $query = $request->query('siteId');
        $siteId = self::resolveSiteId(\is_string($query) ? $query : null, $body);

        $this->translatingYiiExceptions(fn () => $this->widgets->requireAccess($siteId));

        return $siteId;
    }
}
