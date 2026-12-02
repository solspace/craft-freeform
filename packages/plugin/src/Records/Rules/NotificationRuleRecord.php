<?php

namespace Solspace\Freeform\Records\Rules;

use Solspace\Freeform\Records\Form\FormNotificationRecord;

/**
 * @property int                    $id
 * @property int                    $notificationId
 * @property bool                   $send
 * @property \DateTime              $dateCreated
 * @property \DateTime              $dateUpdated
 * @property string                 $uid
 * @property RuleRecord             $rule
 * @property FormNotificationRecord $notification
 */
class NotificationRuleRecord extends RuleRecord
{
    public const TABLE = '{{%freeform_rules_notifications}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    /**
     * @return self[]
     */
    public static function getExistingRules(int $formId): array
    {
        /** @var NotificationRuleRecord[] $records */
        $records = self::find()
            ->select(['fr.*'])
            ->from(self::TABLE.' fr')
            ->innerJoin(RuleRecord::TABLE.' r', '[[fr.id]] = [[r.id]]')
            ->innerJoin(FormNotificationRecord::TABLE.' fn', '[[fr.notificationId]] = [[fn.id]]')
            ->where(['fn.formId' => $formId])
            ->with('rule.conditions.field', 'notification')
            ->indexBy('id')
            ->all()
        ;

        $indexed = [];
        foreach ($records as $record) {
            $indexed[$record->rule->uid] = $record;
        }

        return $indexed;
    }

    public function getRule(): mixed
    {
        return $this->hasOne(RuleRecord::class, ['id' => 'id']);
    }

    public function getNotification(): mixed
    {
        return $this->hasOne(FormNotificationRecord::class, ['id' => 'notificationId']);
    }

    public function rules(): array
    {
        return [
            [['notificationId'], 'required'],
        ];
    }

    public function safeAttributes(): array
    {
        return [
            'notificationId',
            'send',
        ];
    }
}
