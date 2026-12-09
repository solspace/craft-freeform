<?php

namespace Solspace\Freeform\Events\Freeform;

use CraftCms\Cms\Cp\Data\NavItem;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}
 * when the Freeform CP nav item is built, so listeners can add sub-navigation items.
 *
 * Replaces the legacy `Freeform::EVENT_REGISTER_SUBNAV_ITEMS` Yii event.
 */
class RegisterCpSubnavItemsEvent
{
    public function __construct(
        private NavItem $nav,
        private array $subNavItems,
    ) {}

    public function fields(): array
    {
        return ['nav', 'subNavItems'];
    }

    public function addSubnavItem(
        string $handle,
        string $label,
        string $url,
        ?string $afterHandle = null,
        ?array $extraOptions = null,
    ): self {
        $item = [
            'label' => $label,
            'url' => $url,
        ];

        if (null !== $extraOptions) {
            $item = array_merge($item, $extraOptions);
        }

        if (null !== $afterHandle && isset($this->subNavItems[$afterHandle])) {
            $modifiedArray = [];

            foreach ($this->subNavItems as $key => $value) {
                $modifiedArray[$key] = $value;

                if ($key === $afterHandle) {
                    $modifiedArray[$handle] = $item;
                }
            }

            $this->subNavItems = $modifiedArray;
        } else {
            $this->subNavItems[$handle] = $item;
        }

        return $this;
    }

    public function getNav(): NavItem
    {
        return $this->nav;
    }

    public function getSubnavItems(): array
    {
        return $this->subNavItems;
    }

    public function addToNav(string $property, mixed $value): self
    {
        if (property_exists($this->nav, $property)) {
            $this->nav->{$property} = $value;
        }

        return $this;
    }
}
