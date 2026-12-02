<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use CraftCms\Cms\Element\Jobs\ResaveElements;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Commands\SubmissionsController;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Library\Helpers\GuzzleHelper;

/**
 * Craft 6 controller for Yii {@see SubmissionsController::actionResave()}.
 */
class SubmissionsResaveCommand extends Command
{
    use CraftCommand;

    protected $signature = 'freeform:submissions:resave
        {--update-search-index : Update search indexes while resaving}
        {--element-id= : Element ID(s) to resave}
        {--uid= : Element UUID(s) to resave}
        {--status= : Status(es) to resave}
        {--queue : Resave via queue jobs}
        {--offset= : Number of elements to skip}
        {--limit= : Number of elements to resave}
        {--site-id= : Site ID(s) to filter by form assignment}
        {--batch=200 : Batch size}
        {--after-id= : Resume after this element ID}
        {--verbose : Verbose output}
        {--dry-run : Preview without saving}
    ';

    protected $description = 'Resaves Freeform submissions.';

    protected $aliases = ['freeform/submissions/resave'];

    public function handle(FreeformQueueHandler $queueHandler): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $verbose = (bool) $this->option('verbose');
        $queue = (bool) $this->option('queue');
        $updateSearchIndex = (bool) $this->option('update-search-index');
        $siteId = $this->option('site-id');
        $batchSize = max(1, (int) ($this->option('batch') ?: 200));
        $afterId = (int) ($this->option('after-id') ?? 0);

        if ($dryRun) {
            $this->warn('Dry run enabled. No submissions will be resaved.');
            $this->newLine();
        }

        $elementType = Submission::class;
        $criteria = $this->collectCriteria();

        if (null !== $siteId && '' !== $siteId) {
            $siteIds = \is_array($siteId)
                ? array_map('intval', $siteId)
                : array_map('intval', explode(',', (string) $siteId));

            $formIdsForSites = $this->getFormIdsForSiteIds($siteIds);

            if (empty($formIdsForSites)) {
                $this->warn('No Freeform forms are enabled for siteId(s): '.implode(',', $siteIds));

                return self::SUCCESS;
            }

            $criteria['formId'] = $formIdsForSites;
            $criteria['formSiteId'] = $siteIds;
            unset($criteria['siteId']);
        }

        if ($verbose) {
            $this->info('Criteria: '.json_encode($criteria));
        }

        $baseQuery = $elementType::find();
        GuzzleHelper::configure($baseQuery, $criteria);

        if ($afterId > 0) {
            $baseQuery->andWhere(['>', 'elements.id', $afterId]);
        }

        $total = (int) $baseQuery->count();
        $elementsText = 1 === $total ? $elementType::lowerDisplayName() : $elementType::pluralLowerDisplayName();

        if (!$dryRun) {
            $this->info("Resaving {$total} {$elementsText} ...");
        }

        $processed = 0;
        $lastId = $afterId;

        while (true) {
            $idQuery = clone $baseQuery;

            $ids = $idQuery
                ->select(['elements.id'])
                ->orderBy('elements.id', 'asc')
                ->limit($batchSize)
                ->column()
            ;

            if (!$ids) {
                break;
            }

            $lastId = (int) end($ids);
            $chunkCount = \count($ids);

            $baseQuery->andWhere(['>', 'elements.id', $lastId]);

            if ($queue) {
                if ($dryRun) {
                    $processed += $chunkCount;
                    if ($verbose) {
                        $this->line("Queued {$chunkCount} (Queued {$processed}/{$total})");
                    }

                    continue;
                }

                $jobCriteria = $criteria;
                $jobCriteria['id'] = $ids;
                unset($jobCriteria['offset'], $jobCriteria['limit']);

                $queueHandler->push(
                    new ResaveElements(
                        elementType: $elementType,
                        criteria: $jobCriteria,
                        updateSearchIndex: $updateSearchIndex,
                    ),
                    Freeform::getInstance()->settings->getQueuePriority()
                );

                $processed += $chunkCount;
                if ($verbose) {
                    $this->line("Queued {$chunkCount} (Queued {$processed}/{$total})");
                }

                continue;
            }

            $chunkQuery = $elementType::find()->id($ids);
            $chunkQuery->siteId(null);

            if (!$dryRun) {
                Elements::resaveElements(
                    $chunkQuery,
                    true,
                    true,
                    $updateSearchIndex
                );
            }

            $processed += $chunkCount;
            if ($verbose) {
                $this->line("Resaved {$chunkCount} submissions. (Processed {$processed}/{$total})");
            }
        }

        if ($queue) {
            $this->info("Done queueing {$processed} {$elementsText}.");
        } else {
            $this->info("Done resaving {$processed} {$elementsText}.");
        }

        return self::SUCCESS;
    }

    private function collectCriteria(): array
    {
        $criteria = [];

        $elementId = $this->option('element-id');
        if ($elementId) {
            $criteria['id'] = is_numeric($elementId) ? (int) $elementId : explode(',', (string) $elementId);
        }

        $uid = $this->option('uid');
        if ($uid) {
            $criteria['uid'] = explode(',', (string) $uid);
        }

        $status = $this->option('status');
        if ('any' === $status || null === $status || '' === $status) {
            $criteria['status'] = null;
        } elseif ($status) {
            $criteria['status'] = explode(',', (string) $status);
        }

        $offset = $this->option('offset');
        if (null !== $offset && '' !== $offset) {
            $criteria['offset'] = (int) $offset;
        }

        $limit = $this->option('limit');
        if (null !== $limit && '' !== $limit) {
            $criteria['limit'] = (int) $limit;
        }

        $siteId = $this->option('site-id');
        if ($siteId) {
            $criteria['siteId'] = \is_array($siteId)
                ? array_map('intval', $siteId)
                : (str_contains((string) $siteId, ',')
                    ? array_map('intval', explode(',', (string) $siteId))
                    : (int) $siteId);
        }

        return $criteria;
    }

    private function getFormIdsForSiteIds(array $siteIds): array
    {
        $ids = DB::table('freeform_forms_sites')
            ->whereIn('siteId', $siteIds)
            ->pluck('formId')
            ->all()
        ;

        return array_values(array_unique(array_map('intval', $ids)));
    }
}
