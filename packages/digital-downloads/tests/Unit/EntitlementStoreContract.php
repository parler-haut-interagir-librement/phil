<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\DigitalDownloads\Contract\EntitlementStore;
use Phil\DigitalDownloads\Entitlement;
use PHPUnit\Framework\TestCase;

/**
 * What every store keeps of rights and pages, whatever it keeps them in.
 */
abstract class EntitlementStoreContract extends TestCase
{
    abstract protected function store(): EntitlementStore;

    public function testARightIsKeptAndFound(): void
    {
        $store = $this->store();
        $right = self::right('a1', 'zoe@example.org', 'o1', 'guide', ['book', 'map'], 'Zoé', '2026-12-05 10:00:00.123456');

        self::assertSame($right, $store->add($right));
        self::assertEquals($right, $store->find('a1'));
        self::assertNull($store->find('a2'));
    }

    public function testAnOrderGrantsAProductOnce(): void
    {
        $store = $this->store();
        $first = self::right('a1', 'zoe@example.org', 'o1', 'guide');
        $store->add($first);

        self::assertEquals($first, $store->add(self::right('a2', 'other@example.org', 'o1', 'guide')));
        self::assertNull($store->find('a2'));
        self::assertEquals(self::right('a3', 'zoe@example.org', 'o1', 'album'), $store->add(self::right('a3', 'zoe@example.org', 'o1', 'album')));
        self::assertEquals(self::right('a4', 'zoe@example.org', 'o2', 'guide'), $store->add(self::right('a4', 'zoe@example.org', 'o2', 'guide')));
    }

    public function testTheRightsOfAnAddressComeNewestFirst(): void
    {
        $store = $this->store();
        $store->add(self::right('b', 'zoe@example.org', 'o1', 'guide', granted: '2026-12-01 10:00:00.000000'));
        $store->add(self::right('c', 'zoe@example.org', 'o2', 'guide', granted: '2026-12-03 10:00:00.000000'));
        $store->add(self::right('a', 'zoe@example.org', 'o3', 'guide', granted: '2026-12-03 10:00:00.000000'));
        $store->add(self::right('d', 'zoe@example.org', 'o4', 'guide', granted: '2026-12-02 10:00:00.000001'));
        $store->add(self::right('e', 'other@example.org', 'o5', 'guide'));

        self::assertSame(['a', 'c', 'd', 'b'], array_map(static fn (Entitlement $right): string => $right->id, $store->forEmail('zoe@example.org')));
        self::assertSame([], $store->forEmail('nobody@example.org'));
    }

    public function testTheRightsOfAnOrderAreFound(): void
    {
        $store = $this->store();
        $store->add(self::right('b', 'zoe@example.org', 'o1', 'guide', granted: '2026-12-02 10:00:00.000000'));
        $store->add(self::right('a', 'zoe@example.org', 'o1', 'album', granted: '2026-12-01 10:00:00.000000'));
        $store->add(self::right('c', 'zoe@example.org', 'o2', 'guide'));

        self::assertSame(['a', 'b'], array_map(static fn (Entitlement $right): string => $right->id, $store->forOrder('o1')));
        self::assertSame([], $store->forOrder('o9'));
    }

    public function testARightIsRevokedOnce(): void
    {
        $store = $this->store();
        $store->add(self::right('a', 'zoe@example.org', 'o1', 'guide'));
        $store->revoke('a', new DateTimeImmutable('2026-12-06 08:00:00.5', new DateTimeZone('America/Toronto')));
        $store->revoke('a', new DateTimeImmutable('2026-12-07 08:00:00'));
        $store->revoke('missing', new DateTimeImmutable('2026-12-07 08:00:00'));

        $revoked = $store->find('a');

        self::assertInstanceOf(Entitlement::class, $revoked);
        self::assertEquals(new DateTimeImmutable('2026-12-06 13:00:00.5', new DateTimeZone('UTC')), $revoked->revokedAt);
        self::assertSame(['book'], $revoked->files);
        self::assertSame('Zoé', $revoked->buyer);
    }

    public function testARevokedRightIsGivenBack(): void
    {
        $store = $this->store();
        $right = self::right('a', 'zoe@example.org', 'o1', 'guide', ['book', 'map']);
        $store->add($right);
        $store->add(self::right('b', 'zoe@example.org', 'o1', 'album'));
        $store->restore('a');
        self::assertEquals($right, $store->find('a'), 'A right never revoked stays as it was.');

        $store->revoke('a', new DateTimeImmutable('2026-12-06 08:00:00 UTC'));
        $store->revoke('b', new DateTimeImmutable('2026-12-06 08:00:00 UTC'));
        $store->restore('a');
        $store->restore('missing');

        self::assertEquals($right, $store->find('a'));
        self::assertTrue($store->find('b')?->isRevoked());
        self::assertNull($store->find('missing'));

        $store->revoke('a', new DateTimeImmutable('2026-12-08 08:00:00 UTC'));
        self::assertSame('2026-12-08', $store->find('a')?->revokedAt?->format('Y-m-d'));
    }

    public function testTheOwnersOfAProductAreThoseWithARightNotRevoked(): void
    {
        $store = $this->store();
        $store->add(self::right('a', 'zoe@example.org', 'o1', 'guide'));
        $store->add(self::right('b', 'zoe@example.org', 'o2', 'guide'));
        $store->add(self::right('c', 'ada@example.org', 'o3', 'guide'));
        $store->add(self::right('d', 'refunded@example.org', 'o4', 'guide'));
        $store->add(self::right('e', 'other@example.org', 'o5', 'album'));
        $store->revoke('d', new DateTimeImmutable());

        $owners = $store->owners('guide');
        sort($owners);

        self::assertSame(['ada@example.org', 'zoe@example.org'], $owners);
        self::assertSame([], $store->owners('poster'));
    }

    public function testAPageReplacesThePreviousOne(): void
    {
        $store = $this->store();
        $store->savePage('zoe@example.org', str_repeat('a', 64), new DateTimeImmutable());
        $store->savePage('ada@example.org', str_repeat('b', 64), new DateTimeImmutable());

        self::assertSame('zoe@example.org', $store->pageOwner(str_repeat('a', 64)));

        $store->savePage('zoe@example.org', str_repeat('c', 64), new DateTimeImmutable());

        self::assertNull($store->pageOwner(str_repeat('a', 64)));
        self::assertSame('zoe@example.org', $store->pageOwner(str_repeat('c', 64)));
        self::assertSame('ada@example.org', $store->pageOwner(str_repeat('b', 64)));
        self::assertNull($store->pageOwner(str_repeat('d', 64)));
    }

    /**
     * @param list<string> $files
     */
    protected static function right(string $id, string $email, string $order, string $product, array $files = ['book'], ?string $buyer = 'Zoé', string $granted = '2026-12-05 10:00:00.000000'): Entitlement
    {
        return new Entitlement($id, $email, $order, $product, $files, $buyer, new DateTimeImmutable($granted, new DateTimeZone('UTC')));
    }
}
