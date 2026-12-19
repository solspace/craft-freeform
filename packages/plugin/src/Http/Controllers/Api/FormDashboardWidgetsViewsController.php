<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Support\Facades\HtmlStack;
use CraftCms\Cms\Support\Facades\InputNamespace;
use CraftCms\Cms\Support\Facades\Template;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\TranslatesYiiExceptions;
use Solspace\Freeform\Library\Activity\ActivityPolicy;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Services\FormDashboardWidgetsService;
use Solspace\Freeform\Widgets\Pro\ActivityHealthWidget;
use Solspace\Freeform\Widgets\Pro\IntegrationStatusWidget;
use Solspace\Freeform\Widgets\QuickFormWidget;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Native Craft 6 CP endpoints — the two HTML iframe documents behind the Forms-index dashboard widgets
 * Thin ports: the controller only resolves widget state; the markup still comes from the
 * unchanged `freeform/_widgets/form-card/*` CP Twig templates, rendered with `Template::renderPageTemplate()`.
 *
 *  `GET freeform/api/native/forms/widgets/{uid}/body?siteId=…` → {@see self::widgetBody()} — the widget's rendered body
 *  `GET|POST freeform/api/native/forms/widgets/editor` → {@see self::editor()} — settings form (`uid` | `type`,
 *    `siteId`); POST saves `{settings, groupUid}` and renders the `saved` template, or re-renders with the
 *    validation error
 *
 * Same gates as the Yii `beforeAction` (`FormDashboardWidgetsService::requireAccess()`: Pro + `FORMS_ACCESS` +
 * editable site) and `Cache-Control: no-store, private`. The Yii `HttpException`s from the service are re-thrown
 * as Symfony exceptions. Differences: an unknown widget `type` is a 400 (Yii hit an `UnhandledMatchError`).
 *
 * **Unverified against a CP session** — the iframes load these through `Craft.getCpUrl(.)`, not axios, so the
 * `FREEFORM_NATIVE_API` switch does not reroute them; smoke on `dev/craft-6` before pointing anything at them.
 *
 * Dependencies: widgets are Craft `Widget` components (user preferences). Templates register
 * LegacyAssets. Settings HTML uses Craft 6 `InputNamespace` + `Template::renderTemplate()`.
 */
final class FormDashboardWidgetsViewsController
{
    use ReadsRequestBody;
    use TranslatesYiiExceptions;

    public const WIDGET_TEMPLATES = [
        'linear' => 'linear-charts',
        'radial' => 'radial-charts',
        'recent' => 'recent',
        'quick-form' => 'quick-form',
        'activity-health' => 'activity-health',
        'integration-status' => 'integration-status',
    ];

    public function __construct(
        private readonly FormDashboardWidgetsService $widgets,
    ) {}

    public function widgetBody(Request $request, string $uid): Response
    {
        $siteId = $this->authorizedSiteId($request, []);

        $item = $this->translatingYiiExceptions(fn () => $this->widgets->getItem($siteId, $uid));
        $widget = $this->translatingYiiExceptions(fn () => $this->widgets->createWidget($siteId, $item));

        $body = $widget->getBodyHtml();
        $interactive = \in_array($item['type'], ['recent', 'quick-form'], true);
        if ($interactive && ($styles = Craft6CpLegacyAsset::resolveUrl('css/cp/craft6.css'))) {
            HtmlStack::cssFile($styles);
        }

        return $this->html('freeform/_widgets/form-card/body', [
            'title' => $widget->getTitle(),
            'html' => $body,
            'interactive' => $interactive,
        ]);
    }

    public function editor(Request $request): Response
    {
        $isPost = $request->isMethod('POST');
        $body = $isPost ? $this->body($request) : [];
        $siteId = $this->authorizedSiteId($request, $body);

        $uid = self::stringParam($request->query('uid') ?? $body['uid'] ?? null);
        $type = $request->query('type') ?? $body['type'] ?? null;

        $item = $uid
            ? $this->translatingYiiExceptions(fn () => $this->widgets->getItem($siteId, $uid))
            : self::newItem(StringHelper::UUID(), \is_string($type) ? $type : null);

        $template = self::settingsTemplate($item['type'] ?? null);

        $error = null;
        if ($isPost) {
            $item = array_replace($item, self::postedItemState($body, bin2hex(random_bytes(8))));

            try {
                $this->widgets->save($siteId, $item);

                return $this->html('freeform/_widgets/form-card/saved', [
                    'title' => Freeform::t('Widget saved'),
                    'uid' => $item['uid'],
                ]);
            } catch (\Throwable $exception) {
                $exception = self::translateYiiException($exception);
                if (!$exception instanceof BadRequestHttpException
                    && !($exception instanceof HttpException && 400 === $exception->getStatusCode())) {
                    throw $exception;
                }
                $error = $exception->getMessage();
            }
        }

        $widget = $this->translatingYiiExceptions(fn () => $this->widgets->createWidget($siteId, $item));
        $usesFormFilters = !$widget instanceof ActivityHealthWidget && !$widget instanceof IntegrationStatusWidget;
        if ($usesFormFilters && !$widget instanceof QuickFormWidget && '*' === ($item['settings']['formIds'] ?? null)) {
            $widget->formIds = '*';
        }

        $forms = $usesFormFilters ? $this->widgets->getForms($siteId, $item['type']) : [];

        $formOptions = array_map(static fn ($form) => $form->getName(), $forms);
        $context = [
            'settings' => $widget,
            'formOptions' => $formOptions,
            'formList' => $formOptions,
            'dateRangeOptions' => Freeform::getInstance()->widgets->getDateRanges(),
            'chartTypes' => self::chartTypes($item['type']),
        ];
        if ($widget instanceof QuickFormWidget) {
            $context['formList'] = array_map(
                static fn ($form) => ['value' => $form->getId(), 'label' => $form->getName(), 'color' => $form->getColor()],
                $forms,
            );
        }
        if ($widget instanceof ActivityHealthWidget) {
            $context['eventOptions'] = array_map(static fn ($definition) => Freeform::t($definition[0]), ActivityPolicy::EVENTS);
        }

        $settingsHtml = InputNamespace::namespaceInputs(
            static fn () => Template::renderTemplate('freeform/_widgets/'.$template.'/settings', $context, TemplateMode::Cp),
            'settings',
        );

        $groups = ['' => Freeform::t('Other')];
        foreach ($this->widgets->getGroups($siteId) as $group) {
            $groups[$group->uid] = $group->label;
        }

        return $this->html('freeform/_widgets/form-card/editor', [
            'title' => $widget::displayName(),
            'settingsHtml' => $settingsHtml,
            'error' => $error,
            'siteId' => $siteId,
            'uid' => $uid,
            'type' => $item['type'],
            'groups' => $groups,
            'groupUid' => $item['groupUid'] ?? null,
        ]);
    }

    /**
     * The blank item the editor starts from when no `uid` is given.
     *
     * @return array{uid: string, type: ?string, settings: array{formIds: string}, size: string, groupUid: null, beforeId: null}
     */
    public static function newItem(string $uid, ?string $type): array
    {
        return [
            'uid' => $uid,
            'type' => $type,
            'settings' => ['formIds' => '*'],
            'size' => '2x2',
            'groupUid' => null,
            'beforeId' => null,
        ];
    }

    /**
     * @throws BadRequestHttpException for an unknown widget type
     */
    public static function settingsTemplate(mixed $type): string
    {
        if (!\is_string($type) || !isset(self::WIDGET_TEMPLATES[$type])) {
            throw new BadRequestHttpException('Invalid widget type.');
        }

        return self::WIDGET_TEMPLATES[$type];
    }

    /**
     * The item fields a posted editor form overwrites: `settings` (must be an array), a fresh `revision` and the
     * (possibly empty → `null`) `groupUid`.
     *
     * @param array<int|string, mixed> $body
     *
     * @return array{settings: array<int|string, mixed>, revision: string, groupUid: ?string}
     *
     * @throws BadRequestHttpException
     */
    public static function postedItemState(array $body, string $revision): array
    {
        $settings = $body['settings'] ?? [];
        if (!\is_array($settings)) {
            throw new BadRequestHttpException('Invalid widget settings.');
        }

        $groupUid = $body['groupUid'] ?? null;

        return [
            'settings' => $settings,
            'revision' => $revision,
            'groupUid' => \is_string($groupUid) && '' !== $groupUid ? $groupUid : null,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function chartTypes(?string $widgetType): array
    {
        return 'linear' === $widgetType
            ? ['line' => Freeform::t('Line'), 'bar' => Freeform::t('Bar')]
            : ['doughnut' => Freeform::t('Donut'), 'pie' => Freeform::t('Pie'), 'polarArea' => Freeform::t('Polar Area')];
    }

    public static function stringParam(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param array<int|string, mixed> $body
     */
    private function authorizedSiteId(Request $request, array $body): int
    {
        $query = $request->query('siteId');
        $siteId = FormDashboardWidgetsMutationsController::resolveSiteId(\is_string($query) ? $query : null, $body);

        $this->translatingYiiExceptions(fn () => $this->widgets->requireAccess($siteId));

        return $siteId;
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function html(string $template, array $variables): Response
    {
        return response(
            Template::renderPageTemplate($template, $variables, TemplateMode::Cp),
            200,
            [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
            ],
        );
    }
}
