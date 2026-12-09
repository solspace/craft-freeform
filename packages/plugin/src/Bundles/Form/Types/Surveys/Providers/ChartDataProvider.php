<?php

namespace Solspace\Freeform\Bundles\Form\Types\Surveys\Providers;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Form\Form;

class ChartDataProvider
{
    public function get(Form $form): array
    {
        $result = DB::table(Submission::TABLE_STD.' as s')
            ->selectRaw('COUNT(s.id) as count, DATE(s.dateCreated) as dt')
            ->join('elements as e', static function ($join) {
                $join->on('e.id', '=', 's.id')->whereNull('e.dateDeleted');
            })
            ->where('s.formId', $form->getId())
            ->groupBy('dt')
            ->orderBy('dt')
            ->pluck('count', 'dt')
            ->all()
        ;

        $rangeStart = new Carbon('-60 days');
        $rangeEnd = new Carbon('now');

        $data = [];

        $dateContext = $rangeStart->copy();
        while ($dateContext->lte($rangeEnd)) {
            $count = (int) ($result[$dateContext->toDateString()] ?? 0);

            $data[] = [
                'name' => $dateContext->format('M j'),
                'x' => $dateContext->toDateString(),
                'y' => $count,
            ];

            $dateContext->addDay();
        }

        return $data;
    }
}
