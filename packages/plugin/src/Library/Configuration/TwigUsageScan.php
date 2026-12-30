<?php

namespace Solspace\Freeform\Library\Configuration;

use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapItem;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveRedirectTwig;
use Solspace\Freeform\Fields\Implementations\HtmlField;
use Solspace\Freeform\Fields\Implementations\Pro\DatetimeField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Form\Settings\Implementations\BehaviorSettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldTwig;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Fields\MollieField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingDestination;
use Solspace\Freeform\Integrations\Webhooks\Slack\Slack;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\FileUploads\UploadLocationTwig;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Security\RemoteUrlValidator;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Library\Templates\TwigDiagnostics;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Notifications\Types\Dynamic\Dynamic;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\Form\FormNotificationRecord;
use Solspace\Freeform\Records\Form\FormPageRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\FormTranslationRecord;
use Solspace\Freeform\Records\IntegrationRecord;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Records\PdfTemplateRecord;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\MailerService;

/** Inspects saved Twig source without rendering templates or resolving environment variables. */
final class TwigUsageScan
{
    private const MAX_SOURCE_BYTES = 65536;
    private const MAX_DETAILS = 12;
    private const EXCERPT_WIDTH = 240;

    public function __construct(private FormsService $formsService, private Settings $settings) {}

    public function run(): array
    {
        $forms = $this->formsService->getFormQuery()->indexBy('id')->all();

        return $this->buildReport($forms, $this->items($forms));
    }

    private function buildReport(array $forms, iterable $items): array
    {
        $report = [
            'scanned' => 0,
            'groups' => ['attention' => [], 'unneeded' => [], 'review' => [], 'file' => []],
            'dependencies' => ['html-block-twig' => [], 'save-and-continue' => []],
        ];
        $formScopes = [];
        foreach (FormTwigScope::cases() as $scope) {
            $formScopes[SecurityCheckup::CATEGORIES[$scope->category()]] = $scope;
        }
        $scopeChecks = [];
        $htmlCategories = SecurityCheckup::CATEGORIES['html-block-twig'];
        $htmlNeedsReview = false;
        foreach ($items as $entry) {
            [$category, $name, $path, $enabled, $sources] = $entry;
            $formId = $entry[5] ?? null;
            $isHtml = $htmlCategories === $category;
            $dependencyKey = match ($category) {
                $htmlCategories => 'html-block-twig',
                SecurityCheckup::CATEGORIES['save-and-continue'] => 'save-and-continue',
                default => null,
            };
            ++$report['scanned'];
            $details = [];
            $blocked = false;
            $uncertain = false;
            $hasHtmlLayout = false;
            $hasTextLayout = false;
            $dependencySources = [];
            $twigFields = [];
            foreach ($sources as [$label, $source, $context, $site, $target]) {
                if (\is_string($source) && preg_match('/\{[{%#]/', $source)) {
                    $twigFields[$label] = $label;
                }
                $lines = null;
                $dependency = null;
                foreach ($this->check($source, $context) as $warning) {
                    $incompatible = 'blocked' === $warning['kind'];
                    $blocked = $blocked || $incompatible;
                    $uncertain = $uncertain || 'review' === $warning['kind'];
                    if ($warning['layout'] ?? false) {
                        $hasHtmlLayout = $hasHtmlLayout || 'emailHtml' === $context;
                        $hasTextLayout = $hasTextLayout || 'emailText' === $context;
                    }
                    if ($incompatible && null !== $dependencyKey && null !== $formId && $target && null === $dependency) {
                        $link = $target + ['path' => $path];
                        $link['params'] += array_filter(['site' => $site, 'ffLine' => $warning['line']]);
                        $dependency = ['label' => $label, 'target' => $link, 'site' => $site];
                    }
                    if (\count($details) < self::MAX_DETAILS) {
                        $detail = array_intersect_key($warning, ['line' => true, 'message' => true]) + ['label' => $label, 'site' => $site];
                        if ($target) {
                            $detail['target'] = $target + ['path' => $path];
                            $detail['target']['params'] += array_filter(['site' => $site, 'ffLine' => $warning['line']]);
                        }
                        if ($incompatible && false === $enabled) {
                            $lines ??= explode("\n", str_replace(["\r\n", "\r"], "\n", $source));
                            $detail['excerpt'] = self::excerpt($warning['reference'] ?? $lines[$warning['line'] - 1] ?? '');
                            if (isset($warning['reference']) && \in_array($context, ['fromEmail', 'fromName'], true)) {
                                $detail['suggestSenderDefault'] = true;
                            }
                        }
                        $details[] = $detail;
                    }
                }
                if (null !== $dependency) {
                    $dependencySources[] = $dependency;
                }
            }

            if ($isHtml) {
                $htmlNeedsReview = $htmlNeedsReview || $blocked || $uncertain;
            }
            if ($dependencySources) {
                $report['dependencies'][$dependencyKey][$formId] ??= ['name' => $forms[$formId]['name'], 'findings' => []];
                foreach ($dependencySources as $finding) {
                    if ($isHtml) {
                        $finding['label'] = mb_substr($name, mb_strlen($forms[$formId]['name'].' · '));
                    }
                    $report['dependencies'][$dependencyKey][$formId]['findings'][] = $finding;
                }
            }

            $formScoped = null !== $formId && isset($formScopes[$category]);
            if ($formScoped) {
                $scopeChecks[$formId][$category] ??= ['hasFindings' => false, 'checkedFields' => []];
                $check = &$scopeChecks[$formId][$category];
                $check['hasFindings'] = $check['hasFindings'] || $blocked || $uncertain;
                $check['checkedFields'] += $twigFields;
                unset($check);
            }

            $group = match (true) {
                $blocked && 'file' === $enabled => 'file',
                $blocked && false === $enabled => 'attention',
                $uncertain => 'review',
                !$blocked && true === $enabled && !$formScoped => 'unneeded',
                default => null,
            };
            if (null !== $group) {
                $item = [
                    'name' => $name,
                    'path' => $path,
                    'details' => $details,
                    'archived' => null !== $formId && null !== ($forms[$formId]['dateArchived'] ?? null),
                ] + ($entry[6] ?? []);
                if ('unneeded' === $group) {
                    $item['hasTwig'] = (bool) $twigFields;
                    $item['twigFields'] = array_values($twigFields);
                    $item['checkedFields'] = array_values(array_unique(array_column(array_filter(
                        $sources,
                        static fn (array $source): bool => \is_string($source[1]) && '' !== trim($source[1]),
                    ), 0)));
                }
                if ('attention' === $group) {
                    $item += [
                        'guidance' => $this->attentionGuidance($category),
                        'suggestWrapper' => $hasHtmlLayout,
                        'suggestPlainText' => $hasTextLayout,
                    ];
                }
                $report['groups'][$group][$category][] = $item;
            }
        }

        foreach ($report['dependencies'] as &$dependents) {
            uasort($dependents, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        }
        unset($dependents);

        foreach ($forms as $formId => $form) {
            $formColor = self::formColor($form);
            foreach ($formScopes as $category => $scope) {
                if (!$scope->isEnabled((int) $form[FormTwigScope::COLUMN])) {
                    continue;
                }

                $check = $scopeChecks[$formId][$category] ?? null;
                if ($check['hasFindings'] ?? false) {
                    continue;
                }

                if (null === $check) {
                    ++$report['scanned'];
                }
                $checkedFields = array_values($check['checkedFields'] ?? []);
                $report['groups']['unneeded'][$category][] = [
                    'name' => $form['name'],
                    'formColor' => $formColor,
                    'archived' => null !== ($form['dateArchived'] ?? null),
                    'path' => 'freeform/forms/'.$formId.'/settings/advanced-twig',
                    'params' => ['ffFocus' => $scope->setting()],
                    'details' => [],
                    'checkedFields' => $checkedFields,
                    'noTwigFound' => !$checkedFields,
                ];
            }
        }

        if ($this->settings->defaults->twigInHtml && $this->settings->defaults->allowAdvancedHtmlBlockTwig && !$htmlNeedsReview) {
            $report['groups']['unneeded'][$htmlCategories][] = [
                'name' => Freeform::t('Allow advanced Craft Twig'),
                'path' => 'freeform/settings/form-builder',
                'params' => ['setting' => Freeform::t('Allow advanced Craft Twig')],
                'details' => [],
            ];
        }

        return $report;
    }

    private function attentionGuidance(string $category): ?string
    {
        return match ($category) {
            'Form notification templates', 'Form notification recipients' => 'restricted',
            SecurityCheckup::CATEGORIES['html-block-twig'] => 'htmlBlockTwig',
            SecurityCheckup::CATEGORIES['save-and-continue'] => $this->settings->getAdvancedSaveRedirectTwigEnabled() ? null : 'saveRedirectTwig',
            default => null,
        };
    }

    private function items(array $forms): iterable
    {
        $categories = SecurityCheckup::CATEGORIES;
        foreach (NotificationTemplateRecord::find()->each() as $record) {
            $form = $forms[$record->formId] ?? null;
            if ($record->formId && !$form) {
                continue;
            }

            try {
                $sources = $this->notificationSources(NotificationTemplate::fromRecord($record), (bool) $form);
            } catch (\Exception|\TypeError) {
                $sources = [$this->source('Notification template', null, 'unreadable')];
            }

            yield [
                $form ? 'Form notification templates' : $categories['database-notifications'],
                $form ? $form['name'].' · '.$record->name : $record->name,
                $form ? 'freeform/forms/'.$record->formId.'/notifications/manager' : 'freeform/notifications/database/'.$record->id,
                !$form && (bool) $record->getAttribute(AdvancedTwig::ATTRIBUTE),
                $sources, $form ? $record->formId : null, $form ? self::notificationDisplay($form, $record->name) : [],
            ];
        }

        foreach (PdfTemplateRecord::find()->each() as $pdf) {
            yield [
                $categories['pdf-templates'], $pdf->name, 'freeform/notifications/pdf-templates/'.$pdf->id,
                $pdf->isAdvancedTwigApproved(),
                [
                    $this->source('File Name', $pdf->fileName, 'mail', target: self::fieldTarget('fileName')),
                    $this->source('PDF Body (HTML)', $pdf->getBody(), 'mail', target: self::fieldTarget('body')),
                ],
            ];
        }

        foreach (NotificationWrapperRecord::find()->each() as $wrapper) {
            yield [
                $categories['wrappers'], $wrapper->name, 'freeform/notifications/wrappers/'.$wrapper->id,
                (bool) $wrapper->getAttribute(AdvancedTwig::ATTRIBUTE),
                [$this->source('Wrapper HTML', $wrapper->content, 'mail', target: self::fieldTarget('content'))],
            ];
        }

        foreach (($this->settings->listTemplatesInEmailTemplateDirectory() ?: []) as $filename => $name) {
            $canEdit = $this->settings->allowFileTemplateEdit;
            $path = $canEdit ? 'freeform/notifications/files/'.rawurlencode($name) : 'freeform/settings/template-manager';
            $size = is_file($filename) && is_readable($filename) ? filesize($filename) : false;
            $sources = [$this->source('File template', null, 'unreadable')];
            if (false !== $size && $size <= self::MAX_SOURCE_BYTES) {
                try {
                    $template = NotificationTemplate::fromFileSource($filename, false);
                    $sources = $this->notificationSources($template);
                    $sources[] = $this->source('PDF Templates', $template->getPdfTemplateIdsSource(), 'mail');
                    if (!$canEdit) {
                        foreach ($sources as &$source) {
                            $source[4] = [];
                        }
                        unset($source);
                    }
                } catch (\Exception|\TypeError) {
                    // Keep the unreadable file in the report and scan the remaining templates.
                }
            }

            yield [$categories['file-notifications'], $name, $path, 'file', $sources];
        }

        if (Freeform::getInstance()->isPro()) {
            foreach (ExportNotificationRecord::find()->each() as $record) {
                yield [
                    $categories['scheduled-exports'], $record->name, 'freeform/export/notifications/'.$record->id,
                    (bool) $record->allowAdvancedTwig,
                    [
                        $this->source('Email Subject', $record->subject, 'export', target: self::fieldTarget('subject')),
                        $this->source('Email Message', $record->message, 'export', target: self::fieldTarget('message')),
                        $this->source('File Name', $record->fileName, 'export', target: self::fieldTarget('fileName')),
                    ],
                    null, ['params' => ['ffFocus' => 'export-notification-advanced-twig']],
                ];
            }
            $query = IntegrationRecord::find()->select(['id', 'name', 'metadata', Slack::ADVANCED_TWIG])->where(['class' => Slack::class])->asArray();
            foreach ($query->each() as $row) {
                yield [
                    $categories['slack-webhooks'], $row['name'], 'freeform/integrations/webhooks/Slack/'.$row['id'],
                    (bool) $row[Slack::ADVANCED_TWIG],
                    [$this->source('Message', self::metadata($row['metadata'])['message'] ?? null, target: self::fieldTarget('message'))],
                ];
            }
        }

        yield from $this->legacyReturnUrlItems($forms);

        yield from $this->formItems($forms);
    }

    private function legacyReturnUrlItems(array $forms): iterable
    {
        foreach ($forms as $form) {
            $fingerprint = $form[ReturnUrlPolicy::LEGACY_SOURCE] ?? null;
            if (null === $fingerprint) {
                continue;
            }

            $source = self::metadata($form['metadata'])['behavior']['returnUrl'] ?? '';
            if (!\is_string($source) || !ReturnUrlPolicy::legacySourceMatches($source, $fingerprint)) {
                continue;
            }

            $target = self::fieldTarget(ReturnUrlPolicy::ALLOWED_ORIGINS);

            yield [
                SecurityCheckup::CATEGORIES['return-url-destinations'],
                $form['name'],
                'freeform/forms/'.$form['id'].'/settings/success-and-errors',
                true,
                [$this->source('Return URL', $source, 'legacyReturnUrlDestination', target: $target)],
                $form['id'],
                ['formColor' => self::formColor($form), 'params' => $target['params']],
            ];
        }
    }

    private function formItems(array $forms): iterable
    {
        if (!$forms) {
            return;
        }

        $categories = SecurityCheckup::CATEGORIES;
        $formIds = array_keys($forms);
        $translations = [];
        $siteHandles = array_column(\Craft::$app->getSites()->getAllSites(), 'handle', 'id');
        foreach (FormTranslationRecord::find()->where(['formId' => $formIds])->asArray()->each() as $translation) {
            $site = $siteHandles[$translation['siteId']] ?? null;
            if (null !== $site) {
                $translations[$translation['formId']][$site] = self::metadata($translation['translations']);
            }
        }

        foreach ($forms as $form) {
            $behavior = self::metadata($form['metadata'])['behavior'] ?? [];
            $enabled = (bool) $form['allowAdvancedReturnUrlTwig'];
            if ($enabled || BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_RETURN_URL === ($behavior['successBehavior'] ?? null)) {
                yield [
                    $categories['return-urls'], $form['name'], 'freeform/forms/'.$form['id'].'/settings/success-and-errors',
                    $enabled, [$this->source('Return URL', $behavior['returnUrl'] ?? null, target: self::fieldTarget('returnUrl'))],
                    $form['id'], ['formColor' => self::formColor($form), 'params' => ['ffFocus' => 'allowAdvancedReturnUrlTwig']],
                ];
            }
        }

        $saveRedirects = [];
        if (Freeform::getInstance()->isPro()) {
            foreach (FormPageRecord::find()->where(['formId' => $formIds])->asArray()->each() as $page) {
                $buttons = self::metadata($page['metadata'])['buttons'] ?? [];
                if (empty($buttons['save'])) {
                    continue;
                }
                $label = Freeform::t('{page} · Save & Continue Redirect URL', ['page' => $page['label'] ?: Freeform::t('Page')]);
                $formId = $page['formId'];
                $target = self::fieldTarget('saveRedirectUrl', ['ffPage' => $page['uid']], 'freeform/forms/'.$formId);
                $saveRedirects[$formId][] = $this->source($label, $buttons['saveRedirectUrl'] ?? null, 'resume', target: $target);
                foreach ($translations[$formId] ?? [] as $site => $translation) {
                    if (isset($translation['pages'][$page['uid']]['saveRedirectUrl'])) {
                        $saveRedirects[$formId][] = $this->source($label, $translation['pages'][$page['uid']]['saveRedirectUrl'], 'resume', $site, $target);
                    }
                }
            }

            $global = $this->settings->getAdvancedSaveRedirectTwigEnabled();
            foreach ($forms as $formId => $form) {
                if ($form[SaveRedirectTwig::SETTING] || isset($saveRedirects[$formId])) {
                    yield [
                        $categories['save-and-continue'], $form['name'], 'freeform/forms/'.$formId.'/settings/advanced-twig',
                        $global && (bool) $form[SaveRedirectTwig::SETTING], $saveRedirects[$formId] ?? [], $formId,
                        ['formColor' => self::formColor($form), 'params' => ['ffFocus' => SaveRedirectTwig::SETTING]],
                    ];
                }
            }
        }

        $formColors = [];
        $placeholderSupportsTwig = [];
        foreach (FormFieldRecord::find()->where(['formId' => $formIds])->asArray()->each() as $field) {
            $formId = $field['formId'];
            $fieldType = $field['type'];
            $metadata = self::metadata($field['metadata']);
            $form = $forms[$formId];
            $fieldName = ($metadata['label'] ?? '') ?: ($metadata['handle'] ?? Freeform::t('Field'));
            $name = $form['name'].' · '.$fieldName;
            $formColors[$formId] ??= self::formColor($form);
            $fieldDisplay = [
                'fieldName' => $fieldName,
                'formName' => $form['name'],
                'formColor' => $formColors[$formId],
                'policyPath' => 'freeform/forms/'.$formId.'/settings/advanced-twig',
            ];
            $variants = ['' => $metadata];
            foreach ($translations[$formId] ?? [] as $site => $translation) {
                if (!empty($translation['fields'][$field['uid']])) {
                    $variants[$site] = $translation['fields'][$field['uid']];
                }
            }

            $sources = [];
            $focus = ['ffField' => $field['uid']];
            $scopes = (int) $form[FormTwigScope::COLUMN];
            $path = 'freeform/forms/'.$formId;

            $attributeSources = [];
            $paymentSources = [];
            $paymentProperties = match ($fieldType) {
                StripeField::class => ['description' => 'Description', 'productName' => 'Subscription Product Name', 'redirectSuccess' => 'Successful Payment Redirect', 'redirectFailed' => 'Failed Payment Redirect'],
                MollieField::class => ['description' => 'Description', 'redirectUrl' => 'Successful Redirect URL'],
                default => [],
            };
            $generatedPlaceholder = is_a($fieldType, DatetimeField::class, true) && ($metadata['generatePlaceholder'] ?? true);
            foreach ($variants as $site => $properties) {
                foreach (self::attributeExpressions((array) ($properties['attributes'] ?? [])) as $expression) {
                    $attributeSources[] = $this->source('Custom Attributes', $expression, site: (string) $site, target: self::fieldTarget('attributes', $focus));
                }
                $placeholder = $properties['placeholder'] ?? null;
                if (!$generatedPlaceholder
                    && \is_string($placeholder)
                    && preg_match('/\{[{%#]/', $placeholder)
                    && ($placeholderSupportsTwig[$fieldType] ??= self::supportsPlaceholderTwig($fieldType))
                ) {
                    $attributeSources[] = $this->source('Placeholder', $placeholder, site: (string) $site, target: self::fieldTarget('placeholder', $focus));
                }
                foreach ($paymentProperties as $key => $label) {
                    if (isset($properties[$key]) && '' !== $properties[$key]) {
                        $paymentSources[] = $this->source($label, $properties[$key], site: (string) $site, target: self::fieldTarget($key, $focus));
                    }
                }
            }

            if ($attributeSources) {
                $scope = FormTwigScope::FieldAttributes;
                $attributeDisplay = ['policyParams' => ['ffFocus' => $scope->setting()]] + $fieldDisplay;

                yield [$categories[$scope->category()], $name, $path, $scope->isEnabled($scopes), $attributeSources, $formId, $attributeDisplay];
            }
            if ($paymentProperties) {
                $paymentDisplay = ['policyPath' => $path, 'policyParams' => ['ffFocus' => PaymentFieldTwig::SETTING] + $focus] + $fieldDisplay;

                yield [$categories['payment-field-twig'], $name, $path, (bool) $field[PaymentFieldTwig::SETTING], $paymentSources, $formId, $paymentDisplay];
            }

            if (is_a($fieldType, HtmlField::class, true)) {
                if (empty($metadata['twig'])) {
                    continue;
                }
                foreach ($variants as $site => $properties) {
                    $sources[] = $this->source('HTML', $properties['content'] ?? null, 'sandbox', (string) $site, self::fieldTarget('content', $focus));
                }

                yield [
                    $categories['html-block-twig'], $name, 'freeform/forms/'.$formId,
                    $this->settings->defaults->twigInHtml && FormTwigScope::HtmlBlocks->isEnabled($scopes), $sources, $formId,
                    ['policyParams' => ['ffFocus' => FormTwigScope::HtmlBlocks->setting()]] + $fieldDisplay,
                ];

                continue;
            }

            if (!UploadLocationTwig::supports($field['type'])) {
                continue;
            }

            $table = is_a($fieldType, TableField::class, true);
            $target = self::fieldTarget($table ? 'tableLayout' : 'defaultUploadLocation', $focus);
            foreach ($variants as $site => $properties) {
                $paths = $table ? UploadLocationTwig::getTableUploadLocations($properties['tableLayout'] ?? []) : [$properties['defaultUploadLocation'] ?? null];
                foreach ($paths as $uploadLocation) {
                    $sources[] = $this->source('Upload Location', $uploadLocation, 'upload', (string) $site, $target);
                }
            }
            if ($sources || $field[UploadLocationTwig::SETTING]) {
                $uploadDisplay = ['policyPath' => $path, 'policyParams' => ['ffFocus' => UploadLocationTwig::SETTING] + $focus] + $fieldDisplay;

                yield [$categories['upload-locations'], $name, $path, (bool) $field[UploadLocationTwig::SETTING], $sources, $formId, $uploadDisplay];
            }
        }

        yield from $this->integrationItems($forms);

        yield from $this->formNotificationItems(
            $forms,
            FormNotificationRecord::find()->where(['formId' => $formIds])->asArray()->each(),
        );
    }

    private function formNotificationItems(array $forms, iterable $notifications): iterable
    {
        $categories = SecurityCheckup::CATEGORIES;
        foreach ($notifications as $row) {
            $metadata = json_decode($row['metadata'] ?? '[]', true);
            $recipientLabel = is_a($row['class'], Dynamic::class, true) ? 'Default Recipients' : 'Recipients';
            if (\is_array($metadata)) {
                $sources = $this->recipientSources($metadata['recipients'] ?? [], $recipientLabel, 'recipients');
            } else {
                $sources = [$this->source($recipientLabel, null, 'unreadable', target: self::fieldTarget('recipients'))];
                $metadata = [];
            }
            $mappings = $metadata['recipientMapping'] ?? [];
            foreach (\is_array($mappings) ? $mappings : [$mappings] as $mapping) {
                $recipients = \is_array($mapping) ? ($mapping['recipients'] ?? []) : $mapping;
                $sources = array_merge($sources, $this->recipientSources($recipients, 'Recipient Mapping', 'recipientMapping'));
            }
            if (!$sources) {
                continue;
            }

            $form = $forms[$row['formId']];
            $notificationName = $metadata['name'] ?? '';
            if (!\is_string($notificationName) || '' === $notificationName) {
                $notificationName = Freeform::t('Notification');
            }
            $name = $form['name'].' · '.$notificationName;
            $path = 'freeform/forms/'.$row['formId'].'/notifications/'.$row['uid'];
            $display = self::notificationDisplay($form, $notificationName);

            yield ['Form notification recipients', $name, $path, false, $sources, $row['formId'], $display];
            if (FormTwigScope::ManualRecipients->isEnabled((int) $form[FormTwigScope::COLUMN])) {
                yield [$categories[FormTwigScope::ManualRecipients->category()], $name, $path, true, $sources, $row['formId'], $display];
            }
        }
    }

    private function integrationItems(array $forms): iterable
    {
        $integrations = IntegrationRecord::find()->where(['enabled' => true])->indexBy('id')->asArray()->all();
        if (!$integrations) {
            return;
        }

        $scope = FormTwigScope::IntegrationMappings;
        $overridden = [];
        foreach (FormIntegrationRecord::find()->where(['formId' => array_keys($forms), 'integrationId' => array_keys($integrations)])->asArray()->each() as $row) {
            $integration = $integrations[$row['integrationId']];
            $form = $forms[$row['formId']];
            $overridden[$row['integrationId']][$row['formId']] = true;
            if (!$row['enabled']) {
                continue;
            }

            $metadata = array_replace(self::metadata($integration['metadata']), self::metadata($row['metadata']));
            $sources = $this->integrationSources($integration, $metadata);
            if ($sources) {
                yield $this->integrationItem($form, $integration, $scope, $sources);
            }
        }

        foreach ($integrations as $id => $integration) {
            $metadata = self::metadata($integration['metadata']);
            $sources = $this->integrationSources($integration, $metadata);
            if (empty($metadata['enabledByDefault']) || !$sources) {
                continue;
            }

            foreach (array_diff_key($forms, $overridden[$id] ?? []) as $form) {
                yield $this->integrationItem($form, $integration, $scope, $sources);
            }
        }
    }

    private function integrationItem(array $form, array $integration, FormTwigScope $scope, array $sources): array
    {
        $path = 'freeform/forms/'.$form['id'];
        $integrationPath = $path.'/integrations/'.$integration['id'].'/'.rawurlencode($integration['handle']);
        $display = [
            'integrationName' => $integration['name'],
            'formName' => $form['name'],
            'formColor' => self::formColor($form),
        ];
        $label = $form['name'].' · '.$integration['name'];
        if (PostForwarding::class === $integration['class']) {
            $advanced = (int) ($form[FormRecord::ADVANCED_POST_FORWARDING] ?? 0) === (int) $integration['id'];
            if ($advanced) {
                $sources[0][2] = 'advancedForwardingUrl';
            }

            return [SecurityCheckup::CATEGORIES['post-forwarding'], $label, $integrationPath, $advanced, $sources, $form['id'], $display];
        }

        return [
            SecurityCheckup::CATEGORIES[$scope->category()], $label, $integrationPath,
            $scope->isEnabled((int) $form[FormTwigScope::COLUMN]), $sources, $form['id'],
            $display + [
                'policyPath' => $path.'/settings/advanced-twig',
                'policyParams' => ['ffFocus' => $scope->setting()],
            ],
        ];
    }

    private function integrationSources(array $integration, array $metadata): array
    {
        if (PostForwarding::class === $integration['class']) {
            $url = $metadata['url'] ?? '';

            return '' === $url ? [] : [$this->source('Post Forwarding URL', $url, 'forwardingUrl', target: self::fieldTarget('url'))];
        }

        $sources = [];
        foreach ($metadata as $property) {
            if (!\is_array($property)) {
                continue;
            }
            foreach ($property as $name => $mapping) {
                if (\is_array($mapping) && FieldMapItem::TYPE_CUSTOM === ($mapping['type'] ?? null)) {
                    $sources[] = $this->source(Freeform::t('Mapping for {field}', ['field' => (string) $name]), $mapping['value'] ?? null);
                }
            }
        }

        return $sources;
    }

    private static function supportsPlaceholderTwig(string $fieldType): bool
    {
        if (!class_exists($fieldType)) {
            return false;
        }

        $reflection = new \ReflectionClass($fieldType);
        if (!$reflection->hasProperty('placeholder')) {
            return false;
        }

        foreach ($reflection->getProperty('placeholder')->getAttributes(Flag::class) as $attribute) {
            if (FormTwigScope::FIELD_ATTRIBUTE_DIAGNOSTIC === $attribute->newInstance()->name) {
                return true;
            }
        }

        return false;
    }

    private static function attributeExpressions(array $attributes): iterable
    {
        foreach ($attributes as $key => $value) {
            if (\is_array($value)) {
                yield from self::attributeExpressions($value);

                continue;
            }
            if (\is_string($key) && preg_match('/\{[{%#]/', $key)) {
                yield $key;
            }
            if (\is_string($value) && !\in_array($key, ['name', 'id', 'value', 'tag'], true) && preg_match('/\{[{%#]/', $value)) {
                yield $value;
            }
        }
    }

    private static function notificationDisplay(array $form, string $notificationName): array
    {
        return [
            'notificationName' => $notificationName,
            'formName' => $form['name'],
            'formColor' => self::formColor($form),
        ];
    }

    private function notificationSources(NotificationTemplate $template, bool $formSpecific = false): array
    {
        $params = $formSpecific ? ['ffTemplate' => $template->id] : [];
        $bodyField = $formSpecific ? 'body' : 'bodyHtml';
        $sources = [
            $this->source('Subject', $template->getSubject(), TwigDiagnostics::NOTIFICATION, target: self::fieldTarget('subject', $params)),
            $this->source('From Email', $template->getFromEmail(), 'fromEmail', target: self::fieldTarget('fromEmail', $params)),
            $this->source('From Name', $template->getFromName(), 'fromName', target: self::fieldTarget('fromName', $params)),
            $this->source('CC', $template->getCc(), 'addressList', target: self::fieldTarget('cc', $params)),
            $this->source('BCC', $template->getBcc(), 'addressList', target: self::fieldTarget('bcc', $params)),
            $this->source('Email Body (HTML)', $template->getBody(), 'emailHtml', target: self::fieldTarget($bodyField, $params)),
        ];
        if (!$template->isAutoText() || $template->getTextBody() !== $template->getBody()) {
            $auto = $template->isAutoText();
            $sources[] = $this->source(
                $auto ? 'Generated plain-text body' : 'Email Body (Text)',
                $template->getTextBody(),
                'emailText',
                target: $formSpecific && !$auto ? [] : self::fieldTarget($auto ? $bodyField : 'bodyText', $auto ? $params + ['ffLine' => 0] : $params),
            );
        }
        if ($template->getReplyToEmail()) {
            $sources[] = $this->source('Reply-To Email', $template->getReplyToEmail(), 'replyToEmail', target: self::fieldTarget('replyToEmail', $params));
            $sources[] = $this->source('Reply-To Name', $template->getReplyToName(), 'env', target: self::fieldTarget('replyToName', $params));
        }
        if (Freeform::getInstance()->isPro() && \is_string($template->getPresetAssets())) {
            $sources[] = $this->source('Predefined Assets', $template->getPresetAssets(), 'env', target: self::fieldTarget('presetAssets', $params));
        }

        return $sources;
    }

    private function recipientSources(mixed $recipients, string $label, string $field): array
    {
        $target = self::fieldTarget($field);
        if (!\is_array($recipients)) {
            return [$this->source($label, null, 'unreadable', target: $target)];
        }

        $sources = [];
        $unreadable = false;
        foreach ($recipients as $recipient) {
            $email = \is_array($recipient) ? ($recipient['email'] ?? null) : $recipient;
            if (!\is_string($email)) {
                $unreadable = true;
            } elseif (str_contains($email, '{{') || str_contains($email, '{%')) {
                $sources[] = $this->source($label, $email, target: $target);
            }
        }
        if ($unreadable) {
            $sources[] = $this->source($label, null, 'unreadable', target: $target);
        }

        return $sources;
    }

    private function source(string $label, mixed $source, string $context = 'sandbox', string $site = '', array $target = []): array
    {
        if (\is_string($source) && BasicTwig::isBasic($source)) {
            $source = BasicTwig::editorSource($source);
            if ('resume' === $context) {
                $context = 'sandbox';
            }
        }

        return [$label, $source, $context, $site, $target];
    }

    private static function fieldTarget(string $field, array $params = [], ?string $path = null): array
    {
        $target = ['params' => ['ffFocus' => $field] + $params];
        if (null !== $path) {
            $target['path'] = $path;
        }

        return $target;
    }

    private function check(mixed $source, string $context): array
    {
        if ('legacyReturnUrlDestination' === $context) {
            return [[
                'line' => 0,
                'kind' => 'review',
                'message' => Freeform::t('The existing redirect keeps working as long as the saved Return URL stays unchanged. When you’re ready to review it, approve the destinations Twig can choose or use fixed URLs.'),
            ]];
        }

        if ('unreadable' === $context || (null !== $source && (!\is_string($source) || \strlen($source) > self::MAX_SOURCE_BYTES))) {
            return [['line' => 0, 'kind' => 'review', 'message' => Freeform::t('This source could not be checked or exceeds the 64 KiB scan limit.')]];
        }
        if (null === $source || '' === $source || ('fromName' === $context && MailerService::usesCraftSenderDefault($context, $source))) {
            return [];
        }
        if (\in_array($context, ['forwardingUrl', 'advancedForwardingUrl'], true)) {
            $message = $this->checkForwardingUrl($source, 'advancedForwardingUrl' === $context);

            return null === $message ? [] : [['line' => 0, 'kind' => 'review', 'message' => $message]];
        }

        $mailSource = \in_array($context, ['mail', TwigDiagnostics::NOTIFICATION, 'emailHtml', 'emailText'], true);
        $warnings = TwigDiagnostics::analyze(
            $source,
            match ($context) {
                'emailHtml', 'emailText', 'env', 'addressList' => TwigDiagnostics::NOTIFICATION,
                'mail' => 'sandbox',
                default => $context,
            },
            checkDependencies: true,
        );
        $configuredDefault = match ($context) {
            'fromEmail' => $this->settings->defaultFromEmail,
            'fromName' => $this->settings->defaultFromName,
            default => null,
        };
        if ($mailSource && preg_match('/^\$\w+$/D', $source)) {
            $warnings[] = ['line' => 0, 'kind' => 'blocked', 'message' => Freeform::t('Restricted Twig does not resolve this environment variable reference.'), 'reference' => $source];
        } elseif (\in_array($context, ['fromEmail', 'fromName', 'replyToEmail', 'env', 'addressList'], true) && $source !== $configuredDefault) {
            $values = 'addressList' === $context ? StringHelper::extractSeparatedValues($source) : [$source];
            $references = [];
            foreach ($values as $value) {
                if (preg_match_all('/^\$\w+$|\$\{\w+\}/D', trim($value), $matches)) {
                    $references = array_merge($references, $matches[0]);
                }
            }
            if ($references) {
                $warnings[] = [
                    'line' => 0,
                    'kind' => 'blocked',
                    'message' => Freeform::t('Restricted notifications do not resolve this environment variable reference.'),
                    'reference' => implode(', ', array_unique($references)),
                ];
            }
        }

        return $warnings;
    }

    private function checkForwardingUrl(string $source, bool $advanced): ?string
    {
        if (str_starts_with($source, '$')) {
            return Freeform::t('The scan does not resolve environment variables. Verify that the configured destination has a fixed public host.');
        }

        try {
            $origin = (new PostForwardingDestination())->getFixedOrigin($source);
        } catch (\InvalidArgumentException) {
            return Freeform::t('Use a fixed HTTP or HTTPS host. Keep Twig in the path or query string.');
        }

        $host = trim($origin->getHost(), '[]');
        if (false !== filter_var($host, \FILTER_VALIDATE_IP) && !(new RemoteUrlValidator())->isPublicIpAddress($host)) {
            return Freeform::t('This URL has a non-public IP address. Review whether this form needs advanced forwarding destinations.');
        }

        return $advanced ? Freeform::t('This URL has a fixed host. Verify that it resolves to a public destination before turning off advanced forwarding.') : null;
    }

    private static function excerpt(string $source): string
    {
        $source = trim($source);
        if (mb_strwidth($source) > self::EXCERPT_WIDTH && preg_match('/\{[{%#]/', $source, $match, \PREG_OFFSET_CAPTURE)) {
            $offset = mb_strlen(substr($source, 0, $match[0][1]));
            if ($offset > 48) {
                $source = '…'.mb_substr($source, $offset - 48);
            }
        }

        return mb_strimwidth($source, 0, self::EXCERPT_WIDTH, '…');
    }

    private static function formColor(array $form): string
    {
        $color = self::metadata($form['metadata'] ?? null)['general']['color'] ?? '';

        return \is_string($color) ? $color : '';
    }

    private static function metadata(?string $source): array
    {
        $data = json_decode($source ?? '', true);

        return \is_array($data) ? $data : [];
    }
}
