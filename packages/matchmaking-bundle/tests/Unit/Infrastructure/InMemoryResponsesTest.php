<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\Response;
use Phil\Listings\ResponseId;
use Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryResponses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryResponses::class)]
final class InMemoryResponsesTest extends TestCase
{
    public function testOpenResponsesAreCountedPerListingAndMember(): void
    {
        $at = new DateTimeImmutable('2026-12-09T12:00:00Z');
        $store = new InMemoryResponses();
        $store->save(Response::pending(ResponseId::of('R-1'), ListingId::of('L-1'), MemberId::of('ann'), $at));
        $store->save(Response::pending(ResponseId::of('R-2'), ListingId::of('L-1'), MemberId::of('bob'), $at)->accept($at));
        $store->save(Response::pending(ResponseId::of('R-3'), ListingId::of('L-1'), MemberId::of('cid'), $at)->decline($at));
        $store->save(Response::pending(ResponseId::of('R-4'), ListingId::of('L-2'), MemberId::of('cid'), $at));
        $store->save(Response::pending(ResponseId::of('R-5'), ListingId::of('L-1'), MemberId::of('dan'), $at)->withdraw($at));
        $store->save(Response::pending(ResponseId::of('R-6'), ListingId::of('L-1'), MemberId::of('eve'), $at)->withdraw($at));

        self::assertSame(2, $store->countOpen(ListingId::of('L-1')));
        self::assertTrue($store->hasOpen(ListingId::of('L-1'), MemberId::of('bob')));
        self::assertFalse($store->hasOpen(ListingId::of('L-1'), MemberId::of('cid')));
        self::assertFalse($store->hasOpen(ListingId::of('L-3'), MemberId::of('ann')));
        self::assertSame('R-2', $store->get(ResponseId::of('R-2'))?->id->value);

        $store->reset();

        self::assertNull($store->get(ResponseId::of('R-2')));
        self::assertSame(0, $store->countOpen(ListingId::of('L-1')));
    }

    public function testAnAddedResponseNeverReplacesAnother(): void
    {
        $at = new DateTimeImmutable('2026-12-09T12:00:00Z');
        $store = new InMemoryResponses();
        $first = Response::pending(ResponseId::of('R-1'), ListingId::of('L-1'), MemberId::of('ann'), $at);

        self::assertTrue($store->add($first));
        self::assertFalse($store->add(Response::pending(ResponseId::of('R-1'), ListingId::of('L-1'), MemberId::of('bob'), $at)));
        self::assertSame($first, $store->get(ResponseId::of('R-1')));
    }
}
