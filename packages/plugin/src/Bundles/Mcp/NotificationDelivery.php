<?php

namespace Solspace\Freeform\Bundles\Mcp;

use craft\helpers\StringHelper;
use craft\helpers\UrlHelper;
use Mcp\Exception\ToolCallException;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationTemplateProvider;
use Solspace\Freeform\Fields\Implementations\EmailField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Rules\Condition;
use Solspace\Freeform\Notifications\Types\Admin\Admin;
use Solspace\Freeform\Notifications\Types\Conditional\Conditional;
use Solspace\Freeform\Notifications\Types\EmailField\EmailField as EmailNotification;
use Solspace\Freeform\Records\Form\FormNotificationRecord;
use Solspace\Freeform\Records\Rules\NotificationRuleRecord;
use Solspace\Freeform\Records\Rules\RuleConditionRecord;
use Solspace\Freeform\Records\Rules\RuleRecord;

final class NotificationDelivery
{
    private const PREFIX = 'freeform:notification-review:';
    private const TTL = 600;
    private const STORED_OPERATORS = [
        ...LayoutTools::OPERATORS,
        Condition::TYPE_GREATER_THAN,
        Condition::TYPE_GREATER_THAN_OR_EQUALS,
        Condition::TYPE_LESS_THAN,
        Condition::TYPE_LESS_THAN_OR_EQUALS,
        Condition::TYPE_STARTS_WITH,
        Condition::TYPE_ENDS_WITH,
        Condition::TYPE_IS_ONE_OF,
        Condition::TYPE_IS_NOT_ONE_OF,
    ];

    public static function conditions(array $conditions, string $combinator): array
    {
        if (!$conditions || !array_is_list($conditions) || \count($conditions) > 50 || !\in_array($combinator, ['and', 'or'], true)) {
            throw new ToolCallException('Choose and/or and provide between one and 50 conditions.');
        }
        $data = [];
        foreach ($conditions as $item) {
            if (!\is_array($item) || !\in_array($item['operator'] ?? null, LayoutTools::OPERATORS, true) || array_diff(array_keys($item), ['field', 'operator', 'value'])) {
                throw new ToolCallException('Use field, operator and value with a supported operator.');
            }
            $operator = $item['operator'];
            $empty = \in_array($operator, [Condition::TYPE_IS_EMPTY, Condition::TYPE_IS_NOT_EMPTY], true);
            $data[] = [
                'field' => Access::text($item['field'] ?? null, 255, true),
                'operator' => $operator,
                'value' => $empty ? '' : Access::text($item['value'] ?? null, 500, true),
            ];
        }

        return $data;
    }

    public static function saveRule(Form $form, FormNotificationRecord $record, array $conditions, string $combinator): RuleRecord
    {
        self::requirePro();
        $data = self::conditions($conditions, $combinator);
        $rule = new RuleRecord();
        $rule->uid = StringHelper::UUID();
        if (!$record->isNewRecord) {
            $link = NotificationRuleRecord::findOne(['notificationId' => $record->id]);
            if (!$link?->send || !$link->rule || $link->rule->uid !== (JsonHelper::decode($record->metadata)->rule ?? null)) {
                throw new ToolCallException('Edit this rule in the builder.');
            }
            $rule = $link->rule;
        }
        $rule->combinator = $combinator;
        if (!$rule->save()) {
            throw new ToolCallException('Could not save the notification rule.');
        }
        RuleConditionRecord::deleteAll(['ruleId' => $rule->id]);
        foreach ($data as $item) {
            $condition = new RuleConditionRecord();
            $condition->uid = StringHelper::UUID();
            $condition->ruleId = $rule->id;
            $condition->fieldId = LayoutTools::field($form, $item['field'])->id;
            $condition->operator = $item['operator'];
            $condition->value = $item['value'];
            if (!$condition->save()) {
                throw new ToolCallException('Could not save the notification condition.');
            }
        }

        return $rule;
    }

    public static function attach(FormNotificationRecord $record, RuleRecord $rule): void
    {
        $link = new NotificationRuleRecord();
        $link->id = $rule->id;
        $link->notificationId = $record->id;
        $link->send = true;
        if (!$link->save()) {
            throw new ToolCallException('Could not attach the notification rule.');
        }
    }

    public static function find(Form $form, string $uid): FormNotificationRecord
    {
        self::authorize($form);
        $record = FormNotificationRecord::findOne(['formId' => $form->getId(), 'uid' => $uid]);
        if (!$record || !\in_array($record->class, [Admin::class, EmailNotification::class, Conditional::class], true)) {
            throw new ToolCallException('Choose an existing team, conditional or email field notification on this form.');
        }
        Access::requireEditorOption('notifications.tab.'.$record->class);
        if (Conditional::class === $record->class) {
            self::requirePro();
        }

        return $record;
    }

    public static function listing(Form $form): array
    {
        self::authorize($form);
        $checker = \Craft::$container->get(LimitedUserChecker::class);
        $notifications = [];
        foreach (FormNotificationRecord::findAll(['formId' => $form->getId()]) as $record) {
            if ($checker->can('notifications.tab.'.$record->class)) {
                $notifications[] = self::describe($form, $record);
            }
        }

        return compact('notifications');
    }

    public static function request(string $form, string $site, string $notification, bool $enabled): array
    {
        return Access::run(Freeform::PERMISSION_FORMS_ACCESS, static function () use ($form, $site, $notification, $enabled): array {
            $target = Access::form($form, Access::site($site));
            $record = self::find($target, $notification);
            [$impact, $revision] = self::inspect($target, $record, $enabled);
            $token = bin2hex(random_bytes(32));
            $userId = \Craft::$app->getUser()->getId();
            $confirmationRequired = SecurityPolicy::requiresDestructiveConfirmation();
            $review = compact('form', 'site', 'notification', 'enabled', 'revision', 'userId', 'confirmationRequired');
            if (!\Craft::$app->getCache()->set(self::PREFIX.$token, $review, self::TTL)) {
                throw new ToolCallException('Could not create the private Craft review link.');
            }

            return $impact + [
                'status' => $confirmationRequired ? 'confirmation_required' : 'ready_for_change',
                'confirmationRequired' => $confirmationRequired,
                'expiresInSeconds' => self::TTL,
                'reviewUrl' => UrlHelper::cpUrl('freeform/forms/mcp-notification', ['review' => $token]),
                'instructions' => $confirmationRequired ? 'Show the user the Craft review link for approval.' : 'Explain the delivery change and obtain confirmation before calling freeform.notifications.apply-delivery.',
            ] + ($confirmationRequired ? [] : ['reviewId' => $token]);
        });
    }

    public static function review(string $token, bool $confirm = false, bool $viaMcp = false): array
    {
        $cache = \Craft::$app->getCache();
        $key = self::PREFIX.$token;
        $review = preg_match('/^[a-f0-9]{64}$/D', $token) ? $cache->get($key) : false;
        if (!$review || $review['userId'] !== \Craft::$app->getUser()->getId()) {
            throw new ToolCallException('Request a fresh review with the same Craft account.');
        }
        $inspect = static function (Form $target) use ($cache, $key, $review, $confirm, $viaMcp): array {
            $record = self::find($target, $review['notification']);
            [$impact, $revision] = self::inspect($target, $record, $review['enabled']);
            if ($revision !== $review['revision']) {
                throw new ToolCallException('Delivery settings changed. Request a fresh review.');
            }
            if (!$confirm) {
                return $impact;
            }
            if ($viaMcp && ($review['confirmationRequired'] || SecurityPolicy::requiresDestructiveConfirmation())) {
                throw new ToolCallException('Approve this delivery change in Craft.');
            }
            if (!$cache->delete($key)) {
                throw new ToolCallException('This review expired. Request a new review.');
            }
            $record->enabled = $review['enabled'];
            if (!$record->save(false, ['enabled', 'dateUpdated'])) {
                throw new ToolCallException('Could not change delivery.');
            }

            return ['status' => 'applied', 'enabled' => $record->enabled] + $impact;
        };
        if ($confirm) {
            return Access::editForm($review['form'], $review['site'], $inspect);
        }

        return Access::run(Freeform::PERMISSION_FORMS_ACCESS, static fn () => $inspect(Access::form($review['form'], Access::site($review['site']))));
    }

    private static function authorize(Form $form): void
    {
        Access::requireAllFormSites($form);
        Access::requireEditorOption('notifications.tab');
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS)) {
            throw new ToolCallException('You do not have permission to configure notifications.');
        }
    }

    private static function requirePro(): void
    {
        if (!Freeform::getInstance()->edition()->is(Freeform::EDITION_PRO)) {
            throw new ToolCallException('Conditional notifications require Freeform Pro.');
        }
    }

    private static function describe(Form $form, FormNotificationRecord $record): array
    {
        $meta = JsonHelper::decode($record->metadata);
        $result = [
            'notification' => $record->uid,
            'name' => $meta->name ?? '',
            'type' => StringHelper::afterLast($record->class, '\\'),
            'enabled' => (bool) $record->enabled,
            'templateId' => (string) ($meta->template ?? ''),
        ];
        if (EmailNotification::class === $record->class) {
            $field = $form->getLayout()->getFields()->get($meta->field ?? '');
            $result['emailField'] = $field instanceof EmailField ? $field->getHandle() : null;
        }
        if (\in_array($record->class, [Admin::class, Conditional::class], true)) {
            $result['recipients'] = array_column((array) ($meta->recipients ?? []), 'email');
        }
        if (Conditional::class === $record->class) {
            $link = NotificationRuleRecord::findOne(['notificationId' => $record->id]);
            $rule = $link?->rule;
            $result['sendWhenMatched'] = (bool) $link?->send;
            $result['combinator'] = $rule?->combinator;
            $result['conditions'] = [];
            if ($rule && $rule->uid === ($meta->rule ?? null)) {
                foreach ($rule->conditions as $condition) {
                    $field = $condition->field;
                    $result['conditions'][] = [
                        'field' => $field && (int) $field->formId === $form->getId() ? (JsonHelper::decode($field->metadata)->handle ?? null) : null,
                        'operator' => $condition->operator,
                        'value' => $condition->value,
                    ];
                }
            }
        }

        return $result;
    }

    private static function inspect(Form $target, FormNotificationRecord $record, bool $enabled): array
    {
        $impact = self::describe($target, $record) + [
            'formId' => $target->getId(),
            'form' => $target->getHandle(),
            'requestedEnabled' => $enabled,
        ];
        $template = null;
        if ($enabled) {
            $template = \Craft::$container->get(NotificationTemplateProvider::class)->getNotificationTemplate($impact['templateId']);
            if (!$template || ($template->getFormId() && $template->getFormId() !== $target->getId())) {
                throw new ToolCallException('Choose a valid notification template for this form before enabling delivery.');
            }
            $impact['cc'] = $template->cc;
            $impact['bcc'] = $template->bcc;
            if (Conditional::class === $record->class) {
                self::validateStoredRule($target, $impact['conditions'], $impact['combinator']);
            }
            if (EmailNotification::class === $record->class) {
                if (!$impact['emailField']) {
                    throw new ToolCallException('Choose a valid email field before enabling delivery.');
                }
            } elseif (!$impact['recipients'] || array_filter($impact['recipients'], static fn ($email) => !filter_var($email, \FILTER_VALIDATE_EMAIL))) {
                throw new ToolCallException('Check the recipients in the builder before enabling delivery.');
            }
        }

        return [$impact, hash('sha256', json_encode([$impact, $record->metadata, $record->dateUpdated, $template], \JSON_THROW_ON_ERROR))];
    }

    private static function validateStoredRule(Form $form, array $conditions, ?string $combinator): void
    {
        if (!$conditions || !\in_array($combinator, ['and', 'or'], true)) {
            throw new ToolCallException('Check the existing notification rule in the builder before enabling delivery.');
        }

        foreach ($conditions as $condition) {
            if (null === $condition['field'] || !$form->get($condition['field']) || !\in_array($condition['operator'], self::STORED_OPERATORS, true)) {
                throw new ToolCallException('Check the existing notification rule in the builder before enabling delivery.');
            }
        }
    }
}
