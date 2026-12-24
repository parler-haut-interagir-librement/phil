<?php

declare(strict_types=1);

namespace Phil\StatusPageBundle\Tests\Unit\Infrastructure;

use Phil\StatusPageBundle\Domain\Status\ComponentStatus;
use Phil\StatusPageBundle\Infrastructure\Twig\StatusPageExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StatusPageExtension::class)]
final class TwigTest extends TestCase
{
    public function testEachStateHasItsVariant(): void
    {
        $extension = new StatusPageExtension();

        self::assertSame('outline', $extension->variant(ComponentStatus::Operational));
        self::assertSame('secondary', $extension->variant(ComponentStatus::Maintenance));
        self::assertSame('secondary', $extension->variant(ComponentStatus::Degraded));
        self::assertSame('destructive', $extension->variant(ComponentStatus::PartialOutage));
        self::assertSame('destructive', $extension->variant(ComponentStatus::MajorOutage));
    }
}
