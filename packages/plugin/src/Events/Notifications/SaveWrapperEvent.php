<?php

namespace Solspace\Freeform\Events\Notifications;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;

/**
 * Freeform-owned cancelable event (no Yii / Craft base). Dispatched via {@see FreeformDispatcher}.
 *
 * Listen for the phase subclasses {@see BeforeSaveWrapperEvent} and {@see AfterSaveWrapperEvent}.
 */
class SaveWrapperEvent extends CancelableEvent
{
    private bool $new;

    public function __construct(
        private NotificationWrapperRecord $record,
    ) {
        $this->new = (bool) $record->id;
    }

    public function fields(): array
    {
        return ['isValid', 'record', 'new'];
    }

    /**
     * Creates a new event of the given phase class carrying over this event's state.
     *
     * @template T of SaveWrapperEvent
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function toPhase(string $class): self
    {
        if (!is_a($class, self::class, true)) {
            throw new \InvalidArgumentException(\sprintf('%s must extend %s.', $class, self::class));
        }

        $phase = new $class($this->record);
        $phase->new = $this->new;
        $phase->isValid = $this->isValid;

        return $phase;
    }

    public function getRecord(): NotificationWrapperRecord
    {
        return $this->record;
    }

    public function isNew(): bool
    {
        return $this->new;
    }
}
