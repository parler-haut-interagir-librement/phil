<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Tests\Unit;

use Phil\DuplicateDetector\Exception\InvalidRecord;
use Phil\DuplicateDetector\InMemoryDismissedPairs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryDismissedPairs::class)]
#[CoversClass(InvalidRecord::class)]
final class InMemoryDismissedPairsTest extends TestCase
{
    public function testADismissedPairIsDismissedEitherWayRound(): void
    {
        $pairs = new InMemoryDismissedPairs();

        self::assertFalse($pairs->isDismissed('a', 'b'));
        $pairs->dismiss('b', 'a');
        self::assertTrue($pairs->isDismissed('a', 'b'));
        self::assertTrue($pairs->isDismissed('b', 'a'));
        self::assertFalse($pairs->isDismissed('a', 'c'));
    }

    public function testARestoredPairIsProposedAgain(): void
    {
        $pairs = new InMemoryDismissedPairs();
        $pairs->dismiss('a', 'b');
        $pairs->dismiss('a', 'c');
        $pairs->restore('b', 'a');

        self::assertFalse($pairs->isDismissed('a', 'b'));
        self::assertTrue($pairs->isDismissed('a', 'c'));
    }

    public function testForgettingARecordForgetsEachOfItsPairs(): void
    {
        $pairs = new InMemoryDismissedPairs();
        $pairs->dismiss('a', 'b');
        $pairs->dismiss('c', 'a');
        $pairs->dismiss('b', 'c');
        $pairs->forget('a');

        self::assertFalse($pairs->isDismissed('a', 'b'));
        self::assertFalse($pairs->isDismissed('a', 'c'));
        self::assertTrue($pairs->isDismissed('b', 'c'));
    }

    public function testARecordIsNotDismissedAsItsOwnDuplicate(): void
    {
        $this->expectException(InvalidRecord::class);
        $this->expectExceptionMessageIsOrContains('A record is not dismissed as the duplicate of itself.');

        new InMemoryDismissedPairs()->dismiss('a', 'a');
    }

    public function testTheKeyOfAPairIgnoresItsOrderAndKeepsIdentifiersApart(): void
    {
        self::assertSame('1:ab', InMemoryDismissedPairs::key('b', 'a'));
        self::assertSame('1:ab', InMemoryDismissedPairs::key('a', 'b'));
        self::assertNotSame(InMemoryDismissedPairs::key('a|b', 'c'), InMemoryDismissedPairs::key('a', 'b|c'));
        self::assertSame('3:a|bc', InMemoryDismissedPairs::key('c', 'a|b'));
    }
}
