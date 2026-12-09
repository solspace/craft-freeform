<?php

namespace Solspace\Freeform\Fields\Properties\Options\Elements\Types;

use Solspace\Freeform\Events\Forms\RegisterElementOptionTypesEvent;
use Solspace\Freeform\Events\Forms\RegisterPredefinedOptionTypesEvent;
use Solspace\Freeform\Fields\Properties\Options\Elements\Types\Assets\Assets;
use Solspace\Freeform\Fields\Properties\Options\Elements\Types\Categories\Categories;
use Solspace\Freeform\Fields\Properties\Options\Elements\Types\Entries\Entries;
use Solspace\Freeform\Fields\Properties\Options\Elements\Types\Tags\Tags;
use Solspace\Freeform\Fields\Properties\Options\Elements\Types\Users\Users;
use Solspace\Freeform\Fields\Properties\Options\OptionsConfigurationInterface;
use Solspace\Freeform\Fields\Properties\Options\OptionTypeProviderInterface;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\AgeRanges\AgeRanges;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\CompanySizes\CompanySizes;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\Continents\Continents;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\Countries\Countries;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\Currencies\Currencies;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\Days\Days;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\DaysOfWeek\DaysOfWeek;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\EmploymentStatuses\EmploymentStatuses;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\Industries\Industries;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\Languages\Languages;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\Months\Months;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\Nationalities\Nationalities;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\Numbers\Numbers;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\Provinces\Provinces;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\RegionalSubdivisions\RegionalSubdivisions;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\States\States;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\SurveyScales\SurveyScales;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\TimeIntervals\TimeIntervals;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\Timezones\Timezones;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\Years\Years;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class OptionTypesProvider
{
    /**
     * @deprecated 6.0.0 Listen for {@see RegisterElementOptionTypesEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_REGISTER_ELEMENT_TYPES = 'register-element-types';

    /**
     * @deprecated 6.0.0 Listen for {@see RegisterPredefinedOptionTypesEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_REGISTER_PREDEFINED_TYPES = 'register-predefined-types';

    public function __construct(
        private ?FreeformDispatcher $dispatcher = null,
    ) {}

    public function getType(string $source, string $class): ?OptionTypeProviderInterface
    {
        $types = match ($source) {
            OptionsConfigurationInterface::SOURCE_ELEMENTS => $this->getElementTypes(),
            OptionsConfigurationInterface::SOURCE_PREDEFINED => $this->getPredefinedTypes(),
            default => [],
        };

        foreach ($types as $type) {
            if ($type::class === $class) {
                return $type;
            }
        }

        return null;
    }

    public function getElementTypes(): array
    {
        $types = [
            new Assets(),
            new Entries(),
            new Users(),
            new Categories(),
            new Tags(),
        ];

        $event = $this->dispatcher()->dispatch(new RegisterElementOptionTypesEvent($types));

        return $event->getTypes();
    }

    public function getPredefinedTypes(): array
    {
        $types = [
            new States(),
            new Provinces(),
            new Countries(),
            new Nationalities(),
            new Languages(),
            new Currencies(),
            new Numbers(),
            new Years(),
            new Months(),
            new Days(),
            new DaysOfWeek(),
            new Timezones(),
            new AgeRanges(),
            new CompanySizes(),
            new Continents(),
            new EmploymentStatuses(),
            new Industries(),
            new RegionalSubdivisions(),
            new SurveyScales(),
            new TimeIntervals(),
        ];

        $event = $this->dispatcher()->dispatch(new RegisterPredefinedOptionTypesEvent($types));

        return $event->getTypes();
    }

    private function dispatcher(): FreeformDispatcher
    {
        return $this->dispatcher ??= app(FreeformDispatcher::class);
    }
}
