<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Bundles\Transformers\Options\OptionTypeTransformer;
use Solspace\Freeform\Fields\Properties\Options\Elements\Types\OptionTypesProvider;
use Solspace\Freeform\Http\Controllers\Concerns\FiltersOptionTypes;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;

/**
 * Native Craft 6 CP endpoint — predefined option types.
 * Legacy Yii: `GET freeform/api/types/options/predefined`.
 */
final class PredefinedOptionTypesController
{
    use FiltersOptionTypes;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly OptionTypesProvider $optionTypesProvider,
        private readonly OptionTypeTransformer $optionTypeTransformer,
        private readonly LimitedUserChecker $checker,
    ) {}

    public function __invoke(): Response
    {
        $allowed = self::filterAllowed(
            $this->optionTypesProvider->getPredefinedTypes(),
            fn (string $class) => $this->checker->can('layout.options.predefined.types', $class),
        );

        return $this->serializedJson(
            array_map($this->optionTypeTransformer->transform(...), $allowed),
        );
    }
}
