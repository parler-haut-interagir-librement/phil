<?php

declare(strict_types=1);

namespace Phil\PageProtection\Tests\Unit;

use DateTimeImmutable;
use Phil\PageProtection\Gesture;
use Phil\PageProtection\Protection;
use Phil\PageProtection\ProtectionDecision;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProtectionDecision::class)]
final class ProtectionDecisionTest extends TestCase
{
    public function testAPageWithoutProtectionShowsNone(): void
    {
        $decision = new ProtectionDecision(true);

        self::assertTrue($decision->allowed);
        self::assertFalse($decision->isProtected());
        self::assertNull($decision->protection);
        self::assertSame([], $decision->explanation);
        self::assertNull($decision->cascadedFrom('page:1'));
    }

    public function testTheOwnProtectionDoesNotCascade(): void
    {
        $decision = new ProtectionDecision(false, new Protection('page:1', Gesture::Edit, 'sysop', 'Edit war', 'admin', new DateTimeImmutable('2026-12-01')));

        self::assertTrue($decision->isProtected());
        self::assertNull($decision->cascadedFrom('page:1'));
        self::assertSame('page:1', $decision->cascadedFrom('page:2'));
    }
}
