<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Domain\Status;

/**
 * How an appeal ends: the decision stands, or it is reversed — a hidden or removed content is then restored.
 */
enum AppealOutcome: string
{
    case Upheld = 'upheld';
    case Reversed = 'reversed';
}
