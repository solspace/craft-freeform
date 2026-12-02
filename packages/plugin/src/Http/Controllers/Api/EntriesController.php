<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Entry\Elements\Entry;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Http\Controllers\Concerns\ParsesIdList;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;

/**
 * Native Craft 6 CP endpoint — entries by id.
 * Legacy Yii: `GET freeform/api/entries?ids=1,2`.
 */
final class EntriesController
{
    use ParsesIdList;
    use RespondsWithSerializedJson;

    public function __invoke(Request $request): Response
    {
        $ids = self::parseIdList($request->query('ids'));
        $entries = Entry::find()->id($ids)->all();

        return $this->serializedJson(array_map(
            static fn (Entry $entry) => [
                'id' => $entry->id,
                'uid' => $entry->uid,
                'title' => $entry->title,
                'url' => $entry->getUrl(),
                'editUrl' => $entry->getCpEditUrl(),
                'status' => $entry->getStatus(),
                'dateCreated' => $entry->dateCreated?->format('c'),
                'dateUpdated' => $entry->dateUpdated?->format('c'),
            ],
            $entries,
        ));
    }
}
