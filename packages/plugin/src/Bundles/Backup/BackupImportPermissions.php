<?php

namespace Solspace\Freeform\Bundles\Backup;

use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Backup\DTO\Form;
use Solspace\Freeform\Bundles\Backup\DTO\FreeformDataset;
use Solspace\Freeform\Bundles\Backup\DTO\ImportStrategy;
use Solspace\Freeform\Bundles\Backup\DTO\Layout;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Library\Templates\NotificationTemplateTwig;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\Form\FormLayoutRecord;
use Solspace\Freeform\Records\Form\FormNotificationRecord;
use Solspace\Freeform\Records\Form\FormPageRecord;
use Solspace\Freeform\Records\Form\FormRowRecord;
use Solspace\Freeform\Records\Form\FormTranslationRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\IntegrationRecord;
use Solspace\Freeform\Records\Rules\ButtonRuleRecord;
use Solspace\Freeform\Records\Rules\FieldRuleRecord;
use Solspace\Freeform\Records\Rules\IntegrationRuleRecord;
use Solspace\Freeform\Records\Rules\NotificationRuleRecord;
use Solspace\Freeform\Records\Rules\PageRuleRecord;
use Solspace\Freeform\Records\Rules\RuleRecord;
use Solspace\Freeform\Records\Rules\SubmitFormRuleRecord;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class BackupImportPermissions
{
    public static function requireImportAccess(FreeformDataset $dataset): void
    {
        $formsToImport = [];
        foreach ($dataset->getForms() ?? [] as $form) {
            $existing = FormRecord::findOne(['uid' => $form->uid]);
            if ($existing) {
                PermissionHelper::requireFormManagePermission((int) $existing->id);
                if (ImportStrategy::TYPE_SKIP !== $dataset->getStrategy()?->forms
                    && ($existing->allowAdvancedReturnUrlTwig || $existing->allowAdvancedSaveRedirectTwig || $existing->returnUrlAllowedOrigins)
                    && !NotificationTemplateTwig::canEditAdvancedSource()) {
                    throw new AccessDeniedHttpException('Replacing a form with approved redirect settings requires advanced Twig editing access.');
                }
            } else {
                PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_CREATE);
            }

            if (!PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE)) {
                self::requireFormComponentsInScope($form, $existing ? (int) $existing->id : null);
            }

            if (!PermissionHelper::checkPermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE)) {
                self::requireIntegrationPropertiesInScope($form);
            }

            $formsToImport[$form->uid] = $existing;
        }

        $submissionPermissions = array_map('intval', Freeform::getInstance()->forms->getAllowedWriteFormIds());
        foreach ($dataset->getFormSubmissions() ?? [] as $submissions) {
            $uid = $submissions->formUid;
            $existing = $formsToImport[$uid] ?? FormRecord::findOne(['uid' => $uid]);
            if ($existing && !\in_array((int) $existing->id, $submissionPermissions, true)) {
                throw new AccessDeniedHttpException('You do not have permission to import submissions into this form.');
            }
            if (!$existing) {
                PermissionHelper::requirePermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE);
            }
        }

        $templates = $dataset->getTemplates();
        if (
            $dataset->getSettings()
            || $dataset->getLimitedUsers()?->count()
            || $templates?->getFormatting()?->count()
            || $templates?->getSuccess()?->count()
        ) {
            if (!PermissionHelper::isAdmin()) {
                throw new AccessDeniedHttpException('Administrator access is required to import site-wide settings or template files.');
            }
        }

        if ($dataset->getIntegrations()?->count()) {
            PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE);
        }
        if ($dataset->getFavorites()?->count() || $dataset->getFormGroups()?->count()) {
            PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_MANAGE);
        }
        if ($templates?->getNotification()?->count() || $templates?->getWrapper()?->count()) {
            PermissionHelper::requirePermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);
        }
        if ($templates?->getPdf()?->count()) {
            PermissionHelper::requirePermission(Freeform::PERMISSION_PDF_TEMPLATES_MANAGE);
        }

        foreach ($templates?->getNotification() ?? [] as $template) {
            if ($template->isFile && !PermissionHelper::isAdmin()
                && (!Freeform::getInstance()->getSettings()->allowFileTemplateEdit || !Freeform::getInstance()->getSettings()->allowDelegatedAdvancedTwigEditing)) {
                throw new AccessDeniedHttpException('You do not have permission to import file-based notification templates.');
            }
        }
    }

    private static function requireIntegrationPropertiesInScope(Form $form): void
    {
        foreach ($form->integrations as $integration) {
            $target = IntegrationRecord::findOne(['uid' => $integration->integrationUid]);
            if (!$target || !is_a($target->class, IntegrationInterface::class, true)) {
                continue;
            }

            $provider = app(PropertyProvider::class);
            foreach ($provider->getEditableProperties($target->class) as $property) {
                if ($property->hasFlag(IntegrationInterface::FLAG_ENCRYPTED) && property_exists($integration->metadata, $property->handle)) {
                    throw new AccessDeniedHttpException('You do not have permission to import integration credentials.');
                }
            }
        }
    }

    private static function requireFormComponentsInScope(Form $form, ?int $formId): void
    {
        foreach ([
            FormTranslationRecord::class => $form->translations,
            FormNotificationRecord::class => $form->notifications,
            FormIntegrationRecord::class => $form->integrations,
            FormPageRecord::class => $form->pages,
        ] as $recordClass => $components) {
            foreach ($components ?? [] as $component) {
                self::requireComponentInScope($recordClass, $component->uid, $formId);
            }
        }

        $fields = [];
        foreach ($form->pages as $page) {
            self::requireLayoutInScope($page->layout, $formId, $fields);
        }

        foreach ($form->rules as $rule) {
            foreach ($rule->conditions as $condition) {
                if (!isset($fields[$condition->fieldUid])) {
                    throw new AccessDeniedHttpException('The backup contains a rule condition outside its form layout.');
                }
            }

            $record = RuleRecord::findOne(['uid' => $rule->uid]);
            if (!$record) {
                continue;
            }

            $id = (int) $record->id;
            $owners = array_filter([
                FieldRuleRecord::findOne($id)?->field?->formId,
                PageRuleRecord::findOne($id)?->page?->formId,
                ButtonRuleRecord::findOne($id)?->page?->formId,
                NotificationRuleRecord::findOne($id)?->notification?->formId,
                IntegrationRuleRecord::findOne($id)?->integration?->formId,
                SubmitFormRuleRecord::findOne($id)?->formId,
            ]);
            if (!$owners || [(int) $formId] !== array_values(array_unique(array_map('intval', $owners)))) {
                throw new AccessDeniedHttpException('The backup contains a rule owned by another form.');
            }
        }
    }

    private static function requireLayoutInScope(Layout $layout, ?int $formId, array &$fields): void
    {
        self::requireComponentInScope(FormLayoutRecord::class, $layout->uid, $formId);
        foreach ($layout->rows as $row) {
            self::requireComponentInScope(FormRowRecord::class, $row->uid, $formId);
            foreach ($row->fields as $field) {
                self::requireComponentInScope(FormFieldRecord::class, $field->uid, $formId);
                $fields[$field->uid] = true;
                if ($field->layout ?? null) {
                    self::requireLayoutInScope($field->layout, $formId, $fields);
                }
            }
        }
    }

    private static function requireComponentInScope(string $recordClass, string $uid, ?int $formId): void
    {
        $record = $recordClass::findOne(['uid' => $uid]);
        if ($record && (int) $record->formId !== $formId) {
            throw new AccessDeniedHttpException('The backup contains a component owned by another form.');
        }
    }
}
