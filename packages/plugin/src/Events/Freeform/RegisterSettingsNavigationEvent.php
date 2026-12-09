<?php

namespace Solspace\Freeform\Events\Freeform;

use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}
 * when the Freeform settings navigation is built, so listeners can add headers and items.
 *
 * Replaces the legacy `SettingsService::EVENT_REGISTER_SETTINGS_NAVIGATION` Yii event.
 */
class RegisterSettingsNavigationEvent
{
    /** @var array */
    private $navigation;

    public function __construct(array $navigation)
    {
        $this->navigation = $navigation;
    }

    public function fields(): array
    {
        return ['navigation'];
    }

    public function toArray(): array
    {
        return ['navigation' => $this->navigation];
    }

    public function getNavigation(): array
    {
        return $this->navigation;
    }

    public function addHeader(string $handle, string $title, ?string $afterHandle = null): self
    {
        $item = ['heading' => $title];

        $this->insertItem($handle, $item, $afterHandle);

        return $this;
    }

    public function addNavigationItem(string $handle, string $title, ?string $afterHandle = null): self
    {
        $item = ['title' => $title];

        $this->insertItem($handle, $item, $afterHandle);

        return $this;
    }

    private function insertItem(string $handle, array $item, ?string $afterHandle = null): void
    {
        if (null !== $afterHandle && isset($this->navigation[$afterHandle])) {
            $modifiedArray = [];
            foreach ($this->navigation as $key => $value) {
                $modifiedArray[$key] = $value;
                if ($key === $afterHandle) {
                    $modifiedArray[$handle] = $item;
                }
            }

            $this->navigation = $modifiedArray;
        } else {
            $this->navigation[$handle] = $item;
        }
    }
}
