<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Tests\Unit\Memory;

use DateTimeImmutable;
use Override;
use Phil\DigitalDownloads\Contract\EntitlementStore;
use Phil\DigitalDownloads\Entitlement;
use Phil\DigitalDownloads\Memory\InMemoryEntitlementStore;
use Phil\DigitalDownloads\Tests\Unit\EntitlementStoreContract;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryEntitlementStore::class)]
#[CoversClass(Entitlement::class)]
final class InMemoryEntitlementStoreTest extends EntitlementStoreContract
{
    public function testResetEmptiesTheStore(): void
    {
        $store = new InMemoryEntitlementStore();
        $store->add(self::right('a', 'zoe@example.org', 'o1', 'guide'));
        $store->savePage('zoe@example.org', 'hash', new DateTimeImmutable());
        $store->reset();

        self::assertNull($store->find('a'));
        self::assertNull($store->pageOwner('hash'));
    }

    #[Override]
    protected function store(): EntitlementStore
    {
        return new InMemoryEntitlementStore();
    }
}
