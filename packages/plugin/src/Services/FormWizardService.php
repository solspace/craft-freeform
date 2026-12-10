<?php

namespace Solspace\Freeform\Services;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Facades\Volumes;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Attributes\Form\SettingsProvider;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Fields\Types\FieldTypesProvider;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Bundles\Persistence\ContentTables\FormContentTable;
use Solspace\Freeform\Bundles\Translations\TranslationProvider;
use Solspace\Freeform\Events\Forms\AfterSavePersistFormEvent;
use Solspace\Freeform\Events\Forms\CreatePersistFormEvent;
use Solspace\Freeform\Events\Forms\UpsertPersistFormEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\Layout;
use Solspace\Freeform\Form\Layout\Page;
use Solspace\Freeform\Form\Layout\Row;
use Solspace\Freeform\Form\Managers\ContentManager;
use Solspace\Freeform\Form\Settings\Implementations\Options\FormattingTemplateOptions;
use Solspace\Freeform\Form\Settings\Settings;
use Solspace\Freeform\Form\Types\Regular;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\DataObjects\FormWizard\PresetCatalog;
use Solspace\Freeform\Library\DataObjects\FormWizard\PreviewForm;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\FileUploads\UploadVolumePolicy;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Notifications\Types\Admin\Admin;
use Solspace\Freeform\Notifications\Types\EmailField\EmailField;

use function CraftCms\Cms\craftAuth;

class FormWizardService
{
    public function __construct(
        private PropertyProvider $properties,
        private SettingsProvider $settings,
        private FieldTypesProvider $types,
        private LimitedUserChecker $limitations,
        private FormWizardNotificationService $notificationTemplates,
        private FormsService $forms,
        private TranslationProvider $translations,
        private PresetCatalog $catalog,
        private SettingsService $pluginSettings,
    ) {}

    public function canUseQuickSetupStartingPoints(): bool
    {
        return $this->pluginSettings->getSettingsModel()->allowQuickSetupStartingPoints
            && $this->limitations->can('layout.quickSetupStartingPoints');
    }

    public function options(?int $uploadVolumeId = null): array
    {
        $available = [];
        $restricted = [];
        foreach ($this->types->getTypes() as $type) {
            $short = array_search($type->typeClass, PresetCatalog::TYPES, true);
            if (false === $short) {
                continue;
            }
            if (!$type->visible) {
                $restricted[] = $short;

                continue;
            }
            if ('file' === $short && !$this->uploadSource($uploadVolumeId)) {
                continue;
            }
            $editableProperties = [];
            foreach ($type->properties as $property) {
                if ($property->visible && $property->matchesEdition() && !$property->disabled) {
                    $editableProperties[] = $property->handle;
                }
            }
            $available[] = ['value' => $short, 'label' => Freeform::t($type->name), 'editableProperties' => $editableProperties];
        }
        $defaults = [];
        $editable = [];
        $statuses = [];
        $successBehaviors = [];
        $formTypes = [];
        foreach ($this->settings->getSettingNamespaces() as $namespace) {
            foreach ($namespace->properties as $property) {
                $defaults[$namespace->handle][$property->handle] = $property->value;
                if ('general' === $namespace->handle && 'type' === $property->handle) {
                    $formTypes = $property->options?->toArray() ?? [];
                }
                if ('general' === $namespace->handle && 'defaultStatus' === $property->handle) {
                    $statuses = $property->options?->toArray() ?? [];
                }
                if ('behavior' === $namespace->handle && 'successBehavior' === $property->handle) {
                    $successBehaviors = array_values(array_filter($property->options?->toArray() ?? [], static fn ($option) => \in_array($option['value'], ['reload', 'redirect-return-url', $property->value], true)));
                }
                if ($property->visible && $property->matchesEdition() && !$property->disabled
                    && $this->limitations->can('settings.tab.'.($property->section ?? 'general').'.'.$property->handle)) {
                    $editable[] = $property->handle;
                }
            }
        }
        $formattingTemplates = [];
        $formattingTemplateGroups = (new FormattingTemplateOptions(Freeform::getInstance()->settings))->fetchOptions(null)->toArray();
        foreach ($formattingTemplateGroups as $group) {
            foreach ($group['children'] as $template) {
                $formattingTemplates[$template['value']] = $template;
            }
        }
        $canNotify = PermissionHelper::checkPermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS) && $this->limitations->can('notifications.tab');
        $notificationOptions = $this->notificationTemplates->options($canNotify);

        return [
            'sitesEnabled' => SitesHelper::isEnabled(),
            'canUseQuickSetupStartingPoints' => $this->canUseQuickSetupStartingPoints(),
            'presets' => $this->catalog->getPresets(array_column($available, 'value'), $restricted),
            'fieldTypes' => $available,
            'fieldLimit' => Freeform::getInstance()->edition()->is(Freeform::EDITION_EXPRESS) ? 20 : 100,
            'editableSettings' => $editable,
            'statuses' => $statuses,
            'formTypes' => $formTypes,
            'defaultFormType' => ($defaults['general']['type'] ?? '') ?: Regular::class,
            'successBehaviors' => $successBehaviors,
            'allowDashesInHandles' => Freeform::getInstance()->settings->isAllowDashesInFieldHandles(),
            'defaults' => [
                'description' => $defaults['general']['description'] ?? '',
                'color' => $defaults['general']['color'] ?? '',
                'defaultStatus' => (string) ($defaults['general']['defaultStatus'] ?? $statuses[0]['value'] ?? ''),
                'formattingTemplate' => $defaults['general']['formattingTemplate'] ?? $this->forms->getDefaultFormattingTemplate(),
                'storeData' => $defaults['general']['storeData'] ?? true,
                'successBehavior' => $defaults['behavior']['successBehavior'] ?? 'reload',
                'successMessage' => $defaults['behavior']['successMessage'] ?? '',
                'errorMessage' => $defaults['behavior']['errorMessage'] ?? '',
                'returnUrl' => $defaults['behavior']['returnUrl'] ?? '',
            ],
            'formattingTemplates' => array_values($formattingTemplates),
            'formattingTemplateGroups' => $formattingTemplateGroups,
            'notificationTemplates' => $notificationOptions['notificationTemplates'],
            'notificationTemplateMode' => $notificationOptions['notificationTemplateMode'],
            'notificationTemplateScope' => $notificationOptions['notificationTemplateScope'],
            'canCreateNotificationTemplates' => $notificationOptions['canCreateNotificationTemplates'],
            'canNotify' => $canNotify,
        ];
    }

    /** Only explicit wizard choices are accepted; arbitrary types/settings never reach persistence. */
    public function payload(array $input, bool $preview = false, bool $useFieldHandles = false, ?int $uploadVolumeId = null, array $fieldSettings = [], array $pageLabels = []): \stdClass
    {
        $options = $this->options($uploadVolumeId);
        $name = $this->text($input['name'] ?? '', 100);
        if ('' === $name && !$preview) {
            throw new \InvalidArgumentException(Freeform::t('Enter a name for your form.'));
        }
        $name = $name ?: Freeform::t('My Form');
        // Accept the original single-site draft format when an older tab is still open.
        $siteIds = \array_key_exists('siteIds', $input) ? $input['siteIds'] : [$input['siteId'] ?? SitesHelper::getCurrentCpPageSiteId() ?? Sites::getCurrentSite()->id];
        $editableSiteIds = SitesHelper::getEditableSiteIds() ?? [];
        if (!\is_array($siteIds) || !$siteIds) {
            throw new \InvalidArgumentException(Freeform::t('Select at least one site you can edit.'));
        }
        foreach ($siteIds as $id) {
            if ((!\is_int($id) && !(\is_string($id) && ctype_digit($id))) || !\in_array((int) $id, $editableSiteIds, true)) {
                throw new \InvalidArgumentException(Freeform::t('Select at least one site you can edit.'));
            }
        }
        $siteIds = array_values(array_unique(array_map('intval', $siteIds)));
        if (\count($siteIds) > 1 && !$options['sitesEnabled']) {
            throw new \InvalidArgumentException(Freeform::t('Select a single site when multi-site support is disabled.'));
        }
        $purpose = $this->text($input['purpose'] ?? '', 40);
        $preset = array_column($options['presets'], null, 'id')[$purpose] ?? null;
        if (!$preset) {
            throw new \InvalidArgumentException(Freeform::t('' === $purpose ? 'Choose a purpose for your form.' : 'Choose an available starting point.'));
        }
        $definitions = array_column($preset['fields'], null, 'key');
        $fields = $input['fields'] ?? [];
        if (!\is_array($fields) || !$fields || \count($fields) > $options['fieldLimit']) {
            throw new \InvalidArgumentException(Freeform::t('Choose between 1 and {count} fields.', ['count' => $options['fieldLimit']]));
        }
        $fields = array_values($fields);
        $handle = preg_replace('/[^a-zA-Z0-9_]/', '', StringHelper::camelCase(StringHelper::toAscii($name, app()->getLocale() ?? 'en'))) ?: 'form';
        if (\in_array('handle', $options['editableSettings'], true) && isset($input['handle']) && '' !== $input['handle']) {
            $handle = $this->text($input['handle'], 100);
            if (!preg_match(($options['allowDashesInHandles'] ?? false) ? '/^[a-zA-Z0-9_-]+$/D' : '/^[a-zA-Z0-9_]+$/D', $handle)) {
                throw new \InvalidArgumentException(Freeform::t('Enter a valid form handle using letters, numbers, and underscores.'));
            }
        }
        $defaultFormType = $options['defaultFormType'] ?? Regular::class;
        $formType = $input['type'] ?? $defaultFormType;
        if (!\is_string($formType) || !\in_array($formType, array_column($options['formTypes'] ?? [['value' => Regular::class]], 'value'), true)
            || ($defaultFormType !== $formType && !\in_array('type', $options['editableSettings'], true))) {
            throw new \InvalidArgumentException(Freeform::t('Choose an available form type.'));
        }
        $general = ['name' => $name, 'handle' => $handle, 'type' => $formType, 'sites' => $siteIds];
        if (version_compare(Cms::version(), '5.0.0', '>=') && \in_array('icon', $options['editableSettings'], true)) {
            $general['icon'] = $preset['icon'];
        }
        $behavior = [];
        foreach ($options['defaults'] as $key => $default) {
            if (!\array_key_exists($key, $input) || !\in_array($key, $options['editableSettings'], true)) {
                continue;
            }
            $value = $input[$key];
            if ('storeData' === $key) {
                if (!\is_bool($value)) {
                    throw new \InvalidArgumentException(Freeform::t('Choose whether to save submissions.'));
                }
            } elseif ('defaultStatus' === $key) {
                if ((!\is_int($value) && !\is_string($value)) || !\in_array((string) $value, array_column($options['statuses'] ?? [], 'value'), true)) {
                    throw new \InvalidArgumentException(Freeform::t('Choose an available default status.'));
                }
                $value = (int) $value;
            } else {
                $value = $this->text($value, \in_array($key, ['successMessage', 'errorMessage'], true) ? 2000 : 500);
            }
            if ('color' === $key && !preg_match('/^#[a-fA-F0-9]{6}$/D', $value)) {
                throw new \InvalidArgumentException(Freeform::t('Enter a form color in #RRGGBB format.'));
            }
            if ('formattingTemplate' === $key && '' !== $value && $value !== $default && !\in_array($value, array_column($options['formattingTemplates'], 'value'), true)) {
                throw new \InvalidArgumentException(Freeform::t('Choose an available formatting template.'));
            }
            if ('successBehavior' === $key && $value !== $default && !\in_array($value, ['reload', 'redirect-return-url'], true)) {
                throw new \InvalidArgumentException(Freeform::t('Choose a supported submission behavior.'));
            }
            if (\in_array($key, ['formattingTemplate', 'storeData', 'description', 'color', 'defaultStatus'], true)) {
                $general[$key] = $value;
            } else {
                $behavior[$key] = $value;
            }
        }
        $general['formattingTemplate'] ??= $options['defaults']['formattingTemplate'];
        if ('redirect-return-url' === ($behavior['successBehavior'] ?? $options['defaults']['successBehavior'])) {
            $url = $behavior['returnUrl'] ?? $options['defaults']['returnUrl'];
            if (!preg_match('~^/(?!/)|^https?://[^\s]+$~i', $url) || preg_match('/[\x00-\x20\\\{}]/', $url)) {
                throw new \InvalidArgumentException(Freeform::t('Enter a redirect URL beginning with /, https://, or http://.'));
            }
        }
        $fieldsByPage = array_fill(0, max(1, \count($pageLabels)), []);
        foreach ($fields as $field) {
            $page = $pageLabels ? ($field['page'] ?? 0) : 0;
            if (!\is_int($page) || !\array_key_exists($page, $fieldsByPage)) {
                throw new \InvalidArgumentException(Freeform::t('Choose a valid page for every field.'));
            }
            $fieldsByPage[$page][] = $field;
        }

        $layouts = $pages = $rows = $persistFields = [];
        foreach ($fieldsByPage as $index => $pageFields) {
            $layoutUid = StringHelper::UUID();
            [$pageRows, $pagePersistFields] = $this->buildFieldLayout(
                $pageFields,
                $layoutUid,
                $options,
                $definitions,
                $useFieldHandles,
                $uploadVolumeId,
                $fieldSettings,
            );
            $layouts[] = (object) ['uid' => $layoutUid];
            $pages[] = (object) [
                'uid' => StringHelper::UUID(),
                'layoutUid' => $layoutUid,
                'order' => $index,
                'label' => $pageLabels[$index] ?? Freeform::t('Page 1'),
                'buttons' => (object) [
                    'layout' => $index ? 'back|submit' : 'submit',
                    'submitLabel' => Freeform::t($index === \count($fieldsByPage) - 1 ? 'Submit' : 'Continue'),
                    'back' => $index > 0,
                    'save' => false,
                ],
            ];
            array_push($rows, ...$pageRows);
            array_push($persistFields, ...$pagePersistFields);
        }

        $payload = (object) [
            'form' => (object) ['uid' => StringHelper::UUID(), 'type' => $formType, 'settings' => (object) ['general' => (object) $general, 'behavior' => (object) $behavior]],
            'layout' => (object) [
                'layouts' => $layouts,
                'pages' => $pages,
                'rows' => $rows, 'fields' => $persistFields,
            ],
        ];
        if (!$preview) {
            $payload->notifications = $this->notifications($input, $options, $persistFields);
        }

        return $payload;
    }

    /** Build the row and field records without persisting a form. */
    public function buildFieldLayout(array $fields, string $layoutUid, array $options, array $definitions = [], bool $useFieldHandles = false, ?int $uploadVolumeId = null, array $fieldSettings = []): array
    {
        $rows = [];
        $persistFields = [];
        $keys = [];
        $explicitRows = (bool) array_filter($fields, static fn ($field) => isset($field['rowId']));
        $seenRows = [];
        $rowWidth = null;
        $rowSize = 0;
        $handlePattern = $useFieldHandles ? '/^[a-zA-Z][a-zA-Z0-9_]*$/D' : '/^[a-zA-Z][a-zA-Z0-9]*$/D';
        foreach ($fields as $index => $field) {
            if (!\is_array($field)) {
                throw new \InvalidArgumentException(Freeform::t('Review the selected fields.'));
            }
            $key = $this->text($field['key'] ?? '', 60);
            $type = $field['type'] ?? '';
            if (!\in_array($type, array_column($options['fieldTypes'], 'value'), true)
                || !preg_match($handlePattern, $key) || isset($keys[$key])) {
                throw new \InvalidArgumentException(Freeform::t('A selected field is unavailable. Reopen guided setup and try again.'));
            }
            $keys[$key] = true;
            $class = PresetCatalog::TYPES[$type];
            $label = $this->text($field['label'] ?? '', 200);
            if ('' === $label) {
                throw new \InvalidArgumentException(Freeform::t('Give every field a label.'));
            }
            $props = $this->fieldDefaults($class);
            $suggested = $definitions[$key] ?? [];
            $props = array_replace($props, ['label' => $label, 'handle' => 'field'.$index, 'required' => true === ($field['required'] ?? false)]);
            // Stable preset handles are readable; user-added fields get safe generated handles.
            $props['handle'] = $useFieldHandles || isset($definitions[$key]) ? $key : 'customField'.$index;
            $props['instructions'] = $this->text($field['instructions'] ?? ($suggested['instructions'] ?? ''), 500);
            $props['browserAutofill'] = match ($key) {
                'firstName' => 'given-name', 'lastName' => 'family-name', 'email' => 'email',
                'phone' => 'tel', 'company', 'organization' => 'organization', 'website', 'portfolio' => 'url', default => '',
            };
            if ('phone' === $type) {
                $props['international'] = false;
                $props['allowedCountries'] = '';
                $props['pattern'] = null;
                $props['useJsMask'] = false;
            }
            if ('datetime' === $type) {
                $props['dateTimeType'] = 'date';
                $props['initialValue'] = '';
            }
            if ('rating' === $type) {
                $props['maxValue'] = 5;
                $props['defaultValue'] = '';
            }
            if ('number' === $type) {
                $props['allowNegative'] = false;
                $props['decimalCount'] = 0;
                $props['minMaxValues'] = ['attendees' === $key ? 1 : 0, null];
            }
            if ('file' === $type) {
                $props['assetSourceId'] = $this->uploadSource($uploadVolumeId);
                $props['fileKinds'] = ['pdf'];
                $props['maxFileSizeKB'] = 5120;
                $props['fileCount'] = 1;
                $props['showUploadRequirements'] = true;
            }
            $props = array_replace($props, $fieldSettings[$key] ?? []);
            if (\in_array($type, ['dropdown', 'radios', 'checkboxes'], true)) {
                if (!isset($fieldSettings[$key]['optionConfiguration'])) {
                    $choices = $field['options'] ?? [];
                    if (!\is_array($choices) || !\count($choices) || \count($choices) > 50) {
                        throw new \InvalidArgumentException(Freeform::t('Add between 1 and 50 choices to each choice field.'));
                    }
                    $choices = array_map(fn ($choice) => $this->text($choice, 150), $choices);
                    if (\in_array('', $choices, true) || \count(array_unique($choices)) !== \count($choices)) {
                        throw new \InvalidArgumentException(Freeform::t('Give each choice a unique, nonempty label.'));
                    }
                    $props['optionConfiguration'] = ['source' => 'custom', 'useCustomValues' => false, 'options' => array_map(static fn ($choice) => ['label' => $choice, 'value' => $choice, 'optgroup' => false], $choices)];
                }
                if ('dropdown' === $type) {
                    $props['optionConfiguration']['emptyOption'] = Freeform::t('Please select');
                    $props['defaultValue'] = '';
                }
                if ('radios' === $type) {
                    $props['oneLine'] = true;
                }
            }
            // Keep only properties exposed by this edition; fallback fields cannot retain Pro settings.
            $props = array_intersect_key($props, $this->fieldDefaults($class));
            foreach ($this->properties->getEditableProperties($class) as $property) {
                if (!$property->visible || $property->disabled) {
                    $props[$property->handle] = $property->value;
                }
            }
            $width = $field['width'] ?? 'full';
            $columns = ['full' => 1, 'half' => 2, 'third' => 3, 'quarter' => 4];
            if ($explicitRows) {
                $width = $field['rowId'] ?? null;
                if (!\is_string($width) || !preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $width) || ($rowWidth !== $width && isset($seenRows[$width])) || ($rowWidth === $width && $rowSize >= 4)) {
                    throw new \InvalidArgumentException(Freeform::t('Choose a valid row layout with up to four fields per row.'));
                }
            } elseif (!\is_string($width) || !isset($columns[$width])) {
                throw new \InvalidArgumentException(Freeform::t('Choose a supported field width.'));
            }
            if ($rowWidth !== $width || (!$explicitRows && $rowSize >= $columns[$width])) {
                $rows[] = (object) ['uid' => StringHelper::UUID(), 'layoutUid' => $layoutUid, 'order' => \count($rows)];
                $rowWidth = $width;
                $seenRows[$width] = true;
                $rowSize = 0;
            }
            ++$rowSize;
            $persistFields[] = (object) ['uid' => StringHelper::UUID(), 'rowUid' => end($rows)->uid, 'typeClass' => $class, 'order' => $index, 'properties' => (object) $props];
        }

        return [$rows, $persistFields];
    }

    /** @param array<string, array<string, mixed>> $fieldSettings Settings validated by the caller, keyed by field handle. */
    public function create(array $input, bool $useFieldHandles = false, ?int $uploadVolumeId = null, array $fieldSettings = [], array $pageLabels = []): Form
    {
        $payload = $this->payload($input, useFieldHandles: $useFieldHandles, uploadVolumeId: $uploadVolumeId, fieldSettings: $fieldSettings, pageLabels: $pageLabels);
        $dispatcher = app(FreeformDispatcher::class);
        $event = new CreatePersistFormEvent($payload);
        $createdTemplates = [];
        $requestedHandle = $payload->form->settings->general->handle;
        $connection = DB::connection();
        $deferContentTable = ContentManager::hasImplicitSchemaCommits($connection);

        try {
            $connection->transaction(function () use ($dispatcher, &$event, $payload, &$createdTemplates, $requestedHandle, $useFieldHandles, $deferContentTable): void {
                $dispatcher->dispatch($event);
                if (!$event->hasErrors() && $event->getForm()) {
                    if ($useFieldHandles && $event->getForm()->getHandle() !== $requestedHandle) {
                        throw new \InvalidArgumentException(Freeform::t('This form handle already exists. Choose another handle.'));
                    }
                    foreach ($payload->notifications as $notification) {
                        if ($notification->createTemplate ?? false) {
                            $template = $this->notificationTemplates->create($event->getForm(), Admin::class === $notification->className ? 'admin' : 'confirmation');
                            $createdTemplates[] = $template;
                            $notification->template = $template->filepath ?: $template->id;
                            unset($notification->createTemplate);
                        }
                    }
                    // Upsert listeners (including notifications) require the newly assigned form ID.
                    $event = (new UpsertPersistFormEvent($payload, $event->getForm()->getId()))->setForm($event->getForm());
                    $event->deferContentTable = $deferContentTable;
                    $dispatcher->dispatch($event);
                }
                if ($event->hasErrors() || !$event->getForm()) {
                    throw new \InvalidArgumentException(Freeform::t('The form could not be saved. Review your choices and your edition limits.'));
                }
            });

            // MySQL and MariaDB implicitly commit transactions when creating or altering a table.
            if ($deferContentTable) {
                app(FormContentTable::class)->createContentTable($event);
            }

            $event = $event->toPhase(AfterSavePersistFormEvent::class);
            $dispatcher->dispatch($event);

            return $event->getForm();
        } catch (\Throwable $exception) {
            foreach ($createdTemplates as $template) {
                $this->notificationTemplates->remove($template);
            }
            // Content table creation or an after-save listener can fail after the form has committed.
            if ($id = $event->getForm()?->getId()) {
                $this->forms->deleteById($id);
            }

            throw $exception;
        }
    }

    public function preview(array $input): Form
    {
        $payload = $this->payload($input, true);
        $settings = [];
        foreach ($this->settings->getSettingNamespaces() as $namespace) {
            foreach ($namespace->properties as $property) {
                $settings[$namespace->handle][$property->handle] = $payload->form->settings->{$namespace->handle}->{$property->handle} ?? $property->value;
            }
        }
        $currentSiteId = SitesHelper::getCurrentCpPageSiteId();
        $site = Sites::getSiteById(\in_array($currentSiteId, $settings['general']['sites'], true) ? $currentSiteId : $settings['general']['sites'][0]);
        // Defaults use editor DTOs; stored settings/attribute transformers expect arrays.
        $settings = json_decode(json_encode($settings), true);
        $form = new PreviewForm(['uid' => $payload->form->uid, 'siteId' => $site->id, 'siteHandle' => $site->handle], new Settings($settings, $this->properties), $this->translations);
        $form->setPreviewSuccess(true === ($input['previewSuccess'] ?? false) && 'reload' === $settings['behavior']['successBehavior']);
        $form->setPreviewError(true === ($input['previewError'] ?? false));
        $layout = new Layout($payload->layout->layouts[0]->uid);
        $page = new Page($form, $this->properties, $this->translations, $layout, ['uid' => $payload->layout->pages[0]->uid, 'label' => Freeform::t('Page 1'), 'metadata' => ['buttons' => (array) $payload->layout->pages[0]->buttons]]);
        $form->getLayout()->getPages()->add($page);
        foreach ($payload->layout->rows as $rowData) {
            $row = new Row(['uid' => $rowData->uid, 'index' => $rowData->order]);
            foreach ($payload->layout->fields as $data) {
                if ($data->rowUid !== $rowData->uid) {
                    continue;
                }
                $field = new ($data->typeClass)($form);
                // Render-option stacks are keyed by field ID. Unsaved fields need
                // distinct temporary IDs so their classes and attributes stay isolated.
                $fieldProperties = json_decode(json_encode($data->properties), true);
                $this->properties->setObjectProperties($field, array_merge($fieldProperties, ['id' => -($data->order + 1), 'uid' => $data->uid, 'rowUid' => $rowData->uid, 'order' => $data->order]), form: $form);
                if (true === ($input['previewError'] ?? false) && $field->isRequired()) {
                    $field->addError($field->getRequiredErrorMessage() ?: Freeform::t('This field is required'));
                }
                $field->setPageIndex(0);
                $field->setValue($data->typeClass === PresetCatalog::TYPES['checkboxes'] ? [] : null);
                $row->getFields()->add($field);
                $row->getAllFields()->add($field);
                $layout->getFields()->add($field);
                $form->getLayout()->getFields()->add($field);
            }
            $layout->getRows()->add($row);
            $layout->getAllRows()->add($row);
        }

        return $form;
    }

    private function notifications(array $input, array $options, array $fields): array
    {
        $notifications = [];
        foreach (['admin', 'confirmation'] as $kind) {
            if (true !== ($input[$kind.'Enabled'] ?? false)) {
                continue;
            }
            if (!$options['canNotify']) {
                throw new \InvalidArgumentException(Freeform::t('You do not have permission to configure notifications.'));
            }
            $template = $input[$kind.'Template'] ?? '';
            $createTemplate = true === ($input[$kind.'NewTemplate'] ?? false);
            if ($createTemplate && !$options['canCreateNotificationTemplates']) {
                throw new \InvalidArgumentException(Freeform::t('Creating notification templates is unavailable for this account or site.'));
            }
            if (!$createTemplate && !\in_array((string) $template, array_column($options['notificationTemplates'], 'value'), true)) {
                throw new \InvalidArgumentException(Freeform::t('Select an email template for each notification.'));
            }
            $notification = (object) ['uid' => StringHelper::UUID(), 'name' => Freeform::t('admin' === $kind ? 'Team notification' : 'Visitor confirmation'), 'enabled' => true, 'template' => $createTemplate ? null : $template, 'createTemplate' => $createTemplate, 'className' => 'admin' === $kind ? Admin::class : EmailField::class];
            if ('admin' === $kind) {
                $email = $this->text($input['adminEmail'] ?? '', 254);
                if (!filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                    throw new \InvalidArgumentException(Freeform::t('Enter a valid team email address.'));
                }
                $notification->recipients = [['email' => $email, 'name' => '']];
            } else {
                $match = array_filter($fields, static fn ($field) => PresetCatalog::TYPES['email'] === $field->typeClass && $field->properties->handle === ($input['confirmationField'] ?? ''));
                if (!$match) {
                    throw new \InvalidArgumentException(Freeform::t('Choose an Email field for the visitor confirmation.'));
                }
                $notification->field = reset($match)->uid;
            }
            $notifications[] = $notification;
        }

        return $notifications;
    }

    private function fieldDefaults(string $class): array
    {
        $defaults = [];
        foreach ($this->properties->getEditableProperties($class) as $property) {
            if ($property->matchesEdition()) {
                $defaults[$property->handle] = $property->value;
            }
        }

        return $defaults;
    }

    private function uploadSource(?int $uploadVolumeId = null): ?int
    {
        $defaults = $this->fieldDefaults(PresetCatalog::TYPES['file']);
        $source = $uploadVolumeId ?? $defaults['assetSourceId'] ?? null;
        if ($uploadVolumeId && !app(UploadVolumePolicy::class)->allowsSource($uploadVolumeId)) {
            return null;
        }
        $volume = $source ? Volumes::getVolumeById($source) : null;

        return $volume && craftAuth()->user()?->can('saveAssets:'.$volume->uid) ? $volume->id : null;
    }

    private function text(mixed $value, int $max): string
    {
        if (!\is_string($value) || mb_strlen($value) > $max) {
            throw new \InvalidArgumentException(Freeform::t('A value is missing or too long. Review your choices.'));
        }

        return trim(strip_tags($value));
    }
}
