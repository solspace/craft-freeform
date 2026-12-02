<?php

namespace Solspace\Freeform\Events\Export\Profiles;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Models\Pro\ExportProfileModel;

/**
 * Freeform-owned cancelable event (no Yii / Craft base). Dispatched via {@see FreeformDispatcher}.
 *
 * Listen for the phase subclasses {@see BeforeSaveEvent} and {@see AfterSaveEvent}.
 */
class SaveEvent extends CancelableEvent
{
    public function __construct(
        private ExportProfileModel $model,
        private bool $new = false,
    ) {}

    public function fields(): array
    {
        return ['isValid', 'model', 'new'];
    }

    public function getModel(): ExportProfileModel
    {
        return $this->model;
    }

    public function isNew(): bool
    {
        return $this->new;
    }
}
