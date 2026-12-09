<?php

namespace Solspace\Freeform\Records;

use CraftCms\Cms\Shared\Concerns\HasUid;
use Solspace\Freeform\Library\Persistence\SoftRecord;
use Solspace\Freeform\Models\Eloquent\FieldTypeGroupRepository;

/**
 * Eloquent leaf model for `freeform_fields_type_groups`.
 *
 * Dual path: use when {@see FieldTypeGroupRecord::softAvailable()}. Otherwise keep {@see FieldTypeGroupRecord}.
 *
 * @property int    $id
 * @property string $color
 * @property string $label
 * @property string $types
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 * @property string $uid
 */
class SoftFieldTypeGroupRecord extends SoftRecord
{
    use HasUid;

    public const TABLE = 'freeform_fields_type_groups';

    protected $table = self::TABLE;

    protected $fillable = [
        'color',
        'label',
        'types',
    ];

    public static function envFlag(): string
    {
        return FieldTypeGroupRepository::ENV_FLAG;
    }

    public function setTypesAttribute(mixed $value): void
    {
        $this->attributes['types'] = \is_array($value) ? json_encode($value) : $value;
    }

    protected function casts(): array
    {
        return [
            'id' => 'integer',
        ];
    }
}
