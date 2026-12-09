<?php

namespace Solspace\Freeform\Widgets;

use CraftCms\Cms\Dashboard\Widgets\Widget;
use CraftCms\Cms\Ui\Controls\Choice;
use CraftCms\Cms\Ui\Enums\ChoicePresentation;
use CraftCms\Cms\Ui\Ui;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Services\ChartsService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Pro\WidgetsService;

/**
 * Craft 6 dashboard widget base.
 *
 * Body HTML uses {@see template()} → `craft:html-widget`. Settings use
 * {@see Ui} controls (Choice/Text/etc., which render via FormFields).
 */
abstract class AbstractWidget extends Widget
{
    private string $widgetBodyHtml = '';

    /**
     * Public body HTML for CP refresh/iframe callers that still invoke getBodyHtml().
     */
    public function getBodyHtml(): string
    {
        return $this->renderBodyHtml();
    }

    public function component(): ?string
    {
        $this->widgetBodyHtml = $this->getBodyHtml();

        return 'craft:html-widget';
    }

    public function props(): array
    {
        return ['html' => $this->widgetBodyHtml !== '' ? $this->widgetBodyHtml : $this->getBodyHtml()];
    }

    public function getTitle(): ?string
    {
        return property_exists($this, 'title') && \is_string($this->title) && '' !== $this->title
            ? $this->title
            : static::displayName();
    }

    abstract protected function renderBodyHtml(): string;

    protected function getFormService(): FormsService
    {
        return Freeform::getInstance()->forms;
    }

    protected function getWidgetsService(): WidgetsService
    {
        return Freeform::getInstance()->widgets;
    }

    protected function getChartsService(): ChartsService
    {
        return Freeform::getInstance()->charts;
    }

    /**
     * @param array<int|string, string> $forms id => name
     */
    protected function formIdsChoice(string $name, array|string|null $value, array $forms): Choice
    {
        $options = [];
        foreach ($forms as $id => $label) {
            $options[] = ['label' => (string) $label, 'value' => $id];
        }

        $selected = '*' === $value || null === $value || [] === $value
            ? Choice::ALL_VALUE
            : (array) $value;

        return Choice::make($name)
            ->value($selected)
            ->options($options)
            ->allOption(Freeform::t('All'))
        ;
    }

    /**
     * @param array<string, string> $options value => label
     */
    protected function selectChoice(string $name, mixed $value, array $options): Choice
    {
        $list = [];
        foreach ($options as $optionValue => $label) {
            $list[] = ['label' => (string) $label, 'value' => $optionValue];
        }

        return Choice::make($name)->value($value)->options($list)->withoutPlaceholder();
    }

    /**
     * @param array<string, string> $options value => label
     */
    protected function checkboxChoice(string $name, mixed $value, array $options): Choice
    {
        $list = [];
        foreach ($options as $optionValue => $label) {
            $list[] = ['label' => (string) $label, 'value' => $optionValue];
        }

        return Choice::make($name)
            ->value((array) $value)
            ->options($list)
            ->multiple()
            ->presentation(ChoicePresentation::Checkboxes)
        ;
    }
}
