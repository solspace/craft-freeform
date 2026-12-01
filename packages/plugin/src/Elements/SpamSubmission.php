<?php

namespace Solspace\Freeform\Elements;

use craft\elements\actions\Restore;
use craft\helpers\UrlHelper;
use Solspace\Freeform\Elements\Actions\AllowSpamAction;
use Solspace\Freeform\Elements\Actions\DeleteAllSubmissionsAction;
use Solspace\Freeform\Elements\Actions\DeleteSubmissionAction;
use Solspace\Freeform\Elements\Db\SubmissionQuery;
use Solspace\Freeform\Freeform;

class SpamSubmission extends Submission
{
    public static function find(): SubmissionQuery
    {
        return (new SubmissionQuery(self::class))->isSpam(true);
    }

    public static function displayName(): string
    {
        return Freeform::t('Submission');
    }

    public static function refHandle(): ?string
    {
        return 'spam';
    }

    public static function sortOptions(): array
    {
        $attributes = parent::sortOptions();
        unset($attributes['spamReasons'], $attributes['spamActions']);

        return $attributes;
    }

    public function getCpEditUrl(): ?string
    {
        return $this->getIsEditable() ? UrlHelper::cpUrl('freeform/spam/'.$this->id) : false;
    }

    protected static function defineTableAttributes(): array
    {
        $attributes = parent::defineTableAttributes();
        unset($attributes['replyStatus']);

        return ['spamActions' => ['label' => Freeform::t('Actions')]] + $attributes;
    }

    protected static function defineDefaultTableAttributes(string $source): array
    {
        return ['spamActions', ...array_diff(parent::defineDefaultTableAttributes($source), ['replyStatus'])];
    }

    protected function tableAttributeHtml(string $attribute): string
    {
        return 'spamActions' === $attribute ? $this->spamActionsHtml() : parent::tableAttributeHtml($attribute);
    }

    protected function attributeHtml(string $attribute): string
    {
        return 'spamActions' === $attribute ? $this->spamActionsHtml() : parent::attributeHtml($attribute);
    }

    protected static function defineActions(?string $source = null): array
    {
        if ('*' === $source) {
            $message = Freeform::t('Are you sure you want to delete all submissions?');
        } else {
            $message = Freeform::t('Are you sure you want to delete all submissions for this form?');
        }

        $actions = [
            \Craft::$app->elements->createAction(
                [
                    'type' => AllowSpamAction::class,
                    'confirmationMessage' => Freeform::t('Are you sure you want allow the selected spam submissions?'),
                    'successMessage' => Freeform::t('Submissions no longer marked as spam.'),
                ]
            ),
            \Craft::$app->elements->createAction(
                [
                    'type' => DeleteSubmissionAction::class,
                    'confirmationMessage' => Freeform::t('Are you sure you want to delete the selected submissions?'),
                    'successMessage' => Freeform::t('Submissions deleted.'),
                ]
            ),
            \Craft::$app->elements->createAction(
                [
                    'type' => DeleteAllSubmissionsAction::class,
                    'confirmationMessage' => $message,
                    'successMessage' => Freeform::t('Submissions deleted.'),
                ]
            ),
        ];

        $actions[] = \Craft::$app->elements->createAction([
            'type' => Restore::class,
            'successMessage' => \Craft::t('app', 'Submissions restored.'),
            'partialSuccessMessage' => \Craft::t('app', 'Some submissions restored.'),
            'failMessage' => \Craft::t('app', 'Submissions not restored.'),
        ]);

        return $actions;
    }

    private function spamActionsHtml(): string
    {
        if (!$this->isSpam || $this->isHidden || $this->trashed || !$this->getIsEditable()) {
            return '';
        }

        return \Craft::$app->getView()->renderTemplate('freeform/spam/_actions', ['submission' => $this]);
    }
}
