<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain\Contract;

use Phil\CommerceQuickOrderBundle\Domain\Exception\QuickOrderRefused;
use Phil\CommerceQuickOrderBundle\Domain\ShoppingList;

/**
 * Keeps the shopping lists. `Infrastructure\Doctrine\DbalShoppingLists` is the Doctrine DBAL adapter,
 * `Infrastructure\Memory\InMemoryShoppingLists` the one for tests.
 */
interface ShoppingListRepository
{
    public function find(string $id): ?ShoppingList;

    /**
     * @return list<ShoppingList> the owner's lists, oldest first, at most `$limit`
     */
    public function listsOf(string $owner, int $limit = 100): array;

    public function countOf(string $owner): int;

    /**
     * Writes the list and moves its version on.
     *
     * @throws QuickOrderRefused when the stored list is newer than the version it was read at
     */
    public function save(ShoppingList $list): void;

    public function remove(ShoppingList $list): void;
}
