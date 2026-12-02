<?php

namespace Solspace\Freeform\Http\Controllers\Resources;

use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Services\SettingsService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 front-end resource proxies.
 *
 * Craft 6 implementation mirroring Yii `controllers/ResourcesController` (`BaseFilesProxyController`):
 *
 *  `GET freeform/plugin.js` → {@see self::pluginJs()}
 *  `GET freeform/plugin.css` → {@see self::pluginCss()}
 *  `GET freeform/embed.js` → {@see self::embedJs()}
 *
 * Resolves paths via {@see ResourceUrlHelper::alias()} and serves with
 * `response()->file()` (same Cache-Control / ETag / Last-Modified / inline disposition
 * as the Yii proxy). Anonymous; no CSRF.
 */
final class ResourcesController
{
    public function __construct(
        private readonly SettingsService $settings,
    ) {}

    public function pluginJs(): BinaryFileResponse
    {
        $path = ResourceUrlHelper::alias(
            '@freeform-resources/'.$this->settings->getPluginJsPath()
        );

        return $this->fileResponse($path, 'plugin.js', 'text/javascript');
    }

    public function pluginCss(): BinaryFileResponse
    {
        $path = ResourceUrlHelper::alias(
            '@freeform-resources/'.$this->settings->getPluginCssPath()
        );

        return $this->fileResponse($path, 'plugin.css', 'text/css');
    }

    public function embedJs(): BinaryFileResponse
    {
        $path = ResourceUrlHelper::alias('@freeform-resources/js/external/embed.js');

        return $this->fileResponse($path, 'embed.js', 'text/javascript');
    }

    private function fileResponse(string $filepath, string $filename, string $mimeType): BinaryFileResponse
    {
        if (!is_file($filepath)) {
            throw new NotFoundHttpException('Resource not found');
        }

        $hash = sha1_file($filepath) ?: '';
        $timestamp = filemtime($filepath) ?: time();
        $mtime = gmdate('D, d M Y H:i:s ', $timestamp).'GMT';

        // 604800 = 1 week — parity with Yii BaseFilesProxyController
        $response = response()->file($filepath, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'public, max-age=604800, must-revalidate',
            'ETag' => $hash,
            'Last-Modified' => $mtime,
        ]);

        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $filename);

        return $response;
    }
}
