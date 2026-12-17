<?php

namespace Solspace\Freeform\Bundles\Form\SaveForm;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Solspace\Freeform\Bundles\Form\SaveForm\Events\SavedFormsPurgedEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Records\SavedFormRecord;

/**
 * Illuminate DB only (Yii Connection dual-path removed).
 */
class SavedFormCleanup
{
    private const BATCH_SIZE = 100;

    public function __construct(
        private ?FreeformDispatcher $dispatcher = null,
    ) {}

    public function purgeExpired(\DateTimeInterface $expirationTime, int $ttlDays): void
    {
        $cutoff = \DateTimeImmutable::createFromInterface($expirationTime)
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s')
        ;

        if (!$this->hasListeners()) {
            DB::table(self::table())->where('dateUpdated', '<', $cutoff)->delete();

            return;
        }

        $this->purge(
            static fn () => DB::table(self::table())
                ->where('dateUpdated', '<', $cutoff)
                ->orderBy('id')
                ->limit(self::BATCH_SIZE)
                ->lockForUpdate()
                ->get(['id', 'token', 'formId'])
                ->map(static fn ($row): array => (array) $row)
                ->all(),
            SavedFormsPurgedEvent::REASON_TTL_EXPIRED,
            $cutoff,
            $ttlDays,
        );
    }

    public function purgeForSession(string $sessionId, int $limit): void
    {
        if ('' === $sessionId || $limit <= 0) {
            return;
        }

        if (!$this->hasListeners()) {
            do {
                $ids = DB::table(self::table())
                    ->where('sessionId', $sessionId)
                    ->where('countsTowardSessionLimit', true)
                    ->orderByDesc('dateUpdated')
                    ->orderByDesc('id')
                    ->limit(self::BATCH_SIZE)
                    ->offset($limit)
                    ->pluck('id')
                    ->all()
                ;
                if ($ids) {
                    DB::table(self::table())->whereIn('id', $ids)->delete();
                }
            } while (\count($ids) === self::BATCH_SIZE);

            return;
        }

        $this->purge(
            static function () use ($sessionId, $limit): array {
                $ids = DB::table(self::table())
                    ->where('sessionId', $sessionId)
                    ->where('countsTowardSessionLimit', true)
                    ->orderByDesc('dateUpdated')
                    ->orderByDesc('id')
                    ->offset($limit)
                    ->limit(self::BATCH_SIZE)
                    ->lockForUpdate()
                    ->pluck('id')
                    ->all()
                ;
                if (!$ids) {
                    return [];
                }

                return DB::table(self::table())
                    ->whereIn('id', $ids)
                    ->orderByDesc('dateUpdated')
                    ->orderByDesc('id')
                    ->get(['id', 'token', 'formId'])
                    ->map(static fn ($row): array => (array) $row)
                    ->all()
                ;
            },
            SavedFormsPurgedEvent::REASON_SESSION_LIMIT,
        );
    }

    private static function table(): string
    {
        return str_replace(['{{%', '}}'], '', SavedFormRecord::TABLE);
    }

    private function dispatcher(): FreeformDispatcher
    {
        return $this->dispatcher ??= app(FreeformDispatcher::class);
    }

    private function hasListeners(): bool
    {
        return $this->dispatcher()->hasListeners(SavedFormsPurgedEvent::class);
    }

    /**
     * @param callable(): list<array<string, mixed>> $fetchBatch
     */
    private function purge(callable $fetchBatch, string $reason, ?string $cutoff = null, ?int $ttlDays = null): void
    {
        do {
            $records = DB::transaction(static function () use ($fetchBatch): array {
                $records = $fetchBatch();
                if ($records) {
                    DB::table(self::table())
                        ->whereIn('id', array_column($records, 'id'))
                        ->delete()
                    ;
                }

                return $records;
            });

            if (!$records) {
                return;
            }

            $this->dispatchPurged($records, $reason, $cutoff, $ttlDays);
        } while (\count($records) === self::BATCH_SIZE);
    }

    /**
     * @param list<array<string, mixed>> $records
     */
    private function dispatchPurged(array $records, string $reason, ?string $cutoff, ?int $ttlDays): void
    {
        $records = array_map(static fn (array $record): array => [
            'id' => (int) $record['id'],
            'token' => (string) $record['token'],
            'formId' => (int) $record['formId'],
        ], $records);

        try {
            $this->dispatcher()->dispatch(new SavedFormsPurgedEvent($records, $reason, $cutoff, $ttlDays));
        } catch (\Throwable $exception) {
            // Cleanup has succeeded; a custom listener must not break the
            // request or prevent the remaining stale records being purged.
            Log::error((string) $exception, ['category' => __METHOD__]);
        }
    }
}
