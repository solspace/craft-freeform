<?php

namespace Solspace\Freeform\Library\Database;

use Illuminate\Support\Facades\DB;

/**
 * Read-only, bounded scans of submissions whose Craft element or form is missing.
 *
 * Illuminate DB.
 */
class OrphanedSubmissionScanner
{
    private const BATCH_SIZE = 1000;

    /**
     * The initial maximum ID excludes submissions created after the scan starts.
     *
     * @return array{cursor: int, maxId: int, scanned: int, affected: int, complete: bool}
     */
    public function scan(int $cursor = 0, ?int $maxId = null): array
    {
        if ($cursor < 0 || (null !== $maxId && $maxId < 0)) {
            throw new \InvalidArgumentException('Scan cursors must be non-negative.');
        }

        $maxId ??= (int) (DB::table('freeform_submissions')->max('id') ?? 0);
        $ids = DB::table('freeform_submissions')
            ->where('id', '>', $cursor)
            ->where('id', '<=', $maxId)
            ->orderBy('id')
            ->limit(self::BATCH_SIZE)
            ->pluck('id')
            ->all()
        ;

        $nextCursor = $ids ? (int) end($ids) : $cursor;
        $affected = 0;
        if ($ids) {
            $affected = (int) (DB::selectOne(
                'SELECT COUNT(*) AS aggregate FROM '.SoftSchema::quoteTable('freeform_submissions').' s WHERE '
                .SoftSchema::quoteAliasColumn('s', 'id').' > ? AND '.SoftSchema::quoteAliasColumn('s', 'id').' <= ? AND ('
                .'NOT EXISTS (SELECT 1 FROM '.SoftSchema::quoteTable('elements').' e WHERE '.SoftSchema::quoteAliasColumn('e', 'id').' = '.SoftSchema::quoteAliasColumn('s', 'id').') OR ('
                .SoftSchema::quoteAliasColumn('s', 'formId').' IS NOT NULL AND NOT EXISTS (SELECT 1 FROM '.SoftSchema::quoteTable('freeform_forms').' f WHERE '.SoftSchema::quoteAliasColumn('f', 'id').' = '.SoftSchema::quoteAliasColumn('s', 'formId').')))',
                [$cursor, $nextCursor]
            )->aggregate ?? 0);
        }

        return [
            'cursor' => $nextCursor,
            'maxId' => $maxId,
            'scanned' => \count($ids),
            'affected' => $affected,
            'complete' => \count($ids) < self::BATCH_SIZE || $nextCursor >= $maxId,
        ];
    }
}
