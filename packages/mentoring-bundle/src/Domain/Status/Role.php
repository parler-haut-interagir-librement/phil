<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Status;

/**
 * The side a profile declares in a program: the person who guides, or the person guided. One person may hold a
 * profile of each role in the same program.
 */
enum Role: string
{
    case Mentor = 'mentor';
    case Mentee = 'mentee';
}
