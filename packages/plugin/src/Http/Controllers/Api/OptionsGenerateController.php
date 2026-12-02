<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Fields\Properties\Options\OptionTypeProviderInterface;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Translations\TranslationTable;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Native Craft 6 CP endpoint — generate options for an option-type provider.
 * Legacy Yii: `POST freeform/api/options` (`typeClass`, `properties`).
 *
 * *Diff:* Yii did `new $type()` on whatever class name was posted. The native port only instantiates classes that
 * implement {@see OptionTypeProviderInterface} (400 otherwise) and rejects non-array `properties`.
 * No permission gate beyond CP access (parity).
 */
final class OptionsGenerateController
{
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly PropertyProvider $propertyProvider,
    ) {}

    public function __invoke(Request $request): Response
    {
        $body = $this->body($request);

        $type = $body['typeClass'] ?? null;
        $properties = $body['properties'] ?? [];

        if (!self::isOptionProviderClass($type)) {
            throw new BadRequestHttpException('Invalid option type class');
        }

        if (!\is_array($properties)) {
            throw new BadRequestHttpException('Invalid properties');
        }

        /** @var OptionTypeProviderInterface $configuration */
        $configuration = new $type();
        $this->propertyProvider->setObjectProperties($configuration, $properties);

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
