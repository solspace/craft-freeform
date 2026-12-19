<?php

namespace Solspace\Freeform\Library\Resources;

use CraftCms\Cms\Support\Url;
use CraftCms\Cms\View\HtmlStack;
use CraftCms\Cms\View\LegacyAssets\CpAsset;
use CraftCms\Cms\View\LegacyAssets\LegacyAssetInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Resources\Bundles\FreeformClientBundle;
use Solspace\Freeform\Services\ClientAssetsService;

/**
 * Craft 6 asset definition replacing {@see FreeformClientBundle}.
 *
 * Registers fonts + Font Awesome via {@see ResourceUrlHelper}, then the Vite client graph via
 * {@see ClientAssetsService} onto {@see HtmlStack} (no Yii AssetBundle).
 */
final class FreeformClientLegacyAsset implements LegacyAssetInterface
{
    private const PUBLISHED_DIR = 'cpresources/freeform-resources';

    public array $depends = [
        CpAsset::class,
        ControlPanelApiLegacyAsset::class,
    ];

    public function register(HtmlStack $htmlStack): void
    {
        Freeform::getInstance()->clientAssets->registerAssets(...$this->clientAssetArguments($htmlStack));
    }

    public function prepareClient(HtmlStack $htmlStack): string
    {
        return Freeform::getInstance()->clientAssets->prepareAssets(...$this->clientAssetArguments($htmlStack));
    }

    /** @return array{HtmlStackClientView, string, string, string} */
    private function clientAssetArguments(HtmlStack $htmlStack): array
    {
        foreach ([
            'css/shared/fonts.css',
            'https://kit.fontawesome.com/0e31cd79e9.css',
        ] as $stylesheet) {
            $url = AbstractFreeformLegacyAsset::resolveUrl($stylesheet);
            if ($url) {
                $htmlStack->cssFile($url);
            }
        }

        return [
            new HtmlStackClientView($htmlStack),
            rtrim(Url::siteUrl(self::PUBLISHED_DIR), '/'),
            ResourceUrlHelper::alias('@freeform-resources'),
            public_path(self::PUBLISHED_DIR),
        ];
    }
}
