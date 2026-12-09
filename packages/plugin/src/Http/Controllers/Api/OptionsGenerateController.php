<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Fields\Properties\Options\Elements\Types\OptionTypesProvider;
use Solspace\Freeform\Fields\Properties\Options\OptionTypeProviderInterface;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Translations\TranslationTable;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class OptionsGenerateController
{
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly PropertyProvider $propertyProvider,
        private readonly OptionTypesProvider $optionTypes,
        private readonly LimitedUserChecker $limitedUsers,
    ) {}

    public function __invoke(Request $request): Response
    {
        $body = $this->body($request);

        $formId = filter_var($body['formId'] ?? null, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$formId) {
            throw new BadRequestHttpException('Invalid form ID.');
        }
        PermissionHelper::requireFormManagePermission($formId);

        $source = $body['source'] ?? null;
        $type = $body['typeClass'] ?? null;
        $properties = $body['properties'] ?? [];
        if (!\is_string($source) || !self::isOptionProviderClass($type) || !\is_array($properties)) {
            throw new BadRequestHttpException('Invalid option provider configuration.');
        }

        $configuration = $this->optionTypes->getType($source, $type);
        if (!$configuration) {
            throw new BadRequestHttpException('Unknown option provider.');
        }
        if (!$this->limitedUsers->can("layout.options.{$source}.types", $type)) {
            throw new AccessDeniedHttpException('User is not permitted to use this option provider.');
        }

        $this->propertyProvider->setStoredObjectProperties($configuration, $properties, onlyConfigurable: true);

        return $this->serializedJson(
            $configuration->generateOptions(new TranslationTable())->toArray(),
        );
    }

    /**
     * @phpstan-assert-if-true class-string<OptionTypeProviderInterface> $class
     */
    public static function isOptionProviderClass(mixed $class): bool
    {
        return \is_string($class)
            && class_exists($class)
            && is_subclass_of($class, OptionTypeProviderInterface::class);
    }
}
