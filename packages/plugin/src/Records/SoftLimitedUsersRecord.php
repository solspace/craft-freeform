<?php

namespace Solspace\Freeform\Records;

use CraftCms\Cms\Shared\Concerns\HasUid;
use Solspace\Freeform\Library\Persistence\SoftRecord;
use Solspace\Freeform\Models\Eloquent\LimitedUsersRepository;

/**
 * Eloquent leaf model for `freeform_limited_users`.
 *
 * Dual path: use when {@see self::isAvailable()} (Craft 6 + `FREEFORM_ELOQUENT_LIMITED_USERS` / umbrella).
 * Otherwise callers keep {@see LimitedUsersRecord} (Craft AR) — `FREEFORM_ELOQUENT=0` must not autoload.
 *
 * Unprefixed table (Laravel adds the Craft table prefix). Mirrors {@see LimitedUsersRecord} columns + rules.
 *
 * @property int    $id
 * @property string $name
 * @property string $description
 * @property string $settings
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 * @property string $uid
 */
class SoftLimitedUsersRecord extends SoftRecord
{
    use HasUid;

    public const TABLE = 'freeform_limited_users';

    protected $table = self::TABLE;

    protected $fillable = [
        'name',
        'description',
        'settings',
    ];

    public static function envFlag(): string
    {
        return LimitedUsersRepository::ENV_FLAG;
    }

    public function rules(): array
    {
        return [
            [['name'], 'required'],
            [['name'], 'unique'],
        ];
    }

    protected function casts(): array
    {
        return [
            'id' => 'integer',
        ];
    }
}
