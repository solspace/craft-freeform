<?php

namespace Solspace\Freeform\Http\Controllers\Api\Forms;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PreviewState;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Services\FormPreviewService;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoint — render a form preview into an isolated document.
 * `POST freeform/api/native/forms/{id}/preview` (`values`, `page`, `advance`, `templateOverride`).
 *
 * The controller is a thin port of Yii `api/FormsController::actionPreview()`: preview-tab limited-user gate,
 * per-form `FORMS_MANAGE`, 404 for a missing / archived form (current CP page site), then the unchanged
 * {@see FormPreviewService::render()} — which already owns the isolated-asset rendering, so the "Yii view
 * heavy" part is **not** duplicated here. An `\InvalidArgumentException` from validation / rendering is a 400.
 *
 * Dependencies: (inside the service): `Craft app->getView()` page rendering + asset-bundle isolation
 * (the `HtmlStack` swap is already Craft 6 aware) and `Craft app->getRequest()->getCsrfToken()` scrubbing →.
 * Unverified against a CP session with a real preview render — smoke on `dev/craft-6` before relying on it.
 */
final class FormPreviewController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FormsService $forms,
        private readonly FormPreviewService $previewService,
        private readonly LimitedUserChecker $limitedUserChecker,
    ) {}

    public function __invoke(Request $request, int $id): JsonResponse
    {
        if (!$this->limitedUserChecker->can('preview.tab')) {
            throw new AccessDeniedHttpException('User is not permitted to preview forms');
        }

        $this->requireFormPermission($id);

        $form = $this->forms->getFormById($id, SitesHelper::getCurrentCpPageSiteHandle());
        if (!$form || $form->getDateArchived()) {
            throw new NotFoundHttpException('Form not found');
        }

        $body = $this->body($request);
        $params = self::parseParams($body);

        try {
            $data = $this->previewService->render(
                $form,
                $params['page'],
                PreviewState::validateValues($params['values']),
                $params['advance'],
                $params['templateOverride'],
                true === ($body['includeTemplates'] ?? false),
            );
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }

        return $this->jsonPayload($data);
    }

    /**
     * Same coercions as the Yii `getBodyParam()` calls: `values` defaults to `[]`, `page` is `(int)`,
     * `advance` is only honoured for the JSON boolean `true`.
     *
     * @param array<int|string, mixed> $body
     *
     * @return array{values: mixed, page: int, advance: bool, templateOverride: mixed}
     */
    public static function parseParams(array $body): array
    {
        $page = $body['page'] ?? 0;

        return [
            'values' => $body['values'] ?? [],
            'page' => \is_scalar($page) ? (int) $page : 0,
            'advance' => true === ($body['advance'] ?? false),
            'templateOverride' => $body['templateOverride'] ?? null,
        ];
    }
}
