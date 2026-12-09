<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUsersDefaults;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUsersProvider;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Records\LimitedUsersRecord;
use Solspace\Freeform\Records\SoftLimitedUsersRecord;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoints — limited users sets, GET only.
 *
 * `GET freeform/api/native/limited-users` → {@see self::index()}
 * `GET freeform/api/native/limited-users/{id}` → {@see self::show()} (`id` is numeric or `new`)
 *
 * Mirror Yii {@see \Solspace\Freeform\controllers\api\LimitedUsersController::get()} / `getOne()`.
 * The Yii constructor called `PermissionHelper::checkPermission(PERMISSION_SETTINGS_ACCESS)` and
 * discarded the result, so it never enforced anything; this port keeps that behaviour (CP access only)
 * because the form builder reads these sets without settings access; permission gating can be tightened later.
 *
 * POST save + delete: {@see LimitedUsersSaveController}. Uses {@see SoftLimitedUsersRecord}
 * when available; otherwise falls back to {@see LimitedUsersRecord} (`FREEFORM_ELOQUENT=0`).
 */
final class LimitedUsersController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly LimitedUsersDefaults $limitedUsersDefaults,
        private readonly LimitedUsersProvider $limitedUsersProvider,
    ) {}

    public function index(): Response
    {
        $records = LimitedUsersRecord::softAvailable()
            ? SoftLimitedUsersRecord::find()->all()
            : LimitedUsersRecord::find()->all();

        return $this->serializedJson(self::toListPayload($records));
    }

    public function show(string $id): Response
    {
        if ('new' === $id) {
            if (LimitedUsersRecord::softAvailable()) {
                $record = new SoftLimitedUsersRecord();
            } else {
                $record = new LimitedUsersRecord();
            }
            $record->name = 'Limited Users';
            $record->description = '';
            $record->settings = '[]';
        } elseif (LimitedUsersRecord::softAvailable()) {
            $record = SoftLimitedUsersRecord::findOne(['id' => (int) $id]);
        } else {
            $record = LimitedUsersRecord::findOne(['id' => (int) $id]);
        }

        if (!$record) {
            throw new NotFoundHttpException('Limited Users set not found');
        }

        $settings = json_decode($record->settings, true);
        $items = $this->limitedUsersProvider->applySettings($this->limitedUsersDefaults->get(), $settings);

        return $this->serializedJson([
            'id' => $record->id,
            'name' => $record->name,
            'description' => $record->description,
            'items' => $items,
        ]);
    }

    /**
     * @param array<int, LimitedUsersRecord|SoftLimitedUsersRecord> $records
     *
     * @return list<array{id: mixed, name: mixed, description: mixed}>
     */
    public static function toListPayload(array $records): array
    {
        // No SoftLimitedUsersRecord runtime typehint — would autoload SoftRecord→BaseModel on Craft 5.
        return array_map(
            static fn ($record) => [
                'id' => $record->id,
                'name' => $record->name,
                'description' => $record->description,
            ],
            array_values($records),
        );
    }
}
