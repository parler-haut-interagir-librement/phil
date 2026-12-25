<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\Listings\MemberId;
use Phil\MatchmakingBundle\Domain\ContactExchange;
use Phil\MatchmakingBundle\Domain\ExchangeId;
use Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryContactExchanges;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryContactExchanges::class)]
#[UsesClass(ContactExchange::class)]
#[UsesClass(ExchangeId::class)]
final class InMemoryContactExchangesTest extends TestCase
{
    public function testExchangesAreKeptFoundEitherWayListedAndDeleted(): void
    {
        $store = new InMemoryContactExchanges();
        $first = $this->exchange('X-1', 'ann', 'zoe', '12:00');
        $second = $this->exchange('X-2', 'bob', 'ann', '12:05');
        $third = $this->exchange('X-3', 'cid', 'ann', '12:10');
        $store->save($first);
        $store->save($second);
        $store->save($third);
        $store->save($this->exchange('X-4', 'bob', 'zoe', '12:15'));

        self::assertSame($first, $store->get(ExchangeId::of('X-1')));
        self::assertSame($first, $store->between(MemberId::of('zoe'), MemberId::of('ann')));
        self::assertSame($first, $store->between(MemberId::of('ann'), MemberId::of('zoe')));
        self::assertNull($store->between(MemberId::of('cid'), MemberId::of('zoe')));
        self::assertSame([$third, $second, $first], $store->of(MemberId::of('ann'), 10));
        self::assertSame([$third], $store->of(MemberId::of('ann'), 1));

        $store->delete(ExchangeId::of('X-1'));

        self::assertNull($store->get(ExchangeId::of('X-1')));
        self::assertNull($store->between(MemberId::of('ann'), MemberId::of('zoe')));

        $store->reset();

        self::assertNull($store->get(ExchangeId::of('X-2')));
    }

    public function testAnAddedExchangeReplacesNeitherAnIdentifierNorAPair(): void
    {
        $store = new InMemoryContactExchanges();
        $first = $this->exchange('X-1', 'ann', 'bob', '12:00');

        self::assertTrue($store->add($first));
        self::assertFalse($store->add($this->exchange('X-1', 'cat', 'dan', '12:00')));
        self::assertFalse($store->add($this->exchange('X-2', 'bob', 'ann', '12:00')));
        self::assertSame($first, $store->get(ExchangeId::of('X-1')));
        self::assertNull($store->get(ExchangeId::of('X-2')));
    }

    private function exchange(string $id, string $offerer, string $scanner, string $time): ContactExchange
    {
        return ContactExchange::between(ExchangeId::of($id), MemberId::of($offerer), MemberId::of($scanner), new DateTimeImmutable('2026-12-09T'.$time.':00Z'));
    }
}
