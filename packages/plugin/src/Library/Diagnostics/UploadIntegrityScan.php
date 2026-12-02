<?php

namespace Solspace\Freeform\Library\Diagnostics;

use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Fields\Interfaces\FileUploadInterface;
use Solspace\Freeform\Library\Helpers\EncryptionHelper;

/**
 * Reads stored upload values directly, without hydrating forms or modifying assets.
 *
 * Illuminate DB (no Yii Connection / craft\db\Query).
 */
class UploadIntegrityScan
{
    private const BATCH_SIZE = 25;

    private \Closure $checkAsset;
    private \Closure $decrypt;

    public function __construct(?\Closure $checkAsset = null, ?\Closure $decrypt = null, private bool $sitesEnabled = false)
    {
        $this->decrypt = $decrypt ?? static fn (string $value, string $formUid) => EncryptionHelper::decrypt(EncryptionHelper::getKey($formUid), $value);
        $this->checkAsset = $checkAsset ?? static function (int $id): ?string {
            $asset = Elements::getElementById($id, Asset::class, '*');
            if (!$asset) {
                return 'The referenced asset no longer exists.';
            }

            return $asset->getVolume()->sourceDisk()->exists($asset->getPath()) ? null : 'The asset exists, but its stored file is missing.';
        };
    }

    public function getTasks(): array
    {
        $fields = DB::table('freeform_forms_fields as field')
            ->select(['field.*', 'form.name as formName', 'form.handle as formHandle', 'form.uid as formUid'])
            ->join('freeform_forms as form', 'form.id', '=', 'field.formId')
            ->whereNull('form.dateArchived')
            ->orderBy('field.id')
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all()
        ;
        $tasks = [];
        foreach ($fields as $field) {
            $tableField = $field['type'] === TableField::class;
            if (!$tableField && !is_a($field['type'], FileUploadInterface::class, true)) {
                continue;
            }
            $metadata = json_decode($field['metadata'], true);
            $columns = [];
            $invalid = !\is_array($metadata) || ($tableField && !\is_array($metadata['tableLayout'] ?? []));
            if ($tableField && !$invalid) {
                foreach ($metadata['tableLayout'] ?? [] as $index => $column) {
                    if (!\is_array($column)) {
                        $invalid = true;

                        break;
                    }
                    if (($column['type'] ?? null) === TableField::COLUMN_TYPE_FILE) {
                        $columns[] = $index;
                    }
                }
                if (!$columns && !$invalid) {
                    continue;
                }
            }
            $tasks[] = [
                'table' => Submission::generateContentTableName((int) $field['formId'], $field['formHandle']),
                'column' => Submission::generateFieldColumnName((int) $field['id'], $metadata['handle'] ?? ''),
                'form' => $field['formName'],
                'formId' => (int) $field['formId'],
                'formUid' => $field['formUid'],
                'field' => $metadata['label'] ?? $metadata['handle'] ?? (string) $field['id'],
                'columns' => $columns,
                'invalid' => $invalid,
            ];
        }

        return $tasks;
    }

    public function scanTask(array $task, int $cursor = 0, ?int $maxId = null, int $offset = 0): array
    {
        $result = ['cursor' => $cursor, 'maxId' => $maxId, 'offset' => $offset, 'scanned' => 0, 'complete' => true, 'results' => []];
        $context = ['form' => $task['form'], 'formId' => $task['formId'] ?? 0, 'field' => $task['field']];
        if ($task['invalid']) {
            $result['results'][] = $this->issue($context, 'This upload field could not be checked because its configuration is unreadable.', true);

            return $result;
        }

        $table = Submission::stripTablePrefixToken($task['table']);

        try {
            $maxId ??= (int) DB::table($table)->max('id');
            $result['maxId'] = $maxId;
            $site = DB::table('elements_sites as elementSite')
                ->select('site.handle')
                ->join('sites as site', 'site.id', '=', 'elementSite.siteId')
                ->whereColumn('elementSite.elementId', 'content.id')
                ->orderBy('elementSite.siteId')
                ->limit(1)
            ;
            if ($this->sitesEnabled) {
                $site->join('freeform_forms_sites as formSite', 'formSite.siteId', '=', 'site.id')
                    ->where('formSite.formId', $task['formId'] ?? 0)
                ;
            }
            $rows = DB::table($table.' as content')
                ->select([
                    'content.id',
                    'content.'.$task['column'],
                    'submission.id as submissionId',
                    'submission.isSpam',
                    'submission.isHidden',
                    'status.id as submissionStatusId',
                    'element.id as elementId',
                    'element.type as elementType',
                    'element.archived',
                    'element.dateDeleted',
                ])
                ->selectSub($site, 'siteHandle')
                ->leftJoin('freeform_submissions as submission', static function ($join) use ($task) {
                    $join->on('submission.id', '=', 'content.id')
                        ->where('submission.formId', $task['formId'] ?? 0)
                    ;
                })
                ->leftJoin('elements as element', 'element.id', '=', 'submission.id')
                ->leftJoin('freeform_statuses as status', 'status.id', '=', 'submission.statusId')
                ->where('content.id', '>', $cursor)
                ->where('content.id', '<=', $maxId)
                ->orderBy('content.id')
                ->limit(self::BATCH_SIZE)
                ->get()
                ->map(static fn ($row) => (array) $row)
                ->all()
            ;
        } catch (\Throwable) {
            $result['results'][] = $this->issue($context, 'The stored upload column could not be read. Check the database structure.', true);

            return $result;
        }

        // Both database rows and storage lookups are bounded per request. The offset
        // resumes a submission with many files without checking earlier files again.
        $checked = [];
        $lookups = 0;
        $baseContext = $context;
        foreach ($rows as $row) {
            $isSpam = $this->boolean($row['isSpam']);
            $compatibleElement = null !== $row['elementId'] && is_a($row['elementType'] ?? '', Submission::class, true);
            $context = $baseContext + [
                'submission' => (int) $row['id'],
                'submissionAvailable' => null !== $row['submissionId'] && $compatibleElement && null !== $row['submissionStatusId'] && null === $row['dateDeleted'] && !empty($row['siteHandle']),
                'isSpam' => $isSpam,
                'siteHandle' => $row['siteHandle'],
            ];

            $value = $row[$task['column']];
            // Trash retains submission content for restoration. It is not an
            // active upload problem and its normal editor cannot be opened.
            if (null !== $row['dateDeleted'] || $this->boolean($row['archived']) || ($isSpam && $this->boolean($row['isHidden']))) {
                $result['cursor'] = (int) $row['id'];
                $result['offset'] = 0;

                continue;
            }
            if (!$context['submissionAvailable']) {
                if (null !== $value && !\in_array(trim((string) $value), ['', '[]', 'null'], true)) {
                    $message = match (true) {
                        null === $row['submissionId'] => 'The stored upload row has no matching submission. Run the Related Data Integrity check to investigate.',
                        null === $row['elementId'] => 'The submission has no matching Craft element. Run the Orphaned Submissions check to investigate.',
                        !$compatibleElement => 'The stored submission points to an incompatible Craft element. Run the database integrity console utility.',
                        null === $row['submissionStatusId'] => 'The submission’s status no longer exists, so its editor cannot open. Run the database integrity console utility.',
                        $this->sitesEnabled => 'The submission is unavailable in the form’s assigned sites. Check the form’s site settings.',
                        default => 'The submission has no site record and cannot be opened. Check the database integrity.',
                    };
                    if (null === $row['submissionId'] || null === $row['elementId']) {
                        $context['integrityCheck'] = null === $row['submissionId'] ? 'related' : 'orphan';
                    } elseif (!$compatibleElement || null === $row['submissionStatusId']) {
                        $context['integrityCheck'] = 'console';
                    }
                    $result['results'][] = $this->issue($context, $message);
                }
                $result['cursor'] = (int) $row['id'];
                $result['offset'] = 0;

                continue;
            }
            if (\is_string($value) && str_starts_with($value, 'encrypted:')) {
                try {
                    if (empty($task['formUid'])) {
                        throw new \UnexpectedValueException('Missing form UID.');
                    }
                    $value = ($this->decrypt)($value, $task['formUid']);
                    if (!\is_string($value)) {
                        throw new \UnexpectedValueException('Unable to decrypt upload value.');
                    }
                } catch (\Throwable) {
                    $result['results'][] = $this->issue($context, 'This encrypted upload value could not be decrypted with the current site key and was not checked.', true, true);
                    $result['cursor'] = (int) $row['id'];
                    $result['offset'] = 0;

                    continue;
                }
            }

            try {
                $ids = $this->getAssetIds($value, $task['columns']);
            } catch (\Throwable) {
                $result['results'][] = $this->issue($context, 'The stored upload value could not be read.', true);
                $ids = [];
            }
            foreach (\array_slice($ids, $result['offset']) as $id) {
                try {
                    if (!\array_key_exists($id, $checked)) {
                        $checked[$id] = ($this->checkAsset)($id);
                    }
                    ++$result['scanned'];
                    if (null !== $checked[$id]) {
                        $result['results'][] = $this->issue($context + ['asset' => $id], $checked[$id]);
                    }
                } catch (\Throwable) {
                    $result['results'][] = $this->issue($context + ['asset' => $id], 'The asset storage could not be checked. Check the volume connection and permissions.', true);
                }
                ++$result['offset'];
                if (++$lookups >= self::BATCH_SIZE) {
                    if ($result['offset'] >= \count($ids)) {
                        $result['cursor'] = (int) $row['id'];
                        $result['offset'] = 0;
                    }
                    $result['complete'] = $result['cursor'] >= $maxId;

                    return $result;
                }
            }
            $result['cursor'] = (int) $row['id'];
            $result['offset'] = 0;
        }
        $result['complete'] = \count($rows) < self::BATCH_SIZE || $result['cursor'] >= $maxId;

        return $result;
    }

    private function boolean(mixed $value): bool
    {
        return \in_array($value, [true, 1, '1', 't', 'true'], true);
    }

    private function getAssetIds(mixed $value, array $columns): array
    {
        if (null === $value || '' === $value) {
            return [];
        }
        $value = \is_string($value) ? json_decode($value, true, flags: \JSON_THROW_ON_ERROR) : $value;
        if (!\is_array($value)) {
            throw new \UnexpectedValueException('Invalid upload value.');
        }
        if ($columns) {
            $ids = [];
            foreach ($value as $row) {
                if (!\is_array($row)) {
                    throw new \UnexpectedValueException('Invalid table row.');
                }
                foreach ($columns as $column) {
                    $cell = $row[$column] ?? [];
                    if (!\is_array($cell)) {
                        throw new \UnexpectedValueException('Invalid table upload value.');
                    }
                    $ids = array_merge($ids, $cell);
                }
            }
            $value = $ids;
        }
        foreach ($value as $id) {
            if (false === filter_var($id, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                throw new \UnexpectedValueException('Invalid asset ID.');
            }
        }

        return array_map('intval', $value);
    }

    private function issue(array $context, string $message, bool $skipped = false, bool $informational = false): array
    {
        return ['context' => $context, 'message' => $message, 'skipped' => $skipped, 'informational' => $informational];
    }
}
