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

namespace Solspace\Freeform\Models\Eloquent;

use CraftCms\Cms\Shared\BaseModel;
use CraftCms\Cms\Shared\Concerns\HasUid;
use Solspace\Freeform\Records\Pro\ExportSettingRecord;

/**
 * Eloquent equivalent of {@see ExportSettingRecord} for `freeform_export_settings`.
 *
 * Craft 6 ONLY. Never reference without {@see ExportSettingRepository::isAvailable()}.
 *
 * @property int    $id
 * @property string $uid
 * @property int    $userId
 * @property mixed  $setting
 * @property mixed  $formatting
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 */
class ExportSettingModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_export_settings';

    protected $table = self::TABLE;

    protected $fillable = [
        'userId',
        'setting',
        'formatting',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'userId' => 'integer',
        ];
    }
}
