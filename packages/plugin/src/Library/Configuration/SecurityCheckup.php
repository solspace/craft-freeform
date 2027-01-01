<?php

namespace Solspace\Freeform\Library\Configuration;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Bundles\Mcp\SecurityPolicy;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Form\Settings\Implementations\BehaviorSettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldTwig;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentTwigFieldInterface;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingUrlPolicy;
use Solspace\Freeform\Integrations\Webhooks\Slack\Slack;
use Solspace\Freeform\Library\Cp\NotificationEditPageContext;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\FileUploads\UploadLocationTwig;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Library\Templates\NotificationTemplateTwig;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\Form\FormPageRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\IntegrationRecord;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Records\PdfTemplateRecord;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;

final class SecurityCheckup
{
    public const CATEGORIES = [
        'global' => ['Global settings', 'gear'],
        'headless' => ['Public Headless Access', 'code', 'Per-form access to the public manifest and submission API.'],
        'embeds' => ['HTML Embeds', 'code', 'Forms that can be embedded on another site.'],
        'html-block-twig' => ['HTML Block Twig', 'code', 'Per-form access to the legacy Twig renderer for HTML blocks.'],
        'manual-recipient-twig' => ['Manual Recipient Twig', 'envelope', 'Per-form access to the legacy Twig renderer for configured recipient expressions.'],
        'field-attribute-twig' => ['Field Attribute Twig', 'code', 'Per-form access to the legacy Twig renderer for attributes and placeholders.'],
        'integration-mapping-twig' => ['Integration Mapping Twig', 'bolt', 'Per-form access to the legacy Twig renderer for custom integration mappings.'],
        'upload-location-twig' => ['Upload Location Twig', 'folder', 'Per-field access to Craft Twig in saved upload paths.'],
        'payment-field-twig' => ['Payment Field Twig', 'credit-card', 'Per-field access to legacy Twig in payment descriptions and redirects.'],
        'return-urls' => ['Return URLs', 'arrow-up-right-from-square', 'Twig settings for the destinations visitors reach after submitting.'],
        'legacy-destinations' => ['Legacy Return URL Destinations', 'arrow-up-right-from-square', 'Saved redirect sources retained for administrative review.'],
        'save-and-continue' => ['Save & Continue redirects', 'floppy-disk', 'Advanced Twig in redirects after saving a draft.'],
        'shared-templates' => ['Shared Templates', 'envelope', 'Advanced Twig in database notification subjects, messages, and sender fields.'],
        'file-templates' => ['File-based Shared Templates', 'file-code', 'File templates use Craft Twig when rendered. Editing access is managed separately.'],
        'wrappers' => ['Notification wrappers', 'layer-group', 'Advanced Twig in shared email layouts.'],
        'pdf-templates' => ['PDF templates', 'file-pdf', 'Advanced Twig in PDF bodies and filenames.'],
        'post-forwarding' => ['Post Forwarding', 'arrow-up-right-from-square', 'Per-form approval for private or Twig-selected forwarding destinations.'],
        'slack-webhooks' => ['Slack Webhooks', 'comment', 'Advanced Twig in Slack messages.'],
        'scheduled-exports' => ['Scheduled exports', 'clock', 'Advanced Twig in the export filename, subject, and message.'],
    ];

    public function __construct(private HeadlessAccessService $headless) {}

    public function rows(): Collection
    {
        $plugin = Freeform::getInstance();
        $settings = $plugin->settings->getSettingsModel();

        return collect([
            ...$this->globalRows($settings, $plugin->isPro()),
            ...$this->formRows($plugin, $settings),
            ...$this->fieldRows($plugin),
            ...$this->templateRows($settings, $plugin->isPro()),
            ...($plugin->isPro() ? $this->slackRows() : []),
            ...($plugin->isPro() ? $this->postForwardingRows($plugin) : []),
        ]);
    }

    private function globalRows(Settings $settings, bool $pro): iterable
    {
        yield ['Allow editors to edit advanced Twig', $settings->allowDelegatedAdvancedTwigEditing, 'freeform/settings/general', true, 'global', 'users', 'Lets permitted editors edit advanced Twig in approved templates and form settings.', 'settingId' => 'allowDelegatedAdvancedTwigEditing-field'];

        yield ['HTML Block Twig Access', 'craft' === $settings->defaults->twigAccess, 'freeform/settings/form-builder', true, 'global', 'code', 'Controls which variables and functions are available to HTML blocks that use Twig.', match ($settings->defaults->twigAccess) {
            'craft' => 'Advanced Twig',
            'form' => 'Restricted Twig',
            default => 'No Twig',
        }, 'settingId' => 'html-block-twig-access-field'];
        if ($pro) {
            yield ['Allow advanced Craft Twig in Save & Continue redirects', $settings->getAdvancedSaveRedirectTwigEnabled(), 'freeform/settings/form-behavior', true, 'global', 'floppy-disk', 'Makes advanced Twig available for individual forms that use Save & Continue redirects.', 'settingId' => 'allowAdvancedSaveRedirectTwig-field'];
        }
        if (\in_array(Settings::EMAIL_TEMPLATE_STORAGE_TYPE_FILES, NotificationEditPageContext::sharedStorageTypes($settings), true)) {
            yield ['Control Panel Management for File-based Email Templates', $settings->allowFileTemplateEdit, 'freeform/settings/template-manager', true, 'global', 'file-code', 'Lets permitted users edit file-based Shared Templates from the control panel.', 'settingId' => 'allowFileTemplateEdit-field'];
        }

        yield ['Enable Headless API', $this->headless->isEnabled(), 'freeform/settings/general', true, 'global', 'code', 'Lets forms with the appropriate access settings accept submissions through the public API.', 'settingId' => 'headlessEnabled-field'];

        $volumes = $settings->allowedUploadVolumes;
        $volumesAllowed = '*' === $volumes || (\is_array($volumes) && $volumes !== []);

        yield [
            'Allowed Upload Volumes', $volumesAllowed, 'freeform/settings/form-builder', '*' === $volumes ? true : null, 'global', 'folder',
            'Controls which volumes editors can choose for uploads. Craft volume permissions still apply.',
            match (true) {
                '*' === $volumes => 'All volumes',
                $volumesAllowed => 'Selected volumes',
                default => 'No volumes allowed',
            },
            'settingId' => 'allowedUploadVolumes-field',
        ];

        yield ['Confirm destructive MCP actions', SecurityPolicy::requiresDestructiveConfirmation(), 'freeform/settings/general', false, 'global', 'shield', 'Requires approval in Craft before tools can make destructive changes.', 'settingId' => 'requireMcpDestructiveConfirmation-field'];

        yield ['Allow MCP access to submission answers', SecurityPolicy::allowsSubmissionValues(), 'freeform/settings/general', true, 'global', 'file-lines', 'Lets authorized tools read answers from form submissions.', 'settingId' => 'allowMcpSubmissionValues-field'];
    }

    private function formRows(Freeform $plugin, Settings $settings): iterable
    {
        $public = $this->headless->getConfiguredFormAccess();
        $headlessEnabled = $this->headless->isEnabled();
        $pro = $plugin->isPro();
        $saveTwigEnabled = $pro && $settings->getAdvancedSaveRedirectTwigEnabled();
        $saveForms = [];
        if ($pro) {
            foreach (FormPageRecord::find()->each() as $page) {
                if (!empty(JsonHelper::decode($page->metadata)->buttons->save)) {
                    $saveForms[$page->formId] = true;
                }
            }
        }

        foreach ($plugin->forms->getFormQuery()->cursor() as $form) {
            $path = 'freeform/forms/'.$form->id.'/settings';
            $metadata = JsonHelper::decode($form->metadata);
            $general = $metadata->general ?? null;
            $color = \is_string($general->color ?? null) ? $general->color : '';
            $behavior = $metadata->behavior ?? null;
            $archived = (bool) $form->dateArchived;
            $access = $public[$form->handle] ?? null;
            $requested = $access ? ($access['exposeManifest'] || $access['allowSubmit']) : (bool) ($general->allowHeadlessAccess ?? false);
            $effective = $requested && $headlessEnabled && !$archived;

            yield [$form->name, $effective, $requested && !$headlessEnabled ? 'freeform/settings/general' : $path.'/general', true, 'headless', null, null, $requested && !$effective ? 'Inactive' : null, $archived, $form->handle, 'formColor' => $color];

            yield [$form->name, (bool) ($general->allowHtmlEmbeds ?? false) && !$archived, $path.'/embed', true, 'embeds', null, null, null, $archived, $form->handle, 'formColor' => $color];

            $scopes = FormTwigScope::fromMetadata($form->metadata);
            $scopeCategories = [
                FormTwigScope::HtmlBlocks->value => 'html-block-twig',
                FormTwigScope::ManualRecipients->value => 'manual-recipient-twig',
                FormTwigScope::FieldAttributes->value => 'field-attribute-twig',
                FormTwigScope::IntegrationMappings->value => 'integration-mapping-twig',
            ];
            foreach (FormTwigScope::cases() as $scope) {
                $enabled = $scope->enabled($scopes);

                $active = !$archived && (FormTwigScope::HtmlBlocks !== $scope || 'disabled' !== $settings->defaults->twigAccess);

                yield [$form->name, $enabled && $active, $path.'/advanced-twig?ffFocus='.$scope->setting(), true, $scopeCategories[$scope->value], null, null, $enabled && !$active ? 'Inactive' : null, $archived, $form->handle, 'formColor' => $color];
            }

            if ($form->allowAdvancedReturnUrlTwig || $form->returnUrlAllowedOrigins || $form->legacyReturnUrlSource
                || BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_RETURN_URL === ($behavior->successBehavior ?? null)) {
                yield [$form->name, (bool) $form->allowAdvancedReturnUrlTwig, $path.'/success-and-errors', true, 'return-urls', null, null, null, $archived, $form->handle, 'formColor' => $color];
            }
            if ($form->legacyReturnUrlSource) {
                yield [$form->name, true, $path.'/success-and-errors', true, 'legacy-destinations', null, null, 'Review destination', $archived, $form->handle, 'formColor' => $color];
            }
            if ($pro && ($form->allowAdvancedSaveRedirectTwig || isset($saveForms[$form->id]))) {
                $approved = (bool) $form->allowAdvancedSaveRedirectTwig;

                yield [$form->name, $approved && $saveTwigEnabled, $approved && !$saveTwigEnabled ? 'freeform/settings/form-behavior' : $path.'/advanced-twig?ffFocus=allowAdvancedSaveRedirectTwig', true, 'save-and-continue', null, null, $approved && !$saveTwigEnabled ? 'Inactive' : null, $archived, $form->handle, 'formColor' => $color];
            }
        }
    }

    private function fieldRows(Freeform $plugin): iterable
    {
        $forms = $plugin->forms->getFormQuery()->get()->keyBy('id');
        foreach (DB::table(SoftSchema::softName(FormFieldRecord::TABLE))->lazyById() as $field) {
            $form = $forms->get($field->formId);
            if (!$form) {
                continue;
            }
            [$setting, $category] = match (true) {
                is_a($field->type, PaymentTwigFieldInterface::class, true) => [PaymentFieldTwig::SETTING, 'payment-field-twig'],
                is_a($field->type, FileUploadField::class, true), is_a($field->type, TableField::class, true) => [UploadLocationTwig::SETTING, 'upload-location-twig'],
                default => [null, null],
            };
            if (!$setting) {
                continue;
            }
            $metadata = (array) JsonHelper::decode($field->metadata, true);
            if (is_a($field->type, TableField::class, true) && !array_any(
                (array) ($metadata['tableLayout'] ?? []),
                static fn ($column): bool => TableField::COLUMN_TYPE_FILE === (((array) $column)['type'] ?? null),
            )) {
                continue;
            }
            $archived = (bool) $form->dateArchived;
            $enabled = !empty($metadata[$setting]);
            $path = 'freeform/forms/'.$form->id.'?'.http_build_query(['ffField' => $field->uid, 'ffFocus' => $setting]);
            $color = JsonHelper::decode($form->metadata)->general->color ?? '';
            $fieldName = $metadata['label'] ?? $metadata['handle'] ?? 'Field';

            yield [$form->name.' · '.$fieldName, $enabled && !$archived, $path, true, $category, null, null, $enabled && $archived ? 'Inactive' : null, $archived, $form->handle, 'formName' => $form->name, 'fieldName' => $fieldName, 'formColor' => \is_string($color) ? $color : ''];
        }
    }

    private function postForwardingRows(Freeform $plugin): iterable
    {
        foreach (IntegrationRecord::find()->where(['class' => PostForwarding::class])->each() as $integration) {
            $id = (int) $integration->id;
            $defaults = (array) JsonHelper::decode($integration->metadata, true);
            $overrides = DB::table(SoftSchema::softName(FormIntegrationRecord::TABLE))->where('integrationId', $id)->get()->keyBy('formId');
            foreach ($plugin->forms->getFormQuery()->cursor() as $form) {
                $assignment = $overrides->get($form->id);
                $formId = (int) $form->id;
                $scope = $form->{FormRecord::ADVANCED_POST_FORWARDING};
                $scoped = $id === (int) $scope;
                $url = PostForwardingUrlPolicy::effectiveUrl($defaults, $assignment?->metadata);
                $enabled = (bool) $integration->enabled && (bool) ($assignment->enabled ?? $defaults['enabledByDefault'] ?? false);
                if (!$scoped && (!$enabled || !\is_string($url) || '' === trim($url))) {
                    continue;
                }
                $approved = PostForwardingUrlPolicy::isApproved($formId, $id, null !== $scope ? (int) $scope : null, $form->{FormRecord::POST_FORWARDING_APPROVAL_HASH}, $url);
                $archived = (bool) $form->dateArchived;
                $status = match (true) {
                    $scoped && !$approved => 'Review destination',
                    $approved && (!$enabled || $archived) => 'Inactive',
                    default => null,
                };
                $path = $integration->enabled ? 'freeform/forms/'.$formId.'/integrations/'.$id : 'freeform/integrations/single/PostForwarding/'.$id;
                $color = JsonHelper::decode($form->metadata)->general->color ?? '';

                yield [$form->name, $approved && $enabled && !$archived, $path, true, 'post-forwarding', null, null, $status, $archived, $form->handle, 'formColor' => \is_string($color) ? $color : ''];
            }
        }
    }

    private function slackRows(): iterable
    {
        $type = app(IntegrationTypeProvider::class)->getTypeDefinition(Slack::class);
        foreach (IntegrationRecord::find()->where(['class' => Slack::class])->each() as $integration) {
            $path = 'freeform/integrations/'.$type->type.'/'.$type->shortName.'/'.$integration->id;
            $approved = (bool) $integration->allowAdvancedSlackTwig;
            $enabled = (bool) $integration->enabled;

            yield [$integration->name, $approved && $enabled, $path, true, 'slack-webhooks', null, null, $approved && !$enabled ? 'Inactive' : null, false, $integration->handle];
        }
    }

    private function templateRows(Settings $settings, bool $pro): iterable
    {
        $editable = NotificationEditPageContext::editableStorageTypes($settings);
        $databaseEditable = \in_array(Settings::EMAIL_TEMPLATE_STORAGE_TYPE_DATABASE, $editable, true);
        foreach (NotificationTemplateRecord::find()->where(['formId' => null])->each() as $template) {
            $path = $databaseEditable ? 'freeform/notifications/shared/database/'.$template->id : 'freeform/notifications/shared';

            yield [$template->name, (bool) $template->getAttribute(NotificationTemplateTwig::ATTRIBUTE), $path, true, 'shared-templates', null, null, null, false, $template->handle];
        }

        $files = $settings->getAbsoluteEmailTemplateDirectory() ? array_count_values($settings->listTemplatesInEmailTemplateDirectory()) : [];
        foreach ($files as $name => $count) {
            yield [$name, true, NotificationEditPageContext::sharedFilePath($name, $editable, 1 === $count), true, 'file-templates', null, null, 'Always uses Craft Twig'];
        }
        foreach (NotificationWrapperRecord::find()->each() as $wrapper) {
            yield [$wrapper->name, (bool) $wrapper->getAttribute(NotificationTemplateTwig::ATTRIBUTE), 'freeform/notifications/wrappers/'.$wrapper->id, true, 'wrappers', null, null, null, false, $wrapper->handle];
        }
        if ($pro) {
            foreach (PdfTemplateRecord::find()->each() as $pdf) {
                yield [$pdf->name, $pdf->isAdvancedTwigApproved(), 'freeform/notifications/pdf-templates/'.$pdf->id, true, 'pdf-templates'];
            }
            foreach (ExportNotificationRecord::find()->each() as $export) {
                yield [$export->name, (bool) $export->getAttribute(NotificationTemplateTwig::ATTRIBUTE), 'freeform/export/notifications/'.$export->id, true, 'scheduled-exports'];
            }
        }
    }
}
