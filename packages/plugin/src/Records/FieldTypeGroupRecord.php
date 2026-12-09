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
use Solspace\Freeform\Models\Eloquent\EloquentFlags;
use Solspace\Freeform\Models\Eloquent\FieldTypeGroupRepository;

/**
 * @property int    $id
 * @property string $color
 * @property string $label
 * @property string $types
 */
class FieldTypeGroupRecord extends Record
{
    public const TABLE = '{{%freeform_fields_type_groups}}';

    /**
     * Eloquent leaf model.
     * Prefer {@see SoftFieldTypeGroupRecord} when true; keep this AR path when false.
     */
    public static function softAvailable(): bool
    {
        if (!EloquentFlags::isAvailable(FieldTypeGroupRepository::ENV_FLAG)) {
            return false;
        }

        return class_exists(SoftFieldTypeGroupRecord::class);
    }

    /**
     * Returns the name of the associated database table.
     */
    public static function tableName(): string
    {
        return self::TABLE;
    }
}
