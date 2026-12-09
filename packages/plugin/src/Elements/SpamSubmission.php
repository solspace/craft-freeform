<?php

namespace Solspace\Freeform\Elements;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Element\Actions\Restore;
use CraftCms\Cms\Support\Url;
use Solspace\Freeform\Elements\Actions\AllowSpamAction;
use Solspace\Freeform\Elements\Actions\DeleteAllSubmissionsAction;
use Solspace\Freeform\Elements\Actions\DeleteSubmissionAction;
use Solspace\Freeform\Elements\Db\SubmissionQuery;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\DataObjects\SpamReason;

use function CraftCms\Cms\template;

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
        return $this->getIsEditable() ? Url::cpUrl('freeform/spam/'.$this->id) : false;
    }

    protected static function defineSources(?string $context = null): array
    {
        $sources = parent::defineSources($context);
        if (version_compare(Cms::version(), '6.0.0-dev', '<')) {
            return $sources;
        }

        $reason = request()->query('spamReason');
        if (!\is_string($reason) || !\in_array($reason, SpamReason::getReasons(), true)) {
            return $sources;
        }

        foreach ($sources as &$source) {
            if (isset($source['criteria'])) {
                $source['criteria']['spamReason'] = $reason;
            }
        }

        return $sources;
    }

    protected static function defineTableAttributes(): array
    {
        return ['spamActions' => ['label' => Freeform::t('Actions')]] + parent::defineTableAttributes();
    }

    protected static function defineDefaultTableAttributes(string $source): array
    {
        return ['spamActions', ...parent::defineDefaultTableAttributes($source)];
    }

    protected static function supportsReplyStatusColumn(): bool
    {
        return false;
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

        // Actions are returned as configs; the native element index creates them with the element type.
        $actions = [
            [
                'type' => AllowSpamAction::class,
                'confirmationMessage' => Freeform::t('Are you sure you want allow the selected spam submissions?'),
                'successMessage' => Freeform::t('Submissions no longer marked as spam.'),
            ],
            [
                'type' => DeleteSubmissionAction::class,
                'confirmationMessage' => Freeform::t('Are you sure you want to delete the selected submissions?'),
                'successMessage' => Freeform::t('Submissions deleted.'),
            ],
            [
                'type' => DeleteAllSubmissionsAction::class,
                'confirmationMessage' => $message,
                'successMessage' => Freeform::t('Submissions deleted.'),
            ],
        ];

        // Native Restore defaults its messages from the pluralized display names.
        $actions[] = ['type' => Restore::class];

        return $actions;
    }

    private function spamActionsHtml(): string
    {
        if (!$this->isSpam || $this->isHidden || $this->trashed || !$this->getIsEditable()) {
            return '';
        }

        return template('freeform/spam/_actions', ['submission' => $this]);
    }
}
