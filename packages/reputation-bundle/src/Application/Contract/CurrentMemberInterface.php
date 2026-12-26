<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application\Contract;

/**
 * Who is signed in, named as the application names its members to `Recognitions`.
 */
interface CurrentMemberInterface
{
    /**
     * The member's identifier, or null when nobody is signed in.
     */
    public function current(): ?string;
}
