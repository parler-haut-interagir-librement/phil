<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\CommerceQuickOrderBundle\Domain\Contract\ShoppingListRepository;
use Phil\CommerceQuickOrderBundle\Domain\ShoppingList;
use Phil\CommerceQuickOrderBundle\Infrastructure\Memory\InMemoryShoppingLists;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryShoppingLists::class)]
final class InMemoryShoppingListsTest extends ShoppingListRepositoryContract
{
    private InMemoryShoppingLists $lists;

    #[Override]
    protected function setUp(): void
    {
        $this->lists = new InMemoryShoppingLists();
    }

    public function testAResetForgetsEveryList(): void
    {
        $list = ShoppingList::create('account-1', 'December', new DateTimeImmutable('2026-12-08T12:00:00Z'));
        $this->lists->save($list);
        $this->lists->reset();

        self::assertNull($this->lists->find($list->id));
    }

    #[Override]
    protected function lists(): ShoppingListRepository
    {
        return $this->lists;
    }
}
