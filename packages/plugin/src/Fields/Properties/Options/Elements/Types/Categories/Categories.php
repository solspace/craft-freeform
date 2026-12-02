<?php

namespace Solspace\Freeform\Fields\Properties\Options\Elements\Types\Categories;

use CraftCms\Cms\Element\Element;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Validators\Required;
use Solspace\Freeform\Fields\Properties\Options\Elements\Properties\OptionsGenerators\SiteIdOptionsGenerator;
use Solspace\Freeform\Fields\Properties\Options\Elements\Types\BaseOptionProvider;
use Solspace\Freeform\Library\Translations\TranslationTable;

/**
 * DB::table option rows — Craft Category facade removed;
 * group options already via {@see CategoryGroupsOptionsGenerator}.
 */
class Categories extends BaseOptionProvider
{
    #[Input\Select(
        label: 'Site ID',
        emptyOption: 'All Sites',
        options: SiteIdOptionsGenerator::class,
    )]
    private ?string $siteId = null;

    #[Input\Select(
        label: 'Group',
        emptyOption: 'All Groups',
        options: CategoryGroupsOptionsGenerator::class,
    )]
    private ?string $groupId = null;

    #[Input\DynamicCheckboxes(
        label: 'Status',
        source: 'api/elements/statuses?type=craft\elements\Category',
    )]
    private array $status = [Element::STATUS_ENABLED];

    #[Required]
    #[Input\DynamicSelect(
        label: 'Option Label',
        source: 'api/elements/categories/fields',
        parameterFields: [
            'properties.siteId' => 'siteId',
            'properties.groupId' => 'groupId',
        ],
    )]
    private string $label = 'title';

    #[Required]
    #[Input\DynamicSelect(
        label: 'Option Value',
        source: 'api/elements/categories/fields',
        parameterFields: [
            'properties.siteId' => 'siteId',
            'properties.groupId' => 'groupId',
        ],
    )]
    private string $value = 'id';

    #[Input\DynamicSelect(
        label: 'Order By',
        source: 'api/elements/categories/fields',
    )]
    private string $orderBy = 'id';

    #[Input\Select(
        options: [
            ['value' => 'asc', 'label' => 'Ascending'],
            ['value' => 'desc', 'label' => 'Descending'],
        ],
    )]
    private string $sort = 'asc';

    public function getName(): string
    {
        return 'Categories';
    }

    public function getSiteId(): ?string
    {
        return $this->siteId;
    }

    public function getGroupId(): ?string
    {
        return $this->groupId;
    }

    public function getStatus(): array
    {
        return $this->status;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function getOrderBy(): string
    {
        return $this->orderBy;
    }

    public function getSort(): string
    {
        return $this->sort;
    }

    protected function getElements(TranslationTable $translationTable): array
    {
        if (!Schema::hasTable('categories') || !Schema::hasTable('elements')) {
            return [];
        }

        $siteId = $translationTable->get('optionConfiguration.properties.siteId') ?: $this->getSiteId();
        $groupId = $translationTable->get('optionConfiguration.properties.groupId') ?: $this->getGroupId();
        $status = $translationTable->get('optionConfiguration.properties.status') ?: $this->getStatus();

        $orderBy = $translationTable->get('optionConfiguration.properties.orderBy') ?: $this->getOrderBy();
        $sort = $translationTable->get('optionConfiguration.properties.sort') ?: $this->getSort();
        $sortDir = 'desc' === strtolower((string) $sort) ? 'desc' : 'asc';

        $query = DB::table('categories as c')
            ->join('elements as e', 'e.id', '=', 'c.id')
            ->join('elements_sites as es', 'es.elementId', '=', 'c.id')
            ->whereNull('e.dateDeleted')
            ->select(['c.id', 'c.groupId', 'es.title', 'es.siteId', 'e.enabled'])
        ;

        if ($siteId) {
            $query->where('es.siteId', $siteId);
        }

        if ($groupId) {
            $query->where('c.groupId', $groupId);
        }

        if ($status) {
            $statuses = (array) $status;
            if (\in_array(Element::STATUS_ENABLED, $statuses, true) && !\in_array(Element::STATUS_DISABLED, $statuses, true)) {
                $query->where('e.enabled', true)->where('es.enabled', true);
            } elseif (\in_array(Element::STATUS_DISABLED, $statuses, true) && !\in_array(Element::STATUS_ENABLED, $statuses, true)) {
                $query->where(static function ($q): void {
                    $q->where('e.enabled', false)->orWhere('es.enabled', false);
                });
            }
        }

        $orderColumn = match ((string) $orderBy) {
            'title' => 'es.title',
            'groupId' => 'c.groupId',
            default => 'c.id',
        };
        $query->orderBy($orderColumn, $sortDir);

        return $query->get()->all();
    }
}
