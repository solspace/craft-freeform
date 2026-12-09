<?php

namespace Solspace\Freeform\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\Implementations\NumberField;
use Solspace\Freeform\Fields\Implementations\Pro\OpinionScaleField;
use Solspace\Freeform\Fields\Implementations\Pro\RatingField;
use Solspace\Freeform\Fields\Interfaces\MultiValueInterface;
use Solspace\Freeform\Fields\Interfaces\NoStorageInterface;
use Solspace\Freeform\Fields\Interfaces\OptionsInterface;
use Solspace\Freeform\Form\Form;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class FormCardAnalyticsService
{
    public function getStats(array $formIds, int $days, array $statusFormIds = []): array
    {
        $end = Carbon::now('UTC');
        $start = $end->copy()->startOfDay()->subDays($days - 1);
        $previousStart = $start->copy()->subDays($days);
        $stats = [];
        foreach ($formIds as $id) {
            $daily = [];
            for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
                $daily[$date->toDateString()] = ['date' => $date->toDateString(), 'uv' => 0];
            }
            $stats[$id] = ['daily' => $daily, 'total' => 0, 'previousTotal' => 0, 'changePercent' => null, 'statuses' => []];
        }
        if ($formIds) {
            foreach ($this->getDailyRows($formIds, $previousStart, $end) as $row) {
                if (!isset($stats[$row['formId']])) {
                    continue;
                }
                $item = &$stats[$row['formId']];
                if ($row['date'] < $start->toDateString()) {
                    $item['previousTotal'] += (int) $row['count'];
                } elseif (isset($item['daily'][$row['date']])) {
                    $item['daily'][$row['date']]['uv'] = (int) $row['count'];
                    $item['total'] += (int) $row['count'];
                }
                unset($item);
            }
            $statusFormIds = array_values(array_intersect($formIds, $statusFormIds));
            if ($statusFormIds) {
                foreach ($this->getStatusRows($statusFormIds, $start, $end) as $row) {
                    $stats[$row['formId']]['statuses'][] = ['id' => (int) $row['statusId'], 'name' => $row['name'], 'count' => (int) $row['count']];
                }
            }
        }
        foreach ($stats as &$item) {
            $item['daily'] = array_values($item['daily']);
            $item['changePercent'] = $item['previousTotal'] ? round(($item['total'] - $item['previousTotal']) / $item['previousTotal'] * 100, 1) : ($item['total'] ? null : 0);
            $item['period'] = ['from' => $start->toDateString(), 'to' => $end->toDateString(), 'previousFrom' => $previousStart->toDateString(), 'previousTo' => $start->copy()->subDay()->toDateString()];
        }
        unset($item);

        return ['days' => $days, 'from' => $start->toIso8601String(), 'to' => $end->toIso8601String(), 'previousFrom' => $previousStart->toIso8601String(), 'timezone' => 'UTC', 'forms' => (object) $stats];
    }

    public function getFields(Form $form): array
    {
        $fields = [];
        foreach ($form->getLayout()->getFields() as $field) {
            if ($field instanceof NoStorageInterface || $field instanceof MultiValueInterface) {
                continue;
            }
            $numeric = $field instanceof NumberField || $field instanceof RatingField || $field instanceof OpinionScaleField;
            if (!$numeric && !$field instanceof OptionsInterface) {
                continue;
            }
            $fields[] = ['id' => $field->getId(), 'label' => $field->getLabel() ?: $field->getHandle(), 'kind' => $numeric ? 'number' : 'options'];
        }

        return $fields;
    }

    public function getFieldSummary(Form $form, int $fieldId, int $days): array
    {
        $choices = array_column($this->getFields($form), null, 'id');
        if (!isset($choices[$fieldId])) {
            throw new BadRequestHttpException('Choose an available numeric or single-choice field.');
        }
        $choice = $choices[$fieldId];
        $field = $form->getLayout()->getFields()->get($fieldId);
        $labels = [];
        if ($choice['kind'] === 'options') {
            $collect = static function (OptionCollection $options) use (&$collect, &$labels): void {
                foreach ($options as $option) {
                    if ($option instanceof OptionCollection) {
                        $collect($option);
                    } elseif (!$option->isOptgroup()) {
                        $labels[$option->getValue()] = $option->getLabel() ?: $option->getValue();
                    }
                }
            };
            $collect($field->getOptions());
        }
        $count = 0;
        $sum = 0;
        $min = $max = null;
        $counts = [];
        foreach ($this->getFieldValues($form, Submission::getFieldColumnName($field), $days) as $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if ($choice['kind'] === 'number') {
                if (!is_numeric($value) || !is_finite((float) $value)) {
                    continue;
                }
                $sum += (float) $value;
                $min = $min === null ? (float) $value : min($min, (float) $value);
                $max = $max === null ? (float) $value : max($max, (float) $value);
            } else {
                // Do not expose unexpected or retired raw values as labels.
                if (!isset($labels[(string) $value])) {
                    continue;
                }
                $counts[(string) $value] = ($counts[(string) $value] ?? 0) + 1;
            }
            ++$count;
        }
        arsort($counts);
        $options = [];
        foreach (\array_slice($counts, 0, 3, true) as $value => $total) {
            $options[] = ['label' => $labels[$value], 'count' => $total, 'percent' => round($total / $count * 100, 1)];
        }

        return [...$choice, 'count' => $count, 'average' => $count && $choice['kind'] === 'number' ? round($sum / $count, 2) : null, 'min' => $min, 'max' => $max, 'options' => $options];
    }

    protected function getDailyRows(array $ids, Carbon $start, Carbon $end): array
    {
        $query = $this->submissionQuery($ids, $start, $end);
        $dateCreated = $query->getGrammar()->wrap('s.dateCreated');

        return $query
            ->select('s.formId')
            ->selectRaw("DATE({$dateCreated}) as date, COUNT(*) as count")
            ->groupBy('s.formId')
            ->groupByRaw("DATE({$dateCreated})")
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all()
        ;
    }

    protected function getStatusRows(array $ids, Carbon $start, Carbon $end): array
    {
        return $this->submissionQuery($ids, $start, $end)
            ->join('freeform_statuses as status', 'status.id', '=', 's.statusId')
            ->select(['s.formId', 's.statusId', 'status.name'])
            ->selectRaw('COUNT(*) as count')
            ->groupBy(['s.formId', 's.statusId', 'status.name', 'status.sortOrder'])
            ->orderBy('status.sortOrder')
            ->orderBy('s.statusId')
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all()
        ;
    }

    protected function getFieldValues(Form $form, string $column, int $days): iterable
    {
        $end = Carbon::now('UTC');
        $start = $end->copy()->startOfDay()->subDays($days - 1);
        $content = Submission::getContentTableNameStd($form);
        $query = $this->submissionQuery([$form->getId()], $start, $end)
            ->join($content.' as c', 'c.id', '=', 's.id')
            ->select(['c.'.$column.' as value'])
        ;
        foreach ($query->orderBy('s.id')->cursor() as $row) {
            yield $row->value;
        }
    }

    private function submissionQuery(array $ids, Carbon $start, Carbon $end)
    {
        return DB::table('freeform_submissions as s')
            ->join('elements as e', 'e.id', '=', 's.id')
            ->whereIn('s.formId', $ids)
            ->where('s.isSpam', false)
            ->where('s.isHidden', false)
            ->whereNull('e.dateDeleted')
            ->whereBetween('s.dateCreated', [$start->toDateTimeString(), $end->toDateTimeString()])
        ;
    }
}
