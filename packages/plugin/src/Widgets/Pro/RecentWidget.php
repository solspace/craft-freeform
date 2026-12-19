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
use CraftCms\Cms\Ui\Controls\Number;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Widgets\AbstractWidget;
use Solspace\Freeform\Widgets\ExtraWidgetInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

use function CraftCms\Cms\t;
use function CraftCms\Cms\template;

class RecentWidget extends AbstractWidget implements ExtraWidgetInterface
{
    public const DEFAULT_LIMIT = 5;
    public const BROWSE_LIMIT = 100;

    public ?string $title = null;

    public array|string|null $formIds = null;

    public ?int $limit = null;

    public bool $showFilters = true;

    public bool $showPagination = true;

    private ?int $formFilter = null;

    public function __construct(array|object $config = [])
    {
        parent::__construct($config);

        $this->title ??= self::displayName();
        $this->formIds ??= [];
        $this->limit ??= self::DEFAULT_LIMIT;
    }

    public function getFormFilterOptions(): array
    {
        $service = $this->getFormService();
        $allowed = array_flip($service->getAllowedReadFormIds());
        $configured = '*' === $this->formIds ? $allowed : array_flip((array) $this->formIds);

        return array_intersect_key($service->getAllFormNames(orderByName: true), $allowed, $configured);
    }

    public function setFormFilter(?int $formId): void
    {
        if (null !== $formId && (!$this->showFilters || !\array_key_exists($formId, $this->getFormFilterOptions()))) {
            throw new AccessDeniedHttpException('Form is not available in this widget.');
        }

        $this->formFilter = $formId;
    }

    #[\Override]
    public static function displayName(): string
    {
        return Freeform::getInstance()->name.' '.Freeform::t('Recent');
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
            'limit' => ['integer', 'min:1', 'max:'.self::BROWSE_LIMIT],
            'showFilters' => ['boolean'],
            'showPagination' => ['boolean'],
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
            Field::make(Freeform::t('Submissions to Show'))
                ->instructions(Freeform::t('The number of submissions per page, or the total shown when pagination is disabled.'))
                ->control(Number::make('limit')->value($this->limit)->min(1)->max(self::BROWSE_LIMIT)),
            Field::make(Freeform::t('Show Search and Filters'))
                ->instructions(Freeform::t('Show search, form and status filters, and sorting controls above the submission list.'))
                ->control(Lightswitch::make('showFilters')->value($this->showFilters)),
            Field::make(Freeform::t('Show Pagination'))
                ->instructions(Freeform::t('Show page navigation to browse the latest 100 submissions. When disabled, show only the configured number of matching submissions.'))
                ->control(Lightswitch::make('showPagination')->value($this->showPagination)),
            Field::make(Freeform::t('Forms'))
                ->instructions(Freeform::t('Select the forms for which submission data should be included.'))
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

        $formOptions = $this->getFormFilterOptions();
        $formIdList = null !== $this->formFilter ? [$this->formFilter] : array_keys($formOptions);

        $pageSize = max(1, min(self::BROWSE_LIMIT, (int) $this->limit));

        $submissions = $formIdList ? Submission::find()
            ->formId($formIdList)
            ->skipContent(true)
            ->orderBy('dateCreated', 'desc')->orderBy('id', 'desc')
            ->limit($this->showFilters || $this->showPagination ? self::BROWSE_LIMIT : $pageSize)
            ->all() : [];

        return template('freeform/_widgets/recent/body', [
            'submissions' => $submissions,
            'settings' => $this,
            'widgetId' => $this->id,
            'pageSize' => $pageSize,
            'formFilterOptions' => $formOptions,
            'selectedFormId' => $this->formFilter,
            'formNames' => $this->getFormService()->getAllFormNames(),
        ]);
    }
}
