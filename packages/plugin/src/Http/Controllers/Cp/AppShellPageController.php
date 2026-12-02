<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Support\Facades\Plugins;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Cp\AppShellContext;

/**
 * Native Craft 6 CP HTML pages that only host the React client.
 *
 * Port of Yii `AppController::actionIndex()` for React-client CP shells: A/B tests, Limited Users, AI settings,
 * welcome, import / export of forms, Form Monitor, Integrations, and Surveys. Forms shell + Setup Guide are
 * {@see FormsPageController}. The React client reads the URL itself; the server only checks `FORMS_ACCESS` and
 * picks the highlighted sub-nav item from the route's `segment` default.
 *
 * Same Inertia `X-Redirect` hint as Yii so Craft's Inertia navigation does a full reload into the React app.
 *
 * client + Craft6 layout assets via {@see AppShellContext}.
 */
final class AppShellPageController
{
    use AuthorizesFreeformRequests;
    use RendersCpTemplates;
    use RespondsWithSerializedJson;

    public function show(Request $request, string $segment = AppShellContext::DEFAULT_SUBNAV_ITEM): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_FORMS_ACCESS);

        $response = $this->renderCpTemplate(
            'freeform/app',
            AppShellContext::prepare(selectedSubnavItem: AppShellContext::selectedSubnavItem($segment)),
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
