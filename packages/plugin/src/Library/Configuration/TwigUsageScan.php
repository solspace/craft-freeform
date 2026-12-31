<?php

namespace Solspace\Freeform\Library\Configuration;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapItem;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveRedirectTwig;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Fields\Implementations\EmailField;
use Solspace\Freeform\Fields\Implementations\HtmlField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Fields\Implementations\TextareaField;
use Solspace\Freeform\Fields\Implementations\TextField;
use Solspace\Freeform\Form\Settings\Implementations\BehaviorSettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldTwig;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Fields\MollieField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingDestination;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingUrlPolicy;
use Solspace\Freeform\Integrations\Webhooks\Slack\Slack;
use Solspace\Freeform\Library\Cp\NotificationEditPageContext;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\FileUploads\UploadLocationTwig;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Library\Templates\NotificationTemplateTwig;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\Form\FormNotificationRecord;
use Solspace\Freeform\Records\Form\FormPageRecord;
use Solspace\Freeform\Records\Form\FormSiteRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\FormTranslationRecord;
use Solspace\Freeform\Records\IntegrationRecord;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Records\PdfTemplateRecord;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;
use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Loader\ArrayLoader;
use Twig\Node\Expression\AssignNameExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Expression\NameExpression;
use Twig\Node\ImportNode;
use Twig\Node\IncludeNode;
use Twig\Node\Node;
use Twig\Sandbox\SecurityError;
use Twig\Sandbox\SecurityNotAllowedFunctionError;
use Twig\Sandbox\SecurityNotAllowedTagError;
use Twig\Source;

final class TwigUsageScan
{
    private const MAX_SOURCE_SIZE = 262144;
    private const NOTIFICATION_FIELDS = [
        'subject' => ['Email Subject', 'subject'],
        'fromEmail' => ['From Email', 'fromEmail'],
        'fromName' => ['From Name', 'fromName'],
        'replyToEmail' => ['Reply-To Email', 'replyToEmail'],
        'replyToName' => ['Reply-To Name', 'replyToName'],
        'cc' => ['CC', 'cc'],
        'bcc' => ['BCC', 'bcc'],
        'bodyHtml' => ['Email Body (HTML)', 'emailBody'],
        'bodyText' => ['Email Body (Text)', 'emailBodyText'],
        'presetAssets' => ['Preset Attachments', null],
        'pdfTemplates' => ['PDF Attachments', null],
    ];

    private const FORM_NOTIFICATION_FIELDS = [
        'subject' => 'subject',
        'fromEmail' => 'fromEmail',
        'fromName' => 'fromName',
        'replyToEmail' => 'replyToEmail',
        'replyToName' => 'replyToName',
        'cc' => 'cc',
        'bcc' => 'bcc',
        'bodyHtml' => 'body',
        'generatedBodyText' => 'body',
    ];

    /** @return array{checked: int, findings: array, incomplete: bool, scannedAt: \DateTimeImmutable} */
    public function run(): array
    {
        $checked = 0;
        $findings = [];
        $incomplete = false;
        $environment = new Environment(new ArrayLoader());
        $settings = Freeform::getInstance()->settings->getSettingsModel();
        $senderDefaults = ['fromEmail' => $settings->defaultFromEmail, 'fromName' => $settings->defaultFromName];
        $forms = Freeform::getInstance()->forms->getFormQuery()->get()->keyBy('id');
        $formColors = $forms->map(static function ($form): string {
            $color = JsonHelper::decode($form->metadata)->general->color ?? null;

            return \is_string($color) ? $color : '';
        });

        $item = 0;
        foreach ($this->targets($forms) as $target) {
            [$category, $name, $path, $sources, $context] = $target;
            $formColor = preg_match('~^freeform/forms/(\d+)(?:/|$)~', $path, $formPath) ? $formColors->get((int) $formPath[1]) : null;
            $anchors = $target[5] ?? [];
            $mode = $target[6] ?? null;
            ++$item;
            $compatible = true;
            $checkedLabels = [];
            $twigLabels = [];
            foreach ($sources as $field => $source) {
                if (null === $source || '' === $source) {
                    continue;
                }

                ++$checked;
                $label = self::fieldLabel($field, $category, $context);
                $checkedLabels[] = $label;
                if (!\is_string($source) || \strlen($source) > self::MAX_SOURCE_SIZE) {
                    $issue = ['line' => null, 'message' => 'This source could not be inspected. Review it in its editor.', 'issue' => 'review'];
                    $incomplete = true;
                } else {
                    $issue = self::inspect($source, $field, $context, $environment, $senderDefaults[$field] ?? null);
                    if (true === $mode && FormTwigScope::hasTwig(BasicTwig::editorSource($source))) {
                        $twigLabels[] = $label;
                    }
                }
                if (null !== $issue) {
                    $compatible = false;
                    $usesAdvancedRuntime = \in_array($mode, [true, 'slack-approved'], true) && !BasicTwig::isBasic(\is_string($source) ? $source : '');
                    $kind = match (true) {
                        'review' === $issue['issue'] => 'review',
                        'file' === $mode => 'file',
                        $usesAdvancedRuntime || 'craft-html' === $mode => null,
                        default => 'attention',
                    };
                    if (null === $kind) {
                        continue;
                    }
                    $anchor = $anchors[$field] ?? null;
                    $fieldLink = \is_array($anchor) ? $anchor : ($anchor ? self::fieldLink($path, $anchor) : null);
                    if ($fieldLink && !empty($fieldLink['line']) && $issue['line']) {
                        $fieldLink['params']['ffLine'] = $issue['line'];
                    }
                    $findings[] = $issue + compact('kind', 'category', 'name', 'path', 'label', 'fieldLink', 'item', 'formColor');
                }
            }
            if (true === $mode && $compatible) {
                $kind = 'opportunity';
                $findings[] = compact('kind', 'category', 'name', 'path', 'item', 'checkedLabels', 'twigLabels', 'formColor');
            }
        }

        $scannedAt = new \DateTimeImmutable();

        return compact('checked', 'findings', 'incomplete', 'scannedAt');
    }

    /** @return ?array{line: ?int, message: string, issue: string} */
    public static function inspect(string $source, string $field, string $context, ?Environment $environment = null, ?string $senderDefault = null): ?array
    {
        if ('legacy-return' === $context) {
            return [
                'line' => null,
                'message' => 'Review the saved Return URL and approve the origins Twig can choose, or use a fixed destination.',
                'issue' => 'review',
            ];
        }
        if (\in_array($context, ['forwarding', 'approved-forwarding'], true)) {
            $error = (new PostForwardingDestination())->getConfigurationError($source);
            if ($error) {
                return [
                    'line' => 1,
                    'message' => 'approved-forwarding' === $context ? 'This destination uses the form’s advanced forwarding approval.' : $error,
                    'issue' => 'review',
                ];
            }
        }
        if ('return' === $context) {
            if (FormTwigScope::hasTwig($source)) {
                try {
                    $environment ??= new Environment(new ArrayLoader());
                    $environment->parse($environment->tokenize(new Source($source, 'Freeform Return URL')));
                } catch (TwigError $exception) {
                    if (!str_starts_with($exception->getRawMessage(), 'Unknown ')) {
                        return ['line' => max(1, $exception->getTemplateLine()), 'message' => self::syntaxMessage($exception->getRawMessage()), 'issue' => 'review'];
                    }
                }
            }
            $url = ReturnUrlPolicy::analyze($source);
            if ($url['invalid'] || $url['dynamic']) {
                $message = $url['invalid']
                    ? 'Review the Return URL format.'
                    : 'Twig chooses the Return URL origin. Review its origin approvals.';

                return ['line' => 1, 'message' => $message, 'issue' => 'review'];
            }
        }
        if ('resume' === $context && !BasicTwig::isBasic($source)) {
            return SaveRedirectTwig::requiresAdvancedTwig($source)
                ? ['line' => 1, 'message' => 'This redirect uses advanced Twig. Review its site-wide and form settings.', 'issue' => 'advanced']
                : null;
        }
        if ('notification' === $context
            && \in_array($field, ['fromEmail', 'fromName', 'replyToEmail'], true)
            && NotificationTemplateTwig::isSenderDefault($field, NotificationTemplateTwig::editorSource($source))) {
            return null;
        }
        if (self::requiresEnvironmentReference($source, $field, $context, $senderDefault)) {
            return [
                'line' => 1,
                'message' => 'Restricted Twig does not resolve this environment variable reference.',
                'issue' => 'advanced',
            ];
        }
        if (!preg_match('/\{[{%#]/', $source)) {
            return null;
        }

        try {
            if ('isolated' !== $context) {
                FormTemplateTwig::validate($source);
            }
            $environment ??= new Environment(new ArrayLoader());
            $tree = $environment->parse($environment->tokenize(new Source($source, 'Freeform Twig Scan')));
        } catch (TwigError $exception) {
            $rawMessage = $exception->getRawMessage();
            $advanced = $exception instanceof SecurityError || str_starts_with($rawMessage, 'Unknown ');
            $templateTag = $exception instanceof SecurityNotAllowedTagError
                && \in_array($exception->getTagName(), ['extends', 'include', 'embed', 'import', 'from', 'use'], true);

            // Twig's exception text can include saved values. Only use it to select a fixed explanation.
            return [
                'line' => max(1, $exception->getTemplateLine()),
                'message' => match (true) {
                    $templateTag => 'This tag loads another template. It requires advanced Twig in this context.',
                    $exception instanceof SecurityNotAllowedFunctionError => Freeform::t('The {function} function is unavailable in restricted Twig.', ['function' => $exception->getFunctionName()]),
                    $advanced => 'This expression is unavailable in restricted Twig.',
                    default => self::syntaxMessage($rawMessage),
                },
                'issue' => $advanced ? 'advanced' : 'review',
            ];
        }

        $globals = ['craft', 'currentUser', 'currentSite', 'siteName', 'siteUrl', 'view', 'now'];
        if ('notification' !== $context) {
            $globals[] = 'general';
        }
        if ('upload' === $context) {
            $globals = array_diff($globals, ['currentUser']);
        }
        $assigned = [];
        foreach (self::nodes($tree) as $node) {
            if ($node instanceof AssignNameExpression) {
                $assigned[$node->getAttribute('name')] = true;
            }
        }
        foreach (self::nodes($tree) as $node) {
            if ($node instanceof IncludeNode || $node instanceof ImportNode
                || ($node instanceof FunctionExpression && 'include' === $node->getAttribute('name'))
                || ($tree === $node && $tree->hasNode('parent'))) {
                return [
                    'line' => max(1, $node->getTemplateLine()),
                    'message' => 'This source loads another template. Review the referenced template separately.',
                    'issue' => 'review',
                ];
            }
            if ($node instanceof NameExpression && !isset($assigned[$node->getAttribute('name')])
                && \in_array($node->getAttribute('name'), $globals, true)) {
                return ['line' => max(1, $node->getTemplateLine()), 'message' => 'This variable requires advanced Twig in this context.', 'issue' => 'advanced'];
            }
        }

        return null;
    }

    private static function requiresEnvironmentReference(string $source, string $field, string $context, ?string $senderDefault): bool
    {
        if ('export' === $context || ('sandbox' === $context && 'content' === $field)) {
            return 1 === preg_match('/\A\$\w+\z/', $source);
        }
        if ('notification' !== $context || $source === $senderDefault || (!isset(self::NOTIFICATION_FIELDS[$field]) && 'generatedBodyText' !== $field)) {
            return false;
        }

        $references = \in_array($field, ['cc', 'bcc'], true) ? StringHelper::extractSeparatedValues($source) : [$source];

        return array_any($references, static fn (string $reference): bool => 1 === preg_match('/\A\$\w+\z/', trim($reference)));
    }

    private static function syntaxMessage(string $message): string
    {
        return match (true) {
            'Unclosed "variable".' === $message, str_contains($message, '("end of print statement" expected') => 'Twig expected a closing }} for this expression.',
            'Unclosed "block".' === $message, str_contains($message, '("end of statement block" expected') => 'Twig expected a closing %} for this tag.',
            'Unclosed comment.' === $message => 'Twig expected a closing #} for this comment.',
            str_starts_with($message, 'Unexpected end of template.') => 'Twig reached the end of the template before this expression or block was complete.',
            str_contains($message, 'Unexpected token "') => 'Twig found an unexpected token. Check the expression or tag on this line.',
            str_starts_with($message, 'Unexpected character "') => 'Twig found an unexpected character. Check the expression on this line.',
            default => 'Review the Twig syntax on this line.',
        };
    }

    private static function fieldLabel(string $field, string $category, string $context): string
    {
        if (\in_array($context, ['notification', 'export'], true) && isset(self::NOTIFICATION_FIELDS[$field])) {
            return self::NOTIFICATION_FIELDS[$field][0];
        }

        return match ($field) {
            'content' => 'Notification wrappers' === $category ? 'HTML Content' : 'Content',
            'body' => 'PDF Body (HTML)',
            'generatedBodyText' => 'Generated plain-text body',
            'legacyReturnUrlSource' => 'Legacy Return URL',
            'fileName' => 'File Name',
            'message' => 'Slack' === $category ? 'Slack Message' : 'Email Message',
            'returnUrl' => 'Return URL',
            'saveRedirectUrl' => 'Save & Continue Return URL',
            'url' => 'Destination URL',
            default => $field,
        };
    }

    private static function nodes(Node $node): iterable
    {
        yield $node;
        foreach ($node as $child) {
            yield from self::nodes($child);
        }
    }

    private static function fieldLink(string $path, string $field, array $params = [], bool $line = true): array
    {
        return ['path' => $path, 'params' => ['ffFocus' => $field] + $params, 'line' => $line];
    }

    private function targets(Collection $forms): iterable
    {
        $plugin = Freeform::getInstance();
        $settings = $plugin->settings->getSettingsModel();
        $editableTypes = NotificationEditPageContext::editableStorageTypes($settings);
        $canEditDatabase = \in_array(Settings::EMAIL_TEMPLATE_STORAGE_TYPE_DATABASE, $editableTypes, true);
        $notificationAnchors = array_map(static fn (array $field): ?string => $field[1], self::NOTIFICATION_FIELDS);
        $translationSites = $this->editableTranslationSites($forms);
        foreach (NotificationTemplateRecord::find()->orderBy('id')->each() as $record) {
            $form = $record->formId ? $forms->get($record->formId) : null;
            if ($record->formId && !$form) {
                continue;
            }

            $path = $form
                ? 'freeform/forms/'.$form->id.'/notifications/manager'
                : ($canEditDatabase ? 'freeform/notifications/shared/database/'.$record->id : 'freeform/notifications/shared');
            $anchors = match (true) {
                null !== $form => array_map(
                    static fn (string $field): array => self::fieldLink($path, $field, ['ffTemplate' => $record->id], false),
                    self::FORM_NOTIFICATION_FIELDS,
                ),
                $canEditDatabase => $notificationAnchors + ['generatedBodyText' => self::fieldLink($path, 'emailBody', line: false)],
                default => [],
            };
            $sources = $this->fields($record, NotificationTemplateTwig::EMAIL_FIELDS);
            if ($record->isAutoText()) {
                unset($sources['bodyText'], $anchors['bodyText']);
                $generated = $record->getBodyText();
                if ($generated !== ($sources['bodyHtml'] ?? null)) {
                    $sources['generatedBodyText'] = $generated;
                }
            }

            yield [
                $form ? 'Form-specific notifications' : 'Shared templates',
                $form ? $form->name.' · '.$record->name : $record->name,
                $path,
                $sources,
                'notification',
                $anchors,
                !$form && (bool) $record->getAttribute(NotificationTemplateTwig::ATTRIBUTE),
            ];
        }

        $directory = $settings->getAbsoluteEmailTemplateDirectory();
        $files = $directory ? $settings->listTemplatesInEmailTemplateDirectory() : [];
        $fileCounts = array_count_values($files);
        foreach ($files as $filename => $name) {
            $sources = $this->fileSources($directory, $filename);
            $path = NotificationEditPageContext::sharedFilePath($name, $editableTypes, 1 === $fileCounts[$name]);
            $anchors = 'freeform/notifications/shared' === $path ? [] : $notificationAnchors;

            yield ['Shared templates', $name, $path, $sources, 'notification', $anchors, 'file'];
        }

        foreach (NotificationWrapperRecord::find()->orderBy('id')->each() as $record) {
            yield ['Notification wrappers', $record->name, 'freeform/notifications/wrappers/'.$record->id, ['content' => $record->content], 'sandbox', ['content' => 'content'], (bool) $record->getAttribute(NotificationTemplateTwig::ATTRIBUTE)];
        }
        if ($plugin->isPro()) {
            foreach (PdfTemplateRecord::find()->orderBy('id')->each() as $record) {
                yield ['PDF templates', $record->name, 'freeform/notifications/pdf-templates/'.$record->id, [
                    'fileName' => $record->fileName, 'body' => $record->getBody(),
                ], 'notification', ['fileName' => 'fileName', 'body' => 'body'], $record->isAdvancedTwigApproved()];
            }
        }

        foreach ($forms as $form) {
            $behavior = JsonHelper::decode($form->metadata)->behavior ?? null;
            $path = 'freeform/forms/'.$form->id.'/settings/success-and-errors';
            $isRedirect = BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_RETURN_URL === ($behavior->successBehavior ?? null);
            $returnAnchors = $isRedirect ? ['returnUrl' => 'returnUrl'] : [];
            if ($isRedirect || $form->allowAdvancedReturnUrlTwig) {
                yield ['Return URLs', $form->name, $path, ['returnUrl' => $behavior->returnUrl ?? null], 'return', $returnAnchors, (bool) $form->allowAdvancedReturnUrlTwig];
            }
            if ($form->legacyReturnUrlSource) {
                $origins = $isRedirect ? ['legacyReturnUrlSource' => self::fieldLink($path, 'returnUrlAllowedOrigins', line: false)] : [];

                yield ['Legacy Return URL Destinations', $form->name, $path, ['legacyReturnUrlSource' => $form->legacyReturnUrlSource], 'legacy-return', $origins];
            }
        }

        $pages = [];
        $saveSources = [];
        if ($plugin->isPro()) {
            foreach (DB::table(SoftSchema::softName(FormPageRecord::TABLE))->lazyById() as $page) {
                $buttons = JsonHelper::decode($page->metadata)->buttons ?? null;
                if (!$forms->has($page->formId) || empty($buttons->save)) {
                    continue;
                }

                $pages[$page->formId][$page->uid] = $page->label ?: Freeform::t('Page {page}', ['page' => $page->id]);
                $saveSources[$page->formId][$page->uid] = [
                    'label' => $pages[$page->formId][$page->uid],
                    'source' => $buttons->saveRedirectUrl ?? null,
                    'page' => $page->uid,
                ];
            }
        }
        $fieldTranslations = [];
        foreach (DB::table(SoftSchema::softName(FormTranslationRecord::tableName()))->lazyById() as $translation) {
            if (!$form = $forms->get($translation->formId)) {
                continue;
            }
            $values = JsonHelper::decode($translation->translations);
            foreach ($values->fields ?? [] as $uid => $properties) {
                $fieldTranslations[$form->id][$uid][$translation->siteId] = $properties;
            }
            foreach ($values->pages ?? [] as $uid => $page) {
                if (isset($pages[$form->id][$uid], $page->saveRedirectUrl)) {
                    $saveSources[$form->id][$uid.':'.$translation->siteId] = [
                        'label' => $pages[$form->id][$uid].' (site '.$translation->siteId.')',
                        'source' => $page->saveRedirectUrl,
                        'page' => $uid,
                        'site' => $translation->siteId,
                    ];
                }
            }
        }
        if ($plugin->isPro()) {
            $siteWideSaveTwig = $settings->getAdvancedSaveRedirectTwigEnabled();
            foreach ($forms as $form) {
                if (!$form->allowAdvancedSaveRedirectTwig && !isset($saveSources[$form->id])) {
                    continue;
                }
                $sources = [];
                $anchors = [];
                foreach (array_values($saveSources[$form->id] ?? []) as $index => $source) {
                    $label = $source['label'].' · '.Freeform::t('Redirect {number}', ['number' => $index + 1]);
                    $sources[$label] = $source['source'];
                    $site = $source['site'] ?? null;
                    $siteHandle = $translationSites[$form->id][$site] ?? null;
                    if (!$site || $siteHandle) {
                        $params = ['ffPage' => $source['page']];
                        if ($siteHandle) {
                            $params['site'] = $siteHandle;
                        }
                        $anchors[$label] = self::fieldLink('freeform/forms/'.$form->id, 'saveRedirectUrl', $params, false);
                    }
                }

                yield ['Save & Continue', $form->name, 'freeform/forms/'.$form->id.'/settings/save-and-continue', $sources, 'resume', $anchors, $siteWideSaveTwig && (bool) $form->allowAdvancedSaveRedirectTwig];
            }
        }

        yield from $this->fieldTargets($forms, $fieldTranslations, $translationSites, $settings->defaults->twigAccess);

        yield from $this->integrationTargets($forms);

        foreach (FormNotificationRecord::find()->orderBy('id')->each() as $record) {
            if (!$form = $forms->get($record->formId)) {
                continue;
            }
            $metadata = JsonHelper::decode($record->metadata ?? '[]', true);
            $path = 'freeform/forms/'.$form->id.'/notifications/'.$record->uid;
            $name = $form->name;
            if (\is_array($metadata) && \is_string($metadata['name'] ?? null) && '' !== trim($metadata['name'])) {
                $name .= ' · '.$metadata['name'];
            }
            [$recipients, $mappings] = self::recipientSources($metadata);
            $anchors = array_fill_keys(array_keys($recipients), self::fieldLink($path, 'recipients', line: false))
                + array_fill_keys(array_keys($mappings), self::fieldLink($path, 'recipientMapping', line: false));

            yield ['Form recipients', $name, $path, $recipients + $mappings, 'notification', $anchors, FormTwigScope::ManualRecipients->enabled(FormTwigScope::fromMetadata($form->metadata))];
        }

        if (Freeform::getInstance()->isPro()) {
            foreach (ExportNotificationRecord::find()->orderBy('id')->each() as $record) {
                $anchors = [
                    'subject' => 'export-email-subject',
                    'fileName' => 'export-file-name',
                    'message' => ExportNotificationRecord::FORMAT_MARKDOWN === $record->getMessageFormat() ? 'export-email-markdown' : 'export-email-message',
                ];

                yield ['Scheduled exports', $record->name, 'freeform/export/notifications/'.$record->id, $this->fields($record, ExportNotificationRecord::TWIG_FIELDS), 'export', $anchors, (bool) $record->getAttribute(NotificationTemplateTwig::ATTRIBUTE)];
            }
        }
    }

    /** @return array<int, array<int, string>> */
    private function editableTranslationSites(Collection $forms): array
    {
        if (!SitesHelper::isEnabled()) {
            return [];
        }

        $sites = collect(SitesHelper::getEditableSites())->reject(static fn ($site): bool => $site->primary)->pluck('handle', 'id');
        if ($sites->isEmpty()) {
            return [];
        }

        $translatableForms = $forms->filter(static fn ($form): bool => !empty(JsonHelper::decode($form->metadata)->general->translations));
        $editable = [];
        foreach (DB::table(FormSiteRecord::TABLE)->whereIn('siteId', $sites->keys())->whereIn('formId', $translatableForms->keys())->cursor() as $row) {
            $editable[$row->formId][$row->siteId] = $sites->get($row->siteId);
        }

        return $editable;
    }

    /** @return array{array, array} */
    private static function recipientSources(mixed $metadata): array
    {
        if (!\is_array($metadata)) {
            return [['Recipients' => false], []];
        }

        $recipients = self::recipients('Recipients', \array_key_exists('recipients', $metadata) ? $metadata['recipients'] : []);
        $mappings = \array_key_exists('recipientMapping', $metadata) ? $metadata['recipientMapping'] : [];
        if (!\is_array($mappings)) {
            return [$recipients, ['Recipient mapping' => false]];
        }

        $sources = [];
        foreach (array_values($mappings) as $index => $mapping) {
            $values = \is_array($mapping) ? (\array_key_exists('recipients', $mapping) ? $mapping['recipients'] : []) : $mapping;
            $sources += self::recipients('Recipient mapping '.($index + 1), $values);
        }

        return [$recipients, $sources];
    }

    private static function recipients(string $label, mixed $values): array
    {
        if (!\is_array($values)) {
            return [$label => false];
        }

        $sources = [];
        foreach (array_values($values) as $index => $value) {
            $email = \is_array($value) ? ($value['email'] ?? null) : $value;
            $sources[$label.' '.($index + 1)] = \is_string($email) ? trim($email) : false;
        }

        return $sources;
    }

    private function fieldTargets(Collection $forms, array $translations, array $translationSites, string $htmlTwigAccess): iterable
    {
        foreach (DB::table(SoftSchema::softName(FormFieldRecord::TABLE))->lazyById() as $field) {
            if (!$form = $forms->get($field->formId)) {
                continue;
            }
            $base = JsonHelper::decode($field->metadata, true) ?? [];
            $variants = [0 => $base] + ($translations[$form->id][$field->uid] ?? []);
            $name = $form->name.' · '.(($base['label'] ?? '') ?: ($base['handle'] ?? 'Field'));
            $path = 'freeform/forms/'.$form->id;
            $formScopes = FormTwigScope::fromMetadata($form->metadata);
            $legacyHtml = FormTwigScope::HtmlBlocks->enabled($formScopes);
            $legacyAttributes = FormTwigScope::FieldAttributes->enabled($formScopes);
            $advancedUpload = !empty($base[UploadLocationTwig::SETTING]);
            $advancedPayment = !empty($base[PaymentFieldTwig::SETTING]);
            foreach ($variants as $site => $variant) {
                $properties = (array) $variant;
                $suffix = $site ? ' (site '.$site.')' : '';
                $params = ['ffField' => $field->uid];
                if ($site && isset($translationSites[$form->id][$site])) {
                    $params['site'] = $translationSites[$form->id][$site];
                }
                $anchor = static fn (string $label, string $control): array => !$site || isset($params['site'])
                    ? [$label => self::fieldLink($path, $control, $params, false)]
                    : [];
                $keys = match ($field->type) {
                    HtmlField::class => !empty($base['twig']) && 'disabled' !== $htmlTwigAccess ? ['content'] : [],
                    StripeField::class => ['description', 'productName', 'redirectSuccess', 'redirectFailed'],
                    MollieField::class => ['description', 'redirectUrl'],
                    default => ['defaultUploadLocation'],
                };
                foreach ($keys as $key) {
                    $html = HtmlField::class === $field->type;

                    $label = $key.$suffix;

                    yield [$html ? 'HTML Blocks' : 'Form fields', $name, $path, [$label => $properties[$key] ?? null], $html && $legacyHtml ? 'isolated' : ('defaultUploadLocation' === $key ? 'upload' : 'sandbox'), $anchor($label, $key), $html ? $legacyHtml : ('defaultUploadLocation' === $key ? $advancedUpload : $advancedPayment)];
                }
                if (\in_array($field->type, [TextField::class, TextareaField::class, EmailField::class], true)
                    && \is_string($placeholder = $properties['placeholder'] ?? null)
                    && preg_match('/\{[{%#]/', $placeholder)) {
                    $label = 'Placeholder'.$suffix;

                    yield ['Form fields', $name, $path, [$label => $placeholder], $legacyAttributes ? 'isolated' : 'sandbox', $anchor($label, 'placeholder'), $legacyAttributes];
                }
                foreach ((array) ($properties['tableLayout'] ?? []) as $key => $column) {
                    $column = (array) $column;
                    if (TableField::COLUMN_TYPE_FILE === ($column['type'] ?? null)) {
                        $config = (array) ($column['metadata'] ?? []);

                        $label = 'Upload location '.$key.$suffix;

                        yield ['Form fields', $name, $path, [$label => $config['uploadLocation'] ?? null], 'upload', $anchor($label, 'tableLayout'), $advancedUpload];
                    }
                }
                $attributes = $this->attributeExpressions((array) ($properties['attributes'] ?? []));
                foreach ($attributes as $index => $source) {
                    $label = 'Custom attributes '.($index + 1).$suffix;

                    yield ['Form fields', $name, $path, [$label => $source], $legacyAttributes ? 'isolated' : 'sandbox', $anchor($label, 'attributes'), $legacyAttributes];
                }
            }
        }
    }

    private function attributeExpressions(array $attributes): iterable
    {
        foreach ($attributes as $key => $value) {
            if (\is_array($value) || \is_object($value)) {
                yield from $this->attributeExpressions((array) $value);
            } elseif (\is_string($value) && !\in_array($key, ['name', 'id', 'value', 'tag'], true) && preg_match('/\{[{%#]/', $value)) {
                yield $value;
            }
            if (\is_string($key) && preg_match('/\{[{%#]/', $key)) {
                yield $key;
            }
        }
    }

    private function integrationTargets(Collection $forms): iterable
    {
        $integrations = DB::table(SoftSchema::softName(IntegrationRecord::TABLE))->where('enabled', true)->get()->keyBy('id');
        $types = app(IntegrationTypeProvider::class);
        $canAccess = PermissionHelper::checkPermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);
        foreach ($integrations as $integration) {
            $type = $types->getTypeDefinition($integration->class);
            $editor = $canAccess && $type
                ? 'freeform/integrations/'.$type->type.'/'.$type->shortName.'/'.$integration->id
                : null;

            yield $this->integrationTarget($integration, JsonHelper::decode($integration->metadata, true) ?? [], $editor, 'freeform/integrations');
        }
        foreach (DB::table(SoftSchema::softName(FormIntegrationRecord::TABLE))->lazyById() as $row) {
            if (($form = $forms->get($row->formId)) && ($integration = $integrations->get($row->integrationId))) {
                $path = 'freeform/forms/'.$form->id.'/integrations';

                yield $this->integrationTarget($integration, JsonHelper::decode($row->metadata, true) ?? [], $path.'/'.$integration->id, $path, $form);
            }
        }
    }

    private function integrationTarget(object $integration, array $metadata, ?string $editor, string $fallback, ?object $form = null): array
    {
        $name = $form ? $form->name.' · '.$integration->name : $integration->name;
        $path = $editor ?? $fallback;
        $anchor = static fn (string $field): ?array => $editor ? self::fieldLink($editor, $field, line: false) : null;
        if (PostForwarding::class === $integration->class) {
            $source = $metadata['url'] ?? null;
            $approved = $form && PostForwardingUrlPolicy::isApproved(
                (int) $form->id,
                (int) $integration->id,
                isset($form->{FormRecord::ADVANCED_POST_FORWARDING}) ? (int) $form->{FormRecord::ADVANCED_POST_FORWARDING} : null,
                $form->{FormRecord::POST_FORWARDING_APPROVAL_HASH},
                $source,
            );

            return ['Post Forwarding', $name, $path, ['url' => $source], $approved ? 'approved-forwarding' : 'forwarding', ['url' => $anchor('url')]];
        }
        if (Slack::class === $integration->class) {
            $mode = $integration->allowAdvancedSlackTwig ? 'slack-approved' : null;

            return ['Slack', $name, $path, ['message' => $metadata['message'] ?? null], 'notification', ['message' => $anchor('message')], $mode];
        }
        $sources = [];
        $anchors = [];
        foreach ($metadata as $handle => $property) {
            if (!\is_array($property)) {
                continue;
            }
            foreach ($property as $nameKey => $mapping) {
                if (\is_array($mapping) && FieldMapItem::TYPE_CUSTOM === ($mapping['type'] ?? null)) {
                    $label = 'Mapping for '.$nameKey.' ('.$handle.')';
                    $sources[$label] = $mapping['value'] ?? null;
                    $anchors[$label] = $anchor((string) $handle);
                }
            }
        }

        $advanced = $form && FormTwigScope::IntegrationMappings->enabled(FormTwigScope::fromMetadata($form->metadata));

        return ['Integration mappings', $name, $path, $sources, 'sandbox', $anchors, $advanced];
    }

    private function fields(object $record, array $fields): array
    {
        $sources = [];
        foreach ($fields as $field) {
            $sources[$field] = $record->getAttribute($field);
        }

        return $sources;
    }

    private function fileSources(string $directory, string $filename): array
    {
        $root = realpath($directory);
        $path = realpath($filename);
        if (!$root || !$path || !str_starts_with($path, rtrim($root, \DIRECTORY_SEPARATOR).\DIRECTORY_SEPARATOR)) {
            return ['Template' => false];
        }

        $source = @file_get_contents($path, length: self::MAX_SOURCE_SIZE + 1);
        if (false === $source || \strlen($source) > self::MAX_SOURCE_SIZE) {
            return ['Template' => false];
        }

        // The file parser can render PDF selection metadata. Inspect the original source instead.
        [$body, $text, $autoText] = NotificationTemplate::fileBodySources($source);
        $sources = ['bodyHtml' => $body];
        if (!$autoText) {
            $sources['bodyText'] = $text;
        }
        foreach ([...array_diff(NotificationTemplateTwig::EMAIL_FIELDS, ['bodyHtml', 'bodyText']), 'pdfTemplates'] as $field) {
            $pattern = str_replace('__KEY__', $field, NotificationTemplate::METADATA_PATTERN);
            if (preg_match($pattern, $source, $matches)) {
                $sources[$field] = trim($matches[1]);
            }
        }

        return $sources;
    }
}
