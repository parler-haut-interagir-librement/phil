<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Tests\Unit;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Phil\ShareLinks\InMemoryDailySalts;
use Phil\ShareLinks\InMemoryShareLinkStore;
use Phil\ShareLinks\InMemoryVisitStore;
use Phil\ShareLinks\ResponseHeaders;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinks\VisitCount;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryShareLinkStore::class)]
#[CoversClass(InMemoryVisitStore::class)]
#[CoversClass(InMemoryDailySalts::class)]
#[CoversClass(VisitCount::class)]
final class InMemoryStoresTest extends TestCase
{
    public function testTheLinkStoreFindsALinkByIdAndByTokenHash(): void
    {
        $store = new InMemoryShareLinkStore();
        $first = $this->link('l1', 'hash-1', '42');
        $second = $this->link('l2', 'hash-2', '42');
        $store->save($first);
        $store->save($second);

        self::assertSame($first, $store->get('l1'));
        self::assertNull($store->get('l3'));
        self::assertSame($second, $store->findByTokenHash('hash-2'));
        self::assertNull($store->findByTokenHash('hash-3'));
    }

    public function testSavingAgainReplacesTheLinkInItsPlace(): void
    {
        $store = new InMemoryShareLinkStore();
        $store->save($this->link('l1', 'hash-1', '42'));
        $store->save($this->link('l2', 'hash-2', '43'));
        $store->save($this->link('l3', 'hash-3', '42'));

        $revoked = $this->link('l1', 'hash-1', '42')->revoked('owner', new DateTimeImmutable('2026-12-15T10:00:00Z'));
        $store->save($revoked);

        self::assertSame([$revoked, $store->get('l3')], $store->forResource(new SharedResource('document', '42')));
        self::assertSame([], $store->forResource(new SharedResource('dashboard', '42')));
    }

    public function testAHashIsRenewedOnlyInPlaceOfTheOneRead(): void
    {
        $store = new InMemoryShareLinkStore();
        $store->save(new ShareLink('l1', 'Press', new SharedResource('document', '42'), false, 'hash-1', 'owner', new DateTimeImmutable('2026-12-15T09:00:00Z'), null, 'old'));

        self::assertFalse($store->renewPasswordHash('l1', 'other', 'new'));
        self::assertFalse($store->renewPasswordHash('l2', 'old', 'new'));
        self::assertSame('old', $store->get('l1')?->passwordHash);

        self::assertTrue($store->renewPasswordHash('l1', 'old', 'new'));
        self::assertSame('new', $store->get('l1')->passwordHash);
    }

    public function testAnAlertAndARevocationAreEachWrittenOnce(): void
    {
        $store = new InMemoryShareLinkStore();
        $link = $this->link('l-1', 'hash-1', '42');
        $other = $this->link('l-2', 'hash-2', '42');
        $store->save($link);
        $store->save($other);

        $at = new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('UTC'));
        $later = $at->add(new DateInterval('PT1H'));

        self::assertTrue($store->markAlerted('l-1', $at));
        self::assertFalse($store->markAlerted('l-1', $later));
        self::assertTrue($store->markRevoked('l-1', 'owner', $at));
        self::assertFalse($store->markRevoked('l-1', 'admin', $later));
        self::assertEquals($link->alerted($at)->revoked('owner', $at), $store->get('l-1'));
        self::assertEquals($other, $store->get('l-2'));

        self::assertTrue($store->markRevoked('l-2', 'owner', $at));
        self::assertFalse($store->markAlerted('l-2', $later));
        self::assertEquals($other->revoked('owner', $at), $store->get('l-2'));

        self::assertFalse($store->markAlerted('l-3', $at));
        self::assertFalse($store->markRevoked('l-3', 'owner', $at));
    }

    public function testTheVisitStoreCountsOpeningsAndDistinctVisitorsOfEachDay(): void
    {
        $visits = new InMemoryVisitStore();

        $visits->record('l1', '2026-12-15', 'a');
        $visits->record('l1', '2026-12-15', 'a');
        $visits->record('l1', '2026-12-15', 'b');
        $visits->record('l1', '2026-12-16', 'a');
        $visits->record('l2', '2026-12-15', 'a');

        $count = $visits->count('l1');
        self::assertSame(4, $count->total);
        self::assertSame(3, $count->unique);
        self::assertEquals(new VisitCount(1, 1), $visits->count('l2'));
        self::assertEquals(new VisitCount(0, 0), $visits->count('l3'));
    }

    public function testASaltIsKeptForItsDayAndDrawnAgainForAnother(): void
    {
        $salts = new InMemoryDailySalts();

        $first = $salts->saltFor('2026-12-15');

        self::assertSame(32, \strlen($first));
        self::assertSame($first, $salts->saltFor('2026-12-15'));
        $next = $salts->saltFor('2026-12-16');
        self::assertNotSame($first, $next);
        self::assertNotSame($first, $salts->saltFor('2026-12-15'));
    }

    public function testThePagesOfALinkAreKeptPrivate(): void
    {
        self::assertSame(
            ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow'],
            ResponseHeaders::HEADERS,
        );
    }

    private function link(string $id, string $hash, string $resourceId): ShareLink
    {
        return new ShareLink($id, 'Press', new SharedResource('document', $resourceId), false, $hash, 'owner', new DateTimeImmutable('2026-12-15T09:00:00Z'), null);
    }
}
