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

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Persistence\Record;
use Solspace\Freeform\Models\Eloquent\EloquentFlags;
use Solspace\Freeform\Models\Eloquent\FavoriteFieldRepository;

/**
 * @property int       $id
 * @property int       $userId
 * @property string    $label
 * @property string    $type
 * @property string    $metadata
 * @property \DateTime $dateCreated
 * @property \DateTime $dateUpdated
 * @property string    $uid
 */
class FavoriteFieldRecord extends Record
{
    public const TABLE = '{{%freeform_favorite_fields}}';

    /**
     * Eloquent leaf model.
     * Prefer {@see SoftFavoriteFieldRecord} when true; keep this AR path when false.
     */
    public static function softAvailable(): bool
    {
        if (!EloquentFlags::isAvailable(FavoriteFieldRepository::ENV_FLAG)) {
            return false;
        }

        return class_exists(SoftFavoriteFieldRecord::class);
    }

    /**
     * Returns the name of the associated database table.
     */
    public static function tableName(): string
    {
        return self::TABLE;
    }

    public function rules(): array
    {
        return [
            [['label'], 'unique', 'message' => Freeform::t('A favorite with this name already exists. Enter a different name.')],
        ];
    }
}
