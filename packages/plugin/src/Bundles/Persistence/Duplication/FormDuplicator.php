<?php

namespace Solspace\Freeform\Bundles\Persistence\Duplication;

use CraftCms\Cms\Database\Table;
use CraftCms\Cms\Support\Facades\UserPermissions;
use CraftCms\Cms\Support\Query;
use CraftCms\Cms\User\Models\UserPermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapItem;
use Solspace\Freeform\Attributes\Property\Input\Field;
use Solspace\Freeform\Attributes\Property\Input\Special\Properties\FieldMapping;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Fields\Interfaces\NestedLayoutInterface;
use Solspace\Freeform\Form\Managers\ContentManager;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Integrations\DeliveryIntegrations;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Notifications\Types\Conditional\Conditional;
use Solspace\Freeform\Notifications\Types\Dynamic\Dynamic;
use Solspace\Freeform\Notifications\Types\EmailField\EmailField;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\Form\FormLayoutRecord;
use Solspace\Freeform\Records\Form\FormNotificationRecord;
use Solspace\Freeform\Records\Form\FormPageRecord;
use Solspace\Freeform\Records\Form\FormRowRecord;
use Solspace\Freeform\Records\Form\FormSiteRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\FormTranslationRecord;
use Solspace\Freeform\Records\IntegrationRecord;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Records\Rules\ButtonRuleRecord;
use Solspace\Freeform\Records\Rules\FieldRuleRecord;
use Solspace\Freeform\Records\Rules\NotificationRuleRecord;
use Solspace\Freeform\Records\Rules\PageRuleRecord;
use Solspace\Freeform\Records\Rules\RuleConditionRecord;
use Solspace\Freeform\Records\Rules\RuleRecord;
use Solspace\Freeform\Records\Rules\SubmitFormRuleRecord;
use Solspace\Freeform\Services\Form\TranslationsService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

use function CraftCms\Cms\craftAuth;

class FormDuplicator
{
    /** @var FormLayoutRecord[] */
    private array $layouts;

    /** @var FormLayoutRecord[] */
    private array $layoutsUids = [];

    /** @var FormPageRecord[] */
    private array $pages;

    /** @var FormRowRecord[] */
    private array $rows;

    /** @var FormFieldRecord[] */
    private array $fields;

    /** @var FormNotificationRecord[] */
    private array $notifications;

    /** @var FormIntegrationRecord[] */
    private array $integrations;

    private array $fieldUidMap = [];
    private array $pageUidMap = [];

    public function __construct(
        private FormsService $formsService,
        private PropertyProvider $propertyProvider,
    ) {}

    public function clone(int $id): bool
    {
        return null !== $this->duplicate($id);
    }

    public function copyForTesting(int $id, string $name, string $handle): ?int
    {
        return $this->duplicate($id, ['name' => $name, 'handle' => $handle]);
    }

    private function duplicate(int $id, ?array $testCopy = null): ?int
    {
        $form = $this->cloneForm($id, $testCopy);
        if (!$form) {
            return null;
        }

        try {
            $this->warmUpLayout($id);
            $this->cloneLayouts($form);
            $this->clonePages($form);
            $this->cloneRows($form);
            $this->cloneFields($form);
            $this->cloneTranslations($id, $form);
            $this->cloneSites($id, $form);
            $this->cloneNotifications($id, $form, null !== $testCopy);
            $this->cloneRules($id, $form);
            $this->cloneIntegrations($id, $form, null !== $testCopy);
            if (null === $testCopy) {
                $this->updatePermissions($id, $form);
            }
            $copy = $this->formsService->getFormById($form->id);
            (new ContentManager($copy, $this->fields))->performDatabaseColumnAlterations();

            if (null !== $testCopy && !PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE)) {
                $userId = craftAuth()->id();
                if (!$userId) {
                    throw new AccessDeniedHttpException();
                }
                $permission = PermissionHelper::prepareNestedPermission(Freeform::PERMISSION_FORMS_MANAGE, $form->id);
                UserPermissions::saveUserPermissions($userId, [...UserPermissions::getPermissionsByUserId($userId)->all(), $permission]);
            }
        } catch (\Throwable $exception) {
            if (null !== $testCopy) {
                $this->formsService->deleteById($form->id);
            }

            throw $exception;
        }

        return (int) $form->id;
    }

    private function cloneForm(int $id, ?array $testCopy): ?FormRecord
    {
        $formRecord = FormRecord::findOne(['id' => $id]);
        if (!$formRecord) {
            return null;
        }

        $clone = new FormRecord();
        $clone->setAttributes($formRecord->getAttributes(), false);
        $clone->returnUrlAllowedOrigins = null;
        $clone->legacyReturnUrlSource = null;
        $clone->allowAdvancedReturnUrlTwig = false;
        $clone->allowAdvancedSaveRedirectTwig = false;
        $clone->setAttribute(FormRecord::ADVANCED_POST_FORWARDING, null);
        $clone->setAttribute(FormRecord::POST_FORWARDING_APPROVAL_HASH, null);
        $clone->uid = StringHelper::UUID();
        $clone->id = null;
        [$clone->name, $clone->handle] = $testCopy
            ? [$testCopy['name'], $testCopy['handle']]
            : $this->formsService->getUniqueNameAndHandle($formRecord->name, $formRecord->handle);

        $headless = app(HeadlessAccessService::class);
        if ($headless->handleChangeGrantsAccess(null, $clone->handle, false) && !PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE_HEADLESS_ACCESS)) {
            throw new AccessDeniedHttpException(Freeform::t('You do not have permission to change headless access.'));
        }

        $metadata = JsonHelper::decode($clone->metadata);
        unset($metadata->{FormRecord::RETAINED_FIELD_IDS}, $metadata->{FormTwigScope::METADATA});
        $metadata->general->name = $clone->name;
        $metadata->general->handle = $clone->handle;
        // A clone receives a new public URL, which must be enabled separately.
        $metadata->general->allowHtmlEmbeds = false;
        $metadata->general->allowHeadlessAccess = false;
        $clone->metadata = json_encode($metadata);

        if (!$clone->save()) {
            return null;
        }

        return $clone;
    }

    private function cloneLayouts(FormRecord $form): void
    {
        foreach ($this->layouts as $id => $layout) {
            $clone = new FormLayoutRecord();
            $clone->setAttributes($layout->getAttributes(), false);
            $clone->uid = StringHelper::UUID();
            $clone->id = null;
            $clone->formId = $form->id;
            $clone->save();

            if ($clone->errors()->isNotEmpty()) {
                continue;
            }

            $this->layouts[$id] = $clone;
            $this->layoutsUids[$layout->uid] = $clone;
        }
    }

    private function clonePages(FormRecord $form): void
    {
        foreach ($this->pages as $id => $page) {
            $clone = new FormPageRecord();
            $clone->setAttributes($page->getAttributes(), false);
            $clone->uid = StringHelper::UUID();
            $clone->id = null;
            $clone->formId = $form->id;
            $clone->layoutId = $this->layouts[$page->layoutId]->id;
            $clone->save();

            if ($clone->errors()->isNotEmpty()) {
                continue;
            }

            $this->pages[$id] = $clone;
            $this->pageUidMap[$page->uid] = $clone->uid;
        }
    }

    private function cloneRows(FormRecord $form): void
    {
        foreach ($this->rows as $id => $row) {
            $clone = new FormRowRecord();
            $clone->setAttributes($row->getAttributes(), false);
            $clone->uid = StringHelper::UUID();
            $clone->id = null;
            $clone->formId = $form->id;
            $clone->layoutId = $this->layouts[$row->layoutId]->id;
            $clone->save();

            if ($clone->errors()->isNotEmpty()) {
                continue;
            }

            $this->rows[$id] = $clone;
        }
    }

    private function cloneFields(FormRecord $form): void
    {
        foreach ($this->fields as $id => $field) {
            $clone = new FormFieldRecord();
            $clone->setAttributes($field->getAttributes(), false);
            $clone->uid = StringHelper::UUID();
            $clone->id = null;
            $clone->formId = $form->id;
            $clone->rowId = $this->rows[$field->rowId]->id;

            $metadata = JsonHelper::decode($clone->metadata);
            if ($metadata instanceof \stdClass) {
                unset($metadata->allowAdvancedPaymentTwig, $metadata->allowAdvancedUploadLocationTwig);
                if (is_a($clone->type, NestedLayoutInterface::class, true)) {
                    $metadata->layout = $this->layoutsUids[$metadata->layout]->uid;
                }
                $clone->metadata = json_encode($metadata);
            }

            $clone->save();

            if ($clone->errors()->isNotEmpty()) {
                continue;
            }

            $this->fields[$id] = $clone;
            $this->fieldUidMap[$field->uid] = $clone->uid;
        }
    }

    private function cloneSites(int $originalId, FormRecord $form): void
    {
        $siteIds = FormSiteRecord::find()->select('siteId')->where(['formId' => $originalId])->column();

        foreach ($siteIds as $siteId) {
            $siteRecord = new FormSiteRecord();
            $siteRecord->formId = $form->id;
            $siteRecord->siteId = $siteId;
            $siteRecord->save();
        }
    }

    private function cloneTranslations(int $originalId, FormRecord $form): void
    {
        $translations = FormTranslationRecord::findAll(['formId' => $originalId]);
        foreach ($translations as $translation) {
            $clone = new FormTranslationRecord();
            $clone->formId = $form->id;
            $clone->siteId = $translation->siteId;
            $clone->uid = StringHelper::UUID();

            $oldTranslations = json_decode($translation->translations, true);

            $updatedTranslations = [];
            foreach ($oldTranslations as $type => $namespaces) {
                $updatedTranslations[$type] = [];
                foreach ($namespaces as $namespace => $translations) {
                    $updatedNamespace = match ($type) {
                        TranslationsService::TYPE_PAGES => $this->pageUidMap[$namespace],
                        TranslationsService::TYPE_FIELDS => $this->fieldUidMap[$namespace],
                        default => $namespace,
                    };

                    $updatedTranslations[$type][$updatedNamespace] = [];
                    foreach ($translations as $key => $value) {
                        $updatedTranslations[$type][$updatedNamespace][$key] = $value;
                    }
                }
            }

            $clone->translations = json_encode($updatedTranslations);

            $clone->save();
        }
    }

    private function cloneNotifications(int $originalId, FormRecord $form, bool $disableDelivery): void
    {
        $templates = [];
        if ($disableDelivery) {
            foreach (NotificationTemplateRecord::findAll(['formId' => $originalId]) as $template) {
                $copy = new NotificationTemplateRecord();
                $copy->setAttributes($template->getAttributes(), false);
                $copy->id = null;
                $copy->formId = $form->id;
                $copy->handle = 'copy_'.str_replace('-', '', StringHelper::UUID());
                if (!$copy->save()) {
                    throw new \RuntimeException('Could not copy a form-specific notification template.');
                }
                $templates[$template->id] = $copy->id;
            }
        }
        $records = FormNotificationRecord::findAll(['formId' => $originalId]);
        foreach ($records as $record) {
            $clone = new FormNotificationRecord();
            $clone->setAttributes($record->getAttributes());
            $clone->formId = $form->id;
            $clone->uid = StringHelper::UUID();
            if ($disableDelivery) {
                $clone->enabled = false;
            }
            $clone->save();

            $metadata = json_decode($clone->metadata);
            if (isset($metadata->template) && \is_scalar($metadata->template) && isset($templates[$metadata->template])) {
                $metadata->template = $templates[$metadata->template];
            }

            switch ($clone->class) {
                case Conditional::class:
                    /** @var NotificationRuleRecord $rule */
                    $rule = NotificationRuleRecord::find()
                        ->innerJoin(
                            RuleRecord::TABLE.' r',
                            'r.[[id]] = '.NotificationRuleRecord::TABLE.'.[[id]]'
                        )
                        ->where(['r.[[uid]]' => $metadata->rule])
                        ->one()
                    ;

                    if ($rule) {
                        $ruleClone = new NotificationRuleRecord();
                        $ruleClone->setAttributes($rule->getAttributes());
                        $ruleClone->notificationId = $clone->id;

                        $this->buildRuleClone($rule, $ruleClone);

                        $metadata->rule = $ruleClone->uid;
                    }

                    break;

                case Dynamic::class:
                case EmailField::class:
                    $metadata->field = $this->fieldUidMap[$metadata->field];

                    break;
            }

            $clone->metadata = json_encode($metadata);
            $clone->save();
        }
    }

    private function cloneRules(int $originalId, FormRecord $form): void
    {
        $records = PageRuleRecord::findAll(['pageId' => array_keys($this->pages)]);
        foreach ($records as $rule) {
            $ruleClone = new PageRuleRecord();
            $ruleClone->pageId = $this->pages[$rule->pageId]->id;

            $this->buildRuleClone($rule, $ruleClone);
        }

        $records = FieldRuleRecord::findAll(['fieldId' => array_keys($this->fields)]);
        foreach ($records as $rule) {
            $ruleClone = new FieldRuleRecord();
            $ruleClone->fieldId = $this->fields[$rule->fieldId]->id;
            $ruleClone->display = $rule->display;

            $this->buildRuleClone($rule, $ruleClone);
        }

        $records = ButtonRuleRecord::findAll(['pageId' => array_keys($this->pages)]);
        foreach ($records as $rule) {
            $ruleClone = new ButtonRuleRecord();
            $ruleClone->pageId = $this->pages[$rule->pageId]->id;
            $ruleClone->button = $rule->button;
            $ruleClone->display = $rule->display;

            $this->buildRuleClone($rule, $ruleClone);
        }

        $rule = SubmitFormRuleRecord::findOne(['formId' => $originalId]);
        if ($rule) {
            $ruleClone = new SubmitFormRuleRecord();
            $ruleClone->formId = $form->id;

            $this->buildRuleClone($rule, $ruleClone);
        }
    }

    private function cloneIntegrations(int $originalId, FormRecord $form, bool $disableDelivery): void
    {
        $registeredClasses = array_column(Freeform::getInstance()->integrations->getAllIntegrationTypes(), 'class');
        $integrationClassMap = IntegrationRecord::find()
            ->select(['class'])
            ->indexBy('id')
            ->column()
        ;
        $integrationClassMap = array_intersect($integrationClassMap, $registeredClasses);

        $records = FormIntegrationRecord::findAll(['formId' => $originalId]);
        foreach ($records as $record) {
            $className = $integrationClassMap[$record->integrationId] ?? null;
            if (null === $className) {
                continue;
            }

            $clone = new FormIntegrationRecord();
            $clone->setAttributes($record->getAttributes());
            $clone->formId = $form->id;
            $clone->uid = StringHelper::UUID();
            if ($disableDelivery && DeliveryIntegrations::includes($className)) {
                $clone->enabled = false;
            }

            $metadata = json_decode($clone->metadata);

            $properties = $this->propertyProvider->getEditableProperties($className);

            foreach ($properties as $property) {
                $handle = $property->handle;
                if (!$handle || !isset($metadata->{$handle})) {
                    continue;
                }

                if ($property instanceof FieldMapping) {
                    foreach ($metadata->{$handle} as $key => $value) {
                        if ('relation' !== $value->type) {
                            continue;
                        }

                        if (!isset($metadata->{$handle}->{$key}) || !\is_object($metadata->{$handle}->{$key})) {
                            continue;
                        }

                        if (!isset($metadata->{$handle}->{$key}->value)) {
                            continue;
                        }

                        $metadata->{$handle}->{$key}->value = FieldMapItem::remapReference($value->value, $this->fieldUidMap);
                    }
                }

                if ($property instanceof Field && $metadata->{$handle}) {
                    $metadata->{$handle} = $this->fieldUidMap[$metadata->{$handle}];
                }
            }

            $clone->metadata = json_encode($metadata);
            if (!$clone->save() && $disableDelivery) {
                throw new \RuntimeException('Could not copy an integration configuration.');
            }
            unset($integrationClassMap[$record->integrationId]);
        }
        if ($disableDelivery) {
            foreach ($integrationClassMap as $id => $className) {
                if (!DeliveryIntegrations::includes($className)) {
                    continue;
                }
                $override = new FormIntegrationRecord();
                $override->formId = $form->id;
                $override->integrationId = $id;
                $override->enabled = false;
                $override->uid = StringHelper::UUID();
                $override->metadata = '{}';
                if (!$override->save()) {
                    throw new \RuntimeException('Could not disable inherited delivery on the copy.');
                }
            }
        }
    }

    private function updatePermissions(int $id, FormRecord $form): void
    {
        $userId = craftAuth()->id();
        $permissions = [
            Freeform::PERMISSION_SUBMISSIONS_READ,
            Freeform::PERMISSION_SUBMISSIONS_MANAGE,
            Freeform::PERMISSION_FORMS_MANAGE,
        ];

        foreach ($permissions as $permissionName) {
            $name = strtolower($permissionName.':'.$id);
            $newName = strtolower($permissionName.':'.$form->id);

            $permissionId = (int) DB::table('userpermissions')
                ->where('name', $name)
                ->value('id')
            ;

            $groupIds = DB::table('userpermissions_usergroups')
                ->where('permissionId', $permissionId)
                ->pluck('groupId')
                ->all()
            ;

            $userPermissionId = DB::table('userpermissions_users')
                ->where('permissionId', $permissionId)
                ->where('userId', $userId)
                ->value('id')
            ;

            // UserPermission + DB pivots.
            $permission = UserPermission::firstOrCreate(['name' => $newName]);
            $now = Query::prepareDateForDb(now());

            if ($userPermissionId) {
                DB::table(Table::USERPERMISSIONS_USERS)->insert([
                    'permissionId' => $permission->id,
                    'userId' => $userId,
                    'dateCreated' => $now,
                    'dateUpdated' => $now,
                    'uid' => (string) Str::uuid(),
                ]);
            } else {
                foreach ($groupIds as $groupId) {
                    DB::table(Table::USERPERMISSIONS_USERGROUPS)->insert([
                        'permissionId' => $permission->id,
                        'groupId' => $groupId,
                        'dateCreated' => $now,
                        'dateUpdated' => $now,
                        'uid' => (string) Str::uuid(),
                    ]);
                }
            }
        }
    }

    private function warmUpLayout(int $formId): void
    {
        $this->fieldUidMap = $this->pageUidMap = [];
        $this->layouts = $this->fetchRecords(FormLayoutRecord::class, $formId);
        $this->layoutsUids = $this->fetchRecords(FormLayoutRecord::class, $formId, 'uid');
        $this->pages = $this->fetchRecords(FormPageRecord::class, $formId);
        $this->rows = $this->fetchRecords(FormRowRecord::class, $formId);
        $this->fields = $this->fetchRecords(FormFieldRecord::class, $formId);
        $this->notifications = $this->fetchRecords(FormNotificationRecord::class, $formId);
        $this->integrations = $this->fetchRecords(FormIntegrationRecord::class, $formId);
    }

    private function fetchRecords(string $recordClass, int $formId, string $indexBy = 'id'): array
    {
        // @var object $recordClass
        return $recordClass::find()
            ->where(['formId' => $formId])
            ->indexBy($indexBy)
            ->all()
        ;
    }

    private function buildRuleClone(RuleRecord $original, RuleRecord $clone): void
    {
        $originalBaseRuleRule = $original->rule;
        if (!$originalBaseRuleRule) {
            return;
        }

        $baseRuleClone = new RuleRecord();
        $baseRuleClone->setAttributes($original->rule->getAttributes());
        $baseRuleClone->uid = StringHelper::UUID();
        $baseRuleClone->save();

        $clone->id = $baseRuleClone->id;
        $clone->uid = StringHelper::UUID();
        $clone->save();

        $this->cloneConditions($original->id, $clone->id);
    }

    private function cloneConditions(int $oldId, int $newId): void
    {
        $conditions = RuleConditionRecord::findAll(['ruleId' => $oldId]);
        foreach ($conditions as $condition) {
            $conditionClone = new RuleConditionRecord();
            $conditionClone->ruleId = $newId;
            $conditionClone->fieldId = $this->fields[$condition->fieldId]->id;
            $conditionClone->value = $condition->value;
            $conditionClone->operator = $condition->operator;
            $conditionClone->uid = StringHelper::UUID();
            $conditionClone->save();
        }
    }
}
