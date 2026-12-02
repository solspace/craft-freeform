<?php

namespace Solspace\Freeform\Library\Diagnostics;

use craft\db\Connection;
use craft\db\Query;
use craft\helpers\App;
use Solspace\Freeform\Fields\Interfaces\OptionsInterface;
use Solspace\Freeform\Fields\Interfaces\RecipientInterface;
use Solspace\Freeform\Fields\Properties\Options\Elements\Types\BaseOptionProvider;
use Solspace\Freeform\Fields\Properties\Options\Elements\Types\Users\Users;
use Solspace\Freeform\Fields\Properties\Options\OptionsConfigurationInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Templates\NotificationTemplateConfiguration;
use Solspace\Freeform\Notifications\Types\Admin\Admin;
use Solspace\Freeform\Notifications\Types\Conditional\Conditional;
use Solspace\Freeform\Notifications\Types\Dynamic\Dynamic;
use Solspace\Freeform\Notifications\Types\EmailField\EmailField;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use Twig\Token;

/**
 * Static configuration checks only: never renders Twig or sends a notification.
 */
class NotificationReadinessScan
{
    private \Closure $loadTemplate;
    private \Closure $elementFieldExists;

    public function __construct(
        private Connection $db,
        ?\Closure $loadTemplate = null,
        ?\Closure $elementFieldExists = null,
        private NotificationTemplateConfiguration $configuration = new NotificationTemplateConfiguration(),
    ) {
        $this->loadTemplate = $loadTemplate ?? \Closure::fromCallable([$this, 'loadTemplate']);
        $this->elementFieldExists = $elementFieldExists ?? static function (string $value): bool {
            $fields = \Craft::$app->getFields();

            return null !== (ctype_digit($value) ? $fields->getFieldById((int) $value) : $fields->getFieldByHandle($value));
        };
    }

    public function getTasks(): array
    {
        return (new Query())->select(['notification.*', 'form.name AS formName'])
            ->from('{{%freeform_forms_notifications}} notification')
            ->innerJoin('{{%freeform_forms}} form', '[[form.id]] = [[notification.formId]]')
            ->where(['notification.enabled' => true, 'form.dateArchived' => null])
            ->orderBy(['notification.id' => \SORT_ASC])->all($this->db)
        ;
    }

    public function scanTask(array $task, int $cursor = 0, ?int $maxId = null, int $offset = 0): array
    {
        $result = ['cursor' => 0, 'maxId' => null, 'offset' => 0, 'scanned' => 1, 'complete' => true, 'results' => []];

        try {
            $fields = (new Query())->select(['field.uid', 'field.type', 'field.metadata'])->from('{{%freeform_forms_fields}} field')
                ->innerJoin('{{%freeform_forms_rows}} row', '[[row.id]] = [[field.rowId]]')
                ->where(['field.formId' => $task['formId']])->indexBy('uid')->all($this->db)
            ;
            $ruleExists = $task['class'] !== Conditional::class || (new Query())
                ->select(['rule.id'])->from('{{%freeform_rules_notifications}} notificationRule')
                ->innerJoin('{{%freeform_rules}} rule', '[[rule.id]] = [[notificationRule.id]]')
                ->innerJoin('{{%freeform_forms_notifications}} owner', '[[owner.id]] = [[notificationRule.notificationId]]')
                ->where(['owner.formId' => $task['formId'], 'rule.uid' => $this->metadata($task)['rule'] ?? null])
                ->limit(1)->scalar($this->db)
            ;
            $result['results'] = $this->check($task, $fields, $ruleExists);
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
            foreach (['fromName' => 'From Name', 'fromEmail' => 'From Email'] as $field => $setting) {
                $value = $template[$field] ?? '';
                if ('' === trim($value)) {
                    $addTemplate('fromEmail' === $field ? 'Notification template “{template}” has no sender email.' : 'Notification template “{template}” has no sender name.', params: $params);
                } elseif (preg_match('/\A\$(?:\w+|\{\w+\})\z/', trim($value))) {
                    $this->checkSenderReference($notification, $field, $value, $addTemplate, $params + ['setting' => $setting]);
                } elseif ('fromEmail' === $field && !$this->isTemplate($value) && !filter_var(trim($value), \FILTER_VALIDATE_EMAIL)) {
                    $addTemplate('Notification template “{template}” has an invalid sender email: “{value}”.', params: $params + ['value' => $value]);
                }
            }

            foreach (['bodyHtml' => 'HTML Body', 'bodyText' => 'Plain-Text Body'] as $field => $setting) {
                if ('bodyText' === $field && !empty($template['autoText'])) {
                    continue;
                }
                $layouts = null;
                $seen = [];
                $this->checkLayoutReferences($template[$field] ?? '', $addTemplate, $params + ['setting' => $setting], $layouts, $seen);
            }
        }

        return $issues;
    }

    private function checkSenderReference(array $notification, string $field, string $reference, \Closure $add, array $params): void
    {
        $sites = \Craft::$app->getSites()->getAllSites();
        if (isset($notification['formId'])) {
            $formSites = (new Query())->select('siteId')->from('{{%freeform_forms_sites}}')
                ->where(['formId' => $notification['formId']])->all($this->db)
            ;
            if ($formSites) {
                $siteIds = array_map('intval', array_column($formSites, 'siteId'));
                $sites = array_filter($sites, static fn ($site) => \in_array($site->id, $siteIds, true));
            }
        }

        $mailSettings = App::mailSettings();
        foreach ($sites as $site) {
            $systemValue = $mailSettings->siteOverrides[$site->uid][$field] ?? $mailSettings->{$field};
            $resolved = str_starts_with($reference, '$') ? $this->configuration->resolveSenderReference($field, $reference, $systemValue) : null;
            $details = $params + ['value' => $reference, 'site' => $site->name];
            if (null === $resolved) {
                $add('Notification template “{template}” uses unregistered sender reference “{value}” in “{setting}” for site “{site}”. Register it under notificationTemplates.senderAliases in config/freeform.php or use the configured sender.', params: $details);
            } elseif ('' === $resolved || ('fromEmail' === $field && !filter_var($resolved, \FILTER_VALIDATE_EMAIL))) {
                $add('Notification template “{template}” uses sender reference “{value}” in “{setting}” for site “{site}”, but it does not resolve to a valid value. Check the configured sender or environment variable.', params: $details);
            }
        }
    }

    private function checkLayoutReferences(string $source, \Closure $add, array $params, ?array &$layouts, array &$seen): void
    {
        if (!preg_match('/{%[-~]?\s*extends\b/', $source)) {
            return;
        }

        try {
            $tokens = (new Environment(new ArrayLoader()))->tokenize(new Source($source, 'notification body'));
        } catch (SyntaxError) {
            $add('Notification template “{template}” has invalid Twig in “{setting}”. Check the layout reference in the template editor.', true, $params);

            return;
        }

        while (!$tokens->isEOF()) {
            if (!$tokens->next()->test(Token::BLOCK_START_TYPE) || !$tokens->nextIf(Token::NAME_TYPE, 'extends')) {
                continue;
            }
            if (!$tokens->test(Token::STRING_TYPE) || !$tokens->look()->test(Token::BLOCK_END_TYPE)) {
                $add('Notification template “{template}” selects a Twig layout dynamically in “{setting}”. Verify that each possible layout or its email layout directory is registered in config/freeform.php.', true, $params);

                continue;
            }

            $name = $tokens->next()->getValue();
            if (isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;
            $layouts ??= $this->configuration->getLayouts();
            if (!isset($layouts[$name])) {
                $add('Notification template “{template}” uses unavailable Twig layout “{layout}” in “{setting}”. Register the layout under notificationTemplates.layouts or its email layout directory under notificationTemplates.layoutDirectories in config/freeform.php. Make sure the file is readable.', params: $params + ['layout' => $name]);

                continue;
            }
            $this->checkLayoutReferences($layouts[$name], $add, $params, $layouts, $seen);
        }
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
        $email = App::parseEnv(trim($value));

        return \is_string($email) && false !== filter_var(trim($email), \FILTER_VALIDATE_EMAIL);
    }

    private function loadTemplate(int|string $identifier): array|false
    {
        if (is_numeric($identifier)) {
            return (new Query())->from('{{%freeform_notification_templates}}')->where(['id' => $identifier])->one($this->db);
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

            return $template + NotificationTemplate::getFileBodies($content);
        }

        return false;
    }
}
