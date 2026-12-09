<?php

namespace Solspace\Freeform\Records;

use CraftCms\Cms\Shared\Concerns\HasUid;
use Solspace\Freeform\Library\Persistence\SoftRecord;
use Solspace\Freeform\Models\Eloquent\StatusRepository;

/**
 * Eloquent leaf model for `freeform_statuses`.
 *
 * Dual path: use when {@see StatusRecord::softAvailable()}. Otherwise keep {@see StatusRecord}.
 *
 * @property int    $id
 * @property string $name
 * @property string $handle
 * @property string $color
 * @property int    $isDefault
 * @property int    $sortOrder
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 * @property string $uid
 */
class SoftStatusRecord extends SoftRecord
{
    use HasUid;

    public const TABLE = 'freeform_statuses';

    protected $table = self::TABLE;

    protected $fillable = [
        'name',
        'handle',
        'color',
        'isDefault',
        'sortOrder',
    ];

    public static function create(): self
    {
        $colors = StatusRecord::getAllowedColors();
        shuffle($colors);
        $randomColor = reset($colors);

        $record = new static();
        $record->color = $randomColor;

        return $record;
    }

    public static function envFlag(): string
    {
        return StatusRepository::ENV_FLAG;
    }

    public function rules(): array
    {
        return [
            [['handle'], 'unique'],
            [['name', 'handle'], 'required'],
        ];
    }

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'isDefault' => 'integer',
            'sortOrder' => 'integer',
        ];
    }
}
