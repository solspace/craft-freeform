<?php

namespace Solspace\Freeform\Services\Notifications;

use Solspace\Freeform\Events\Notifications\AfterSaveWrapperEvent;
use Solspace\Freeform\Events\Notifications\BeforeSaveWrapperEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Models\Eloquent\EloquentReadGate;
use Solspace\Freeform\Models\Eloquent\NotificationWrapperRepository;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Services\BaseService;

class NotificationWrappersService extends BaseService
{
    /**
     * @deprecated 6.0.0 Listen for {@see BeforeSaveWrapperEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_SAVE = 'before-save';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterSaveWrapperEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_SAVE = 'after-save';

    /** Craft 6 Eloquent read path. Lazily created. */
    private ?EloquentReadGate $eloquent = null;

    /**
     * @return NotificationWrapperRecord[]
     */
    public function getAll(): array
    {
        [$resolved, $rows] = $this->eloquent()->attempt(
            static fn (NotificationWrapperRepository $repository): array => $repository->allRows(),
            __METHOD__,
        );

        if ($resolved) {
            return array_map(NotificationWrapperRecord::fromRow(...), $rows);
        }

        return NotificationWrapperRecord::find()->all();
    }

    public function getById(int $id): ?NotificationWrapperRecord
    {
        [$resolved, $row] = $this->eloquent()->attempt(
            static fn (NotificationWrapperRepository $repository): ?array => $repository->findRowById($id),
            __METHOD__,
        );

        if ($resolved) {
            return $row ? NotificationWrapperRecord::fromRow($row) : null;
        }

        return NotificationWrapperRecord::findOne(['id' => $id]);
    }

    /**
     * Test seam / manual override for the Eloquent reader. Pass null to re-evaluate availability.
     */
    public function setEloquentRepository(?NotificationWrapperRepository $repository): void
    {
        $this->eloquent()->set($repository);
    }

    public function save(NotificationWrapperRecord $record): bool
    {
        $dispatcher = app(FreeformDispatcher::class);
        $event = $dispatcher->dispatch(new BeforeSaveWrapperEvent($record));

        if (!$record->validate()) {
            return false;
        }

        if (NotificationWrapperRepository::isAvailable()) {
            $repository = new NotificationWrapperRepository();
            $attributes = [
                'name' => $record->name,
                'handle' => $record->handle,
                'description' => $record->description,
                'content' => $record->content,
                'allowAdvancedTwig' => (bool) $record->allowAdvancedTwig,
            ];
            $row = $record->id
                ? $repository->updateRow((int) $record->id, $attributes)
                : $repository->createRow($attributes);
            if (null === $row) {
                return false;
            }
            NotificationWrapperRecord::hydrateFromRow($record, $row);
        } elseif (!$record->save(false)) {
            return false;
        }

        $dispatcher->dispatch($event->toPhase(AfterSaveWrapperEvent::class));

        return true;
    }

    public function delete(int $id): bool
    {
        $record = $this->getById($id);
        if (!$record) {
            return false;
        }

        if (NotificationWrapperRepository::isAvailable()) {
            return (new NotificationWrapperRepository())->deleteById($id);
        }

        return (bool) $record->delete();
    }

    /**
     * @return EloquentReadGate<NotificationWrapperRepository>
     */
    private function eloquent(): EloquentReadGate
    {
        return $this->eloquent ??= new EloquentReadGate(
            NotificationWrapperRepository::isAvailable(...),
            static fn (): NotificationWrapperRepository => new NotificationWrapperRepository(),
        );
    }
}
