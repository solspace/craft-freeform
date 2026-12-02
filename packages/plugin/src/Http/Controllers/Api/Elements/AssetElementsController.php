<?php

namespace Solspace\Freeform\Http\Controllers\Api\Elements;

use CraftCms\Cms\Support\Facades\Volumes;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;

/**
 * Native Craft 6 CP endpoint — asset field options.
 * Legacy Yii: `GET freeform/api/elements/assets/fields?assetSourceId=…&order=…`.
 */
final class AssetElementsController
{
    use RespondsWithSerializedJson;

    public function fieldOptions(Request $request): Response
    {
        $collection = new OptionCollection();
        $collection
            ->add('id', 'ID')
            ->add('filename', 'Filename')
        ;

        if ($request->query->has('order')) {
            return $this->serializedJson($collection);
        }

        $volumeId = $request->query('assetSourceId');
        if ($volumeId) {
            $volume = Volumes::getVolumeById((int) $volumeId);
            foreach ($volume?->getFieldLayout()->getCustomFields() ?? [] as $field) {
                $collection->add($field->handle, $field->name);
            }
        }

        return $this->serializedJson($collection);
    }
}
