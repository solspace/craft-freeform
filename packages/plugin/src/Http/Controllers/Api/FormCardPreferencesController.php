<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Facades\Users;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\FormCardHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Services\FormCardAnalyticsService;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function CraftCms\Cms\craftAuth;

/**
 * Native Craft 6 CP endpoints — per-user form card preference writes. Pro only.
 *
 *  `POST freeform/api/native/forms/cards/size` → {@see self::size()} `{size}`
 *  `POST freeform/api/native/forms/cards/range` → {@see self::range()} `{days}`
 *  `POST freeform/api/native/forms/cards/preferences` → {@see self::preferences()} `{content, fieldId}`
 *
 * Mirror Yii {@see \Solspace\Freeform\controllers\api\FormCardsController::actionSaveSize()} /
 * `actionSaveRange()` / `actionSavePreferences()`: same validation, status codes (400 invalid, 403
 * Pro / site / submissions access, 404 missing form on `size`) and response bodies.
 *
 * Dependencies: preferences are stored with `Craft app->getUsers()->saveUserPreferences()` on
 * the Yii identity; `Craft app->sites`; `SitesHelper` (editable sites).
 */
final class FormCardPreferencesController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FormsService $forms,
        private readonly FormCardAnalyticsService $analytics,
    ) {}

    public function size(Request $request): JsonResponse
    {
        $this->requireCardAccess();

        $payload = self::parseSizePayload($this->body($request));
        self::requireEditableSite($payload['siteId']);

        $form = $this->availableForms($payload['siteId'])[$payload['formId']] ?? null;
        if (!$form) {
            throw new NotFoundHttpException('Form is no longer available in this site');
        }

        $this->savePreferences([FormCardHelper::preferenceKey($payload['siteId'], $form->getUid()) => $payload['size']]);

        return $this->jsonPayload(['size' => $payload['size']]);
    }

    public function range(Request $request): JsonResponse
    {
        $this->requireCardAccess();

        $payload = self::parseRangePayload($this->body($request));
        self::requireEditableSite($payload['siteId']);

        $this->savePreferences([FormCardHelper::rangeKey($payload['siteId']) => $payload['days']]);

        return $this->jsonPayload(['days' => $payload['days']]);
    }

    public function preferences(Request $request): JsonResponse
    {
        $this->requireCardAccess();

        $body = $this->body($request);
        $siteId = FormCardsController::parseSiteId($body['siteId'] ?? null, SitesHelper::getEditableSiteIds());
        $id = filter_var($body['formId'] ?? null, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        $form = $id ? ($this->availableForms($siteId)[$id] ?? null) : null;
        if (!$form || null !== $form->getDateArchived()) {
            throw new BadRequestHttpException('Form is no longer available');
        }

        $content = $body['content'] ?? null;
        if (!\is_string($content) || !\in_array($content, FormCardHelper::CONTENT, true)) {
            throw new BadRequestHttpException('Invalid card content');
        }
        if (self::contentNeedsSubmissions($content) && !$this->canReadSubmissions($id)) {
            throw new AccessDeniedHttpException('User cannot access these submissions');
        }

        $preference = self::resolveContentPreference(
            $content,
            $body['fieldId'] ?? null,
            fn (): array => array_column($this->analytics->getFields($form), 'id'),
        );

        $this->savePreferences([FormCardHelper::contentKey($siteId, $form->getUid()) => $preference]);

        return $this->jsonPayload($preference);
    }

    /**
     * @param array<int|string, mixed> $body
     *
     * @return array{formId: int, siteId: int, size: string}
     *
     * @throws BadRequestHttpException
     */
    public static function parseSizePayload(array $body): array
    {
        $options = ['options' => ['min_range' => 1]];

        $formId = filter_var($body['formId'] ?? null, \FILTER_VALIDATE_INT, $options);
        $siteId = filter_var($body['siteId'] ?? null, \FILTER_VALIDATE_INT, $options);
        $size = $body['size'] ?? null;

        if (!$formId || !$siteId || !\is_string($size) || !\in_array($size, FormCardHelper::SIZES, true)) {
            throw new BadRequestHttpException('Invalid form card size');
        }

        return ['formId' => $formId, 'siteId' => $siteId, 'size' => $size];
    }

    /**
     * Site validity (positive int) is checked before the chart range, like the Yii action.
     *
     * @param array<int|string, mixed> $body
     *
     * @return array{siteId: int, days: int}
     *
     * @throws BadRequestHttpException
     */
    public static function parseRangePayload(array $body): array
    {
        $siteId = filter_var($body['siteId'] ?? null, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$siteId) {
            throw new BadRequestHttpException('Invalid site');
        }

        return ['siteId' => $siteId, 'days' => FormCardsController::parseDays($body['days'] ?? null)];
    }

    /**
     * Only `field` keeps its `fieldId`; it must be one of the form's summary fields.
     *
     * @param callable(): list<mixed> $availableFieldIds lazily resolved (only needed for `field`)
     *
     * @return array{content: string, fieldId: ?int}
     *
     * @throws BadRequestHttpException
     */
    public static function resolveContentPreference(string $content, mixed $fieldId, callable $availableFieldIds): array
    {
        if ('field' !== $content) {
            return ['content' => $content, 'fieldId' => null];
        }

        $fieldId = filter_var($fieldId, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$fieldId || !\in_array($fieldId, $availableFieldIds(), true)) {
            throw new BadRequestHttpException('Choose an available summary field');
        }

        return ['content' => $content, 'fieldId' => $fieldId];
    }

    /**
     * Content types that read submission data need the submissions permission.
     */
    public static function contentNeedsSubmissions(string $content): bool
    {
        return \in_array($content, ['activity', 'statistics', 'field'], true);
    }

    /**
     * @throws AccessDeniedHttpException
     */
    private static function requireEditableSite(int $siteId): void
    {
        if (!\in_array($siteId, SitesHelper::getEditableSiteIds() ?? [], true)) {
            throw new AccessDeniedHttpException('User cannot access this site');
        }
    }

    private function requireCardAccess(): void
    {
        $this->requirePro('Dashboard customization requires Freeform Pro.');
        $this->requireFreeformPermission(Freeform::PERMISSION_FORMS_ACCESS);
    }

    /**
     * @return array<int, Form>
     */
    private function availableForms(int $siteId): array
    {
        $site = Sites::getSiteById($siteId);

        return $this->forms->getAllNonArchivedForms(sites: SitesHelper::isEnabled() ? $site->handle : null);
    }

    private function canReadSubmissions(int $id): bool
    {
        return PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE)
            || PermissionHelper::checkPermission(PermissionHelper::prepareNestedPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE, $id));
    }

    /**
     * @param array<string, mixed> $preferences
     */
    private function savePreferences(array $preferences): void
    {
        Users::saveUserPreferences(craftAuth()->user(), $preferences);
    }
}
