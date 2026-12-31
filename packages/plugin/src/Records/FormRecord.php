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

use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Persistence\Record;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Solspace\Freeform\Library\Templates\FormTwigScope;

/**
 * Class Freeform_FormRecord.
 *
 * @property int       $id
 * @property string    $type
 * @property string    $metadata
 * @property string    $name
 * @property string    $handle
 * @property int       $order
 * @property int       $spamBlockCount
 * @property int       $createdByUserId
 * @property int       $updatedByUserId
 * @property \DateTime $dateArchived
 */
class FormRecord extends Record
{
    public const TABLE = '{{%freeform_forms}}';
    public const ADVANCED_POST_FORWARDING = 'advancedPostForwardingIntegrationId';
    public const POST_FORWARDING_APPROVAL_HASH = 'advancedPostForwardingUrlHash';

    public const TABLE_STD = 'freeform_forms';
    public const RETAINED_FIELD_IDS = 'retainedFieldIds';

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

    public function replaceSettingsMetadata(array|string $metadata, ?int $twigScopes = null): void
    {
        $retained = $this->getIsNewRecord() ? [] : JsonHelper::decode($this->metadata)->{self::RETAINED_FIELD_IDS} ?? [];
        $settings = (array) JsonHelper::decode($metadata);
        unset($settings[self::RETAINED_FIELD_IDS], $settings[FormTwigScope::METADATA]);
        $settings[FormTwigScope::METADATA] = $twigScopes ?? FormTwigScope::fromMetadata($this->metadata);
        if (isset($settings['general'])) {
            $general = (array) $settings['general'];
            foreach (FormTwigScope::cases() as $scope) {
                unset($general[$scope->setting()]);
            }
            $settings['general'] = (object) $general;
        }
        $behavior = $settings['behavior'] ?? null;
        if (\is_array($behavior) || \is_object($behavior)) {
            $behavior = (array) $behavior;
            unset($behavior['allowAdvancedReturnUrlTwig'], $behavior['allowAdvancedSaveRedirectTwig'], $behavior['returnUrlAllowedOrigins'], $behavior['legacyReturnUrlSource']);
            $settings['behavior'] = (object) $behavior;
        }
        if ($this->getAttribute(ReturnUrlPolicy::LEGACY_SOURCE) && ($behavior['returnUrl'] ?? '') !== $this->getStoredReturnUrl()) {
            $this->setAttribute(ReturnUrlPolicy::LEGACY_SOURCE, null);
        }
        if ($retained) {
            $settings[self::RETAINED_FIELD_IDS] = $retained;
        }
        $this->metadata = $settings;
    }

    public function getStoredReturnUrl(): string
    {
        return (string) (JsonHelper::decode($this->metadata)->behavior->returnUrl ?? '');
    }

    public function rules(): array
    {
        return [
            [['handle'], 'unique'],
            [['name', 'handle'], 'required'],
        ];
    }
}
