<?php

namespace Solspace\Freeform\Services\Pro;

use Solspace\Freeform\Events\Export\Notifications\AfterDeleteEvent;
use Solspace\Freeform\Events\Export\Notifications\AfterSaveEvent;
use Solspace\Freeform\Events\Export\Notifications\BeforeDeleteEvent;
use Solspace\Freeform\Events\Export\Notifications\BeforeSaveEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Models\Eloquent\EloquentReadGate;
use Solspace\Freeform\Models\Eloquent\ExportNotificationRepository;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;

/** Plain service. */
class ExportNotificationsService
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

    /** Craft 6 Eloquent read path. Lazily created. */
    private ?EloquentReadGate $eloquent = null;

    /**
     * @return ExportNotificationRecord[]
     */
    public function getAll(): array
    {
        [$resolved, $rows] = $this->eloquent()->attempt(
            static fn (ExportNotificationRepository $repository): array => $repository->allRows(),
            __METHOD__,
        );
        if ($resolved) {
            return array_map(ExportNotificationRecord::fromRow(...), $rows);
        }

        return ExportNotificationRecord::find()->all();
    }

    public function getAllById(): array
    {
        [$resolved, $rows] = $this->eloquent()->attempt(
            static fn (ExportNotificationRepository $repository): array => $repository->allRowsById(),
            __METHOD__,
        );
        if ($resolved) {
            return $rows;
        }

        return ExportNotificationRecord::find()
            ->indexBy('id')
            ->asArray()
            ->all()
        ;
    }

    public function getAllNamesById(): array
    {
        [$resolved, $names] = $this->eloquent()->attempt(
            static fn (ExportNotificationRepository $repository): array => $repository->namesById(),
            __METHOD__,
        );
        if ($resolved) {
            return $names;
        }

        return ExportNotificationRecord::find()
            ->select('name')
            ->indexBy('id')
            ->asArray()
            ->column()
        ;
    }

    public function getById(?int $id = null): ?ExportNotificationRecord
    {
        if (null === $id) {
            return null;
        }

        [$resolved, $row] = $this->eloquent()->attempt(
            static fn (ExportNotificationRepository $repository): ?array => $repository->findRowById($id),
            __METHOD__,
        );
        if ($resolved) {
            return $row ? ExportNotificationRecord::fromRow($row) : null;
        }

        return ExportNotificationRecord::findOne(['id' => $id]);
    }

    /**
     * Test seam / manual override for the Eloquent reader. Pass null to re-evaluate availability.
     */
    public function setEloquentRepository(?ExportNotificationRepository $repository): void
    {
        $this->eloquent()->set($repository);
    }

    public function save(ExportNotificationRecord $record): bool
    {
        $record->validate();

        $beforeSaveEvent = new BeforeSaveEvent($record);
        app(FreeformDispatcher::class)->dispatch($beforeSaveEvent);

        if ($beforeSaveEvent->isValid && $record->errors()->isEmpty()) {
            if (ExportNotificationRepository::isAvailable()) {
                $repository = new ExportNotificationRepository();
                $attributes = [
                    'profileId' => (int) $record->profileId,
                    'enabled' => (bool) $record->enabled,
                    'name' => $record->name,
                    'fileType' => $record->fileType,
                    'fileName' => $record->fileName,
                    'frequency' => $record->frequency,
                    'cronExpression' => $record->cronExpression,
                    'recipients' => \is_array($record->recipients)
                        ? json_encode($record->recipients)
                        : $record->recipients,
                    'subject' => $record->subject,
                    'message' => $record->message,
                    'messageFormat' => $record->getMessageFormat(),
                ];
                $row = $record->id
                    ? $repository->updateRow((int) $record->id, $attributes)
                    : $repository->createRow($attributes);
                if (null === $row) {
                    throw new \RuntimeException('Export notification Eloquent write returned null.');
                }
                ExportNotificationRecord::hydrateFromRow($record, $row);
            } elseif (!$record->save(false)) {
                return false;
            }
            app(FreeformDispatcher::class)->dispatch(new AfterSaveEvent($record));

            return true;
        }

        return false;
    }

    public function deleteById(int $id): bool
    {
        $record = $this->getById($id);
        if (!$record) {
            return false;
        }

        $beforeDeleteEvent = new BeforeDeleteEvent($record);
        app(FreeformDispatcher::class)->dispatch($beforeDeleteEvent);

        if (!$beforeDeleteEvent->isValid) {
            return false;
        }

        if (ExportNotificationRepository::isAvailable()) {
            (new ExportNotificationRepository())->deleteById((int) $record->id);
        } else {
            $record->delete();
        }
        app(FreeformDispatcher::class)->dispatch(new AfterDeleteEvent($record));

        return true;
    }

    /**
     * @return EloquentReadGate<ExportNotificationRepository>
     */
    private function eloquent(): EloquentReadGate
    {
        return $this->eloquent ??= new EloquentReadGate(
            ExportNotificationRepository::isAvailable(...),
            static fn (): ExportNotificationRepository => new ExportNotificationRepository(),
        );
    }
}
