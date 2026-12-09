<?php

namespace Solspace\Freeform\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Solspace\Freeform\controllers\BaseApiController;
use Symfony\Component\Serializer\Serializer;

/**
 * Native Craft 6 JSON helpers — mirrors Yii {@see BaseApiController}.
 */
trait RespondsWithSerializedJson
{
    protected function serializedJson(mixed $content, ?int $status = null, ?array $context = null): Response
    {
        $context ??= ['preserve_empty_objects' => true];
        $payload = $this->serializer()->serialize($content, 'json', $context);

        return response($payload, $status ?? 200, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    protected function jsonPayload(mixed $data, int $status = 200): JsonResponse
    {
        return response()
            ->json($data, $status)
            ->header('Cache-Control', 'no-store, private')
        ;
    }

    protected function emptyJson(?int $status = null): Response
    {
        return response('', $status ?? 204, [
            'Cache-Control' => 'no-store, private',
        ]);
    }

    protected function serializer(): Serializer
    {
        return app(Serializer::class);
    }
}
