<?php

namespace Solspace\Freeform\Tests\Models\Eloquent;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Models\Eloquent\EloquentReadGate;

#[CoversClass(EloquentReadGate::class)]
class EloquentReadGateTest extends TestCase
{
    public function testUnavailableGateNeverBuildsARepositoryAndReportsNotResolved(): void
    {
        $built = 0;
        $gate = new EloquentReadGate(
            static fn (): bool => false,
            static function () use (&$built): object {
                ++$built;

                return new \stdClass();
            },
        );

        self::assertNull($gate->repository());
        self::assertSame([false, null], $gate->attempt(static fn () => 'x', 'test'));
        self::assertSame(0, $built);
    }

    public function testAvailableGateBuildsOnceAndReturnsResult(): void
    {
        $built = 0;
        $gate = new EloquentReadGate(
            static fn (): bool => true,
            static function () use (&$built): object {
                ++$built;

                return new \stdClass();
            },
        );

        self::assertSame([true, 'ok'], $gate->attempt(static fn (object $repository): string => 'ok', 'test'));
        self::assertSame([true, 'ok'], $gate->attempt(static fn (object $repository): string => 'ok', 'test'));
        self::assertSame(1, $built);
    }

    public function testNullIsAValidResolvedResult(): void
    {
        $gate = new EloquentReadGate(static fn (): bool => true, static fn (): object => new \stdClass());

        self::assertSame([true, null], $gate->attempt(static fn () => null, 'test'));
    }

    public function testThrowingReadClosesTheGateForTheRestOfTheRequest(): void
    {
        $built = 0;
        $gate = new EloquentReadGate(
            static fn (): bool => true,
            static function () use (&$built): object {
                ++$built;

                return new \stdClass();
            },
        );

        self::assertSame([false, null], $gate->attempt(static fn () => throw new \RuntimeException('no table'), 'test'));
        self::assertSame([false, null], $gate->attempt(static fn () => 'never reached', 'test'));
        self::assertSame(1, $built);
    }

    public function testSetOverridesAvailabilityAndResetsFailure(): void
    {
        $gate = new EloquentReadGate(static fn (): bool => false, static fn (): object => new \stdClass());
        $mock = new \stdClass();
        $gate->set($mock);

        self::assertSame([true, $mock], $gate->attempt(static fn (object $repository): object => $repository, 'test'));

        $gate->attempt(static fn () => throw new \RuntimeException('boom'), 'test');
        self::assertNull($gate->repository());

        $gate->set($mock);
        self::assertSame($mock, $gate->repository());
    }
}
