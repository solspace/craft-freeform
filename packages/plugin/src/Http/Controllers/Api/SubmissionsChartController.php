<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Dashboard\Chart;
use CraftCms\Cms\Support\DateTimeHelper;
use CraftCms\Cms\Support\Facades\I18N;
use CraftCms\Cms\Support\Query as SoftQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Native Craft 6 CP endpoint — submissions-per-interval chart data for the Dashboard widget / entries index
 * `POST freeform/api/native/submissions/get-submission-data`
 * (`source`, `isSpam`, `startDate`, `endDate`).
 *
 * Port of Yii `api/SubmissionsController::actionGetSubmissionData()`: same `source` scoping (`form:{id}`; `*` limits
 * non-admins without "manage all submissions" to their readable forms), the same per-interval COUNT queries over the
 * visible (non-hidden, non-trashed) submissions, and the same `{dataTable, total, totalHtml, formats, orientation,
 * scale}` body. Only CP access is required, as in Yii (the query is scoped by form permissions instead).
 *
 * *Diffs:* unparseable dates are a 400 (Yii: a generic 500 `Exception`); `isSpam` is read as a boolean
 * (`"0"` / `"false"` / `"1"` / `"true"`), where Yii passed the raw value into the query.
 *
 * Dependencies: `ChartHelper` (.). Dates use `DateTimeHelper` / `Query::prepareDateForDb`.
 */
final class SubmissionsChartController
{
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public const INTERVAL_UNITS = ['year', 'month', 'day', 'hour'];

    public function __construct(
        private readonly FormsService $forms,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $body = $this->body($request);

        $formScope = self::resolveFormScope(
            $body['source'] ?? null,
            PermissionHelper::isAdmin(),
            PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE),
            fn (): array => $this->forms->getAllowedReadFormIds(),
        );
        $isSpam = self::parseIsSpam($body['isSpam'] ?? null);

        $startDate = DateTimeHelper::toDateTime($body['startDate'] ?? null, true);
        $endDate = DateTimeHelper::toDateTime($body['endDate'] ?? null, true);
        if (false === $startDate || false === $endDate) {
            throw new BadRequestHttpException('There was a problem calculating the start and end dates');
        }

        $endDate->modify('+1 day');
        $intervalUnit = Chart::getIntervalUnit($startDate, $endDate);

        $query = DB::table(Submission::TABLE_STD.' as s')
            ->join('elements as e', static function ($join) {
                $join->on('e.id', '=', 's.id')->whereNull('e.dateDeleted');
            })
            ->where('s.isHidden', false)
        ;

        if ($formScope) {
            \is_array($formScope)
                ? $query->whereIn('s.formId', $formScope)
                : $query->where('s.formId', $formScope);
        }
        if (null !== $isSpam) {
            $query->where('s.isSpam', $isSpam);
        }

        $dataTable = $this->runChartData($query, $startDate, $endDate, 's.dateCreated', $intervalUnit);
        $total = self::total($dataTable['rows']);

        $formats = Chart::formats();
        $formats['numberFormat'] = ',.0f';

        return $this->jsonPayload([
            'dataTable' => $dataTable,
            'total' => $total,
            'totalHtml' => $total,
            'formats' => $formats,
            'orientation' => I18N::getLocale()->getOrientation(),
            'scale' => $intervalUnit,
        ]);
    }

    /**
     * The form filter for a `source`: `form:{id}` → that id; `*` → the readable form ids for users who may not
     * manage every submission (admins / managers see all → `null`); anything else → `null`.
     *
     * @param callable(): array<int> $allowedFormIds lazily resolved, only needed for restricted `*` requests
     *
     * @return null|int|int[]
     */
    public static function resolveFormScope(mixed $source, bool $isAdmin, bool $canManageAll, callable $allowedFormIds): array|int|null
    {
        if (!\is_string($source)) {
            return null;
        }

        if (str_starts_with($source, 'form:')) {
            $formId = (int) substr($source, 5);

            return $formId > 0 ? $formId : null;
        }

        if ('*' === $source && !$isAdmin && !$canManageAll) {
            return $allowedFormIds();
        }

        return null;
    }

    public static function parseIsSpam(mixed $value): ?bool
    {
        if (null === $value || '' === $value) {
            return null;
        }

        return filter_var($value, \FILTER_VALIDATE_BOOLEAN, \FILTER_NULL_ON_FAILURE);
    }

    /**
     * The PHP date format that buckets a timestamp into its interval start.
     *
     * @throws BadRequestHttpException for an unknown interval unit
     */
    public static function intervalDateFormat(string $intervalUnit): string
    {
        return match ($intervalUnit) {
            'year' => 'Y-01-01',
            'month' => 'Y-m-01',
            'day' => 'Y-m-d',
            'hour' => 'Y-m-d H:00:00',
            default => throw new BadRequestHttpException('Invalid interval unit: '.$intervalUnit),
        };
    }

    /**
     * Column definitions for the chart data table (`hour` buckets carry a time, the rest a date).
     *
     * @return list<array{type: string, label: string}>
     */
    public static function chartColumns(string $intervalUnit, string $categoryLabel, string $valueLabel): array
    {
        return [
            ['type' => 'hour' === $intervalUnit ? 'datetime' : 'date', 'label' => $categoryLabel],
            ['type' => 'number', 'label' => $valueLabel],
        ];
    }

    /**
     * @param list<array{0: string, 1: float|int}> $rows
     */
    public static function total(array $rows): float|int
    {
        $total = 0;
        foreach ($rows as $row) {
            $total += $row[1];
        }

        return $total;
    }

    /**
     * @return array{columns: list<array{type: string, label: string}>, rows: list<array{0: string, 1: float}>}
     */
    private function runChartData(Builder $query, \DateTime $startDate, \DateTime $endDate, string $dateColumn, string $intervalUnit): array
    {
        if (!\in_array($intervalUnit, self::INTERVAL_UNITS, true)) {
            $intervalUnit = Chart::getIntervalUnit($startDate, $endDate);
        }

        $phpDateFormat = self::intervalDateFormat($intervalUnit);

        $rows = [];
        $cursorDate = clone $startDate;
        $endTimestamp = $endDate->getTimestamp();

        while ($cursorDate->getTimestamp() < $endTimestamp) {
            $cursorEndDate = clone $cursorDate;
            $cursorEndDate->modify('+1 '.$intervalUnit);

            $count = (float) (clone $query)
                ->where($dateColumn, '>=', SoftQuery::prepareDateForDb($cursorDate))
                ->where($dateColumn, '<', SoftQuery::prepareDateForDb($cursorEndDate))
                ->count()
            ;

            $rows[] = [$cursorDate->format($phpDateFormat), $count];
            $cursorDate = $cursorEndDate;
        }

        return [
            'columns' => self::chartColumns($intervalUnit, Freeform::t('Date'), Freeform::t('Submissions')),
            'rows' => $rows,
        ];
    }
}
