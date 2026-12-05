<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Unit\Store;

use Phil\SecretsRotation\Exception\StaleKeyRing;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\Store\InMemoryKeyRingStore;
use Phil\SecretsRotation\Tests\Unit\KeyRingTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryKeyRingStore::class)]
#[CoversClass(StaleKeyRing::class)]
final class InMemoryKeyRingStoreTest extends TestCase
{
    public function testItKeepsEachRingAtItsLatestRevision(): void
    {
        $store = new InMemoryKeyRingStore();
        $ring = KeyRing::initial('app', KeyRingTest::current(1));

        self::assertNull($store->load('app'));

        $store->save($ring);
        self::assertSame($ring, $store->load('app'));
        self::assertNull($store->load('other'));

        $next = $ring->with([KeyRingTest::current(1), KeyRingTest::pending(2)]);
        $store->save($next);
        self::assertSame($next, $store->load('app'));
    }

    public function testARingIsSavedOnlyOverTheRevisionItWasReadAt(): void
    {
        $store = new InMemoryKeyRingStore();
        $ring = KeyRing::initial('app', KeyRingTest::current(1));
        $store->save($ring);
        $store->save($ring->with([KeyRingTest::current(1)]));

        $this->expectException(StaleKeyRing::class);
        $this->expectExceptionMessageIs('The key ring of secret "app" was read at revision 1 but the store holds revision 2: read it again and replay the step.');

        $store->save($ring->with([KeyRingTest::current(1), KeyRingTest::pending(2)]));
    }

    public function testAFirstRingIsAtRevisionOne(): void
    {
        $this->expectException(StaleKeyRing::class);
        $this->expectExceptionMessageIs('The key ring of secret "app" was read at revision 1 but the store holds none: read it again and replay the step.');

        new InMemoryKeyRingStore()->save(new KeyRing('app', 2, [KeyRingTest::current(1)]));
    }
}
