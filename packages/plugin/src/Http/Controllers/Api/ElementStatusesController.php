<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;

/**
 * Native Craft 6 CP endpoint — status options for a Craft element type.
 * Legacy Yii: `GET freeform/api/elements/statuses?type=…`.
 *
 * Note: there is no list endpoint for Freeform's own StatusesService in the legacy API.
 */
final class ElementStatusesController
{
    use RespondsWithSerializedJson;

    public function __invoke(Request $request): Response
    {
        $collection = new OptionCollection();

        $type = $request->query('type');
        if (null !== $type) {
            if (!\is_string($type) || !class_exists($type) || !is_subclass_of($type, ElementInterface::class)) {
                abort(400, 'Invalid element type');
            }

            foreach ($type::statuses() as $key => $value) {
                if (\is_array($value)) {
                    $value = $value['label'] ?? $key;
                }

                $collection->add($key, $value);
            }
        }

        return $this->serializedJson($collection);
    }
}
