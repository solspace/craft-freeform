<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Cp\AppShellContext;
use Solspace\Freeform\Library\Cp\NativeClientScreen;

/**
 * Native Craft 6 CP HTML pages that only host the React client.
 *
 * Port of Yii `AppController::actionIndex()` for React-client CP shells: A/B tests, Limited Users, AI settings,
 * welcome, import / export of forms, Form Monitor, Integrations, and Surveys. Forms shell + Setup Guide are
 * {@see FormsPageController}. The React client reads the URL itself; the server only checks `FORMS_ACCESS` and
 * picks the highlighted sub-nav item from the route's `segment` default.
 *
 * The bridged fallback uses the Inertia `X-Redirect` hint to load its Twig shell in a full document.
 */
final class AppShellPageController
{
    use AuthorizesFreeformRequests;
    use RendersCpTemplates;
    use RespondsWithSerializedJson;

    public function show(Request $request): CpScreenResponse|RedirectResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_FORMS_ACCESS);
        $segment = $request->route('segment', AppShellContext::DEFAULT_SUBNAV_ITEM);
        $selectedSubnavItem = AppShellContext::selectedSubnavItem($segment);

        if (NativeClientScreen::isEnabled()) {
            if ('form-monitor' === $segment) {
                $id = $request->route('id');
                $target = $id ? "freeform/forms/{$id}/form-monitor" : 'freeform/settings/form-monitor';

                return redirect()->to(Url::cpUrl($target, $request->query()));
            }

            return NativeClientScreen::screen($selectedSubnavItem);
        }

        $response = $this->renderCpTemplate(
            'freeform/app',
            AppShellContext::prepare(selectedSubnavItem: $selectedSubnavItem),
        );

        if ($request->header('X-Inertia')) {
            $response->header('X-Redirect', $request->fullUrl());
        }

        return $response;
    }

    /**
     * Port of Yii `BannersController::actionDismissDemo` — GET/POST `freeform/banners/dismiss/demo`.
     */
    public function dismissDemoBanner(): JsonResponse
    {
        $success = Plugins::savePluginSettings(Freeform::getInstance(), ['hideBannerDemo' => true]);

        return $this->jsonPayload(['success' => $success]);
    }
}
