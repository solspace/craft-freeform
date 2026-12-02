<?php

namespace Solspace\Freeform\Library\Diagnostics;

use CraftCms\Cms\Support\Env;
use CraftCms\Cms\Support\Facades\Fields;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Fields\Interfaces\OptionsInterface;
use Solspace\Freeform\Fields\Interfaces\RecipientInterface;
use Solspace\Freeform\Fields\Properties\Options\Elements\Types\BaseOptionProvider;
use Solspace\Freeform\Fields\Properties\Options\Elements\Types\Users\Users;
use Solspace\Freeform\Fields\Properties\Options\OptionsConfigurationInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Notifications\Types\Admin\Admin;
use Solspace\Freeform\Notifications\Types\Conditional\Conditional;
use Solspace\Freeform\Notifications\Types\Dynamic\Dynamic;
use Solspace\Freeform\Notifications\Types\EmailField\EmailField;

/**
 * Static configuration checks only: never renders Twig or sends a notification.
 *
 * Illuminate DB (no Yii Connection / craft\db\Query).
 */
class NotificationReadinessScan
{
    private \Closure $loadTemplate;
    private \Closure $elementFieldExists;

    public function __construct(?\Closure $loadTemplate = null, ?\Closure $elementFieldExists = null)
    {
        $this->loadTemplate = $loadTemplate ?? \Closure::fromCallable([$this, 'loadTemplate']);
        $this->elementFieldExists = $elementFieldExists ?? static function (string $value): bool {
            return null !== (ctype_digit($value) ? Fields::getFieldById((int) $value) : Fields::getFieldByHandle($value));
        };
    }

    public function getTasks(): array
    {
        return DB::table('freeform_forms_notifications as notification')
            ->select(['notification.*', 'form.name as formName'])
            ->join('freeform_forms as form', 'form.id', '=', 'notification.formId')
            ->where('notification.enabled', true)
            ->whereNull('form.dateArchived')
            ->orderBy('notification.id')
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all()
        ;
    }

    public function scanTask(array $task, int $cursor = 0, ?int $maxId = null, int $offset = 0): array
    {
        $result = ['cursor' => 0, 'maxId' => null, 'offset' => 0, 'scanned' => 1, 'complete' => true, 'results' => []];

        try {
            $fields = DB::table('freeform_forms_fields as field')
                ->select(['field.uid', 'field.type', 'field.metadata'])
                ->join('freeform_forms_rows as row', 'row.id', '=', 'field.rowId')
                ->where('field.formId', $task['formId'])
                ->get()
                ->keyBy('uid')
                ->map(static fn ($row) => (array) $row)
                ->all()
            ;
            $ruleExists = $task['class'] !== Conditional::class || null !== DB::table('freeform_rules_notifications as notificationRule')
                ->join('freeform_rules as rule', 'rule.id', '=', 'notificationRule.id')
                ->join('freeform_forms_notifications as owner', 'owner.id', '=', 'notificationRule.notificationId')
                ->where('owner.formId', $task['formId'])
                ->where('rule.uid', $this->metadata($task)['rule'] ?? null)
                ->value('rule.id')
            ;
            $result['results'] = $this->check($task, $fields, (bool) $ruleExists);
        } catch (\Throwable) {
            $result['results'][] = ['message' => 'The notification configuration could not be checked.', 'skipped' => true];
        }
        $metadata = json_decode($task['metadata'], true);
        $name = \is_array($metadata) ? ($metadata['name'] ?? null) : null;
        foreach ($result['results'] as &$issue) {
            $issue['context'] = ['form' => $task['formName'], 'formId' => (int) $task['formId'], 'notification' => (string) $task['id']];
            if (\is_string($name) && '' !== trim($name)) {
                $issue['context']['notificationName'] = $name;
            }
        }

        return $result;
    }

    /** Check the saved configuration without constructing notification objects. */
    public function check(array $notification, array $fields, bool $ruleExists = true): array
    {
        $issues = [];
        $add = static function (string $message, bool $skipped = false, array $params = [], ?array $template = null) use (&$issues): void {
            $issues[] = ['message' => $message, 'skipped' => $skipped, 'params' => $params];
            if (null !== $template) {
                $issues[array_key_last($issues)]['template'] = $template;
            }
        };
        $class = $notification['class'];
        if (!\in_array($class, [Admin::class, Conditional::class, EmailField::class, Dynamic::class], true)) {
            $add('This custom notification type requires a manual configuration check.', true);

            return $issues;
        }
        $metadata = $this->metadata($notification);
        $templates = [$metadata['template'] ?? null];
        if (\in_array($class, [Admin::class, Conditional::class], true)) {
            $this->checkRecipients($metadata['recipients'] ?? [], $add, true);
        } elseif ($class === EmailField::class || $class === Dynamic::class) {
            $field = $fields[$metadata['field'] ?? ''] ?? null;
            $type = $field['type'] ?? null;
            $interface = $class === EmailField::class ? RecipientInterface::class : OptionsInterface::class;
            if (!$type || !is_a($type, $interface, true)) {
                $add('The selected recipient field is missing or has an incompatible type.');
            }
            if ($class === Dynamic::class) {
                $recipients = $metadata['recipients'] ?? [];
                $mappings = $metadata['recipientMapping'] ?? [];
                if (!$recipients && !array_filter($mappings, static fn ($mapping) => !empty($mapping['recipients']))
                    && !$this->hasEmailOptionValues($field, $mappings)) {
                    $add('No recipients or recipient mappings are configured.');
                }
                $this->checkRecipients($recipients, $add, false);
                foreach ($mappings as $mapping) {
                    if (!empty($mapping['template'])) {
                        $templates[] = $mapping['template'];
                    }
                    $this->checkRecipients($mapping['recipients'] ?? [], $add, false);
                }
            }
        }
        if ($class === Conditional::class && (!$ruleExists || empty($metadata['rule']))) {
            $add('The selected notification rule no longer exists.');
        }
        foreach (array_unique($templates, \SORT_REGULAR) as $identifier) {
            if (null === $identifier || '' === $identifier) {
                $add('No notification template is selected.');

                continue;
            }
            $template = ($this->loadTemplate)($identifier);
            $target = ['id' => (string) $identifier, 'formId' => (int) ($template['formId'] ?? 0), 'exists' => $template && empty($template['unreadable'])];
            $addTemplate = static fn (string $message, bool $skipped = false, array $params = []) => $add($message, $skipped, $params, $target);
            if (!$template) {
                $addTemplate('Notification template “{template}” no longer exists.', params: ['template' => (string) $identifier]);

                continue;
            }
            if (!empty($template['unreadable'])) {
                $addTemplate('Notification template “{template}” could not be read.', true, ['template' => (string) $identifier]);

                continue;
            }
            $params = ['template' => !empty($template['name']) ? $template['name'] : (string) $identifier];
            if ('' === trim($template['subject'] ?? '')) {
                $addTemplate('Notification template “{template}” has no subject.', params: $params);
            }
            if ('' === trim($template['fromName'] ?? '')) {
                $addTemplate('Notification template “{template}” has no sender name.', params: $params);
            }
            if ('' === trim($template['fromEmail'] ?? '')) {
                $addTemplate('Notification template “{template}” has no sender email.', params: $params);
            } elseif (!$this->isValidEmail($template['fromEmail'])) {
                $addTemplate('Notification template “{template}” has an invalid sender email: “{value}”.', params: $params + ['value' => $template['fromEmail']]);
            }
        }

        return $issues;
    }

    private function metadata(array $notification): array
    {
        $metadata = json_decode($notification['metadata'], true, flags: \JSON_THROW_ON_ERROR);
        if (!\is_array($metadata)) {
            throw new \UnexpectedValueException('Invalid notification metadata.');
        }

        return $metadata;
    }

    private function checkRecipients(array $recipients, \Closure $add, bool $required): void
    {
        if ($required && !$recipients) {
            $add('No notification recipients are configured.');
        }
        foreach (array_values($recipients) as $index => $recipient) {
            $value = $recipient['email'] ?? '';
            $email = trim($value);
            if ('' === $email) {
                $add('Recipient {recipient} has an empty email.', params: ['recipient' => $index + 1]);
            } elseif (!$this->isValidEmail($email)) {
                $add('Recipient {recipient} has an invalid email: “{value}”.', params: ['recipient' => $index + 1, 'value' => $value]);
            }
        }
    }

    private function isTemplate(string $value): bool
    {
        return str_contains($value, '{{') || str_contains($value, '{%');
    }

    private function hasEmailOptionValues(?array $field, array $mappings): bool
    {
        if (!$field || !is_a($field['type'], OptionsInterface::class, true)) {
            return false;
        }

        // DynamicRecipients uses a selected email value when no explicit
        // recipients are configured. The builder displays these fallback values
        // without saving them as recipient mappings.
        foreach ($mappings as $mapping) {
            if (filter_var($mapping['value'] ?? '', \FILTER_VALIDATE_EMAIL)) {
                return true;
            }
        }

        $metadata = $this->metadata($field + ['metadata' => '{}']);
        $configuration = $metadata['optionConfiguration'] ?? [];
        $source = $configuration['source'] ?? OptionsConfigurationInterface::SOURCE_CUSTOM;
        if (OptionsConfigurationInterface::SOURCE_CUSTOM === $source) {
            foreach ($configuration['options'] ?? [] as $option) {
                if (empty($option['optgroup']) && filter_var($option['value'] ?? '', \FILTER_VALIDATE_EMAIL)) {
                    return true;
                }
            }

            return false;
        }
        if (OptionsConfigurationInterface::SOURCE_ELEMENTS !== $source) {
            return false;
        }

        $type = $configuration['typeClass'] ?? '';
        $value = (string) ($configuration['properties']['value'] ?? 'id');
        if (!is_a($type, BaseOptionProvider::class, true) || '' === $value) {
            return false;
        }
        if (is_a($type, Users::class, true) && 'email' === $value) {
            return true;
        }

        // An existing custom value field can supply email strings (including
        // entry Email or Plain Text fields). This static check does not query
        // element content or attempt to validate every generated recipient.
        return ($this->elementFieldExists)($value);
    }

    private function isValidEmail(string $value): bool
    {
        if ($this->isTemplate($value)) {
            return true;
        }

        // Resolve any Craft environment reference, as the mailer does. Findings
        // retain the configured reference, never the resolved environment value.
        $email = Env::parse(trim($value));

        return \is_string($email) && false !== filter_var(trim($email), \FILTER_VALIDATE_EMAIL);
    }

    private function loadTemplate(int|string $identifier): array|false
    {
        if (is_numeric($identifier)) {
            $row = DB::table('freeform_notification_templates')->where('id', $identifier)->first();

            return $row ? (array) $row : false;
        }

        // Use the same filename lookup as NotificationFilesService, but do not
        // instantiate a template: that can evaluate Twig in PDF attachment metadata.
        $settings = Freeform::getInstance()->settings->getSettingsModel();
        $directory = $settings->getAbsoluteEmailTemplateDirectory();
        if (!$directory || !is_readable($directory)) {
            return ['unreadable' => true];
        }
        foreach ($settings->listTemplatesInEmailTemplateDirectory() as $path => $name) {
            if ($name !== $identifier) {
                continue;
            }
            if (!is_readable($path)) {
                return ['unreadable' => true];
            }
            $content = file_get_contents($path);
            if (false === $content) {
                return ['unreadable' => true];
            }
            $template = [];
            foreach (['templateName', 'subject', 'fromName', 'fromEmail'] as $key) {
                preg_match(str_replace('__KEY__', $key, NotificationTemplate::METADATA_PATTERN), $content, $matches);
                $template[$key] = trim($matches[1] ?? '');
            }

            $template['name'] = $template['templateName'] ?: $identifier;

            return $template;
        }

        return false;
    }
}
