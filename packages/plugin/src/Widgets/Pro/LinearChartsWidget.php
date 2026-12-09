<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Widgets\Pro;

use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Charts\LinearChartData;
use Solspace\Freeform\Services\Pro\WidgetsService;
use Solspace\Freeform\Widgets\AbstractChartWidget;
use Solspace\Freeform\Widgets\ExtraWidgetInterface;

use function CraftCms\Cms\t;
use function CraftCms\Cms\template;

class LinearChartsWidget extends AbstractChartWidget implements ExtraWidgetInterface
{
    public ?string $title = null;

    public array|string|null $formIds = null;

    public ?bool $aggregate = null;

    public ?string $dateRange = null;

    public ?string $chartType = null;

    public ?bool $includeSpam = null;

    public function __construct(array|object $config = [])
    {
        parent::__construct($config);

        $this->title ??= self::displayName();
        $this->formIds ??= [];
        $this->aggregate ??= false;
        $this->dateRange ??= WidgetsService::RANGE_LAST_30_DAYS;
        $this->chartType ??= WidgetsService::CHART_LINE;
        $this->includeSpam ??= false;
    }

    #[\Override]
    public static function displayName(): string
    {
        return Freeform::getInstance()->name.' '.Freeform::t('Linear Chart');
    }

    #[\Override]
    public static function icon(): string
    {
        return Freeform::getInstance()->getControlPanelIcon();
    }

    #[\Override]
    public function getRules(): array
    {
        return [
            'formIds' => ['required'],
            'chartSize' => ['in:'.implode(',', self::CHART_SIZES)],
            'dateRange' => ['in:'.implode(',', array_keys($this->getWidgetsService()->getDateRanges()))],
            'chartType' => ['in:'.WidgetsService::CHART_LINE.','.WidgetsService::CHART_BAR],
        ];
    }

    #[\Override]
    public function settingsUi(UiContext $context = new UiContext()): Ui
    {
        $forms = $this->getFormService()->getAllFormNames(orderByName: true);

        return Ui::make([
            Field::make(t('Title'))
                ->instructions(Freeform::t('Enter a custom widget title, or leave blank to use default.'))
                ->control(Text::make('title')->value($this->title)),
            Field::make(Freeform::t('Chart Type'))
                ->control($this->selectChoice('chartType', $this->chartType, [
                    WidgetsService::CHART_LINE => Freeform::t('Line'),
                    WidgetsService::CHART_BAR => Freeform::t('Bar'),
                ])),
            Field::make(Freeform::t('Chart Size'))
                ->instructions(Freeform::t('Choose a consistent size for the chart and its legend.'))
                ->control($this->selectChoice('chartSize', $this->getResolvedChartSize(), $this->getChartSizeOptions())),
            Field::make(Freeform::t('Date Range'))
                ->control($this->selectChoice('dateRange', $this->dateRange, Freeform::getInstance()->widgets->getDateRanges())),
            Field::make(Freeform::t('Combine All Forms into One Series'))
                ->control(Lightswitch::make('aggregate')->value((bool) $this->aggregate)),
            Field::make(Freeform::t('Include Spam Submissions'))
                ->instructions(Freeform::t('Include submissions marked as spam in the chart data.'))
                ->control(Lightswitch::make('includeSpam')->value((bool) $this->includeSpam)),
            Field::make(Freeform::t('Forms'))
                ->instructions(Freeform::t('Select the forms for which submission data should be included. Forms without submissions in the selected date range are omitted.'))
                ->required()
                ->control($this->formIdsChoice('formIds', $this->formIds, $forms)),
        ]);
    }

    protected function renderBodyHtml(): string
    {
        if (!Freeform::getInstance()->isPro()) {
            return Freeform::t(
                "Requires <a href='{link}'>Pro</a> edition",
                ['link' => Url::cpUrl('plugin-store/freeform')]
            );
        }

        $data = $this->getChartData();

        return template('freeform/_widgets/linear-charts/body', [
            'chartData' => $data,
            'dateRangeLabel' => $this->getWidgetsService()->getDateRanges()[$this->dateRange],
            'settings' => $this,
        ]);
    }

    private function getChartData(): LinearChartData
    {
        [$rangeStart, $rangeEnd] = $this->getWidgetsService()->getRange($this->dateRange);

        $formIds = $this->formIds;
        if ('*' === $formIds) {
            $formIds = $this->getFormService()->getAllFormIds();
        }

        $chartData = $this->getChartsService()->getLinearSubmissionChartData(
            $rangeStart,
            $rangeEnd,
            $formIds,
            (bool) $this->aggregate,
            (bool) $this->includeSpam
        );

        $chartData->setChartType($this->chartType);

        return $chartData;
    }
}
