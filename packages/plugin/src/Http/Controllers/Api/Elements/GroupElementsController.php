<?php

namespace Solspace\Freeform\Http\Controllers\Api\Elements;

use CraftCms\Cms\Support\Facades\Fields;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;

/**
 * Native Craft 6 CP endpoints — category / tag group field options.
 * YiiApp::categories|tags → DB::table + Fields::getLayoutById
 * (Categories/Tags facade removed in Craft 6; adapter tables may still exist).
 */
final class GroupElementsController
{
    use RespondsWithSerializedJson;

    public function categoryFields(Request $request): Response
    {
        $collection = self::baseOptions();

        $groupId = $request->query('groupId');
        if ($groupId && Schema::hasTable('categorygroups')) {
            $group = DB::table('categorygroups')->where('id', (int) $groupId)->first(['fieldLayoutId']);
            self::addLayoutFields($collection, $group->fieldLayoutId ?? null);
        }

        return $this->serializedJson($collection);
    }

    public function tagFields(Request $request): Response
    {
        $collection = self::baseOptions();

        $groupId = $request->query('groupId');
        if ($groupId && Schema::hasTable('taggroups')) {
            $group = DB::table('taggroups')->where('id', (int) $groupId)->first(['fieldLayoutId']);
            self::addLayoutFields($collection, $group->fieldLayoutId ?? null);
        }

        return $this->serializedJson($collection);
    }

    public static function baseOptions(): OptionCollection
    {
        $collection = new OptionCollection();
        $collection
            ->add('id', 'ID')
            ->add('title', 'Title')
        ;

        return $collection;
    }

    /**
     * @param iterable<object{handle: string, name: string}> $fields
     */
    public static function addCustomFields(OptionCollection $collection, iterable $fields): OptionCollection
    {
        foreach ($fields as $field) {
            $collection->add($field->handle, $field->name);
        }

        return $collection;
    }

    private static function addLayoutFields(OptionCollection $collection, mixed $fieldLayoutId): void
    {
        if (!$fieldLayoutId) {
            return;
        }

        $layout = Fields::getLayoutById((int) $fieldLayoutId);
        self::addCustomFields($collection, $layout?->getCustomFields() ?? []);
    }
}
