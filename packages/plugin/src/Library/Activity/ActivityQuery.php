<?php

namespace Solspace\Freeform\Library\Activity;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Freeform;

/** The feed and downloads share one validated filter contract. */
class ActivityQuery
{
    public static function submissionTimeline(?int $formId, int $submissionId, string $cutoff): array
    {
        return DB::table('freeform_activity')
            ->where('formId', $formId)
            ->where('submissionId', $submissionId)
            ->where('dateCreated', '>=', $cutoff)
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all()
        ;
    }

    public static function filtered(array $filters, string $cutoff): Builder
    {
        $query = DB::table('freeform_activity')->where('dateCreated', '>=', $cutoff);
        if (!empty($filters['days'])) {
            $query->where('dateCreated', '>=', gmdate('Y-m-d H:i:s', time() - 86400 * $filters['days']));
        }
        if ('open' === ($filters['resolution'] ?? '')) {
            $query->whereNull('resolvedAt')->where(static function (Builder $open): void {
                $open->where('level', 'error')
                    ->orWhere(static function (Builder $warning): void {
                        $warning->where('level', 'warning')->where('category', 'system');
                    })
                ;
            });
        } elseif ('resolved' === ($filters['resolution'] ?? '')) {
            $query->whereNotNull('resolvedAt');
        }
        foreach (['category', 'level', 'formId', 'submissionId'] as $column) {
            if ($filters[$column]) {
                $query->where($column, $filters[$column]);
            }
        }
        if ('' !== $filters['q']) {
            if (ctype_digit(ltrim($filters['q'], '#'))) {
                $query->where('submissionId', (int) ltrim($filters['q'], '#'));
            } else {
                $matches = [];
                foreach (ActivityPolicy::EVENTS as $key => $definition) {
                    if (str_contains(mb_strtolower(Freeform::t($definition[1]).' '.Freeform::t($definition[0])), mb_strtolower($filters['q']))) {
                        $matches[] = $key;
                    }
                }
                $query->whereIn('event', $matches);
            }
        }

        return $query;
    }
}
