<?php

namespace Solspace\Freeform\Http\Controllers\Api\AbTests;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\ABTesting\Providers\ABTestWinnerResolver;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Exceptions\Api\ApiException;
use Solspace\Freeform\Library\Exceptions\Api\ErrorCollection;
use Solspace\Freeform\Library\Helpers\AbTestReport;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Models\Eloquent\AbTestRepository;
use Solspace\Freeform\Records\AbTests\AbTestRecord;
use Solspace\Freeform\Records\AbTests\AbTestVariantRecord;
use Solspace\Freeform\Records\FormRecord;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoints — A/B tests JSON API.
 *
 *  `GET freeform/api/native/ab-tests` → {@see self::index()}
 *  `GET freeform/api/native/ab-tests/{id}` → {@see self::show()}
 *  `POST freeform/api/native/ab-tests[/{id}]` → {@see self::store()} (create / update + variants)
 *  `POST freeform/api/native/ab-tests/{id}/delete` → {@see self::destroy()}
 *  `GET freeform/api/native/ab-tests/statistics` → {@see self::statistics()}
 *  `GET freeform/api/native/ab-tests/dashboard` → {@see self::dashboard()}
 *
 * Port of Yii `controllers/AbTestsController` (same payloads / 404 / 400 `{errors}` behaviour); the
 * counting + date maths now live in the framework-free {@see AbTestReport}. As in Yii there is **no permission
 * gate beyond CP access**. Differences: a variant posted without an `id` is created
 * (Yii raised an undefined-index notice first), `variants` that is not an array is ignored, and a test that fails
 * validation (e.g. duplicate handle) is a 400 `{errors}` instead of a 500 from inserting variants with a null test id.
 *
 * Eloquent writes when `FREEFORM_ELOQUENT_AB_TESTS` / umbrella is on (AR validates + fallback).
 * Statistics / forms reads use Illuminate `DB::table`.
 */
final class AbTestsController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public function index(): JsonResponse
    {
        $tests = AbTestRecord::find()->with('variants')->all();

        return $this->jsonPayload(array_map(self::serializeTest(...), $tests));
    }

    public function show(int $id): JsonResponse
    {
        $test = AbTestRecord::find()->with('variants')->where(['id' => $id])->one();
        if (!$test) {
            throw new NotFoundHttpException('A/B Test group not found');
        }

        return $this->jsonPayload(self::serializeTest($test));
    }

    public function statistics(): JsonResponse
    {
        $rows = DB::table('freeform_ab_tests_statistics')
            ->selectRaw('abVariantId, status, COUNT(*) as count')
            ->groupBy(['abVariantId', 'status'])
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all()
        ;

        return $this->jsonPayload(AbTestReport::statisticsByVariant($rows));
    }

    public function store(Request $request, ?int $id = null): SymfonyResponse
    {
        $post = $this->body($request);

        if ($id) {
            $record = AbTestRecord::findOne(['id' => $id]);
            if (!$record) {
                throw new NotFoundHttpException('A/B Test group not found');
            }
        } else {
            $record = new AbTestRecord();
        }

        $errorCollection = new ErrorCollection();

        $record->name = self::stringValue($post['name'] ?? '');
        $record->handle = isset($post['handle']) ? self::stringValue($post['handle']) : StringHelper::toHandle($record->name);
        $record->description = self::stringValue($post['description'] ?? '');
        $record->startDate = AbTestReport::normalizeDate($post['startDate'] ?? null);
        $record->endDate = AbTestReport::normalizeDate($post['endDate'] ?? null);
        self::persistAbTest($record);

        // A failed save leaves no id to attach variants to (Yii went on and hit a NOT NULL violation → 500).
        if ($record->errors()->isNotEmpty()) {
            $errorCollection->fromRecord('abTest', $record);

            return $this->apiErrorResponse(new ApiException(400, $errorCollection));
        }

        $repository = AbTestRepository::isAvailable() ? new AbTestRepository() : null;
        $usedIds = [];
        foreach (self::parseVariants($post['variants'] ?? null) as $variant) {
            $variantRecord = null;
            if (null !== $variant['id']) {
                $variantRecord = AbTestVariantRecord::findOne(['abTestId' => $record->id, 'id' => $variant['id']]);
            }

            $variantRecord ??= new AbTestVariantRecord(['abTestId' => $record->id]);

            $variantRecord->formId = $variant['formId'];
            $variantRecord->weight = $variant['weight'];
            self::persistVariant($variantRecord, $repository);

            if ($variantRecord->errors()->isNotEmpty()) {
                $errorCollection->fromRecord('abTestVariant-'.($variant['id'] ?? ''), $variantRecord);
            } else {
                $usedIds[] = $variantRecord->id;
            }
        }

        if ($record->errors()->isNotEmpty()) {
            $errorCollection->fromRecord('abTest', $record);
        }

        if ($errorCollection->hasErrors()) {
            return $this->apiErrorResponse(new ApiException(400, $errorCollection));
        }

        $existingIds = $repository
            ? $repository->variantIdsForTest((int) $record->id)
            : AbTestVariantRecord::find()
                ->select(['id'])
                ->where(['abTestId' => $record->id])
                ->column()
        ;

        $staleIds = array_values(array_diff($existingIds, $usedIds));
        if ($staleIds) {
            if ($repository) {
                $repository->deleteVariantsByIds($staleIds);
            } else {
                AbTestVariantRecord::deleteAll(['id' => $staleIds]);
            }
        }

        return $this->jsonPayload($record->toArray());
    }

    public function destroy(int $id): JsonResponse
    {
        $record = AbTestRecord::findOne(['id' => $id]);
        if (!$record) {
            throw new NotFoundHttpException('A/B Test group not found');
        }

        if (AbTestRepository::isAvailable()) {
            (new AbTestRepository())->deleteById((int) $record->id);
        } else {
            $record->delete();
        }

        return $this->jsonPayload(['success' => true]);
    }

    public function dashboard(): JsonResponse
    {
        $winnerResolver = new ABTestWinnerResolver();
        $now = time();

        $tests = AbTestRecord::find()->with('variants')->all();

        $variantIds = [];
        $formIds = [];
        foreach ($tests as $test) {
            foreach ($test->variants as $variant) {
                $variantIds[] = (int) $variant->id;
                $formIds[] = (int) $variant->formId;
            }
        }

        $variantIds = array_values(array_unique(array_filter($variantIds)));
        $formIds = array_values(array_unique(array_filter($formIds)));

        $formTitles = $this->formTitles($formIds);
        $totals = $this->totals($variantIds);
        $series = $this->series($variantIds, $now);

        $result = [];
        foreach ($tests as $test) {
            $variantData = [];
            $totalImpressions = $totalInteractions = $totalFailures = $totalConversions = 0;

            foreach ($test->variants as $variant) {
                $variantId = (int) $variant->id;
                $stats = $totals[$variantId] ?? AbTestReport::emptyCounts();

                $totalImpressions += $stats['served'];
                $totalInteractions += $stats['interacted'];
                $totalFailures += $stats['failed'];
                $totalConversions += $stats['completed'];

                $variantData[] = [
                    'id' => $variantId,
                    'formId' => (int) $variant->formId,
                    'formName' => $formTitles[(int) $variant->formId] ?? null,
                    'weight' => (int) $variant->weight,
                    'stats' => [
                        'served' => $stats['served'],
                        'interacted' => $stats['interacted'],
                        'failed' => $stats['failed'],
                        'completed' => $stats['completed'],
                        'conversionRate' => AbTestReport::conversionRate($stats['completed'], $stats['served']),
                    ],
                    'series' => $series[$variantId] ?? AbTestReport::emptySeries(AbTestReport::DASHBOARD_DAYS, $now),
                ];
            }

            $result[] = [
                'id' => (int) $test->id,
                'name' => $test->name,
                'handle' => $test->handle,
                'description' => $test->description,
                'startDate' => AbTestReport::formatDate($test->startDate),
                'endDate' => AbTestReport::formatDate($test->endDate),
                'active' => AbTestReport::isActive($test->startDate, $test->endDate, \count($variantData) > 0, $now),
                'days' => AbTestReport::calculateDays($test->startDate, $test->endDate, $now),
                'variantCount' => \count($variantData),
                'totalImpressions' => $totalImpressions,
                'totalInteractions' => $totalInteractions,
                'totalFailures' => $totalFailures,
                'totalConversions' => $totalConversions,
                'winnerVariantId' => $winnerResolver->resolveWinnerVariantId(self::winnerScores($variantData)),
                'variants' => $variantData,
            ];
        }

        return $this->jsonPayload($result);
    }

    /**
     * @return array{id: int, name: string, handle: string, description: string, startDate: ?string, endDate: ?string, variants: list<array{id: int, formId: int, weight: int}>}
     */
    public static function serializeTest(AbTestRecord $test): array
    {
        $variants = [];
        foreach ($test->variants as $variant) {
            $variants[] = [
                'id' => (int) $variant->id,
                'formId' => (int) $variant->formId,
                'weight' => (int) $variant->weight,
            ];
        }

        return [
            'id' => (int) $test->id,
            'name' => $test->name,
            'handle' => $test->handle,
            'description' => $test->description,
            'startDate' => AbTestReport::formatDate($test->startDate),
            'endDate' => AbTestReport::formatDate($test->endDate),
            'variants' => $variants,
        ];
    }

    /**
     * Posted variants → `{id, formId, weight}`; entries without a form id are skipped (as Yii), non-array
     * entries and a non-array `variants` value are ignored. `weight` defaults to 1.
     *
     * @return list<array{id: ?int, formId: int, weight: int}>
     */
    public static function parseVariants(mixed $variants): array
    {
        if (!\is_array($variants)) {
            return [];
        }

        $parsed = [];
        foreach ($variants as $variant) {
            if (!\is_array($variant)) {
                continue;
            }

            $formId = filter_var($variant['formId'] ?? null, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$formId) {
                continue;
            }

            $id = filter_var($variant['id'] ?? null, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $weight = filter_var($variant['weight'] ?? 1, \FILTER_VALIDATE_INT);

            $parsed[] = [
                'id' => false === $id ? null : $id,
                'formId' => $formId,
                'weight' => false === $weight ? 1 : $weight,
            ];
        }

        return $parsed;
    }

    /**
     * Resolver input: `{variantId: {served, completed}}`.
     *
     * @param list<array{id: int, stats: array{served: int, completed: int}}> $variantData
     *
     * @return array<int, array{served: int, completed: int}>
     */
    public static function winnerScores(array $variantData): array
    {
        $scores = [];
        foreach ($variantData as $variant) {
            $scores[(int) $variant['id']] = [
                'served' => (int) $variant['stats']['served'],
                'completed' => (int) $variant['stats']['completed'],
            ];
        }

        return $scores;
    }

    public static function stringValue(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function persistAbTest(AbTestRecord $record): void
    {
        if (!AbTestRepository::isAvailable()) {
            $record->save();

            return;
        }

        if (!$record->validate()) {
            return;
        }

        $repository = new AbTestRepository();
        $attributes = [
            'name' => $record->name,
            'handle' => $record->handle,
            'description' => $record->description,
            'startDate' => $record->startDate,
            'endDate' => $record->endDate,
        ];
        $row = $record->id
            ? $repository->updateRow((int) $record->id, $attributes)
            : $repository->createRow($attributes);
        if (null === $row) {
            throw new \RuntimeException('A/B test Eloquent write returned null.');
        }
        AbTestRecord::hydrateFromRow($record, $row);
    }

    private static function persistVariant(AbTestVariantRecord $record, ?AbTestRepository $repository): void
    {
        if (!$repository) {
            $record->save();

            return;
        }

        if (!$record->validate()) {
            return;
        }

        $attributes = [
            'abTestId' => (int) $record->abTestId,
            'formId' => (int) $record->formId,
            'weight' => (int) $record->weight,
        ];
        $row = $record->id
            ? $repository->updateVariantRow((int) $record->id, $attributes)
            : $repository->createVariantRow($attributes);
        if (null === $row) {
            throw new \RuntimeException('A/B test variant Eloquent write returned null.');
        }
        AbTestVariantRecord::hydrateFromRow($record, $row);
    }

    /**
     * @param list<int> $formIds
     *
     * @return array<int, string>
     */
    private function formTitles(array $formIds): array
    {
        if (!$formIds) {
            return [];
        }

        $titles = [];
        $rows = DB::table(FormRecord::TABLE_STD)->select(['id', 'name'])->whereIn('id', $formIds)->get();
        foreach ($rows as $row) {
            $titles[(int) $row->id] = $row->name;
        }

        return $titles;
    }

    /**
     * @param list<int> $variantIds
     *
     * @return array<int, array{served: int, interacted: int, failed: int, completed: int}>
     */
    private function totals(array $variantIds): array
    {
        if (!$variantIds) {
            return [];
        }

        $rows = DB::table('freeform_ab_tests_statistics')
            ->selectRaw('abVariantId, status, COUNT(*) as count')
            ->whereIn('abVariantId', $variantIds)
            ->groupBy(['abVariantId', 'status'])
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all()
        ;

        return AbTestReport::totalsByVariant($variantIds, $rows);
    }

    /**
     * @param list<int> $variantIds
     */
    private function series(array $variantIds, int $now): array
    {
        if (!$variantIds) {
            return [];
        }

        $startDate = date('Y-m-d 00:00:00', strtotime('-'.(AbTestReport::DASHBOARD_DAYS - 1).' days', $now));

        $rows = DB::table('freeform_ab_tests_statistics')
            ->selectRaw('abVariantId, status, DATE(dateCreated) AS day, COUNT(*) AS count')
            ->whereIn('abVariantId', $variantIds)
            ->where('dateCreated', '>=', $startDate)
            ->groupBy(['abVariantId', 'status', 'day'])
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all()
        ;

        return AbTestReport::seriesByVariant($variantIds, $rows, AbTestReport::DASHBOARD_DAYS, $now);
    }
}
