<?php

namespace Solspace\Freeform\Events\Honeypot;

use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}
 * so listeners can alter the rendered honeypot markup.
 *
 * Replaces the legacy `Honeypot::EVENT_RENDER_HONEYPOT` Yii event.
 */
class RenderHoneypotEvent
{
    public function __construct(private string $output) {}

    public function fields(): array
    {
        return ['output'];
    }

    public function getOutput(): string
    {
        return $this->output;
    }

    public function setOutput(string $output): void
    {
        $this->output = $output;
    }
}
