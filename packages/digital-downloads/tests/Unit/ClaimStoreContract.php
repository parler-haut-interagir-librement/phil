<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\DigitalDownloads\Claim;
use Phil\DigitalDownloads\Contract\ClaimStore;
use PHPUnit\Framework\TestCase;

/**
 * What every store keeps of the requests for free products, whatever it keeps them in.
 */
abstract class ClaimStoreContract extends TestCase
{
    abstract protected function claims(): ClaimStore;

    public function testARequestIsKeptAndFound(): void
    {
        $store = $this->claims();
        $claim = self::claim('zoe@example.org', 'sample', 'h1', '2026-12-05 10:00:00.123456');
        $store->save($claim);

        self::assertEquals($claim, $store->pending('zoe@example.org', 'sample'));
        self::assertEquals($claim, $store->find('h1'));
        self::assertNull($store->pending('zoe@example.org', 'guide'));
        self::assertNull($store->pending('ada@example.org', 'sample'));
        self::assertNull($store->find('h2'));
    }

    public function testANewRequestReplacesTheSameAddresssRequestForTheSameProduct(): void
    {
        $store = $this->claims();
        $store->save(self::claim('zoe@example.org', 'sample', 'h1'));
        $store->save(self::claim('zoe@example.org', 'guide', 'h2'));
        $store->save(self::claim('ada@example.org', 'sample', 'h3'));
        $store->save(self::claim('zoe@example.org', 'sample', 'h4', '2026-12-05 11:00:00.000000'));

        self::assertNull($store->find('h1'));
        self::assertEquals(self::claim('zoe@example.org', 'sample', 'h4', '2026-12-05 11:00:00.000000'), $store->pending('zoe@example.org', 'sample'));
        self::assertEquals(self::claim('zoe@example.org', 'guide', 'h2'), $store->find('h2'));
        self::assertEquals(self::claim('ada@example.org', 'sample', 'h3'), $store->find('h3'));
    }

    public function testARequestIsTakenOnce(): void
    {
        $store = $this->claims();
        $store->save(self::claim('zoe@example.org', 'sample', 'h1'));
        $store->save(self::claim('ada@example.org', 'sample', 'h2'));

        self::assertEquals(self::claim('zoe@example.org', 'sample', 'h1'), $store->take('h1'));
        self::assertNull($store->take('h1'));
        self::assertNull($store->find('h1'));
        self::assertNull($store->take('h3'));
        self::assertEquals(self::claim('ada@example.org', 'sample', 'h2'), $store->find('h2'));
    }

    public function testTheRequestsMadeBeforeADateArePurged(): void
    {
        $store = $this->claims();
        $store->save(self::claim('a@example.org', 'sample', 'h1', '2026-12-04 09:59:59.999999'));
        $store->save(self::claim('b@example.org', 'sample', 'h2', '2026-12-04 10:00:00.000000'));
        $store->save(self::claim('c@example.org', 'sample', 'h3', '2026-12-05 10:00:00.000000'));
        $store->save(self::claim('d@example.org', 'sample', 'h4', '2026-12-03 10:00:00.000000'));

        self::assertSame(2, $store->purge(new DateTimeImmutable('2026-12-04 05:00:00', new DateTimeZone('America/Toronto'))));
        self::assertNull($store->find('h1'));
        self::assertNull($store->find('h4'));
        self::assertNotNull($store->find('h2'));
        self::assertNotNull($store->find('h3'));
        self::assertSame(0, $store->purge(new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('UTC'))));
    }

    protected static function claim(string $email, string $product, string $hash, string $requested = '2026-12-05 10:00:00.000000'): Claim
    {
        return new Claim($email, $product, $hash, new DateTimeImmutable($requested, new DateTimeZone('UTC')));
    }
}
