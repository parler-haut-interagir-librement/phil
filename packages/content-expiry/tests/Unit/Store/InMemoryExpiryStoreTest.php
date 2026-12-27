<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Store;

use Override;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Store\InMemoryExpiryStore;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryExpiryStore::class)]
#[CoversClass(ExpiryRecord::class)]
final class InMemoryExpiryStoreTest extends ExpiryStoreTestCase
{
    #[Override]
    protected function store(): ExpiryStore
    {
        return new InMemoryExpiryStore();
    }
}
