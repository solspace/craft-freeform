<?php

namespace Solspace\Freeform\Library\Configuration;

use Solspace\Freeform\Bundles\Form\SaveForm\SaveRedirectTwig;
use Solspace\Freeform\Bundles\Mcp\SecurityPolicy;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Form\Settings\Implementations\BehaviorSettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldTwig;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Integrations\Webhooks\Slack\Slack;
use Solspace\Freeform\Library\FileUploads\UploadLocationTwig;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\Form\FormSiteRecord;
use Solspace\Freeform\Records\FormTranslationRecord;
use Solspace\Freeform\Records\IntegrationRecord;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Records\PdfTemplateRecord;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;

final class SecurityCheckup
{
    public const CATEGORIES = [
        'database-notifications' => 'Database Notification Twig',
        'scheduled-exports' => 'Export Notifications Twig',
        'field-attribute-twig' => 'Field Attribute Twig',
        'file-notifications' => 'File Notification Twig',
        'headless' => 'Headless API',
        'html-block-twig' => 'HTML Block Twig',
        'html-embeds' => 'HTML Embeds',
        'integration-mapping-twig' => 'Integration Mapping Twig',
        'manual-recipient-twig' => 'Manual Notification Recipient Twig',
        'mcp' => 'MCP',
        'payment-field-twig' => 'Payment Field Twig',
        'pdf-templates' => 'PDF Template Twig',
        'post-forwarding' => 'Advanced Post Forwarding',
        'return-url-destinations' => 'Legacy Return URL Destinations',
        'return-urls' => 'Return URL Twig',
        'save-and-continue' => 'Save & Continue Redirect Twig',
        'slack-webhooks' => 'Slack Webhook Twig',
        'upload-locations' => 'Upload Location Twig',
        'wrappers' => 'Notification Wrapper Twig',
    ];

    public function __construct(private FormsService $formsService) {}

    public function getReport(string $status, string $category, string $search, bool $includeRows = false): array
    {
        $rows = $this->getRows($category);
        $dependencies = [];
        foreach ($rows as $row) {
            if ($row['global'] ?? false) {
                continue;
            }
            $type = match ($row['setting']) {
                self::CATEGORIES['headless'] => $row['enabled'] || ($row['inactive'] ?? false) ? 'headless' : null,
                self::CATEGORIES['file-notifications'] => 'file-notifications',
                default => null,
            };
            if (null !== $type) {
                $dependencies[$type] = ($dependencies[$type] ?? 0) + 1;
            }
        }
        if ('' !== $search) {
            $terms = preg_split('/\s+/u', $search, flags: \PREG_SPLIT_NO_EMPTY) ?: [];
            $rows = array_filter($rows, static function (array $row) use ($terms): bool {
                $text = implode(' ', [$row['name'], $row['field'] ?? '', $row['handle'] ?? '']);
                if ($row['global'] ?? false) {
                    $text .= ' '.Freeform::t($row['setting']);
                }
                foreach ($terms as $term) {
                    if (false === mb_stripos($text, $term)) {
                        return false;
                    }
                }

                return true;
            });
        }

        $total = \count($rows);
        $enabledRows = array_filter($rows, static fn (array $row): bool => $row['enabled']);
        $enabled = \count($enabledRows);
        $counts = ['all' => $total, 'enabled' => $enabled, 'disabled' => $total - $enabled];
        if ('all' !== $status) {
            $rows = array_filter($rows, static fn (array $row): bool => $row['enabled'] === ('enabled' === $status));
        }

        usort(
            $rows,
            static fn (array $left, array $right): int => (($right['global'] ?? false) <=> ($left['global'] ?? false))
            ?: strnatcasecmp($left['setting'], $right['setting'])
            ?: ($right['enabled'] <=> $left['enabled'])
            ?: strnatcasecmp($left['name'], $right['name'])
            ?: strnatcasecmp($left['field'] ?? '', $right['field'] ?? '')
            ?: strcmp($left['path'], $right['path'])
        );

        $matchingGroups = $this->groupRows($rows);
        $enabledGroups = $this->groupRows($enabledRows);
        $sections = [];
        foreach ($matchingGroups as $scope => $groups) {
            foreach ($groups as $setting => $groupRows) {
                $sections[$scope][$setting] = [
                    'count' => \count($groupRows),
                    'enabledCount' => \count($enabledGroups[$scope][$setting] ?? []),
                ];
                if ($includeRows || 'global' === $scope) {
                    $sections[$scope][$setting]['rows'] = $groupRows;
                }
            }
        }

        return [
            'sections' => $sections,
            'dependencies' => $dependencies,
            'groupCategories' => array_flip(self::CATEGORIES),
            'counts' => $counts,
            'matched' => \count($rows),
        ];
    }

    private function groupRows(array $rows): array
    {
        $groups = ['global' => [], 'items' => []];
        foreach ($rows as $row) {
            $scope = ($row['global'] ?? false) ? 'global' : 'items';
            $groups[$scope][$row['setting']][] = $row;
        }

        return $groups;
    }

    private function getRows(string $category): array
    {
        $twigScopes = array_filter(FormTwigScope::cases(), static fn (FormTwigScope $scope): bool => '' === $category || $scope->category() === $category);
        $forms = $twigScopes || \in_array($category, ['', 'headless', 'html-embeds', 'payment-field-twig', 'post-forwarding', 'return-url-destinations', 'return-urls', 'save-and-continue', 'upload-locations'], true) ? $this->formsService->getFormQuery()
            ->select(['forms.id', 'forms.name', 'forms.handle', 'forms.metadata', 'forms.dateArchived', 'forms.allowAdvancedReturnUrlTwig', 'forms.allowAdvancedSaveRedirectTwig', 'forms.advancedPostForwardingIntegrationId', 'forms.legacyTwigScopes', 'forms.'.ReturnUrlPolicy::LEGACY_SOURCE])
            ->indexBy('id')
            ->all() : [];
        foreach ($forms as $id => $form) {
            $forms[$id]['metadata'] = JsonHelper::decode($form['metadata'], true);
        }
        $formIds = array_keys($forms);
        $sites = $this->getPreferredSites($formIds);
        $fields = \in_array($category, ['', 'upload-locations'], true) ? $this->getUploadFields($formIds) : [];
        $translatedTableFields = $this->getTranslatedTableFields($fields);
        $templates = \in_array($category, ['', 'pdf-templates'], true) ? PdfTemplateRecord::find()
            ->select(['id', 'name', 'fileName', 'body', 'advancedTwigFingerprint'])
            ->each() : [];

        $rows = \in_array($category, ['', 'post-forwarding'], true) ? $this->getPostForwardingRows($forms, $sites) : [];
        if ($twigScopes) {
            $htmlTwigEnabled = Freeform::getInstance()->settings->getSettingsModel()->defaults->twigInHtml;
            foreach ($forms as $form) {
                foreach ($twigScopes as $scope) {
                    $enabled = $scope->isEnabled((int) $form[FormTwigScope::COLUMN]);
                    $inactive = FormTwigScope::HtmlBlocks === $scope && !$htmlTwigEnabled && $enabled;
                    $row = $this->formRow($form, $sites, self::CATEGORIES[$scope->category()], '/settings/advanced-twig', $enabled && !$inactive);
                    $row['inactive'] = $inactive;
                    $row['params']['ffFocus'] = $scope->setting();
                    $rows[] = $row;
                }
            }
        }
        if (\in_array($category, ['', 'payment-field-twig'], true)) {
            $query = FormFieldRecord::find()->where(['formId' => $formIds]);
            $types = array_values(array_filter((clone $query)->select('type')->distinct()->column(), [PaymentFieldTwig::class, 'supports']));
            foreach ($query->andWhere(['type' => $types])->asArray()->each() as $field) {
                $metadata = JsonHelper::decode($field['metadata'], true);
                $row = $this->formRow($forms[$field['formId']], $sites, self::CATEGORIES['payment-field-twig'], '', (bool) $field[PaymentFieldTwig::SETTING]);
                $row['field'] = ($metadata['label'] ?? '') ?: ($metadata['handle'] ?? Freeform::t('Payment Field'));
                $row['params'] += ['ffField' => $field['uid'], 'ffFocus' => PaymentFieldTwig::SETTING];
                $rows[] = $row;
            }
        }
        if (\in_array($category, ['', 'headless'], true)) {
            $rows = array_merge($rows, $this->getHeadlessRows($forms, $sites));
        }
        if (\in_array($category, ['', 'save-and-continue'], true) && Freeform::getInstance()->isPro()) {
            $enabled = Freeform::getInstance()->settings->getSettingsModel()->getAdvancedSaveRedirectTwigEnabled();
            $setting = self::CATEGORIES['save-and-continue'];
            $settingsPath = 'freeform/settings/form-behavior';
            $settingsParams = ['setting' => Freeform::t(SaveRedirectTwig::LABEL)];
            $rows[] = [
                'setting' => $setting,
                'name' => Freeform::t('Form Behavior'),
                'global' => true,
                'enabled' => $enabled,
                'path' => $settingsPath,
                'params' => $settingsParams,
            ];
            foreach ($forms as $form) {
                if (!$form[SaveRedirectTwig::SETTING]) {
                    continue;
                }

                $row = $this->formRow($form, $sites, $setting, '/settings/advanced-twig', $enabled);
                $row['params']['ffFocus'] = SaveRedirectTwig::SETTING;
                $rows[] = $enabled ? $row : array_replace($row, ['inactive' => true, 'path' => $settingsPath, 'params' => $settingsParams]);
            }
        }
        if ('' === $category || 'html-block-twig' === $category) {
            $defaults = Freeform::getInstance()->settings->getSettingsModel()->defaults;
            $rows[] = [
                'setting' => self::CATEGORIES['html-block-twig'],
                'name' => Freeform::t('Form Builder'),
                'global' => true,
                'enabled' => $defaults->twigInHtml && $defaults->allowAdvancedHtmlBlockTwig,
                'inactive' => !$defaults->twigInHtml && $defaults->allowAdvancedHtmlBlockTwig,
                'path' => 'freeform/settings/form-builder',
                'params' => ['setting' => Freeform::t($defaults->twigInHtml
                    ? 'Allow advanced Craft Twig'
                    : 'Allow Twig to be enabled in HTML blocks')],
            ];
        }
        if (\in_array($category, ['', 'mcp'], true)) {
            $mcpEnabled = \Craft::$app->get('mcp')->getSettings()->enabled;
            foreach ([
                'Allow destructive MCP actions without confirmation' => [
                    !SecurityPolicy::requiresDestructiveConfirmation(),
                    'Lets authorized clients apply reviewed changes after the user confirms them in the MCP client.',
                ],
                'Allow MCP clients to read submission answers' => [
                    SecurityPolicy::allowsSubmissionValues(),
                    'Lets clients read selected answers when the connected Craft account has permission to read the form’s submissions.',
                ],
            ] as $label => [$allows, $description]) {
                $name = Freeform::t($label);
                $rows[] = [
                    'setting' => self::CATEGORIES['mcp'],
                    'name' => $name,
                    'description' => $description,
                    'global' => true,
                    'enabled' => $mcpEnabled && $allows,
                    'inactive' => !$mcpEnabled && $allows,
                    'path' => $mcpEnabled ? 'freeform/settings/general' : 'settings/mcp',
                    'params' => $mcpEnabled ? ['setting' => $name] : [],
                ];
            }
        }
        if (\in_array($category, ['', 'slack-webhooks'], true)) {
            $slackIntegrations = IntegrationRecord::find()
                ->select(['id', 'name', 'handle', 'enabled', Slack::ADVANCED_TWIG])
                ->where(['class' => Slack::class])
                ->asArray()
            ;
            foreach ($slackIntegrations->each() as $integration) {
                $advanced = (bool) $integration[Slack::ADVANCED_TWIG];
                $rows[] = [
                    'setting' => self::CATEGORIES['slack-webhooks'],
                    'name' => $integration['name'],
                    'handle' => $integration['handle'],
                    'enabled' => (bool) $integration['enabled'] && $advanced,
                    'inactive' => !$integration['enabled'] && $advanced,
                    'path' => 'freeform/integrations/webhooks/Slack/'.$integration['id'],
                    'params' => [],
                ];
            }
        }
        $formSettings = \in_array($category, ['', 'return-url-destinations', 'return-urls', 'html-embeds'], true) ? $forms : [];
        foreach ($formSettings as $form) {
            $metadata = $form['metadata'];
            $returnUrlEnabled = (bool) $form['allowAdvancedReturnUrlTwig'];
            if (\in_array($category, ['', 'return-urls'], true) && ($returnUrlEnabled || BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_RETURN_URL === ($metadata['behavior']['successBehavior'] ?? null))) {
                $rows[] = $this->formRow($form, $sites, self::CATEGORIES['return-urls'], '/settings/success-and-errors', $returnUrlEnabled);
            }

            $source = $metadata['behavior']['returnUrl'] ?? '';
            if (\in_array($category, ['', 'return-url-destinations'], true) && \is_string($source)
                && ReturnUrlPolicy::legacySourceMatches($source, $form[ReturnUrlPolicy::LEGACY_SOURCE])) {
                $row = $this->formRow($form, $sites, self::CATEGORIES['return-url-destinations'], '/settings/success-and-errors', true);
                $row['params']['ffFocus'] = ReturnUrlPolicy::ALLOWED_ORIGINS;
                $rows[] = $row;
            }

            if (\in_array($category, ['', 'html-embeds'], true)) {
                $rows[] = $this->formRow($form, $sites, self::CATEGORIES['html-embeds'], '/settings/embed', (bool) ($metadata['general']['allowHtmlEmbeds'] ?? false));
            }
        }

        foreach ($fields as $field) {
            $metadata = JsonHelper::decode($field['metadata'], true);
            $enabled = (bool) $field[UploadLocationTwig::SETTING];
            $table = is_a($field['type'], TableField::class, true);
            if (
                $table
                && !$enabled
                && !$this->hasTableUploads($metadata['tableLayout'] ?? null)
                && !isset($translatedTableFields[$field['formId']][$field['uid']])
            ) {
                continue;
            }

            $row = $this->formRow($forms[$field['formId']], $sites, self::CATEGORIES['upload-locations'], '', $enabled);
            $row['field'] = ($metadata['label'] ?? '') ?: ($metadata['handle'] ?? 'Upload field');
            $row['params'] += [
                'ffField' => $field['uid'],
                'ffFocus' => $table ? 'tableLayout' : 'defaultUploadLocation',
            ];
            $rows[] = $row;
        }

        foreach ($templates as $template) {
            $rows[] = [
                'setting' => self::CATEGORIES['pdf-templates'],
                'name' => $template->name,
                'enabled' => $template->isAdvancedTwigApproved(),
                'path' => 'freeform/notifications/pdf-templates/'.$template->id,
                'params' => [],
            ];
        }

        return array_merge($rows, $this->getNotificationTemplateRows($category));
    }

    private function getHeadlessRows(array $forms, array $sites): array
    {
        $headless = \Craft::$container->get(HeadlessAccessService::class);
        $enabled = $headless->isEnabled();
        $configured = $headless->getConfiguredFormAccess();
        $setting = self::CATEGORIES['headless'];
        $globalPath = 'freeform/settings/general';
        $globalParams = ['setting' => Freeform::t('Enable Headless API')];
        $rows = [[
            'setting' => $setting,
            'name' => $globalParams['setting'],
            'global' => true,
            'enabled' => $enabled,
            'path' => $globalPath,
            'params' => $globalParams,
        ]];

        foreach ($forms as $form) {
            $handle = $form['handle'];
            $metadata = $form['metadata'];
            $access = $configured[$handle] ?? null;
            $public = $access
                ? ($access['exposeManifest'] || $access['allowSubmit'])
                : (bool) ($metadata['general']['allowHeadlessAccess'] ?? false);
            if (!$public && null === $access) {
                continue;
            }

            $row = $this->formRow($form, $sites, $setting, '/settings/general', $enabled && $public);
            $row['field'] = Freeform::t('Public Headless Access');
            if (!$enabled) {
                $row['inactive'] = $public;
                $row['path'] = $globalPath;
                $row['params'] = $globalParams;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function getNotificationTemplateRows(string $category): array
    {
        $rows = [];
        foreach ([
            'database-notifications' => [NotificationTemplateRecord::class, 'database', ['formId' => null]],
            'wrappers' => [NotificationWrapperRecord::class, 'wrappers', []],
        ] as $type => [$recordClass, $section, $conditions]) {
            if ('' !== $category && $type !== $category) {
                continue;
            }

            $query = $recordClass::find()->select(['id', 'name', 'handle', AdvancedTwig::ATTRIBUTE])->where($conditions)->asArray();
            foreach ($query->each() as $template) {
                $rows[] = [
                    'setting' => self::CATEGORIES[$type],
                    'name' => $template['name'],
                    'handle' => $template['handle'],
                    'enabled' => (bool) $template[AdvancedTwig::ATTRIBUTE],
                    'path' => 'freeform/notifications/'.$section.'/'.$template['id'],
                    'params' => [],
                ];
            }
        }

        if (\in_array($category, ['', 'scheduled-exports'], true) && Freeform::getInstance()->isPro()) {
            $query = ExportNotificationRecord::find()->select(['id', 'name', 'enabled', AdvancedTwig::ATTRIBUTE])->asArray();
            foreach ($query->each() as $schedule) {
                $advanced = (bool) $schedule[AdvancedTwig::ATTRIBUTE];
                $rows[] = [
                    'setting' => self::CATEGORIES['scheduled-exports'],
                    'name' => $schedule['name'],
                    'enabled' => $advanced && (bool) $schedule['enabled'],
                    'inactive' => $advanced && !(bool) $schedule['enabled'],
                    'path' => 'freeform/export/notifications/'.$schedule['id'],
                    'params' => ['ffFocus' => 'export-notification-advanced-twig'],
                ];
            }
        }

        if ('' === $category || 'file-notifications' === $category) {
            $settings = Freeform::getInstance()->settings->getSettingsModel();
            $fileManagement = Freeform::t('Control Panel Management for File-based Email Templates');
            $hasFileSettings = Settings::EMAIL_TEMPLATE_METHOD_FORM !== $settings->emailTemplateMethod
                && \in_array($settings->emailTemplateStorageType, [Settings::EMAIL_TEMPLATE_STORAGE_TYPE_FILES, Settings::EMAIL_TEMPLATE_STORAGE_TYPE_BOTH], true);
            $canEdit = $hasFileSettings && $settings->allowFileTemplateEdit;
            if ($hasFileSettings) {
                $rows[] = [
                    'setting' => self::CATEGORIES['file-notifications'],
                    'name' => $fileManagement,
                    'global' => true,
                    'enabled' => $settings->allowFileTemplateEdit,
                    'path' => 'freeform/settings/template-manager',
                    'params' => ['setting' => $fileManagement],
                ];
            }

            foreach (array_unique($settings->listTemplatesInEmailTemplateDirectory()) as $filename) {
                $rows[] = [
                    'setting' => self::CATEGORIES['file-notifications'],
                    'name' => $filename,
                    'enabled' => true,
                    'alwaysEnabled' => true,
                    'path' => $canEdit ? 'freeform/notifications/files/'.rawurlencode($filename) : 'freeform/settings/template-manager',
                    'params' => $canEdit ? [] : ['setting' => $fileManagement],
                ];
            }
        }

        return $rows;
    }

    private function formRow(array $form, array $sites, string $setting, string $suffix, bool $enabled): array
    {
        $color = $form['metadata']['general']['color'] ?? '';

        return [
            'setting' => $setting,
            'name' => $form['name'],
            'handle' => $form['handle'],
            'formColor' => \is_string($color) ? $color : '',
            'enabled' => $enabled,
            'archived' => null !== $form['dateArchived'],
            'path' => 'freeform/forms/'.$form['id'].$suffix,
            'params' => isset($sites[$form['id']]) ? ['site' => $sites[$form['id']]] : [],
        ];
    }

    private function getUploadFields(array $formIds): array
    {
        if (!$formIds) {
            return [];
        }

        $query = FormFieldRecord::find()->where(['formId' => $formIds]);
        $types = array_values(array_filter((clone $query)->select('type')->distinct()->column(), UploadLocationTwig::supports(...)));

        return $query
            ->select(['formId', 'uid', 'type', 'metadata', UploadLocationTwig::SETTING])
            ->andWhere(['type' => $types])
            ->asArray()
            ->all()
        ;
    }

    private function getPostForwardingRows(array $forms, array $sites): array
    {
        if (!$forms || !Freeform::getInstance()->edition()->isAtLeast(Freeform::EDITION_PRO)) {
            return [];
        }

        $integrations = IntegrationRecord::find()
            ->where(['class' => PostForwarding::class, 'enabled' => true])
            ->asArray()
            ->all()
        ;

        $rows = [];
        foreach ($integrations as $integration) {
            $defaults = JsonHelper::decode($integration['metadata'], true) ?? [];
            $overrides = FormIntegrationRecord::find()
                ->select(['formId', 'metadata'])
                ->where(['formId' => array_keys($forms), 'integrationId' => $integration['id']])
                ->indexBy('formId')
                ->asArray()
                ->all()
            ;

            foreach ($forms as $form) {
                $override = $overrides[$form['id']] ?? null;
                $settings = JsonHelper::decode($override['metadata'] ?? null, true) ?? [];
                $enabled = (int) $form['advancedPostForwardingIntegrationId'] === (int) $integration['id'];
                $url = $settings['url'] ?? $defaults['url'] ?? '';
                if (!$enabled && (!\is_string($url) || '' === trim($url) || (!$override && !($defaults['enabledByDefault'] ?? false)))) {
                    continue;
                }

                $suffix = '/integrations/'.$integration['id'].'/'.$integration['handle'];
                $rows[] = $this->formRow($form, $sites, self::CATEGORIES['post-forwarding'], $suffix, $enabled);
            }
        }

        return $rows;
    }

    private function getTranslatedTableFields(array $fields): array
    {
        $tableForms = [];
        foreach ($fields as $field) {
            if (is_a($field['type'], TableField::class, true)) {
                $tableForms[$field['formId']] = true;
            }
        }
        if (!$tableForms) {
            return [];
        }

        $result = [];
        $query = FormTranslationRecord::find()
            ->select(['formId', 'translations'])
            ->where(['formId' => array_keys($tableForms)])
            ->asArray()
        ;
        foreach ($query->each() as $record) {
            $data = JsonHelper::decode($record['translations'], true);
            foreach ($data['fields'] ?? [] as $uid => $properties) {
                if ($this->hasTableUploads($properties['tableLayout'] ?? null)) {
                    $result[$record['formId']][$uid] = true;
                }
            }
        }

        return $result;
    }

    private function hasTableUploads(mixed $layout): bool
    {
        return \is_array($layout) && (bool) UploadLocationTwig::getTableUploadLocations($layout);
    }

    private function getPreferredSites(array $formIds): array
    {
        if (!$formIds || !SitesHelper::isEnabled()) {
            return [];
        }

        $currentSite = SitesHelper::getCurrentCpPageSiteId();
        $handles = array_column(SitesHelper::getEditableSites(), 'handle', 'id');
        $result = [];
        $query = FormSiteRecord::find()
            ->select(['formId', 'siteId'])
            ->where(['formId' => $formIds, 'siteId' => array_keys($handles)])
            ->orderBy(['siteId' => \SORT_ASC])
            ->asArray()
        ;
        foreach ($query->each() as $site) {
            if (!isset($result[$site['formId']]) || $currentSite === (int) $site['siteId']) {
                $result[$site['formId']] = $handles[$site['siteId']];
            }
        }

        return $result;
    }
}
