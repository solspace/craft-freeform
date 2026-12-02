<?php

namespace Solspace\Freeform\Http\Controllers\Api\Elements;

use CraftCms\Cms\Section\Enums\SectionType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Bundles\Integrations\Elements\AddressFieldMapping;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\SectionHelper;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoints — entry options + entry-integration mapping targets.
 *
 * Legacy Yii: `GET freeform/api/elements/entries/{entry-types,fields,attributes,custom-fields}`.
 * `elements/entries/statuses` has **no** Yii action (the route points at `entry/statuses`, which does not
 * exist) so there is nothing to port; the generic `elements/statuses?type=…` already has a native twin.
 *
 * Section via {@see SectionHelper}; structure check uses {@see SectionType}.
 */
final class EntryElementsController
{
    use RespondsWithSerializedJson;

    public function entryTypes(Request $request): Response
    {
        $collection = new OptionCollection();

        $sectionId = $request->query('sectionId');
        if ($sectionId) {
            $section = SectionHelper::getSectionById((int) $sectionId);
            foreach ($section?->getEntryTypes() ?? [] as $entryType) {
                $collection->add($entryType->id, $entryType->name);
            }
        }

        return $this->serializedJson($collection);
    }

    public function fieldOptions(Request $request): Response
    {
        $collection = self::baseOptions('orderBy' === $request->query('target'));

        $sectionId = $request->query('sectionId');
        if (!$sectionId) {
            return $this->serializedJson($collection);
        }

        $section = SectionHelper::getSectionById((int) $sectionId);
        if ($section && SectionType::Structure === $section->type) {
            $collection->add('lft', Freeform::t('Structure'));
        }

        $entryTypeId = $request->query('entryTypeId');
        if ($entryTypeId) {
            $entryType = SectionHelper::getEntryTypeById((int) $entryTypeId);
            foreach ($entryType?->getFieldLayout()->getCustomFields() ?? [] as $field) {
                $collection->add($field->handle, $field->name);
            }
        }

        return $this->serializedJson($collection);
    }

    public function attributes(): JsonResponse
    {
        return $this->jsonPayload(self::attributesPayload());
    }

    public function customFields(Request $request): JsonResponse
    {
        $entryTypeId = self::parseEntryTypeId($request->query('sectionEntry'));
        if (null === $entryTypeId) {
            return $this->jsonPayload([]);
        }

        $entryType = SectionHelper::getEntryTypeById($entryTypeId);
        if (!$entryType) {
            throw new NotFoundHttpException('Entry type not found');
        }

        $fields = [];
        foreach ($entryType->getFieldLayout()->getCustomFields() as $item) {
            array_push($fields, ...AddressFieldMapping::getMappingFields($item));
        }

        return $this->jsonPayload($fields);
    }

    public static function baseOptions(bool $forOrderBy = false): OptionCollection
    {
        $collection = new OptionCollection();
        $collection
            ->add('id', Freeform::t('ID'))
            ->add('title', Freeform::t('Title'))
            ->add('slug', Freeform::t('Slug'))
            ->add('uri', Freeform::t('URI'))
        ;

        if ($forOrderBy) {
            $collection
                ->add('postDate', Freeform::t('Post Date'))
                ->add('dateCreated', Freeform::t('Date Created'))
                ->add('dateUpdated', Freeform::t('Date Updated'))
            ;
        }

        return $collection;
    }

    /**
     * `sectionEntry` is `{sectionId}:{entryTypeId}`; anything without a usable entry type id is "no entry type".
     */
    public static function parseEntryTypeId(mixed $sectionEntry): ?int
    {
        if (!\is_string($sectionEntry)) {
            return null;
        }

        $entryTypeId = explode(':', $sectionEntry)[1] ?? null;
        if (null === $entryTypeId || !ctype_digit($entryTypeId) || (int) $entryTypeId <= 0) {
            return null;
        }

        return (int) $entryTypeId;
    }

    /**
     * @return list<array{id: string, label: string, required: bool}>
     */
    public static function attributesPayload(): array
    {
        $attribute = static fn (string $id, string $label): array => [
            'id' => $id,
            'label' => Freeform::t($label),
            'required' => false,
        ];

        return [
            $attribute('title', 'Title'),
            $attribute('siteId', 'Site ID'),
            $attribute('slug', 'Slug'),
            $attribute('authorId', 'Author ID'),
            $attribute('postDate', 'Post Date'),
            $attribute('expiryDate', 'Expiry Date'),
            $attribute('enabled', 'Enabled'),
            $attribute('dateCreated', 'Date Created'),
            $attribute('dateUpdated', 'Date Updated'),
        ];
    }
}
