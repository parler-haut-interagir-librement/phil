<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Application\Contract;

/**
 * The signed-in member of the pages, under the identifier the application gives `CuratedLists` everywhere else.
 */
interface CurrentMemberInterface
{
    /**
     * The member, or null when nobody is signed in.
     */
    public function current(): ?string;
}
