<?php

namespace Solspace\Freeform\Http\Controllers\Cp\Concerns;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Facades\Template;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Cp\NativeClientScreen;
use Solspace\Freeform\Library\Cp\NativeTemplateScreen;
use Solspace\Freeform\Library\Helpers\SecurityHelper;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Rendering helpers for the native CP **HTML** pages.
 *
 * The pages keep using the unchanged Freeform CP Twig templates. They are rendered with
 * `Template::renderPageTemplate(…, TemplateMode::Cp)`; a template that extends `_layouts/cp` hands its
 * fragments to Craft 6's `RenderBridgedScreen` middleware (innermost in the `craft.cp` group), which wraps the
 * result in the Inertia shell exactly as it does for the Yii `renderTemplate()` responses.
 *
 * Requires the using class to use `Concerns\AuthorizesFreeformRequests` for {@see self::requireSettingsAccess()}.
 */
trait RendersCpTemplates
{
    protected function renderCpScreen(string $template, array $variables = [], ?\Closure $registerAssets = null): CpScreenResponse|Response
    {
        if (NativeClientScreen::isEnabled()) {
            return NativeTemplateScreen::response($template, $variables, $registerAssets);
        }

        $registerAssets?->__invoke();

        return $this->renderCpTemplate($template, $variables);
    }

    /**
     * @param array<string, mixed> $variables
     */
    protected function renderCpTemplate(string $template, array $variables = []): Response
    {
        return response(
            Template::renderPageTemplate($template, $variables, TemplateMode::Cp),
            200,
            ['Content-Type' => 'text/html; charset=UTF-8'],
        );
    }

    /**
     * @param string $path CP-relative path, e.g. `freeform/settings/statuses`
     */
    protected function redirectToCp(string $path): RedirectResponse
    {
        return redirect()->to(Url::cpUrl($path));
    }

    /**
     * After a successful CP save: honour the signed `redirect` input (Craft `redirectInput()` / `|hash`),
     * substituting `{id}` / `{filepath}` from `$tokens` when present. Falls back to `$defaultPath`.
     *
     * @param array<string, null|scalar> $tokens
     */
    protected function redirectAfterSave(mixed $signed, string $defaultPath, array $tokens = []): RedirectResponse
    {
        $path = $defaultPath;
        if (\is_string($signed) && '' !== $signed) {
            $validated = SecurityHelper::validateData($signed);
            if (\is_string($validated) && '' !== $validated) {
                $path = $validated;
            }
        }

        foreach ($tokens as $key => $value) {
            if (null === $value || (!\is_scalar($value) && !$value instanceof \Stringable)) {
                continue;
            }
            $path = str_replace('{'.$key.'}', (string) $value, $path);
        }

        return $this->redirectToCp($path);
    }

    protected function requireSettingsAccess(): void
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_SETTINGS_ACCESS);
    }

    protected function accessDenied(): never
    {
        throw new AccessDeniedHttpException('User is not permitted to perform this action');
    }
}
