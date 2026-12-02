<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Enum;

/**
 * What a member does in a section that the policy may refuse.
 */
enum QaAction: string
{
    case Ask = 'ask';

    case Answer = 'answer';

    case Vote = 'vote';
}
