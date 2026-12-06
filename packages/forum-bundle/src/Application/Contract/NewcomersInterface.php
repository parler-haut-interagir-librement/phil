<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Application\Contract;

/**
 * Which members are new, and post under the limits of `phil_forum.newcomers`: a few threads and replies a day, and no
 * links. The application answers from the age of the account, its trust level or its history.
 */
interface NewcomersInterface
{
    public function isNewcomer(string $member): bool;
}
