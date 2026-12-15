<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Tests\Unit\Memory;

use Override;
use Phil\DigitalDownloads\Claim;
use Phil\DigitalDownloads\Contract\ClaimStore;
use Phil\DigitalDownloads\Memory\InMemoryClaimStore;
use Phil\DigitalDownloads\Tests\Unit\ClaimStoreContract;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryClaimStore::class)]
#[CoversClass(Claim::class)]
final class InMemoryClaimStoreTest extends ClaimStoreContract
{
    public function testResetEmptiesTheStore(): void
    {
        $store = new InMemoryClaimStore();
        $store->save(self::claim('zoe@example.org', 'sample', 'h1'));
        $store->reset();

        self::assertNull($store->find('h1'));
    }

    #[Override]
    protected function claims(): ClaimStore
    {
        return new InMemoryClaimStore();
    }
}
