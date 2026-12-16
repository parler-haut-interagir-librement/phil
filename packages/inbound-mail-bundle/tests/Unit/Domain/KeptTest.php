<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Domain;

use Phil\InboundMailBundle\Domain\Kept;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Kept::class)]
final class KeptTest extends TestCase
{
    public function testAMessageKeptIsNotProcessedUnlessSaid(): void
    {
        self::assertFalse(new Kept('key', false)->processed);
        self::assertTrue(new Kept('key', false, true)->processed);
    }
}
