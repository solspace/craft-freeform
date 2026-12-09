<?php

namespace Solspace\Freeform\Library\Helpers;

use CraftCms\Cms\Support\Facades\Path;
use Solspace\Freeform\Services\FormIconService;

class OptionTypeIconHelper
{
    public static function getSvg(string $typeClass): ?string
    {
        $name = substr($typeClass, strrpos($typeClass, '\\') + 1);
        $prefix = 'Solspace\Freeform\Fields\Properties\Options\\';
        if ($typeClass !== $prefix.'Elements\Types\\'.$name.'\\'.$name
            && $typeClass !== $prefix.'Predefined\Types\\'.$name.'\\'.$name) {
            return null;
        }

        $icons = [
            'Assets' => 'image',
            'Entries' => 'newspaper',
            'Users' => 'user-group',
            'Categories' => 'sitemap',
            'Tags' => 'tags',
            'States' => 'map-location-dot',
            'Provinces' => 'map-location-dot',
            'Countries' => 'earth-americas',
            'Nationalities' => 'flag',
            'Languages' => 'language',
            'Currencies' => 'coins',
            'Numbers' => 'hashtag',
            'Years' => 'calendar',
            'Months' => 'calendar-days',
            'Days' => 'calendar-day',
            'DaysOfWeek' => 'calendar-week',
            'Timezones' => 'earth-americas',
            'AgeRanges' => 'users',
            'CompanySizes' => 'building',
            'Continents' => 'earth-americas',
            'EmploymentStatuses' => 'briefcase',
            'Industries' => 'industry',
            'RegionalSubdivisions' => 'map',
            'SurveyScales' => 'star',
            'TimeIntervals' => 'clock',
        ];
        if (!isset($icons[$name])) {
            return null;
        }
        [$icon, $legacyIcon] = $icons[$name];
        $svg = app(FormIconService::class)->getSvg($icon);
        if ($svg) {
            return $svg;
        }

        // Craft 6 publishes system icons under the assets icons path.
        $path = Path::assetsIcons($legacyIcon.'.svg');

        return is_file($path) ? file_get_contents($path) : null;
    }
}
