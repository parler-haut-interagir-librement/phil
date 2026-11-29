<?php

declare(strict_types=1);

namespace Phil\ReadingProgress\Tests\Unit;

use Phil\ReadingProgress\Anchoring;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Anchoring::class)]
final class AnchoringTest extends TestCase
{
    public function testTheStoredValuesAreStable(): void
    {
        self::assertSame(['exact', 'moved', 'clamped', 'lost'], array_map(static fn (Anchoring $anchoring): string => $anchoring->value, Anchoring::cases()));
    }
}
