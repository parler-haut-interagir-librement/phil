<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Application\Contract;

/**
 * What a feature undoes between two members once one blocks the other: a follow, a pending invitation, a shared
 * subscription. Services implementing it are tagged `phil_user_blocks.severs_on_block` by autoconfiguration and called
 * after the block is kept, in the same request.
 */
interface SeversOnBlockInterface
{
    /**
     * Undoes what ties the two members, both ways. Called again for a block replaced or extended: doing it twice changes
     * nothing more.
     */
    public function sever(string $blocker, string $blocked): void;
}
