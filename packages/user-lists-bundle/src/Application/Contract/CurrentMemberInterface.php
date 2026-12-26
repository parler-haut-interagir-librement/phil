<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Application\Contract;

/**
 * The signed-in member of the pages, under the identifier the application gives `UserLists` everywhere else.
 */
interface CurrentMemberInterface
{
    /**
     * The member, or null when nobody is signed in.
     */
    public function current(): ?string;
}
