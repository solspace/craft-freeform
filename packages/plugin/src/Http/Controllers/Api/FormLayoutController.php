<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Solspace\Freeform\Http\Controllers\Concerns\RequiresFormAccess;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoint — form layout fields.
 *
 * `GET freeform/api/native/forms/{formId}/layout` mirrors Yii
 * {@see LayoutController::actionGet()}, which returned
 * `asJson($form->getLayout()->getFields())`. Yii's `Json::encode` walks `Traversable`s and keeps
 * only public properties of non-`JsonSerializable` objects; {@see self::toPayload()} reproduces that.
 */
final class FormLayoutController
{
    use RequiresFormAccess;

    public function __construct(
        private readonly FormsService $forms,
    ) {}

    public function __invoke(int $formId): JsonResponse
    {
        $this->requireFormAccess($formId);

        $form = $this->forms->getFormById($formId);
        if (!$form) {
            throw new NotFoundHttpException("Form with ID {$formId} not found");
        }

        return response()
            ->json(self::toPayload($form->getLayout()->getFields()))
            ->header('Cache-Control', 'no-store, private')
        ;
    }

    /**
     * @param iterable<mixed> $fields
     *
     * @return list<mixed>
     */
    public static function toPayload(iterable $fields): array
    {
        $payload = [];
        foreach ($fields as $field) {
            $payload[] = self::process($field);
        }

        return $payload;
    }

    /**
     * Mirrors `yii\helpers\BaseJson::processData()` (objects → JsonSerializable or public props).
     */
    private static function process(mixed $data): mixed
    {
        if (\is_object($data)) {
            if ($data instanceof \JsonSerializable) {
                $data = $data->jsonSerialize();
            } elseif ($data instanceof \DateTimeInterface) {
                return $data;
            } else {
                $properties = [];
                foreach ($data as $name => $value) {
                    $properties[$name] = $value;
                }
                $data = $properties;
            }
        }

        if (\is_array($data)) {
            foreach ($data as $key => $value) {
                if (\is_array($value) || \is_object($value)) {
                    $data[$key] = self::process($value);
                }
            }
        }

        return $data;
    }
}
