<?php

namespace Solspace\Freeform\Records;

use CraftCms\Cms\Shared\Concerns\HasUid;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Persistence\SoftRecord;
use Solspace\Freeform\Models\Eloquent\FavoriteFieldRepository;

/**
 * Eloquent leaf model for `freeform_favorite_fields`.
 *
 * Dual path: use when {@see FavoriteFieldRecord::softAvailable()}. Otherwise keep {@see FavoriteFieldRecord}.
 *
 * @property int    $id
 * @property int    $userId
 * @property string $label
 * @property string $type
 * @property string $metadata
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 * @property string $uid
 */
class SoftFavoriteFieldRecord extends SoftRecord
{
    use HasUid;

    public const TABLE = 'freeform_favorite_fields';

    protected $table = self::TABLE;

    protected $fillable = [
        'userId',
        'label',
        'type',
        'metadata',
    ];

    public static function envFlag(): string
    {
        return FavoriteFieldRepository::ENV_FLAG;
    }

    public function rules(): array
    {
        return [
            [['label'], 'unique', 'message' => Freeform::t('A favorite with this name already exists. Enter a different name.')],
        ];
    }

    public function setMetadataAttribute(mixed $value): void
    {
        $this->attributes['metadata'] = \is_array($value) ? json_encode($value) : $value;
    }

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'userId' => 'integer',
        ];
    }
}
