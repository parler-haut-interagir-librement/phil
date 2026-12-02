<?php

declare(strict_types=1);

namespace Phil\QaBundle\Application;

/**
 * What forgetting a member changed: the votes removed, and the questions and answers given to the stand-in.
 */
final readonly class ForgottenMember
{
    public function __construct(
        public int $votesRemoved,
        public int $postsReassigned,
    ) {
    }
}
