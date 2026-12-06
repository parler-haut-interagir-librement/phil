<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Enum;

/**
 * What a member asks to do on a board, which the policy may refuse.
 */
enum IdeaAction: string
{
    case Submit = 'submit';
    case Support = 'support';
}
