<?php

namespace Solspace\Freeform\Native;

use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Url;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Solspace\Freeform\Bundles\Attributes\Form\SettingsProvider;
use Solspace\Freeform\Bundles\Transformers\Builder\Form\LayoutTransformer;
use Solspace\Freeform\Fields\Implementations\TextField;
use Solspace\Freeform\Form\Types\Regular;
use Solspace\Freeform\Freeform;

final class Forms
{
    public function __construct(
        private SettingsProvider $settings,
        private LayoutTransformer $layout,
    ) {}

    public function canCreate(): bool
    {
        return !Freeform::getInstance()->is(Freeform::EDITION_EXPRESS) || !$this->query()->exists();
    }

    public function all(): array
    {
        return $this->query()->orderBy('id')->get()->map(fn (object $row) => $this->describe($row))->all();
    }

    public function show(int $id): array
    {
        $row = $this->query()->find($id);
        abort_if(!$row, 404);

        return $this->describe($row, true);
    }

    public function publicForm(string $handle): array
    {
        $row = $this->query()->where('handle', $handle)->first();
        abort_if(!$row, 404);

        return $this->describe($row, true);
    }

    public function create(array $input, int $userId): array
    {
        $id = DB::transaction(function () use ($input, $userId): int {
            if (!$this->canCreate()) {
                throw ValidationException::withMessages(['name' => 'This edition allows one form.']);
            }

            $settings = [];
            foreach ($this->settings->getSettingNamespaces() as $namespace) {
                foreach ($namespace->properties as $property) {
                    $settings[$namespace->handle][$property->handle] = $property->value;
                }
            }

            $settings['general'] = array_replace(
                $settings['general'],
                array_intersect_key($input, array_flip(['name', 'handle', 'formattingTemplate', 'storeData'])),
                ['type' => Regular::class, 'sites' => [Sites::getCurrentSite()->id]],
            );

            $id = $this->query()->insertGetId($this->attributes($settings, $userId) + [
                'type' => Regular::class,
                'order' => $this->query()->max('order') + 1,
                'uid' => Str::uuid()->toString(),
                'dateCreated' => now(),
                'createdByUserId' => $userId,
            ]);
            DB::table('freeform_forms_sites')->insert($this->newChild($id, Str::uuid()->toString()) + [
                'siteId' => Sites::getCurrentSite()->id,
                'dateUpdated' => now(),
            ]);

            return $id;
        });

        return $this->show($id);
    }

    public function save(int $id, array $settings, ?array $layout, int $userId): void
    {
        DB::transaction(function () use ($id, $settings, $layout, $userId): void {
            $row = $this->query()->lockForUpdate()->find($id);
            abort_if(!$row, 404);
            $original = self::decode($row->metadata);
            foreach ($settings as $namespace => $properties) {
                $original[$namespace] = array_replace($original[$namespace] ?? [], $properties);
            }
            $settings = $original;
            $changes = $this->attributes($settings, $userId);
            $this->query()->where('id', $id)->update($changes);

            if (null !== $layout) {
                $this->saveLayout($id, $layout);
            }
        });
    }

    private function saveLayout(int $id, array $layout): void
    {
        $layouts = [];
        $rows = [];
        foreach ($layout['layouts'] as $item) {
            $layouts[$item['uid']] = $this->saveChild('freeform_forms_layouts', $id, $item['uid'], []);
        }
        foreach ($layout['pages'] as $item) {
            $this->saveChild('freeform_forms_pages', $id, $item['uid'], [
                'layoutId' => $this->childId($layouts, $item['layoutUid'], 'page'),
                'label' => $item['label'],
                'order' => $item['order'],
                'metadata' => self::encode(['buttons' => $item['buttons'] ?? null]),
            ]);
        }
        foreach ($layout['rows'] as $item) {
            $rows[$item['uid']] = $this->saveChild('freeform_forms_rows', $id, $item['uid'], [
                'layoutId' => $this->childId($layouts, $item['layoutUid'], 'row'),
                'order' => $item['order'],
            ]);
        }
        foreach ($layout['fields'] as $item) {
            $this->saveChild('freeform_forms_fields', $id, $item['uid'], [
                'rowId' => $this->childId($rows, $item['rowUid'], 'field'),
                'type' => TextField::class,
                'order' => $item['order'],
                'metadata' => self::encode($item['properties']),
            ]);
        }

        foreach (['fields', 'rows', 'pages', 'layouts'] as $key) {
            DB::table('freeform_forms_'.$key)
                ->where('formId', $id)
                ->whereNotIn('uid', array_column($layout[$key], 'uid'))
                ->delete();
        }
    }

    private function childId(array $ids, string $uid, string $type): int
    {
        if (!isset($ids[$uid])) {
            throw ValidationException::withMessages(['layout' => "Invalid {$type} layout reference."]);
        }

        return $ids[$uid];
    }

    private function saveChild(string $table, int $formId, string $uid, array $values): int
    {
        $query = DB::table($table)->where('formId', $formId)->where('uid', $uid);
        $values['dateUpdated'] = now();
        $id = (clone $query)->value('id');
        if (null !== $id) {
            $query->update($values);

            return (int) $id;
        }

        return DB::table($table)->insertGetId($values + $this->newChild($formId, $uid));
    }

    private function newChild(int $formId, string $uid): array
    {
        return ['formId' => $formId, 'uid' => $uid, 'dateCreated' => now()];
    }

    private function describe(object $row, bool $withLayout = false): array
    {
        $settings = self::decode($row->metadata);
        $count = DB::table('freeform_submissions')->where('formId', $row->id)->count();
        $form = [
            'id' => (int) $row->id,
            'uid' => $row->uid,
            'type' => $row->type,
            'name' => $row->name,
            'handle' => $row->handle,
            'description' => $settings['general']['description'] ?? '',
            'dateArchived' => $row->dateArchived,
            'isNew' => false,
            'settings' => $settings,
            'submissionCount' => $count,
            'canManageSubmissions' => false,
            'chartData' => [],
            'counters' => ['submissions' => $count, 'spam' => 0],
            'links' => [[
                'label' => $row->name,
                'handle' => 'formTitle',
                'url' => Url::cpUrl('freeform/forms/'.$row->id),
                'type' => 'title',
                'count' => 1,
                'internal' => false,
            ]],
        ];
        if (!$withLayout) {
            return $form;
        }

        return $form + [
            'translations' => new \stdClass(),
            'layout' => [
                'layouts' => DB::table('freeform_forms_layouts')->where('formId', $row->id)
                    ->get()->map(fn (object $item) => $this->layout->transformLayout((array) $item))->all(),
                'pages' => $this->layoutRows('pages', $row->id)
                    ->map(fn (object $item) => $this->layout->transformPage(
                        ['metadata' => self::decode($item->metadata)] + (array) $item,
                    ))->all(),
                'rows' => $this->layoutRows('rows', $row->id)
                    ->map(fn (object $item) => $this->layout->transformRow((array) $item))->all(),
                'fields' => DB::table('freeform_forms_fields as field')
                    ->join('freeform_forms_rows as row', 'field.rowId', '=', 'row.id')
                    ->where('field.formId', $row->id)->orderBy('field.order')
                    ->get(['field.*', 'row.uid as rowUid'])
                    ->map(static function (object $item): array {
                        $properties = self::decode($item->metadata);

                        return [
                            'id' => (int) $item->id,
                            'uid' => $item->uid,
                            'label' => $properties['label'],
                            'rowUid' => $item->rowUid,
                            'order' => (int) $item->order,
                            'typeClass' => $item->type,
                            'properties' => $properties,
                        ];
                    })->all(),
            ],
        ];
    }

    private function layoutRows(string $type, int $formId): \Illuminate\Support\Collection
    {
        return DB::table("freeform_forms_{$type} as item")
            ->join('freeform_forms_layouts as layout', 'item.layoutId', '=', 'layout.id')
            ->where('item.formId', $formId)->orderBy('item.order')
            ->get(['item.*', 'layout.uid as layoutUid']);
    }

    private function attributes(array $settings, int $userId): array
    {
        $general = $settings['general'];

        return [
            'name' => $general['name'],
            'handle' => $general['handle'],
            'metadata' => self::encode($settings),
            'updatedByUserId' => $userId,
            'dateUpdated' => now(),
        ];
    }

    private function query(): Builder
    {
        return DB::table('freeform_forms')->whereNull('dateArchived')->where('type', Regular::class);
    }

    private static function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    private static function decode(?string $value): array
    {
        return $value ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : [];
    }
}
