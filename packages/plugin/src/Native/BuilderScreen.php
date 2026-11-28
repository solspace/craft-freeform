<?php

namespace Solspace\Freeform\Native;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Facades\HtmlStack;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Url;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Services\ClientAssetsService;

final class BuilderScreen
{
    public function __invoke(ClientAssetsService $assets): CpScreenResponse
    {
        $plugin = Freeform::getInstance();
        $baseUrl = rtrim($plugin->asset(''), '/');
        HtmlStack::cssFile($plugin->asset('css/shared/fonts.css'));
        HtmlStack::cssFile('https://kit.fontawesome.com/0e31cd79e9.css');
        HtmlStack::cssFile($plugin->asset('css/cp/craft6.css'));
        HtmlStack::jsFile($plugin->asset('js/scripts/cp/craft6/boolean-menu.js'));
        $assets->registerNativeAssets($baseUrl, dirname(__DIR__).'/Resources');

        $settings = $plugin->getSettings();
        $site = Sites::getCurrentSite();
        $express = $plugin->is(Freeform::EDITION_EXPRESS);
        $config = [
            'templates' => [
                'native' => (bool) $settings->defaults->includeSampleTemplates,
                'canCreate' => false,
                'toolbar' => $settings->emailNotificationToolbarConfiguration,
                'method' => $settings->emailTemplateMethod,
                'allowFileTemplateEdit' => false,
            ],
            'limits' => [
                'forms' => $express ? 1 : 0,
                'fields' => $express ? 20 : 0,
            ],
            'metadata' => [
                'craft' => [
                    'is5' => true,
                    'version' => Cms::version(),
                    'locale' => app()->getLocale(),
                ],
                'freeform' => [
                    'version' => $plugin->getVersion(),
                    'canCreate' => true,
                    'formCreationOptions' => ['blank'],
                    'canOrganizeForms' => false,
                    'canDelete' => false,
                    'canManageHtmlEmbeds' => false,
                ],
                'tinymce' => [
                    'stylesPath' => $plugin->asset('css/cp/tinymce/style.css'),
                ],
            ],
            'editions' => [
                'edition' => $plugin->edition,
                'tiers' => Freeform::editions(),
            ],
            'sites' => [
                'enabled' => false,
                'current' => $site->id,
                'list' => [[
                    'id' => $site->id,
                    'name' => $site->name,
                    'handle' => $site->handle,
                    'primary' => $site->primary,
                    'embedUrl' => Url::siteUrl('freeform/embed/__FREEFORM_HANDLE__'),
                    'embedScriptUrl' => Url::siteUrl('freeform/embed.js'),
                ]],
            ],
            'permissions' => [
                'settings' => false,
                'abTests' => 'none',
                'integrations' => 'none',
                'notifications' => 'none',
            ],
            'limitations' => ['items' => null],
        ];

        return (new CpScreenResponse())
            ->docTitle('Freeform')
            ->contentTemplate('freeform/app/_mount', ['config' => $config]);
    }
}
