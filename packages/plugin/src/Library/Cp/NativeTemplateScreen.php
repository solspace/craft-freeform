<?php

namespace Solspace\Freeform\Library\Cp;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\View\HtmlStack;
use CraftCms\Cms\View\TemplateMode;

use function CraftCms\Cms\template;

/**
 * Renders Freeform-owned Twig content into a native Craft control panel page.
 * The layout captures only Freeform's regions and leaves navigation and forms to Craft.
 */
final class NativeTemplateScreen
{
    private array $regions = [];

    public static function response(string $template, array $variables, ?\Closure $registerAssets = null): CpScreenResponse
    {
        $page = new self();
        $fragment = app(HtmlStack::class)->capture(
            static function () use ($template, $variables, $page, $registerAssets) {
                // Register inside the capture so the Vue page also receives its assets in a slideout.
                $registerAssets?->__invoke();

                return template($template, $variables + ['freeformNativeScreen' => $page], TemplateMode::Cp);
            },
        );

        $regions = $page->regions;
        if (!$regions) {
            throw new \LogicException("{$template} does not use the Freeform control panel layout.");
        }

        return new CpScreenResponse()
            ->title($regions['title'])
            ->docTitle($regions['docTitle'])
            ->selectedSubnavItem($regions['selectedSubnavItem'])
            ->crumbs($regions['crumbs'])
            ->submitButtonLabel($regions['submitButtonLabel'])
            ->inertiaPage('freeform::Template', [
                'regions' => $regions,
                'assets' => ['headHtml' => $fragment->headHtml, 'bodyHtml' => $fragment->bodyHtml],
            ])
        ;
    }

    /** Receives the Freeform layout's configuration and rendered blocks. */
    public function capture(array $regions): void
    {
        $this->regions = $regions;
    }
}
