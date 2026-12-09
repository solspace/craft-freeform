<?php

namespace Solspace\Freeform\Bundles\Notifications\Parsers;

use Solspace\Freeform\Freeform;

class Suggestions
{
    public function getSuggestionCategories(): array
    {
        $categories = $this->getMap();
        foreach ($categories as &$category) {
            $category['name'] = Freeform::t($category['name']);
            foreach ($category['items'] as &$item) {
                $item['name'] = Freeform::t($item['name']);
                $item['shortName'] = Freeform::t($item['shortName']);
            }
            unset($item);
        }
        unset($category);

        return $categories;
    }

    private function getMap(): array
    {
        static $map = null;

        if (null === $map) {
            $filePath = __DIR__.'/suggestions.table.php';
            $suggestions = [];
            if (file_exists($filePath)) {
                $suggestions = include $filePath;
            }

            $map = $suggestions;
        }

        return $map;
    }
}
