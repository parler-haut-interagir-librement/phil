<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\UserBlocksBundle\Application\Contract\InstanceBlocksStoreInterface;
use Phil\UserBlocksBundle\Infrastructure\Memory\InMemoryInstanceBlocksStore;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryInstanceBlocksStore::class)]
final class InMemoryInstanceBlocksStoreTest extends InstanceBlocksStoreTestCase
{
    #[Override]
    protected function store(): InstanceBlocksStoreInterface
    {
        return new InMemoryInstanceBlocksStore();
    }
}
