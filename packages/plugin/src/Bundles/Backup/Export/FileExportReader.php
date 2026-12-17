<?php

namespace Solspace\Freeform\Bundles\Backup\Export;

use Illuminate\Support\Facades\File as WorkingFileHelper;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Backup\BatchProcessing\FileLineProcessor;
use Solspace\Freeform\Bundles\Backup\Collections\FavoritesCollection;
use Solspace\Freeform\Bundles\Backup\Collections\FieldCollection;
use Solspace\Freeform\Bundles\Backup\Collections\FormCollection;
use Solspace\Freeform\Bundles\Backup\Collections\FormGroupEntriesCollection;
use Solspace\Freeform\Bundles\Backup\Collections\FormGroupsCollection;
use Solspace\Freeform\Bundles\Backup\Collections\FormSubmissionCollection;
use Solspace\Freeform\Bundles\Backup\Collections\IntegrationCollection;
use Solspace\Freeform\Bundles\Backup\Collections\LimitedUsersCollection;
use Solspace\Freeform\Bundles\Backup\Collections\RowCollection;
use Solspace\Freeform\Bundles\Backup\Collections\RuleConditionCollection;
use Solspace\Freeform\Bundles\Backup\Collections\SitesCollection;
use Solspace\Freeform\Bundles\Backup\Collections\TemplateCollection;
use Solspace\Freeform\Bundles\Backup\Collections\Templates\FileTemplateCollection;
use Solspace\Freeform\Bundles\Backup\Collections\Templates\NotificationTemplateCollection;
use Solspace\Freeform\Bundles\Backup\Collections\Templates\PdfTemplateCollection;
use Solspace\Freeform\Bundles\Backup\Collections\Templates\WrapperTemplateCollection;
use Solspace\Freeform\Bundles\Backup\DTO\Favorite;
use Solspace\Freeform\Bundles\Backup\DTO\Field;
use Solspace\Freeform\Bundles\Backup\DTO\Form;
use Solspace\Freeform\Bundles\Backup\DTO\FormGroup;
use Solspace\Freeform\Bundles\Backup\DTO\FormGroupEntry;
use Solspace\Freeform\Bundles\Backup\DTO\FormIntegration;
use Solspace\Freeform\Bundles\Backup\DTO\FormSubmissions;
use Solspace\Freeform\Bundles\Backup\DTO\ImportPreview;
use Solspace\Freeform\Bundles\Backup\DTO\Integration;
use Solspace\Freeform\Bundles\Backup\DTO\Layout;
use Solspace\Freeform\Bundles\Backup\DTO\LimitedUsers;
use Solspace\Freeform\Bundles\Backup\DTO\Notification;
use Solspace\Freeform\Bundles\Backup\DTO\Page;
use Solspace\Freeform\Bundles\Backup\DTO\Row;
use Solspace\Freeform\Bundles\Backup\DTO\Rule;
use Solspace\Freeform\Bundles\Backup\DTO\RuleCondition;
use Solspace\Freeform\Bundles\Backup\DTO\Site;
use Solspace\Freeform\Bundles\Backup\DTO\Submission;
use Solspace\Freeform\Bundles\Backup\DTO\Templates\FileTemplate;
use Solspace\Freeform\Bundles\Backup\DTO\Templates\NotificationTemplate;
use Solspace\Freeform\Bundles\Backup\DTO\Templates\PdfTemplate;
use Solspace\Freeform\Bundles\Backup\DTO\Templates\WrapperTemplate;
use Solspace\Freeform\Bundles\Backup\DTO\Translation;
use Solspace\Freeform\Bundles\Backup\Import\ImportFileStorage;
use Solspace\Freeform\Bundles\Backup\Import\TemplatePath;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Form\Settings\Settings as FormSettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\DataObjects\Form\Defaults\Defaults;
use Solspace\Freeform\Models\Settings;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class FileExportReader extends BaseExporter
{
    private ?string $path = null;

    public function __construct(
        private PropertyProvider $propertyProvider,
        private IntegrationTypeProvider $integrationTypeProvider,
    ) {}

    public function release(): void
    {
        if (null !== $this->path) {
            WorkingFileHelper::deleteDirectory($this->path);
            $this->path = null;
        }
    }

    public function destruct(): void
    {
        $this->release();
        $token = $this->getOption('fileToken');
        if ($token) {
            app(ImportFileStorage::class)->delete($token);
        }
    }

    public function collectDataPreview(): ImportPreview
    {
        $preview = new ImportPreview();

        $preview->forms = $this->collectForms();
        $preview->favorites = $this->collectFavorites();
        $preview->formGroups = $this->collectFormGroups();
        $preview->limitedUsers = $this->collectLimitedUsers();
        $preview->integrations = $this->collectIntegrations();
        $preview->settings = (bool) $this->collectSettings(true);
        $preview->templates = (new TemplateCollection())
            ->setPdf($this->collectPdfTemplates())
            ->setWrapper($this->collectWrapperTemplates())
            ->setNotification($this->collectNotifications())
            ->setFormatting($this->collectFormattingTemplates())
            ->setSuccess($this->collectSuccessTemplates())
        ;

        $uidToNameMap = [];
        foreach (Freeform::getInstance()->forms->getAllForms() as $form) {
            $uidToNameMap[$form->getUid()] = $form->getName();
        }

        foreach ($preview->forms as $form) {
            $uidToNameMap[$form->uid] = $form->name;
        }

        $submissions = [];
        foreach ($this->getSubmissionFiles() as $uid => $file) {
            $submissions[] = [
                'form' => [
                    'uid' => $uid,
                    'name' => $uidToNameMap[$uid] ?? Freeform::t("Unknown, won't be imported."),
                ],
                'count' => File::countLines($file),
            ];
        }

        $preview->formSubmissions = $submissions;

        return $preview;
    }

    protected function collectForms(?array $ids = null): FormCollection
    {
        $collection = new FormCollection();

        foreach ($this->readLineData('forms.jsonl', !empty($ids)) as $json) {
            if (null !== $ids && !\in_array($json['uid'], $ids)) {
                continue;
            }

            $form = new Form();
            $form->uid = $json['uid'];
            $form->name = $json['name'];
            $form->handle = $json['handle'];
            $form->order = $json['order'];
            $form->settings = new FormSettings($json['settings'], $this->propertyProvider);

            $importedSites = $json['sites'] ?? [];
            if (!empty($importedSites)) {
                $form->sites = new SitesCollection();
                foreach ($importedSites as $siteJson) {
                    $importedSite = new Site();
                    $importedSite->id = $siteJson['id'];
                    $importedSite->handle = $siteJson['handle'];

                    $form->sites->add($importedSite, $importedSite->id);
                }
            }

            $templates = $json['notificationTemplates'] ?? [];
            foreach ($templates as $templateJson) {
                $template = $this->jsonToTemplate($templateJson);

                $form->notificationTemplates->add($template);
            }

            foreach ($json['notifications'] as $notificationJson) {
                $notification = new Notification();
                $notification->id = $notificationJson['id'];
                $notification->uid = $notificationJson['uid'];
                $notification->enabled = $notificationJson['enabled'];
                $notification->name = $notificationJson['name'];
                $notification->type = $notificationJson['type'];
                $notification->metadata = $notificationJson['metadata'];
                $notification->idAttribute = 'template';

                $form->notifications->add($notification);
            }

            $translations = $json['translations'] ?? [];
            foreach ($translations as $translationJson) {
                $translation = new Translation();
                $translation->uid = $translationJson['uid'];
                $translation->site = $translationJson['site'];
                $translation->metadata = $translationJson['metadata'];

                $form->translations->add($translation);
            }

            foreach ($json['integrations'] as $formIntegrationJson) {
                $formIntegration = new FormIntegration();
                $formIntegration->uid = $formIntegrationJson['uid'];
                $formIntegration->integrationUid = $formIntegrationJson['integrationUid'];
                $formIntegration->enabled = $formIntegrationJson['enabled'];
                $formIntegration->metadata = (object) $formIntegrationJson['metadata'];

                $form->integrations->add($formIntegration);
            }

            foreach ($json['rules'] as $ruleJson) {
                $rule = new Rule();
                $rule->uid = $ruleJson['uid'];
                $rule->type = $ruleJson['type'];
                $rule->combinator = $ruleJson['combinator'];
                $rule->metadata = $ruleJson['metadata'];
                $rule->conditions = new RuleConditionCollection();

                foreach ($ruleJson['conditions'] as $conditionJson) {
                    $condition = new RuleCondition();
                    $condition->uid = $conditionJson['uid'];
                    $condition->fieldUid = $conditionJson['fieldUid'];
                    $condition->operator = $conditionJson['operator'];
                    $condition->value = $conditionJson['value'];

                    $rule->conditions->add($condition);
                }

                $form->rules->add($rule);
            }

            foreach ($json['pages'] as $pageJson) {
                $page = new Page();
                $page->uid = $pageJson['uid'];
                $page->layout = $this->parseLayout($pageJson['layout']);
                $page->label = $pageJson['label'];
                $page->metadata = $pageJson['metadata'] ?? [];

                $form->pages->add($page);
            }

            $collection->add($form);
        }

        return $collection;
    }

    protected function collectFavorites(?array $ids = null): FavoritesCollection
    {
        $collection = new FavoritesCollection();

        foreach ($this->readLineData('favorites.jsonl', !empty($ids)) as $json) {
            if (null !== $ids && !\in_array($json['uid'], $ids)) {
                continue;
            }

            $favorite = new Favorite();
            $favorite->uid = $json['uid'];
            $favorite->label = $json['label'];
            $favorite->type = $json['type'];
            $favorite->metadata = (object) $json['metadata'];

            $collection->add($favorite);
        }

        return $collection;
    }

    protected function collectFormGroups(?array $ids = null): FormGroupsCollection
    {
        $collection = new FormGroupsCollection();

        foreach ($this->readLineData('form-groups.jsonl', !empty($ids)) as $json) {
            if (null !== $ids && !\in_array($json['uid'], $ids)) {
                continue;
            }

            $group = new FormGroup();
            $group->uid = $json['uid'];
            $group->site = $json['site'] ?? '';
            $group->label = $json['label'];
            $group->order = $json['order'];
            $group->entries = new FormGroupEntriesCollection();

            $entries = $json['entries'] ?? [];
            foreach ($entries as $entryJson) {
                $entry = new FormGroupEntry();
                $entry->formUid = $entryJson['formUid'];
                $entry->order = $entryJson['order'];

                $group->entries->add($entry);
            }

            $collection->add($group);
        }

        return $collection;
    }

    protected function collectLimitedUsers(?array $ids = null): LimitedUsersCollection
    {
        $collection = new LimitedUsersCollection();

        foreach ($this->readLineData('limited-users.jsonl', !empty($ids)) as $json) {
            if (null !== $ids && !\in_array($json['uid'], $ids)) {
                continue;
            }

            $limitedUser = new LimitedUsers();
            $limitedUser->uid = $json['uid'];
            $limitedUser->name = $json['name'];
            $limitedUser->description = $json['description'];
            $limitedUser->settings = (object) $json['settings'];

            $collection->add($limitedUser);
        }

        return $collection;
    }

    protected function collectIntegrations(?array $ids = null): IntegrationCollection
    {
        $collection = new IntegrationCollection();

        foreach ($this->readLineData('integrations.jsonl', !empty($ids)) as $json) {
            if (null !== $ids && !\in_array($json['uid'], $ids)) {
                continue;
            }

            $integration = new Integration();
            $integration->uid = $json['uid'];
            $integration->type = $json['type'];
            $integration->class = $json['class'];
            $integration->name = $json['name'];
            $integration->handle = $json['handle'];
            $integration->enabled = $json['enabled'];
            $integration->metadata = $json['metadata'];

            $type = $this->integrationTypeProvider->getTypeDefinition($integration->class);
            if (!$type) {
                continue;
            }
            $integration->icon = $type->getIconSvg();

            $collection->add($integration);
        }

        return $collection;
    }

    protected function collectNotifications(?array $ids = null): NotificationTemplateCollection
    {
        $collection = new NotificationTemplateCollection();

        foreach ($this->readLineData('notifications.jsonl', !empty($ids)) as $json) {
            if (null !== $ids && !\in_array($json['uid'], $ids)) {
                continue;
            }

            $template = $this->jsonToTemplate($json);

            $collection->add($template);
        }

        return $collection;
    }

    protected function collectPdfTemplates(?array $ids = null): PdfTemplateCollection
    {
        $collection = new PdfTemplateCollection();

        foreach ($this->readLineData('pdf-templates.jsonl', !empty($ids)) as $json) {
            if (null !== $ids && !\in_array($json['uid'], $ids)) {
                continue;
            }

            $template = new PdfTemplate();
            $template->uid = $json['uid'];
            $template->id = $json['id'];

            $template->name = $json['name'];
            $template->description = $json['description'];
            $template->fileName = $json['fileName'];
            $template->body = $json['body'];

            $collection->add($template);
        }

        return $collection;
    }

    protected function collectWrapperTemplates(?array $ids = null): WrapperTemplateCollection
    {
        $collection = new WrapperTemplateCollection();

        foreach ($this->readLineData('wrapper-templates.jsonl', !empty($ids)) as $json) {
            if (null !== $ids && !\in_array($json['uid'], $ids)) {
                continue;
            }

            $template = new WrapperTemplate();
            $template->uid = $json['uid'];
            $template->id = $json['id'];

            $template->name = $json['name'];
            $template->handle = $json['handle'];
            $template->content = $json['content'] ?? '';
            $template->description = $json['description'] ?? '';

            $collection->add($template);
        }

        return $collection;
    }

    protected function collectFormattingTemplates(?array $ids = null): FileTemplateCollection
    {
        return $this->collectFileTemplates('formatting', $ids);
    }

    protected function collectSuccessTemplates(?array $ids = null): FileTemplateCollection
    {
        return $this->collectFileTemplates('success', $ids);
    }

    protected function collectSubmissions(?array $ids = null): FormSubmissionCollection
    {
        $collection = new FormSubmissionCollection();

        $forms = Freeform::getInstance()->forms->getAllForms();
        $formsByUid = [];
        foreach ($forms as $form) {
            $formsByUid[$form->getUid()] = $form->getName();
        }

        $forms = $this->collectForms();
        foreach ($forms as $form) {
            $formsByUid[$form->uid] = $form->name;
        }

        foreach ($this->getSubmissionFiles() as $uid => $file) {
            if (null !== $ids && !\in_array($uid, $ids)) {
                continue;
            }

            $form = $formsByUid[$uid] ?? null;
            if (!$form) {
                continue;
            }

            $formSubmissions = new FormSubmissions();
            $formSubmissions->formUid = $uid;
            $formSubmissions->submissionBatchProcessor = new FileLineProcessor($file);
            $formSubmissions->setProcessor(
                static function (array $json) {
                    $exported = new Submission();
                    $exported->title = $json['title'];
                    $exported->status = $json['status'];

                    foreach ($json['values'] as $key => $value) {
                        $exported->{$key} = $value;
                    }

                    return $exported;
                }
            );

            $collection->add($formSubmissions, $uid);
        }

        return $collection;
    }

    protected function collectSettings(bool $collect): ?Settings
    {
        if (!$collect) {
            return null;
        }

        $path = $this->getPath().'/settings.json';
        if (!file_exists($path)) {
            if ($this->getOption('settings', false)) {
                throw new \RuntimeException('Import file is missing: settings.json');
            }

            return null;
        }

        $content = $this->getFileContents('settings.json');
        $json = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);

        $defaults = $json['defaults'];
        unset($json['defaults']);

        $settings = new Settings($json);
        $settings->defaults = new Defaults($defaults);

        return $settings;
    }

    private function jsonToTemplate(array $json): NotificationTemplate
    {
        $template = new NotificationTemplate();
        $template->uid = $json['uid'];
        $template->id = $json['id'];
        $template->isFile = $json['isFile'];

        $template->name = $json['name'];
        $template->handle = $json['handle'];
        $template->description = $json['description'];

        $template->fromName = $json['fromName'] ?? '{{ app("CraftCms\\\Cms\\\ProjectConfig\\\ProjectConfig").get("email.fromName") }}';
        $template->fromEmail = $json['fromEmail'] ?? '{{ app("CraftCms\\\Cms\\\ProjectConfig\\\ProjectConfig").get("email.fromEmail") }}';
        $template->replyToName = $json['replyToName'] ?? null;
        $template->replyToEmail = $json['replyToEmail'] ?? null;
        $template->cc = $json['cc'] ?? [];
        $template->bcc = $json['bcc'] ?? [];

        $template->includeAttachments = $json['includeAttachments'];
        $template->pdfTemplateIds = $json['pdfTemplateIds'] ?? [];
        $template->wrapperId = $json['wrapperId'] ?? null;

        $template->subject = $json['subject'] ?? '';
        $template->body = $json['body'] ?? '';
        $template->textBody = $json['textBody'] ?? '';
        $template->autoText = $json['autoText'] ?? false;

        return $template;
    }

    /**
     * @return false|resource
     *
     * @throws \Exception
     */
    private function getFile(string $name)
    {
        $path = $this->getPath();

        $filePath = $path.'/'.$name;
        if (!file_exists($filePath)) {
            throw new \RuntimeException('Import file is missing: '.$name);
        }

        $handle = fopen($filePath, 'r');
        if (false === $handle) {
            throw new \RuntimeException('Could not read import file: '.$name);
        }

        return $handle;
    }

    private function getFileContents(string $name): string
    {
        $path = $this->getPath();

        $filePath = $path.'/'.$name;
        if (!file_exists($filePath)) {
            throw new \RuntimeException('Import file is missing: '.$name);
        }

        $content = file_get_contents($filePath);
        if (false === $content) {
            throw new \RuntimeException('Could not read import file: '.$name);
        }

        return $content;
    }

    private function getPath(): string
    {
        $token = $this->getOption('fileToken');
        if (!$token) {
            throw new \Exception('Token is not defined');
        }

        if (null === $this->path) {
            $this->path = app(ImportFileStorage::class)->restore($token);
        }

        if (!is_dir($this->path)) {
            throw new NotFoundHttpException('Import file no longer exists. Please upload it again.');
        }

        return $this->path;
    }

    private function readLineData(string $file, bool $required = false): \Generator
    {
        // Collections can be absent from a valid partial export, but the upload itself must exist.
        $path = $this->getPath();
        if (!file_exists($path.'/'.$file)) {
            if ($required) {
                throw new \RuntimeException('Import file is missing: '.$file);
            }

            return;
        }

        $handle = $this->getFile($file);

        try {
            while (($line = fgets($handle)) !== false) {
                yield json_decode($line, true, 512, \JSON_THROW_ON_ERROR);
            }
        } finally {
            fclose($handle);
        }
    }

    private function getSubmissionFiles(): \Generator
    {
        $path = $this->getPath();

        $files = scandir($path);
        if (false === $files) {
            throw new NotFoundHttpException('Import file no longer exists. Please upload it again.');
        }

        foreach ($files as $file) {
            if (!str_starts_with($file, 'submissions-')) {
                continue;
            }

            $uid = $file;
            $uid = str_replace('submissions-', '', $uid);
            $uid = str_replace('.jsonl', '', $uid);

            yield $uid => $path.'/'.$file;
        }
    }

    private function parseLayout(array $layoutJson): Layout
    {
        $layout = new Layout();
        $layout->uid = $layoutJson['uid'];
        $layout->rows = new RowCollection();

        foreach ($layoutJson['rows'] as $rowJson) {
            $row = new Row();
            $row->uid = $rowJson['uid'];
            $row->fields = new FieldCollection();

            foreach ($rowJson['fields'] as $fieldJson) {
                $field = new Field();
                $field->uid = $fieldJson['uid'];
                $field->name = $fieldJson['name'];
                $field->handle = $fieldJson['handle'];
                $field->type = $fieldJson['type'];
                $field->required = $fieldJson['required'];
                $field->metadata = $fieldJson['metadata'];

                $subLayout = $fieldJson['layout'] ?? null;
                if ($subLayout) {
                    $field->layout = $this->parseLayout($subLayout);
                }

                $row->fields->add($field);
            }

            $layout->rows->add($row);
        }

        return $layout;
    }

    private function collectFileTemplates(string $type, ?array $ids = null): FileTemplateCollection
    {
        $collection = new FileTemplateCollection();

        $root = $this->getPath()."/templates/{$type}/";

        foreach ($this->readLineData("{$type}-templates.jsonl", !empty($ids)) as $json) {
            if (null !== $ids && !\in_array($json['fileName'], $ids)) {
                continue;
            }

            $fileTemplate = new FileTemplate();
            $fileTemplate->name = $json['name'];
            $fileTemplate->fileName = $json['fileName'];
            $fileTemplate->path = TemplatePath::resolve($root, $fileTemplate->fileName);
            if (!is_file($fileTemplate->path)) {
                throw new \RuntimeException('A template listed in the backup is missing.');
            }

            $collection->add($fileTemplate);
        }

        return $collection;
    }
}
