<?php

namespace Solspace\Freeform\Http\Controllers\Headless;

use CraftCms\Cms\Cms;
use Illuminate\Http\JsonResponse;
use Solspace\Freeform\Services\Headless\MultipartRequestParser;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Dev-only endpoint for multipart parsing — port of Yii
 * `api\headless\\MultipartSpikeController`. `POST freeform/api[/native]/headless//multipart`.
 * Only available with `devMode` enabled; no CORS (not a public endpoint).
 */
final class MultipartSpikeController
{
    public function __construct(
        private readonly MultipartRequestParser $parser,
    ) {}

    public function __invoke(): JsonResponse
    {
        if (!Cms::config()->devMode) {
            throw new AccessDeniedHttpException('Spike endpoints are only available in dev mode.');
        }

        $request = request();

        $metadata = $this->parser->parseMetadata($request);
        $byHandle = $this->parser->extractFilesByHandle($request);

        return new JsonResponse([
            'spike' => '1.9.3-multipart',
            'contentType' => $request->header('Content-Type'),
            'postKeys' => array_keys($request->post()),
            'metadata' => $metadata,
            'metadataParseSuccess' => null !== $metadata,
            'filesByHandle' => self::summarizeFiles($byHandle),
            'rawFiles' => $this->parser->describeRawFiles($request),
            'remapPreview' => array_keys($byHandle),
            'conclusion' => self::buildConclusion($metadata, $byHandle, $_FILES['files'] ?? null),
        ]);
    }

    /**
     * @param null|array<string, mixed>           $metadata
     * @param array<string, array<string, array>> $byHandle
     *
     * @return array<string, mixed>
     */
    public static function buildConclusion(?array $metadata, array $byHandle, mixed $filesNamespace): array
    {
        $hasNamespace = \is_array($filesNamespace) && isset($filesNamespace['name']);

        return [
            'freeformJsonReadable' => null !== $metadata,
            'filesNamespacePresent' => $hasNamespace,
            'handlesExtracted' => array_keys($byHandle),
            'recommendation' => $hasNamespace && [] !== $byHandle
                ? 'Use MultipartRequestParser::remapFilesToFieldHandles() before Form::handleRequest().'
                : 'Send multipart with _freeform JSON and files[{handle}][] fields, then re-test.',
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $byHandle
     *
     * @return array<string, array{count: int, names: array}>
     */
    public static function summarizeFiles(array $byHandle): array
    {
        $summary = [];
        foreach ($byHandle as $handle => $files) {
            $summary[$handle] = [
                'count' => \count($files['name'] ?? []),
                'names' => $files['name'] ?? [],
            ];
        }

        return $summary;
    }
}
