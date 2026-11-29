<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Status;

/**
 * Who reads a note: both people of the mentorship, or its author alone.
 */
enum Visibility: string
{
    case Shared = 'shared';
    case Private = 'private';
}
