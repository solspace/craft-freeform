<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Cp\AppShellContext;
use Solspace\Freeform\Library\Cp\NativeClientScreen;
use Solspace\Freeform\Services\SettingsService;

/**
 * Native Craft 6 CP HTML page: the Forms index / builder shell.
 *
 * Port of Yii `AppController::actionIndex()` for `freeform/forms` / `freeform/forms/<id>`, plus the former
 * Yii `FormsController::actionResetSpamCounter()`.
 *
 *  {@see self::index()} — renders the Forms index and builder with the `FORMS_ACCESS` gate
 *  {@see self::setup()} — the Setup Guide (`freeform/settings/setup`): `SETTINGS_ACCESS`, redirects to
 *    `freeform/settings` when the guide is unavailable
 *  {@see self::resetSpamCounter()} — `POST …/forms/reset-spam-counter {formId}` → `{success: true}`
 *
 * Errors use Craft's `asErrorJson` body (`{"error": …}`, 400). client + Craft6 layout assets via
 * {@see AppShellContext}; translations still register on the Yii view.
 */
final class FormsPageController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RendersCpTemplates;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly SettingsService $settings,
    ) {}

    public function setup(Request $request): CpScreenResponse|RedirectResponse|Response
    {
        $this->requireSettingsAccess();

        if (!$this->settings->canUseSetupGuide()) {
            return $this->redirectToCp('freeform/settings');
        }

        if (NativeClientScreen::isEnabled()) {
            return NativeClientScreen::screen('settings');
        }

        return $this->shell($request, AppShellContext::selectedSubnavItem('settings'));
    }

    public function index(Request $request): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_FORMS_ACCESS);

        if (NativeClientScreen::isEnabled()) {
            return NativeClientScreen::screen(AppShellContext::DEFAULT_SUBNAV_ITEM);
        }

        return $this->shell($request, AppShellContext::DEFAULT_SUBNAV_ITEM);
    }

    public function resetSpamCounter(Request $request): JsonResponse
    {
        $formId = self::formId($this->body($request)['formId'] ?? $request->input('formId'));
        $this->requireFormPermission($formId);

        if (!$formId) {
            return $this->jsonPayload(['error' => Freeform::t('No form ID specified')], 400);
        }

        try {
            DB::table('freeform_forms')->where('id', $formId)->update(['spamBlockCount' => 0]);
        } catch (\Throwable $exception) {
            return $this->jsonPayload(['error' => $exception->getMessage()], 400);
        }

        return $this->jsonPayload(['success' => true]);
    }

    public static function formId(mixed $value): int
    {
        return \is_scalar($value) ? max(0, (int) $value) : 0;
    }

    private function shell(Request $request, string $selectedSubnavItem): Response
    {
        $response = $this->renderCpTemplate(
            'freeform/app',
            AppShellContext::prepare(selectedSubnavItem: $selectedSubnavItem),
        );

        // Craft 6 CP uses Inertia for navigation. Legacy React app pages visited from an Inertia context need a
        // full page reload (see cp.ts handleNonInertiaRequests).
        if ($request->header('X-Inertia')) {
            $response->header('X-Redirect', $request->fullUrl());
        }

        return $response;
    }
}
