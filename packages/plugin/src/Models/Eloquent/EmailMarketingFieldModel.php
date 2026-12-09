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
use Solspace\Freeform\Records\EmailMarketingFieldRecord;

/**
 * Eloquent equivalent of {@see EmailMarketingFieldRecord} for `freeform_email_marketing_fields`.
 *
 * Craft 6 ONLY. Never reference without {@see EmailMarketingFieldRepository::isAvailable()}.
 *
 * @property int         $id
 * @property string      $uid
 * @property int         $mailingListId
 * @property string      $category
 * @property string      $handle
 * @property string      $label
 * @property string      $type
 * @property bool        $required
 * @property null|string $options
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class EmailMarketingFieldModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_email_marketing_fields';

    protected $table = self::TABLE;

    protected $fillable = [
        'mailingListId',
        'category',
        'handle',
        'label',
        'type',
        'required',
        'options',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'mailingListId' => 'integer',
            'required' => 'boolean',
        ];
    }
}
