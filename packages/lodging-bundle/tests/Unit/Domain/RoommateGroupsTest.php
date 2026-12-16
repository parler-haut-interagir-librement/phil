<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Unit\Domain;

use Phil\LodgingBundle\Domain\Service\RoommateGroups;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoommateGroups::class)]
final class RoommateGroupsTest extends TestCase
{
    public function testOnlyGuestsWhoAskedEachOtherAreGrouped(): void
    {
        $stays = [
            $this->stay('dan', ['eve']),
            $this->stay('ben', ['ana']),
            $this->stay('ana', ['ben']),
            $this->stay('eve', []),
            $this->stay('cleo', ['ana']),
        ];

        self::assertTrue(RoommateGroups::mutual($stays[1], $stays[2]));
        self::assertFalse(RoommateGroups::mutual($stays[0], $stays[3]));
        self::assertFalse(RoommateGroups::mutual($stays[4], $stays[2]));
        self::assertSame([['ana', 'ben']], new RoommateGroups()->of($stays, 8));
    }

    public function testGuestsLinkedByMutualRequestsRoomTogether(): void
    {
        $stays = [
            $this->stay('cleo', ['ben']),
            $this->stay('ben', ['ana', 'cleo']),
            $this->stay('ana', ['ben']),
            $this->stay('zed', ['yan']),
            $this->stay('yan', ['zed', 'nobody']),
        ];

        self::assertSame([['ana', 'ben', 'cleo'], ['yan', 'zed']], new RoommateGroups()->of($stays, 3));
        self::assertSame([['ana', 'ben', 'cleo'], ['yan', 'zed']], new RoommateGroups()->of(array_reverse($stays), 3));
    }

    public function testAGroupComesInGuestOrderWhateverTheOrderOfTheRequests(): void
    {
        $stays = [$this->stay('cleo', ['ana']), $this->stay('ben', ['ana']), $this->stay('ana', ['cleo', 'ben'])];

        self::assertSame([['ana', 'ben', 'cleo']], new RoommateGroups()->of($stays, 3));
        self::assertSame([['ana', 'ben', 'cleo']], new RoommateGroups()->of(array_reverse($stays), 3));
    }

    public function testAGroupLargerThanTheLargestRoomIsLeftWhole(): void
    {
        $stays = [
            $this->stay('ana', ['ben']),
            $this->stay('ben', ['ana', 'cleo']),
            $this->stay('cleo', ['ben']),
            $this->stay('yan', ['zed']),
            $this->stay('zed', ['yan']),
        ];

        self::assertSame([['yan', 'zed']], new RoommateGroups()->of($stays, 2));
        self::assertSame([], new RoommateGroups()->of($stays, 1));
    }

    public function testAGuestAskedForWhoIsNotStayingGroupsNobody(): void
    {
        self::assertSame([], new RoommateGroups()->of([$this->stay('ana', ['ben'])], 4));
        self::assertSame([], new RoommateGroups()->of([], 4));
    }

    /**
     * @param list<string> $roommates
     */
    private function stay(string $guest, array $roommates): Stay
    {
        return new Stay('gn', $guest, StayDates::of('2027-06-11', '2027-06-13'), roommates: $roommates);
    }
}
