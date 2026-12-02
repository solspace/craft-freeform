<?php

namespace Solspace\Freeform\Services;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Cp\Icons;
use CraftCms\Cms\Support\Html;
use CraftCms\Cms\Support\Template;
use Solspace\Freeform\Attributes\Property\Validators\IconName;
use Twig\Markup;

class FormIconService
{
    private array $icons = [];

    public function getMarkup(?string $name): ?Markup
    {
        $svg = $this->getSvg($name);

        return null !== $svg ? Template::raw($svg) : null;
    }

    public function getSvg(?string $name): ?string
    {
        if (null === $name || '' === $name || !$this->isSupported() || (new IconName())->validate($name)) {
            return null;
        }

        // Only resolve Craft system names, never SVG markup, paths, or URLs.
        if (!\array_key_exists($name, $this->icons)) {
            $this->icons[$name] = $this->renderIcon($name) ?: null;
        }

        return $this->icons[$name];
    }

    protected function isSupported(): bool
    {
        return version_compare(Cms::version(), '5.0.0', '>=') && method_exists(Icons::class, 'svg');
    }

    protected function renderIcon(string $name): ?string
    {
        if (\in_array($name, ['envelope-slash', 'scribble-slash'], true)) {
            return Html::svg(__DIR__.'/../Resources/icons/spam/'.$name.'.svg', false, true);
        }

        return Icons::svg($name);
    }
}
