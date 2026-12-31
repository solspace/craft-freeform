<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Configuration\TwigUsageScan;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class TwigDiagnosticsController
{
    private const CONTEXTS = ['sandbox', 'isolated', 'notification', 'export', 'upload', 'return', 'resume', 'forwarding'];

    public function __invoke(Request $request): JsonResponse
    {
        $source = $request->input('source');
        $context = $request->input('context');
        $field = $request->input('field', '');

        if (!\is_string($source) || \strlen($source) > 65536 || !\in_array($context, self::CONTEXTS, true)
            || !\is_string($field) || \strlen($field) > 64) {
            throw new BadRequestHttpException('Invalid Twig diagnostic input.');
        }

        $issue = TwigUsageScan::inspect(BasicTwig::editorSource($source), $field, $context);

        return response()->json([
            'warning' => $issue ? ['line' => $issue['line'], 'message' => Freeform::t($issue['message'])] : null,
        ])->header('Cache-Control', 'no-store');
    }
}
