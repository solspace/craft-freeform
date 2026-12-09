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
 * @property int               $id
 * @property int               $integrationId
 * @property string            $resourceId
 * @property string            $name
 * @property int               $memberCount
 * @property IntegrationRecord $integration
 */
class EmailMarketingListRecord extends Record
{
    public const TABLE = '{{%freeform_email_marketing_lists}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    public static function create(): self
    {
        return new self();
    }

    /**
     * @return IntegrationRecord
     */
    public function getIntegration(): mixed
    {
        return $this->hasOne(IntegrationRecord::class, ['id' => 'integrationId']);
    }
}
