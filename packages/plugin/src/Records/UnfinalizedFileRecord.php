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
use Solspace\Freeform\Models\Eloquent\UnfinalizedFileRepository;

/**
 * Class Freeform_FieldRecord.
 *
 * @property int    $id
 * @property int    $assetId
 * @property string $formToken
 * @property string $fieldHandle
 *
 * Related assets are resolved through Craft Assets / Elements APIs.
 */
class UnfinalizedFileRecord extends Record
{
    public const TABLE = '{{%freeform_unfinalized_files}}';

    /**
     * Eloquent leaf model.
     * Prefer {@see SoftUnfinalizedFileRecord} when true; keep this AR path when false.
     */
    public static function softAvailable(): bool
    {
        if (!EloquentFlags::isAvailable(UnfinalizedFileRepository::ENV_FLAG)) {
            return false;
        }

        return class_exists(SoftUnfinalizedFileRecord::class);
    }

    public static function tableName(): string
    {
        return self::TABLE;
    }
}
