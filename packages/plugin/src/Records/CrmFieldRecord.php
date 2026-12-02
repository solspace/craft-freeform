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

use Solspace\Freeform\Library\Persistence\Record;

/**
 * @property int    $integrationId
 * @property string $category
 * @property string $handle
 * @property string $label
 * @property string $type
 * @property bool   $required
 * @property string $options
 */
class CrmFieldRecord extends Record
{
    public const TABLE = '{{%freeform_crm_fields}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    /**
     * @return IntegrationRecord
     */
    public function getIntegration(): mixed
    {
        return $this->hasOne(IntegrationRecord::class, ['id' => 'integrationId']);
    }
}
