<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Records;

use craft\db\ActiveRecord;
use Solspace\Freeform\Bundles\Permissions\FormPermissionCleanup;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Solspace\Freeform\Library\Templates\FormTwigScope;

/**
 * Class Freeform_FormRecord.
 *
 * @property int       $id
 * @property string    $type
 * @property string    $metadata
 * @property bool      $allowAdvancedReturnUrlTwig
 * @property bool      $allowAdvancedSaveRedirectTwig
 * @property null|int  $advancedPostForwardingIntegrationId
 * @property string    $name
 * @property string    $handle
 * @property int       $order
 * @property int       $spamBlockCount
 * @property int       $createdByUserId
 * @property int       $updatedByUserId
 * @property \DateTime $dateArchived
 */
class FormRecord extends ActiveRecord
{
    public const TABLE = '{{%freeform_forms}}';
    public const TABLE_STD = 'freeform_forms';
    public const RETAINED_FIELD_IDS = 'retainedFieldIds';
    public const ADVANCED_POST_FORWARDING = 'advancedPostForwardingIntegrationId';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    /**
     * Factory Method.
     */
    public static function create(): self
    {
        $form = new self();
        $form->spamBlockCount = 0;

        return $form;
    }

    public function replaceSettingsMetadata(array|string $metadata): void
    {
        $retained = $this->getIsNewRecord() ? [] : JsonHelper::decode($this->metadata)->{self::RETAINED_FIELD_IDS} ?? [];
        $settings = (array) JsonHelper::decode($metadata);
        unset($settings[self::RETAINED_FIELD_IDS]);
        $general = $settings['general'] ?? null;
        if (\is_object($general)) {
            foreach (FormTwigScope::cases() as $scope) {
                unset($general->{$scope->setting()});
            }
        }
        $behavior = $settings['behavior'] ?? null;
        if (\is_object($behavior)) {
            unset($behavior->allowAdvancedReturnUrlTwig, $behavior->allowAdvancedSaveRedirectTwig, $behavior->{ReturnUrlPolicy::ALLOWED_ORIGINS});
        }
        if ($this->getAttribute(ReturnUrlPolicy::LEGACY_SOURCE) && ($behavior->returnUrl ?? '') !== $this->getStoredReturnUrl()) {
            $this->setAttribute(ReturnUrlPolicy::LEGACY_SOURCE, null);
        }
        if ($retained) {
            $settings[self::RETAINED_FIELD_IDS] = $retained;
        }
        $this->metadata = $settings;
    }

    public function getStoredReturnUrl(): string
    {
        $url = JsonHelper::decode($this->getAttribute('metadata'))->behavior->returnUrl ?? '';

        return \is_string($url) ? $url : '';
    }

    public function transactions(): array
    {
        return [self::SCENARIO_DEFAULT => self::OP_INSERT];
    }

    public function afterSave($insert, $changedAttributes): void
    {
        if ($insert) {
            // Clear grants from an earlier form before any permissions are assigned to this one.
            FormPermissionCleanup::revoke($this->id);
        }

        parent::afterSave($insert, $changedAttributes);
    }

    public function rules(): array
    {
        return [
            [['handle'], 'unique'],
            [['name', 'handle'], 'required'],
        ];
    }
}
