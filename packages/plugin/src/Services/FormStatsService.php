<?php

namespace Solspace\Freeform\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Records\FormRecord;

class FormStatsService
{
    public function __construct(
        private SettingsService $settings,
    ) {}

    public function getStats(int $formId, int $days = 90): array
    {
        $days = \in_array($days, [7, 30, 90, 365], true) ? $days : 90;
        $end = Carbon::now('UTC');
        $start = $end->copy()->startOfDay()->subDays($days - 1);
        $rows = $this->getDailyCounts($formId, $start, $end);

        $daily = [];
        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $key = $date->toDateString();
            $daily[$key] = ['date' => $key, 'submissions' => 0, 'spam' => 0];
        }
        foreach ($rows as $row) {
            $daily[$row['date']][(bool) $row['spam'] ? 'spam' : 'submissions'] = (int) $row['count'];
        }

        $spamStored = $this->settings->isSpamFolderEnabled();
        $totals = ['submissions' => 0, 'spam' => 0];
        $lastSubmissionAt = null;
        foreach ($this->getStoredCounts($formId) as $row) {
            $isSpam = (bool) $row['spam'];
            $totals[$isSpam ? 'spam' : 'submissions'] = (int) $row['count'];
            if (!$isSpam && $row['lastSubmissionAt']) {
                $lastSubmissionAt = Carbon::parse($row['lastSubmissionAt'], 'UTC')->toIso8601String();
            }
        }
        if (!$spamStored) {
            $totals['spam'] = $this->getBlockedSpamCount($formId);
        }

        return [
            'days' => $days,
            'daily' => array_values($daily),
            'totals' => $totals,
            'lastSubmissionAt' => $lastSubmissionAt,
            'spamStored' => $spamStored,
            'generatedAt' => $end->toIso8601String(),
            'phpVersion' => \PHP_VERSION,
        ];
    }

    protected function getStoredCounts(int $formId): array
    {
        $query = DB::table('freeform_submissions as s');
        $dateCreated = $query->getGrammar()->wrap('s.dateCreated');
        $lastSubmissionAt = $query->getGrammar()->wrap('lastSubmissionAt');

        return $query
            ->join('elements as e', 'e.id', '=', 's.id')
            ->select('s.isSpam as spam')
            ->selectRaw("COUNT(*) as count, MAX({$dateCreated}) as {$lastSubmissionAt}")
            ->where('s.formId', $formId)
            ->where('s.isHidden', false)
            ->whereNull('e.dateDeleted')
            ->groupBy('s.isSpam')
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all()
        ;
    }

    protected function getBlockedSpamCount(int $formId): int
    {
        return (int) FormRecord::find()->select('spamBlockCount')->where(['id' => $formId])->scalar();
    }

    protected function getDailyCounts(int $formId, Carbon $start, Carbon $end): array
    {
        $query = DB::table('freeform_submissions as s');
        $dateCreated = $query->getGrammar()->wrap('s.dateCreated');

        return $query
            ->join('elements as e', 'e.id', '=', 's.id')
            ->select('s.isSpam as spam')
            ->selectRaw("DATE({$dateCreated}) as date, COUNT(*) as count")
            ->where('s.formId', $formId)
            ->where('s.isHidden', false)
            ->whereNull('e.dateDeleted')
            ->whereBetween('s.dateCreated', [$start->toDateTimeString(), $end->toDateTimeString()])
            ->groupBy('s.isSpam')
            ->groupByRaw("DATE({$dateCreated})")
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all()
        ;
    }
}
