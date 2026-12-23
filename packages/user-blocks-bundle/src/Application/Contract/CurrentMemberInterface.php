<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Application\Contract;

/**
 * The signed-in member of the settings page, under the identifier the application gives `UserBlocks` everywhere else.
 */
interface CurrentMemberInterface
{
    /**
     * The member, or null when nobody is signed in.
     */
    public function current(): ?string;
}
