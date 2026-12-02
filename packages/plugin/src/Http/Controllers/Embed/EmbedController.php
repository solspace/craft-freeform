<?php

namespace Solspace\Freeform\Http\Controllers\Embed;

use CraftCms\Cms\Support\Facades\Template;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\SettingsService;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 front-end embed frame.
 *
 * `GET freeform/api/native/embed/{handle}` mirrors Yii `controllers/EmbedController::actionForm()`
 * (`freeform/embed/<handle>`): the same lookup, `allowHtmlEmbeds` gate, forced AJAX, formatting
 * template detection, the `freeform-embed/form` Twig template and the same frame headers.
 * Anonymous (iframe target).
 *
 * The `freeform-embed` site template root is now registered natively
 * ({@see Freeform::$siteTemplateRoots} → Craft 6 `TemplateRoots`);
 * the Yii `View::EVENT_REGISTER_SITE_TEMPLATE_ROOTS` listener in `RoutingBundle` is kept for the legacy
 * Yii route only.
 *
 * Dependencies: `SitesHelper::getFrontendSiteHandle()` (`Craft app->sites`),
 * `Form::render()` and the `form.twig` template (`craft.app.language`) — all resolved through the adapter.
 */
final class EmbedController
{
    public const TEMPLATE = 'freeform-embed/form';

    public function __construct(
        private readonly FormsService $forms,
        private readonly SettingsService $settings,
    ) {}

    public function __invoke(string $handle): Response
    {
        $form = $this->forms->getFormByHandle($handle, SitesHelper::getFrontendSiteHandle());
        if (!$form || $form->getDateArchived() || !$form->getSettings()->getGeneral()->allowHtmlEmbeds) {
            throw new NotFoundHttpException('Form not found');
        }

        // The frame has its own Craft page and session. AJAX keeps validation and
        // success messages in the frame, including forms configured for page reloads.
        $form->getSettings()->getBehavior()->ajax = true;

        $formattingTemplate = $form->getSettings()->getGeneral()->formattingTemplate;

        $isCustomFormattingTemplate = false;
        foreach ($this->settings->getCustomFormTemplates() as $template) {
            if ($template->getFileName() === $formattingTemplate) {
                $isCustomFormattingTemplate = true;

                break;
            }
        }

        $html = Template::renderPageTemplate(
            self::TEMPLATE,
            [
                'form' => $form,
                'formattingTemplate' => $formattingTemplate,
                'isCustomFormattingTemplate' => $isCustomFormattingTemplate,
            ],
            TemplateMode::Site,
        );

        return response($html, 200, self::frameHeaders());
    }

    /**
     * Fallback for non-GET verbs (Laravel answers 405 for unmatched verbs itself, kept for direct calls).
     */
    public static function rejectNonGet(string $method): void
    {
        if ('GET' !== strtoupper($method)) {
            throw new MethodNotAllowedHttpException(['GET'], 'GET required');
        }
    }

    /**
     * @return array<string, string|string[]>
     */
    public static function frameHeaders(): array
    {
        return [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'X-Frame-Options' => 'SAMEORIGIN',
            // A separate policy is enforced alongside any CSP registered by the
            // site's forms or payment integrations.
            'Content-Security-Policy' => "frame-ancestors 'self'",
        ];
    }
}
