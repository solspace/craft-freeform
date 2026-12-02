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
use Solspace\Freeform\Models\Eloquent\FormGroupModel;

/**
 * @property int    $id
 * @property string $siteId
 * @property int    $order
 * @property string $label
 *
 * ActiveQuery typehint → mixed (Eloquent twin {@see FormGroupModel} has `entries()`).
 */
class FormGroupsRecord extends Record
{
    public const TABLE = '{{%freeform_forms_groups}}';

    /**
     * Returns the name of the associated database table.
     */
    public static function tableName(): string
    {
        return self::TABLE;
    }

    public function getEntries(): mixed
    {
        return $this
            ->hasMany(FormGroupsEntriesRecord::class, ['groupId' => 'id'])
            ->orderBy(['order' => \SORT_ASC])
        ;
    }
}
