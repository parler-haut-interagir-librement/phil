<?php

declare(strict_types=1);

namespace Phil\PageProtection\Tests\Unit;

use Phil\PageProtection\Gesture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Gesture::class)]
final class GestureTest extends TestCase
{
    public function testOnlyEditingCascades(): void
    {
        self::assertTrue(Gesture::Edit->cascades());
        self::assertFalse(Gesture::Move->cascades());
        self::assertFalse(Gesture::Delete->cascades());
        self::assertFalse(Gesture::Create->cascades());
    }

    public function testTheValuesAreStable(): void
    {
        self::assertSame(['edit', 'move', 'delete', 'create'], array_map(static fn (Gesture $gesture): string => $gesture->value, Gesture::cases()));
    }
}
