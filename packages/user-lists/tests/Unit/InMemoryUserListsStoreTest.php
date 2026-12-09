<?php

declare(strict_types=1);

namespace Phil\UserLists\Tests\Unit;

use Override;
use Phil\UserLists\Contract\UserListsStoreInterface;
use Phil\UserLists\InMemoryUserListsStore;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryUserListsStore::class)]
final class InMemoryUserListsStoreTest extends StoreTestCase
{
    #[Override]
    protected function store(): UserListsStoreInterface
    {
        return new InMemoryUserListsStore();
    }

    public function testAListIsKeptAsItWasGiven(): void
    {
        $store = new InMemoryUserListsStore();
        $list = $this->list('L1', 'ada');
        $store->add($list, 100);

        self::assertSame($list, $store->find('L1'));
    }
}
