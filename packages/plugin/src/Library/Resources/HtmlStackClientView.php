<?php

namespace Solspace\Freeform\Library\Resources;

use CraftCms\Cms\View\Enums\Position;
use CraftCms\Cms\View\HtmlStack;
use Solspace\Freeform\Services\ClientAssetsService;

/**
 * Minimal view adapter so {@see ClientAssetsService} can register
 * Vite client assets onto {@see HtmlStack} without Yii's View / AssetManager.
 *
 * Position ints match Yii `View::POS_*` and Craft {@see Position} (1–5).
 */
final class HtmlStackClientView
{
    public function __construct(
        private readonly HtmlStack $htmlStack,
    ) {}

    /**
     * @param array<string, mixed> $options
     */
    public function registerCssFile(string $url, array $options = [], ?string $key = null): void
    {
        $this->htmlStack->cssFile($url, $options, $key);
    }

    public function registerHtml(string $html, int $position = Position::BodyEnd->value, ?string $key = null): void
    {
        $this->htmlStack->html($html, Position::from($position), $key);
    }

    public function registerJs(string $js, int $position = Position::Ready->value, ?string $key = null): void
    {
        // The React entry calls Craft helpers during its first render.
        if ('ff-client-entry' === $key) {
            $js = 'Promise.resolve(window.freeformCpApiReady).then(() => {'.$js.'});';
        }

        $this->htmlStack->js($js, Position::from($position), $key);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function registerScript(
        string $script,
        int $position = Position::BodyEnd->value,
        array $options = [],
        ?string $key = null,
    ): void {
        $this->htmlStack->script($script, Position::from($position), $options, $key);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function registerJsFile(string $url, array $options = [], ?string $key = null): void
    {
        $this->htmlStack->jsFile($url, $options, $key);
    }
}
