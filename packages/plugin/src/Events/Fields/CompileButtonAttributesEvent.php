<?php

namespace Solspace\Freeform\Events\Fields;

use Solspace\Freeform\Form\Layout\Page\Buttons\ButtonAttributesCollection;
use Solspace\Freeform\Form\Layout\Page\Buttons\PageButtons;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class CompileButtonAttributesEvent
{
    public function __construct(
        private PageButtons $buttons,
        private ButtonAttributesCollection $attributes,
    ) {}

    public function getButtons(): PageButtons
    {
        return $this->buttons;
    }

    public function getAttributes(): ButtonAttributesCollection
    {
        return $this->attributes;
    }

    public function setAttributes(ButtonAttributesCollection $attributes): self
    {
        $this->attributes = $attributes;

        return $this;
    }
}
