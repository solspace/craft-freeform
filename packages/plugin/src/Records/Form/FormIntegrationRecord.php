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

namespace Solspace\Freeform\Records\Form;

use craft\db\ActiveRecord;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingUrlPolicy;

/**
 * @property int       $id
 * @property int       $integrationId
 * @property int       $formId
 * @property bool      $enabled
 * @property string    $metadata
 * @property \DateTime $dateCreated
 * @property \DateTime $dateUpdated
 * @property string    $uid
 */
class FormIntegrationRecord extends ActiveRecord
{
    public const TABLE = '{{%freeform_forms_integrations}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    public function rules(): array
    {
        return [
            [['formId', 'integrationId'], 'unique', 'targetAttribute' => ['formId', 'integrationId']],
            [['formId', 'integrationId'], 'required'],
        ];
    }

    public function beforeSave($insert): bool
    {
        if (!PostForwardingUrlPolicy::allowsFormSave($this)) {
            $this->addError('url', Freeform::t(PostForwardingUrlPolicy::EDIT_DENIED));

            return false;
        }

        return parent::beforeSave($insert);
    }

    public function safeAttributes(): array
    {
        return [
            'formId',
            'integrationId',
            'enabled',
            'metadata',
        ];
    }
}
