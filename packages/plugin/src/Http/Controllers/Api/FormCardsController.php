<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Carbon\Carbon;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\FormCardHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Models\StatusModel;
use Solspace\Freeform\Records\StatusRecord;
use Solspace\Freeform\Services\FormCardAnalyticsService;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoints — form dashboard card reads. All require Freeform Pro.
 *
 * Legacy Yii (`api/FormCardsController`):
 *  `GET freeform/api/forms/cards/stats` → {@see self::stats()}
 *  `GET freeform/api/forms/{id}/card-fields` → {@see self::fields()}
 *  `GET freeform/api/forms/{id}/card-field-summary` → {@see self::fieldSummary()}
 *
 *  `GET freeform/api/forms/{id}/card-activity` → {@see self::activity()}
 *
 * Preference writes (`cards/size|range|preferences` are POSTs) live in {@see FormCardPreferencesController}.
 * There is no GET endpoint for stored card preferences — they ship with the page payload.
 *
 * Dependencies: `SitesHelper` (editable sites).
 */
final class FormCardsController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FormsService $forms,
        private readonly FormCardAnalyticsService $analytics,
    ) {}

    public function stats(Request $request): JsonResponse
    {
        $this->requirePro();
        $this->requirePermission(Freeform::PERMISSION_FORMS_ACCESS);

        $siteId = self::parseSiteId($request->query('siteId'), SitesHelper::getEditableSiteIds());
        $site = Sites::getSiteById($siteId);

        $forms = $this->forms->getAllNonArchivedForms(sites: SitesHelper::isEnabled() ? $site->handle : null);
        $forms = array_filter(
            $forms,
            fn (Form $form, $id) => null === $form->getDateArchived() && $this->canSeeForm((int) $id),
            \ARRAY_FILTER_USE_BOTH,
        );
        $statusIds = array_keys(array_filter($forms, fn (Form $form) => $this->canReadSubmissions((int) $form->getId())));

        return $this->jsonPayload($this->analytics->getStats(
            array_keys($forms),
            self::parseDays($request->query('days', 30)),
            $statusIds,
        ));
    }

    public function fields(Request $request, int $id): JsonResponse
    {
        $this->requirePro();
        $form = $this->requireSubmissionForm($request, $id);

        return $this->jsonPayload($this->analytics->getFields($form));
    }

    public function fieldSummary(Request $request, int $id): JsonResponse
    {
        $this->requirePro();
        $form = $this->requireSubmissionForm($request, $id);

        $fieldId = filter_var($request->query('fieldId'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$fieldId) {
            throw new BadRequestHttpException('Choose an available summary field');
        }

        return $this->jsonPayload($this->analytics->getFieldSummary(
            $form,
            $fieldId,
            self::parseDays($request->query('days', 30)),
        ));
    }

    /**
     * `GET freeform/api/native/forms/{id}/card-activity` — the three most recent non-spam submissions in the range.
     * Same gates / query as Yii `api/FormCardsController::actionActivity()`: Pro → `FORMS_ACCESS` →
     * submissions-manage (global or nested) → form exists (404) → editable `siteId` (default: current site) →
     * `days` ∈ {@see FormCardHelper::RANGES} (default 30). Titles and timestamps only; field values are never loaded.
     */
    public function activity(Request $request, int $id): JsonResponse
    {
        $this->requirePro();
        $this->requirePermission(Freeform::PERMISSION_FORMS_ACCESS);
        if (!$this->canReadSubmissions($id)) {
            throw new AccessDeniedHttpException('User cannot access these submissions');
        }

        if (!$this->forms->getFormById($id)) {
            throw new NotFoundHttpException('Form is no longer available');
        }

        $siteId = self::parseSiteId(
            $request->query('siteId', Sites::getCurrentSite()->id),
            SitesHelper::getEditableSiteIds(),
        );
        $days = self::parseDays($request->query('days', 30));

        [$start, $end] = self::activityWindow($days, Carbon::now('UTC'));

        $rows = DB::table(Submission::TABLE_STD.' as s')
            ->select(['s.id', 's.dateCreated', 'status.name as statusName', 'status.color as statusColor', 'status.handle as statusHandle'])
            ->selectRaw(
                'COALESCE(MAX(CASE WHEN es.siteId = ? THEN es.title END), MAX(es.title)) as title',
                [$siteId],
            )
            ->join('elements as e', 'e.id', '=', 's.id')
            ->leftJoin('elements_sites as es', 'es.elementId', '=', 's.id')
            ->leftJoin(StatusRecord::TABLE_STD.' as status', 'status.id', '=', 's.statusId')
            ->where(['s.formId' => $id, 's.isHidden' => false, 's.isSpam' => false])
            ->whereNull('e.dateDeleted')
            ->whereBetween('s.dateCreated', [$start->toDateTimeString(), $end->toDateTimeString()])
            ->groupBy(['s.id', 's.dateCreated', 'status.name', 'status.color', 'status.handle'])
            ->orderByDesc('s.dateCreated')
            ->orderByDesc('s.id')
            ->limit(3)
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all()
        ;

        return $this->jsonPayload(self::activityPayload(
            $rows,
            static fn (int $submissionId): string => Url::cpUrl('freeform/submissions/'.$submissionId),
            StatusRecord::getAllowedColors(),
        ));
    }

    /**
     * The activity window: from the start of the day `$days - 1` days ago to now (UTC).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function activityWindow(int $days, Carbon $now): array
    {
        $end = $now->copy();
        $start = $end->copy()->startOfDay()->subDays($days - 1);

        return [$start, $end];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param callable(int): string      $submissionUrl
     * @param list<string>               $allowedColors
     *
     * @return array{submissions: list<array{id: int, title: string, createdAt: string, url: string, status: array{name: string, color: string, fill: string}}>}
     */
    public static function activityPayload(array $rows, callable $submissionUrl, array $allowedColors): array
    {
        return [
            'submissions' => array_map(
                static function (array $row) use ($submissionUrl, $allowedColors): array {
                    $status = new StatusModel([
                        'handle' => $row['statusHandle'] ?? '',
                        'color' => \in_array($row['statusColor'], $allowedColors, true) ? $row['statusColor'] : 'gray',
                    ]);

                    return [
                        'id' => (int) $row['id'],
                        'title' => $row['title'] ?: Freeform::t('Submission #{id}', ['id' => $row['id']]),
                        'createdAt' => Carbon::parse($row['dateCreated'], 'UTC')->toIso8601String(),
                        'url' => $submissionUrl((int) $row['id']),
                        'status' => [
                            'name' => $row['statusName'] ?: Freeform::t('Unknown status'),
                            'color' => $status->color,
                            'fill' => $status->getIndicatorFill(),
                        ],
                    ];
                },
                $rows,
            ),
        ];
    }

    /**
     * @throws BadRequestHttpException when the value is not one of {@see FormCardHelper::RANGES}
     */
    public static function parseDays(mixed $value): int
    {
        $days = filter_var($value, \FILTER_VALIDATE_INT);
        if (!\in_array($days, FormCardHelper::RANGES, true)) {
            throw new BadRequestHttpException('Invalid chart range');
        }

        return $days;
    }

    /**
     * @param null|int[] $editableSiteIds
     *
     * @throws AccessDeniedHttpException
     * @throws BadRequestHttpException
     */
    public static function parseSiteId(mixed $value, ?array $editableSiteIds): int
    {
        $siteId = filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$siteId) {
            throw new BadRequestHttpException('Invalid site');
        }

        if (!\in_array($siteId, $editableSiteIds ?? [], true)) {
            throw new AccessDeniedHttpException('User cannot access this site');
        }

        return $siteId;
    }

    private function requirePro(): void
    {
        if (!Freeform::getInstance()->isPro()) {
            throw new AccessDeniedHttpException('Dashboard customization requires Freeform Pro.');
        }
    }

    private function requirePermission(string $permission): void
    {
        if (!PermissionHelper::checkPermission($permission)) {
            throw new AccessDeniedHttpException('User is not permitted to perform this action');
        }
    }

    private function requireSubmissionForm(Request $request, int $id): Form
    {
        $this->requirePermission(Freeform::PERMISSION_FORMS_ACCESS);
        if (!$this->canReadSubmissions($id)) {
            throw new AccessDeniedHttpException('User cannot access these submissions');
        }

        $siteId = self::parseSiteId(
            $request->query('siteId', Sites::getCurrentSite()->id),
            SitesHelper::getEditableSiteIds(),
        );
        $site = Sites::getSiteById($siteId);

        $form = $this->forms->getFormById($id, SitesHelper::isEnabled() ? $site->handle : null);
        if (!$form) {
            throw new NotFoundHttpException('Form is no longer available');
        }

        return $form;
    }

    private function canReadSubmissions(int $id): bool
    {
        return PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE)
            || PermissionHelper::checkPermission(PermissionHelper::prepareNestedPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE, $id));
    }

    private function canSeeForm(int $id): bool
    {
        foreach ([Freeform::PERMISSION_FORMS_MANAGE, Freeform::PERMISSION_SUBMISSIONS_READ, Freeform::PERMISSION_SUBMISSIONS_MANAGE] as $permission) {
            if (PermissionHelper::checkPermission($permission)
                || PermissionHelper::checkPermission(PermissionHelper::prepareNestedPermission($permission, $id))) {
                return true;
            }
        }

        return false;
    }
}
