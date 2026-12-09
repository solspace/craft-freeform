<?php

namespace Solspace\Freeform\Library\Serialization\Normalizers;

use Solspace\Freeform\Library\Persistence\SoftRecord;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Normalizes Eloquent-backed {@see SoftRecord} models via their attributes so
 * Symfony {@see ObjectNormalizer} does not invoke framework getters such as `getConnection()`.
 */
class SoftRecordNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    public function normalize(mixed $data, ?string $format = null, array $context = []): array|\ArrayObject|bool|float|int|string|null
    {
        return $this->normalizer->normalize($data->attributesToArray(), $format, $context);
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof SoftRecord;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [
            SoftRecord::class => true,
        ];
    }
}
