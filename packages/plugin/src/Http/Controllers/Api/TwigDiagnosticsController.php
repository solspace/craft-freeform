<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationsPostedContentProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Configuration\TwigUsageScan;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class TwigDiagnosticsController
{
    private const CONTEXTS = ['sandbox', 'isolated', 'notification', 'form-notification', 'export', 'upload', 'return', 'resume', 'forwarding'];

    public function __invoke(Request $request): JsonResponse
    {
        $source = $request->input('source');
        $context = $request->input('context');
        $field = $request->input('field', '');

        if (!\is_string($source) || \strlen($source) > 65536 || !\in_array($context, self::CONTEXTS, true)
            || !\is_string($field) || \strlen($field) > 64) {
            throw new BadRequestHttpException('Invalid Twig diagnostic input.');
        }

        if ('form-notification' === $context) {
            $input = 'bodyHtml' === $field ? 'body' : $field;
            $source = app(NotificationsPostedContentProvider::class)->convertPost([$input => $source])[$field] ?? $source;
            $context = 'notification';
        }

        $issues = TwigUsageScan::inspectEditor(BasicTwig::editorSource($source), $field, $context);
        $warnings = array_map(
            static fn (array $issue): array => ['line' => $issue['line'], 'message' => Freeform::t($issue['message'])],
            $issues,
        );

        return response()->json([
            'warning' => $warnings[0] ?? null,
            'warnings' => $warnings,
        ])->header('Cache-Control', 'no-store');
    }
}
