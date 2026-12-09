<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\StatusesController;
use Solspace\Freeform\Models\StatusModel;

#[CoversClass(StatusesController::class)]
class StatusesControllerTest extends TestCase
{
    public function testToPayloadMarksDefaultAndReindexes(): void
    {
        $pending = $this->makeStatus(1, 'Pending', 'pending', 'green', 2, '#16a34a');
        $spam = $this->makeStatus(5, 'Spam', 'spam', 'red', 1, '#dc2626');

        $payload = StatusesController::toPayload([4 => $pending, 9 => $spam], 5);

        $this->assertSame([
            [
                'id' => 1,
                'name' => 'Pending',
                'handle' => 'pending',
                'color' => 'green',
                'colorHex' => '#16a34a',
                'sortOrder' => 2,
                'isDefault' => false,
            ],
            [
                'id' => 5,
                'name' => 'Spam',
                'handle' => 'spam',
                'color' => 'red',
                'colorHex' => '#dc2626',
                'sortOrder' => 1,
                'isDefault' => true,
            ],
        ], $payload);
    }

    private function makeStatus(int $id, string $name, string $handle, string $color, int $sort, string $hex): StatusModel
    {
        $status = $this->createMock(StatusModel::class);
        $status->id = $id;
        $status->name = $name;
        $status->handle = $handle;
        $status->color = $color;
        $status->sortOrder = $sort;
        $status->method('getColorHex')->willReturn($hex);

        return $status;
    }
}
