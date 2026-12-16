<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\InboundMailBundle\Domain\Contract\RawMessageStoreInterface;
use Phil\InboundMailBundle\Infrastructure\Memory\InMemoryRawMessageStore;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryRawMessageStore::class)]
final class InMemoryRawMessageStoreTest extends StoreContract
{
    #[Override]
    protected function store(): RawMessageStoreInterface
    {
        return new InMemoryRawMessageStore();
    }
}
