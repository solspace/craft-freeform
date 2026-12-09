<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Variables;

use CraftCms\Cms\Support\Facades\Path;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\View\LegacyAssets\LegacyAssetInterface;
use Solspace\Freeform\Bundles\ABTesting\ABTestingBundle;
use Solspace\Freeform\Bundles\ABTesting\Providers\ABTestVariantProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Elements\Db\SubmissionQuery;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\CollectScriptsEvent;
use Solspace\Freeform\Events\Forms\RenderAfterClosingTagEvent;
use Solspace\Freeform\Events\Forms\RenderAfterOpenTagEvent;
use Solspace\Freeform\Events\Forms\RenderBeforeClosingTagEvent;
use Solspace\Freeform\Events\Forms\RenderBeforeOpenTagEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldInterface;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripePaymentService;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\EditionHelper;
use Solspace\Freeform\Library\Helpers\GuzzleHelper;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Integrations\Editors\EditorFormRenderer;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Library\Integrations\Links\FormLinkProvider;
use Solspace\Freeform\Library\Resources\Formatting\FormattingTemplateAssets;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Models\Payments\PaymentModel;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\LoggerService;
use Solspace\Freeform\Services\NotificationsService;
use Solspace\Freeform\Services\SettingsService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Markup;

class FreeformVariable
{
    public array $siteTemplatesDirectories = [];

    public function renderContent(mixed $content, array $properties = []): Markup
    {
        return app(EditorFormRenderer::class)->renderContent($content, $properties);
    }

    public function formIcon(?string $name): ?Markup
    {
        return $this->plugin()->formIcons->getMarkup($name);
    }

    public function formFromLink(mixed $link, ?array $properties = null): ?Form
    {
        return app(FormLinkProvider::class)->fromLink($link)?->setProperties($properties);
    }

    public function form(int|string $handleOrId, mixed $properties = null, ?string $uniqueId = null): ?Form
    {
        if (empty($uniqueId) && (\is_string($properties) || is_numeric($properties))) {
            $uniqueId = $properties;
            $properties = null;
        }

        $site = SitesHelper::getFrontendSiteHandle();
        $form = $this->getFormService()->getFormByHandleOrId($handleOrId, $site, $uniqueId);

        return $form?->setProperties($properties);
    }

    /**
     * @return Form[]
     */
    public function forms(array $options = []): array
    {
        $formService = $this->getFormService();

        if (isset($options['group'])) {
            $groupList = $options['group'];
            if (!\is_array($groupList)) {
                $groupList = [$groupList];
            }

            $groupList = array_map(
                static fn ($group) => \is_string($group) ? strtolower(trim($group)) : $group,
                $groupList
            );

            $formIds = [];
            $groups = $this->formGroups();

            if (\in_array('other', $groupList, true)) {
                $formIds = $this->plugin()->formGroups->getUnusedFormIds();
            }

            foreach ($groups as $group) {
                $label = strtolower(trim($group['label']));
                $id = $group['id'];

                foreach ($groupList as $identificator) {
                    if ($label === $identificator || $id === $identificator) {
                        $formIds = array_merge($formIds, $group['formIds']);
                    }
                }
            }

            if (empty($formIds)) {
                return [];
            }

            return $formService->getResolvedForms(['id' => $formIds]);
        }

        $sites = SitesHelper::getSiteHandlesForFrontend();
        $forms = $formService->getAllForms(sites: $sites);

        return $forms ?: [];
    }

    public function formGroups(): array
    {
        $service = $this->plugin()->formGroups;
        $siteId = Sites::getCurrentSite()->id;

        return array_map(
            static fn ($row) => [
                'id' => $row['id'] ?? null,
                'label' => $row['label'] ?? '',
                'order' => $row['order'] ?? 0,
                'formIds' => $row['formIds'] ?? [],
            ],
            $service->getAllFormGroupsBySiteId($siteId)
        );
    }

    public function abTest(string $handle, ?array $renderProperties = null): ?Form
    {
        $provider = app(ABTestVariantProvider::class);
        $testingBundle = app(ABTestingBundle::class);

        $variant = $provider->getVariant($handle);
        if (!$variant) {
            return null;
        }

        if (!$renderProperties) {
            $renderProperties = [];
        }

        $renderProperties['abTest'] = [
            'variant' => $variant->uid,
            'sessionId' => StringHelper::UUID(),
        ];

        $form = $variant->getForm();
        $form->setProperties($renderProperties);

        app(FreeformDispatcher::class)->once(
            RenderAfterOpenTagEvent::class,
            [$testingBundle, 'registerTest'],
        );

        return $form;
    }

    public function plugin(): Freeform
    {
        return Freeform::getInstance();
    }

    public function submissionCount(Form $form): int
    {
        return Freeform::getInstance()->submissions->getSubmissionCount([$form->getId()]);
    }

    public function submissions(?array $attributes = null): SubmissionQuery
    {
        $query = Submission::find();

        if (isset($attributes['includeSpam'])) {
            $isSpam = $attributes['includeSpam'] ? null : false;
            unset($attributes['includeSpam']);
            $query->isSpam($isSpam);
        } else {
            $query->isSpam(false);
        }

        if ($attributes) {
            GuzzleHelper::configure($query, $attributes);
        }

        return $query;
    }

    public function deleteSubmissionByToken(string $token): bool
    {
        if (empty($token) || Submission::OPT_IN_DATA_TOKEN_LENGTH !== \strlen($token)) {
            return false;
        }

        $query = Submission::find()->limit(1)->token($token);

        return Freeform::getInstance()->submissions->delete($query, true);
    }

    public function integration(Form $form, string $handle): ?IntegrationInterface
    {
        $provider = app(FormIntegrationsProvider::class);

        return $provider->getFirstForForm(
            $form,
            filter: static fn (IntegrationInterface $integration) => $integration->getHandle() === $handle,
        );
    }

    public function getSettingsService(): SettingsService
    {
        return Freeform::getInstance()->settings;
    }

    public function getSettings(): Settings
    {
        return $this->getSettingsService()->getSettingsModel();
    }

    public function name(): string
    {
        return Freeform::getInstance()->name;
    }

    /**
     * When true, native CP LegacyAssets cover Freeform CP CSS/JS — Twig must not call
     * `view.registerAssetBundle` for those twins (keeps Yii AssetBundle off the path).
     */
    public function softCpAssets(): bool
    {
        return NativeCpRoutes::isEnabled();
    }

    /**
     * Register a Solspace sample formatting template's CSS/JS (site + CP form preview).
     *
     * @param string $directory Template directory under `_templates/formatting` (e.g. `freeform-light`)
     */
    public function registerFormattingAsset(string $directory): void
    {
        FormattingTemplateAssets::register($directory);
    }

    /**
     * Register Freeform CP LegacyAssets from Twig (replaces `view.registerAssetBundle`).
     *
     * @param class-string<LegacyAssetInterface>.$assets
     */
    public function registerSoftAssets(string ...$assets): void
    {
        SoftAssetRegistrar::register(...$assets);
    }

    public function statusIconUrl(): ?string
    {
        return ResourceUrlHelper::publishedUrl('@freeform-resources/icons/status.svg');
    }

    public function getSettingsNavigation(): array
    {
        return $this->getSettingsService()->getSettingsNavigation();
    }

    public function loadScripts(array $scripts = []): Markup
    {
        $event = app(FreeformDispatcher::class)->dispatch(new CollectScriptsEvent($scripts));

        return new Markup($event->getHtml(), 'utf-8');
    }

    public function loadFormSpecificScripts(Form|string $form): Markup
    {
        if (!$form instanceof Form) {
            $form = $this->getFormService()->getFormByHandleOrId($form);
        }

        if (!$form) {
            throw new NotFoundHttpException('Form not found');
        }

        $dispatcher = app(FreeformDispatcher::class);
        $scripts = [];
        $styles = [];

        foreach ([
            RenderBeforeOpenTagEvent::class,
            RenderAfterOpenTagEvent::class,
            RenderBeforeClosingTagEvent::class,
            RenderAfterClosingTagEvent::class,
        ] as $phase) {
            $event = $dispatcher->dispatch(new $phase($form, collectScripts: true));
            $scripts = array_merge($scripts, $event->getScripts());
            $styles = array_merge($styles, $event->getStyles());
        }

        $scripts = array_unique($scripts);
        $styles = array_unique($styles);

        $output = '';

        foreach ($scripts as $script) {
            $output .= '<script type="text/javascript" src="'.$script.'"></script>'.\PHP_EOL;
        }

        foreach ($styles as $style) {
            $output .= '<link rel="stylesheet" href="'.$style.'" />'.\PHP_EOL;
        }

        return new Markup($output, 'utf-8');
    }

    public function loadFreeformPlugin(?string $scriptAttributes = null, ?string $styleAttributes = null): Markup
    {
        $output = $this->getFreeformPluginJs($scriptAttributes);
        $output .= $this->getFreeformPluginCss($styleAttributes);

        return new Markup($output, 'utf-8');
    }

    public function loadFreeformPluginJs(?string $scriptAttributes = null): Markup
    {
        return new Markup($this->getFreeformPluginJs($scriptAttributes), 'utf-8');
    }

    public function loadFreeformPluginCss(?string $styleAttributes = null): Markup
    {
        return new Markup($this->getFreeformPluginCss($styleAttributes), 'utf-8');
    }

    public function getLoggerService(): LoggerService
    {
        return Freeform::getInstance()->logger;
    }

    public function isPro(): bool
    {
        return Freeform::getInstance()->isPro();
    }

    public function getEdition(): EditionHelper
    {
        return Freeform::getInstance()->edition();
    }

    public function getVersion(?int $marks = null): string
    {
        $version = Freeform::getInstance()->version;

        if (null === $marks) {
            return $version;
        }

        $points = explode('.', $version);
        $points = \array_slice($points, 0, $marks);

        return implode('.', $points);
    }

    public function notifications(): NotificationsService
    {
        return Freeform::getInstance()->notifications;
    }

    public function getAllSiteTemplatesDirectories(): array
    {
        $this->siteTemplatesDirectories = [];

        $siteTemplatesPath = Path::siteTemplates();

        $this->getSiteTemplatesDirectories($siteTemplatesPath, $siteTemplatesPath);

        return $this->siteTemplatesDirectories;
    }

    public function payments(int|Submission|SubmissionQuery $submission, ?string $paymentFieldHandle = null): array|PaymentModel|null
    {
        if (is_numeric($submission)) {
            $submission = Freeform::getInstance()->submissions->getSubmissionById($submission);
        }

        if ($submission instanceof SubmissionQuery) {
            $submission = $submission->one();
        }

        if (!$submission) {
            return null;
        }

        $form = $submission->getForm();

        if ($paymentFieldHandle) {
            $field = $form->getLayout()->getFields()->get($paymentFieldHandle);
            $fieldIds = [$field->getId()];
        } else {
            $fieldIds = array_map(
                static fn (PaymentFieldInterface $field) => $field->getId(),
                $form
                    ->getLayout()
                    ->getFields(PaymentFieldInterface::class)
                    ->getIterator()
                    ->getArrayCopy()
            );
        }

        $records = PaymentRecord::find()
            ->where(['submissionId' => $submission->id])
            ->andWhere(['fieldId' => $fieldIds])
            ->all()
        ;

        $paymentService = app(StripePaymentService::class);
        $payments = array_map(
            static fn (PaymentRecord $record) => $paymentService->recordToModel($record),
            $records
        );

        if (!$payments) {
            return null;
        }

        if (1 === \count($payments)) {
            return $payments[0];
        }

        return $payments;
    }

    private function getSiteTemplatesDirectories(string $siteTemplatesPath, string $currentPath): void
    {
        foreach (new \DirectoryIterator($currentPath) as $fileInfo) {
            if (!$fileInfo->isDot()) {
                if ($fileInfo->isDir()) {
                    $this->siteTemplatesDirectories[] = str_replace($siteTemplatesPath.'/', '', $fileInfo->getPathname());

                    $this->getSiteTemplatesDirectories($siteTemplatesPath, $fileInfo->getPathname());
                }
            }
        }
    }

    private function getFormService(): FormsService
    {
        return Freeform::getInstance()->forms;
    }

    private function getFreeformPluginJs(?string $scriptAttributes = null): string
    {
        $jsPath = $this->getSettingsService()->getPluginJsPath();
        $js = ResourceUrlHelper::publishedUrl('@freeform-resources', true, $jsPath);

        return '<script type="text/javascript" src="'.$js.'" '.$scriptAttributes.'></script>'.\PHP_EOL;
    }

    private function getFreeformPluginCss(?string $styleAttributes = null): string
    {
        $cssPath = $this->getSettingsService()->getPluginCssPath();
        $css = ResourceUrlHelper::publishedUrl('@freeform-resources', true, $cssPath);

        return '<link rel="stylesheet" href="'.$css.'" '.$styleAttributes.' />';
    }
}
