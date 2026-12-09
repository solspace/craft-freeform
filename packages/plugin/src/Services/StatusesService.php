<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Services;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Statuses\AfterDeleteEvent;
use Solspace\Freeform\Events\Statuses\AfterSaveEvent;
use Solspace\Freeform\Events\Statuses\BeforeDeleteEvent;
use Solspace\Freeform\Events\Statuses\BeforeSaveEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Database\StatusHandlerInterface;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Models\Eloquent\EloquentReadGate;
use Solspace\Freeform\Models\Eloquent\StatusRepository;
use Solspace\Freeform\Models\StatusModel;
use Solspace\Freeform\Records\SoftStatusRecord;
use Solspace\Freeform\Records\StatusRecord;

class StatusesService extends BaseService implements StatusHandlerInterface
{
    /**
     * @deprecated 6.0.0 Listen for {@see BeforeSaveEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_SAVE = 'beforeSave';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterSaveEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_SAVE = 'afterSave';

    /**
     * @deprecated 6.0.0 Listen for {@see BeforeDeleteEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_DELETE = 'beforeDelete';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterDeleteEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_DELETE = 'afterDelete';

    /** @var StatusModel[] */
    private static $statusCache = [];

    /** @var StatusModel[] */
    private static $statusByHandleCache = [];
    private static $allStatusesLoaded;

    /** Craft 6 Eloquent read path. Lazily created. */
    private ?EloquentReadGate $eloquent = null;

    public function getDefaultStatusId(): int
    {
        return Freeform::getInstance()
            ->settings
            ->getSettingsModel()
            ->defaults
            ->settings
            ->dataStorage
            ->defaultStatus
            ->getValue()
        ;
    }

    /**
     * @return StatusRecord[]
     */
    public function getAllStatuses(bool $indexById = true): array
    {
        if (null === self::$statusCache || !self::$allStatusesLoaded) {
            self::$statusCache = [];

            [$resolved, $results] = $this->eloquent()->attempt(
                static fn (StatusRepository $repository): array => $repository->allRows(),
                __METHOD__,
            );

            if (!$resolved) {
                $results = $this->statusRows();
            }

            foreach ($results as $result) {
                $status = $this->createStatus($result);

                self::$statusCache[$status->id] = $status;
            }

            self::$allStatusesLoaded = true;
        }

        if (!$indexById) {
            return array_values(self::$statusCache);
        }

        return self::$statusCache;
    }

    public function getAllStatusNames(bool $indexById = true): array
    {
        $list = [];
        foreach ($this->getAllStatuses() as $status) {
            if ($indexById) {
                $list[$status->id] = Freeform::t($status->name);
            } else {
                $list[] = Freeform::t($status->name);
            }
        }

        return $list;
    }

    public function getAllStatusIds(): array
    {
        [$resolved, $ids] = $this->eloquent()->attempt(
            static fn (StatusRepository $repository): array => $repository->allIds(),
            __METHOD__,
        );

        if ($resolved) {
            return $ids;
        }

        return DB::table(StatusRecord::TABLE_STD)
            ->orderBy('name')
            ->pluck('id')
            ->all()
        ;
    }

    public function getStatusById(?int $id): ?StatusModel
    {
        if (null === $id) {
            return null;
        }

        if (!isset(self::$statusCache[$id])) {
            [$resolved, $result] = $this->eloquent()->attempt(
                static fn (StatusRepository $repository): ?array => $repository->findRowById($id),
                __METHOD__,
            );

            if (!$resolved) {
                $row = DB::table(StatusRecord::TABLE_STD)->where('id', $id)->first();
                $result = $row ? (array) $row : null;
            }

            $status = null;
            if ($result) {
                $status = $this->createStatus($result);
            }

            self::$statusCache[$id] = $status;
        }

        return self::$statusCache[$id];
    }

    public function getStatusByHandle(string $handle): ?StatusModel
    {
        if (!\array_key_exists($handle, self::$statusByHandleCache)) {
            [$resolved, $result] = $this->eloquent()->attempt(
                static fn (StatusRepository $repository): ?array => $repository->findRowByHandle($handle),
                __METHOD__,
            );

            if (!$resolved) {
                $row = DB::table(StatusRecord::TABLE_STD)->where('handle', $handle)->first();
                $result = $row ? (array) $row : null;
            }

            $status = null;
            if ($result) {
                $status = $this->createStatus($result);
            }

            self::$statusByHandleCache[$handle] = $status;
        }

        return self::$statusByHandleCache[$handle];
    }

    public function save(StatusModel $model): bool
    {
        $isNew = !$model->id;
        $soft = StatusRecord::softAvailable();

        if (!$isNew) {
            $record = $soft
                ? SoftStatusRecord::findOne(['id' => $model->id])
                : StatusRecord::findOne(['id' => $model->id]);
        } else {
            $record = $soft ? SoftStatusRecord::create() : StatusRecord::create();
        }

        if (!$record) {
            return false;
        }

        $record->name = $model->name;
        $record->handle = $model->handle;
        $record->color = $model->color;
        $record->sortOrder = $model->sortOrder;

        $record->validate();
        $model->addErrors($record->getErrors());

        $beforeSaveEvent = new BeforeSaveEvent($model, $isNew);
        app(FreeformDispatcher::class)->dispatch($beforeSaveEvent);

        if ($beforeSaveEvent->isValid && $model->errors()->isEmpty()) {
            try {
                DB::transaction(static function () use ($record, $model, $isNew, $soft): void {
                    if ($soft) {
                        $record->save(false);
                    } elseif (StatusRepository::isAvailable()) {
                        $repository = new StatusRepository();
                        $attributes = [
                            'name' => $record->name,
                            'handle' => $record->handle,
                            'color' => $record->color,
                            'sortOrder' => $record->sortOrder,
                        ];
                        $row = $isNew
                            ? $repository->createRow($attributes)
                            : $repository->updateRow((int) $record->id, $attributes);
                        if (null === $row) {
                            throw new \RuntimeException('Status Eloquent write returned null.');
                        }
                        StatusRecord::hydrateFromRow($record, $row);
                    } else {
                        $record->save(false);
                    }

                    $model->id = (int) $record->id;
                    self::$statusCache[$model->id] = $model;
                });

                app(FreeformDispatcher::class)->dispatch(new AfterSaveEvent($model, $isNew));

                return true;
            } catch (\Exception $e) {
                throw $e;
            }
        }

        return false;
    }

    public function deleteById(int $id, ?int $replacementStatusId = null): bool
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        $model = $this->getStatusById($id);

        if (!$model || $this->getDefaultStatusId() === $id) {
            return false;
        }

        $beforeDeleteEvent = new BeforeDeleteEvent($model);
        app(FreeformDispatcher::class)->dispatch($beforeDeleteEvent);
        if (!$beforeDeleteEvent->isValid) {
            return false;
        }

        $deleted = DB::transaction(function () use ($id, $replacementStatusId): bool {
            $defaultStatusId = $this->getDefaultStatusId();
            if ($defaultStatusId === $id) {
                return false;
            }

            $destinationId = $replacementStatusId ?? $defaultStatusId;
            $lockedIds = DB::table(StatusRecord::TABLE_STD)
                ->whereIn('id', [$id, $destinationId])
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
            ;
            if ($lockedIds->count() !== 2) {
                return false;
            }

            DB::table(Submission::TABLE_STD)->where('statusId', $id)->update(['statusId' => $destinationId]);
            if (1 !== DB::table(StatusRecord::TABLE_STD)->where('id', $id)->delete()) {
                throw new \RuntimeException('The status could not be deleted after reassigning its submissions.');
            }

            return true;
        });
        if (!$deleted) {
            return false;
        }

        unset(self::$statusCache[$id], self::$statusByHandleCache[$model->handle]);
        app(FreeformDispatcher::class)->dispatch(new AfterDeleteEvent($model));

        return true;
    }

    public function getNextSortOrder(): int
    {
        [$resolved, $max] = $this->eloquent()->attempt(
            static fn (StatusRepository $repository): int => $repository->maxSortOrder(),
            __METHOD__,
        );

        if ($resolved) {
            return $max;
        }

        return (int) DB::table(StatusRecord::TABLE_STD)->max('sortOrder');
    }

    /**
     * Test seam / manual override for the Eloquent reader. Pass null to re-evaluate availability.
     */
    public function setEloquentRepository(?StatusRepository $repository): void
    {
        $this->eloquent()->set($repository);
    }

    /**
     * @return EloquentReadGate<StatusRepository>
     */
    private function eloquent(): EloquentReadGate
    {
        return $this->eloquent ??= new EloquentReadGate(
            StatusRepository::isAvailable(...),
            static fn (): StatusRepository => new StatusRepository(),
        );
    }

    private function createStatus(array $data): StatusModel
    {
        return new StatusModel($data);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function statusRows(): array
    {
        return DB::table(StatusRecord::TABLE_STD.' as statuses')
            ->select([
                'statuses.id',
                'statuses.name',
                'statuses.handle',
                'statuses.color',
                'statuses.sortOrder',
            ])
            ->orderBy('statuses.sortOrder')
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all()
        ;
    }
}
