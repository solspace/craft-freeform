<?php

namespace Solspace\Freeform\Library\Helpers;

use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Sections;

class SectionHelper
{
    public static function getEntryTypeById(int $id): ?EntryType
    {
        return EntryTypes::getEntryTypeById($id);
    }

    public static function getAllSections(): array
    {
        return Sections::getAllSections()->all();
    }

    public static function getSectionById(int $id): ?Section
    {
        return Sections::getSectionById($id);
    }
}
