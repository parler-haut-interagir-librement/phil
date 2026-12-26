<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Application;

use Phil\UserLists\Exception\ListNotFound;
use Phil\UserLists\Exception\UserListsExceptionInterface;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\UserLists;

/**
 * On which of their lists an owner has a member, chosen at once: the boxes of the page "Add to lists".
 *
 * Only what the owner changed is written, a box ticked or cleared since the page was read: a list changed from another
 * page meanwhile keeps that change.
 */
final readonly class ListChoices
{
    public function __construct(
        private UserLists $lists,
    ) {
    }

    /**
     * Additions come first: when one is refused, the member leaves no list, and the new list is not kept without them.
     * The additions already made stay.
     *
     * @param list<string>        $before the lists ticked when the owner read the page
     * @param list<string>        $ticked the lists ticked now
     * @param ListDefinition|null $new    a list to make and put the member on
     *
     * @throws UserListsExceptionInterface when a member, a list or a bound refuses an addition
     */
    public function choose(string $owner, string $member, array $before, array $ticked, ?ListDefinition $new = null): void
    {
        foreach (array_diff($ticked, $before) as $list) {
            $this->lists->add($owner, $list, $member);
        }

        if ($new instanceof ListDefinition) {
            $this->start($owner, $member, $new);
        }

        foreach (array_diff($before, $ticked) as $list) {
            try {
                $this->lists->remove($owner, $list, $member);
            } catch (ListNotFound) {
                // Deleted meanwhile: the member is no longer on it.
            }
        }
    }

    private function start(string $owner, string $member, ListDefinition $new): void
    {
        $list = $this->lists->create($owner, $new);

        try {
            $this->lists->add($owner, $list->id, $member);
        } catch (UserListsExceptionInterface $userListsException) {
            $this->lists->delete($owner, $list->id);

            throw $userListsException;
        }
    }
}
